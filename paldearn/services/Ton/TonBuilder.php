<?php
declare(strict_types=1);
namespace PaldEarn\Ton;

/** Builds a TonCell bit by bit (the subset of @ton/core's Builder the payout sender needs). */
final class TonBuilder
{
    private string $bits = '';
    /** @var TonCell[] */
    private array $refs = [];

    public function bit(bool|int $b): self { $this->bits .= $b ? '1' : '0'; return $this->fits(); }

    /** An unsigned integer in $n bits (0 ≤ v < 2^n; n ≤ 64, values within PHP's 64-bit range). */
    public function uint(int $v, int $n): self
    {
        if ($v < 0 || ($n < 63 && $v >= (1 << $n))) throw new \RangeException("Value does not fit in $n bits.");
        $this->bits .= str_pad(decbin($v), $n, '0', STR_PAD_LEFT);
        return $this->fits();
    }

    /** A signed integer in $n bits, two's complement (n ≤ 32). */
    public function int(int $v, int $n): self
    {
        if ($v < -(1 << ($n - 1)) || $v >= (1 << ($n - 1))) throw new \RangeException("Value does not fit in $n signed bits.");
        return $this->uint($v < 0 ? (1 << $n) + $v : $v, $n);
    }

    /** VarUInteger 16 (nanotons, jetton amounts): a 4-bit byte length, then the bytes. */
    public function coins(int $v): self
    {
        if ($v < 0) throw new \RangeException('Amounts cannot be negative.');
        if ($v === 0) return $this->uint(0, 4);
        $hex = dechex($v);
        if (strlen($hex) % 2) $hex = '0' . $hex;
        $this->uint(intdiv(strlen($hex), 2), 4);
        foreach (str_split($hex, 2) as $h) $this->uint(hexdec($h), 8);
        return $this;
    }

    public function bytes(string $raw): self
    {
        for ($i = 0, $n = strlen($raw); $i < $n; $i++) $this->bits .= str_pad(decbin(ord($raw[$i])), 8, '0', STR_PAD_LEFT);
        return $this->fits();
    }

    /** MsgAddress: addr_std$10 (no anycast) for "wc:hex", or addr_none$00 for null. */
    public function address(?string $raw): self
    {
        if ($raw === null) return $this->uint(0, 2);
        [$wc, $hex] = TonWallet::splitRaw($raw);
        return $this->uint(2, 2)->bit(0)->int($wc, 8)->bytes(hex2bin($hex));
    }

    public function ref(TonCell $c): self
    {
        if (count($this->refs) >= 4) throw new \LengthException('A cell holds at most 4 references.');
        $this->refs[] = $c;
        return $this;
    }

    public function maybeRef(?TonCell $c): self { return $c ? $this->bit(1)->ref($c) : $this->bit(0); }

    /** Append another cell's bits and references (storeSlice / storeBuilder). */
    public function cell(TonCell $c): self
    {
        $this->bits .= $c->bits;
        foreach ($c->refs as $r) $this->ref($r);
        return $this->fits();
    }

    public function end(): TonCell { return new TonCell($this->bits, $this->refs); }

    private function fits(): self
    {
        if (strlen($this->bits) > 1023) throw new \LengthException('Cell overflow (more than 1023 bits).');
        return $this;
    }
}
