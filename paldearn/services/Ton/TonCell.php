<?php
declare(strict_types=1);
namespace PaldEarn\Ton;

/**
 * A TON cell — ordinary cells only: up to 1023 data bits and up to 4 references (2026-11-13).
 * Representation hash, depth and bag-of-cells (BOC) layout follow tvm.pdf §3.1 / tblkch.pdf — the same bytes
 * @ton/core produces; tests check the empty-cell hash and the official wallet code hashes.
 * Bits are kept as a '0'/'1' string.
 */
final class TonCell
{
    private ?string $hashCache = null;
    private ?int $depthCache = null;

    /** @param TonCell[] $refs */
    public function __construct(public readonly string $bits = '', public readonly array $refs = [])
    {
        if (strlen($bits) > 1023) throw new \LengthException('A cell holds at most 1023 bits.');
        if (count($refs) > 4) throw new \LengthException('A cell holds at most 4 references.');
        if ($bits !== '' && strspn($bits, '01') !== strlen($bits)) throw new \InvalidArgumentException('Cell bits must be 0 or 1.');
    }

    /** d1 (reference count; ordinary, level 0) and d2 (floor + ceil of the byte length). */
    public function descriptors(): string
    {
        $n = strlen($this->bits);
        return chr(count($this->refs)) . chr(intdiv($n, 8) + intdiv($n + 7, 8));
    }

    /** The data bytes, with the completion tag (a 1, then 0s) when the bit count is not a multiple of 8. */
    public function dataBytes(): string
    {
        $b = $this->bits;
        if (strlen($b) % 8) $b .= '1' . str_repeat('0', 7 - strlen($b) % 8);
        $out = '';
        for ($i = 0, $n = strlen($b); $i < $n; $i += 8) $out .= chr(bindec(substr($b, $i, 8)));
        return $out;
    }

    public function depth(): int
    {
        if ($this->depthCache === null) {
            $max = -1;
            foreach ($this->refs as $r) $max = max($max, $r->depth());
            $this->depthCache = $max + 1;
        }
        return $this->depthCache;
    }

    /** The representation hash (32 raw bytes): SHA-256 of descriptors, data, the children's depths, then their hashes. */
    public function hash(): string
    {
        if ($this->hashCache === null) {
            $repr = $this->descriptors() . $this->dataBytes();
            foreach ($this->refs as $r) $repr .= pack('n', $r->depth());
            foreach ($this->refs as $r) $repr .= $r->hash();
            $this->hashCache = hash('sha256', $repr, true);
        }
        return $this->hashCache;
    }

    /** Serialize as a bag of cells: one root, no index, with CRC32C (what wallets and toncenter expect). */
    public function toBoc(bool $crc = true): string
    {
        // Parents before children: reverse post-order of a depth-first walk; a shared cell is written once.
        $post = [];
        $seen = [];
        $walk = function (TonCell $c) use (&$walk, &$post, &$seen): void {
            $k = $c->hash();
            if (isset($seen[$k])) return;
            $seen[$k] = true;
            foreach ($c->refs as $r) $walk($r);
            $post[] = $c;
        };
        $walk($this);
        $order = array_reverse($post);
        $index = [];
        foreach ($order as $i => $c) $index[$c->hash()] = $i;
        $count = count($order);
        $size = max(1, intdiv(strlen(decbin($count)) + 7, 8));
        $data = '';
        foreach ($order as $c) {
            $data .= $c->descriptors() . $c->dataBytes();
            foreach ($c->refs as $r) $data .= self::uintBytes($index[$r->hash()], $size);
        }
        $total = strlen($data);
        $off = max(1, intdiv(strlen(decbin($total)) + 7, 8));
        $out = "\xb5\xee\x9c\x72" . chr(($crc ? 0x40 : 0) | $size) . chr($off)
            . self::uintBytes($count, $size) . self::uintBytes(1, $size) . self::uintBytes(0, $size)
            . self::uintBytes($total, $off) . self::uintBytes(0, $size) . $data;
        if ($crc) $out .= strrev(hash('crc32c', $out, true));   // CRC32C, little-endian
        return $out;
    }

    /** Parse a bag of cells and return its first root (ordinary cells only). */
    public static function fromBoc(string $b): TonCell
    {
        if (strlen($b) < 6 || substr($b, 0, 4) !== "\xb5\xee\x9c\x72") throw new \InvalidArgumentException('Not a TON bag of cells.');
        $flags = ord($b[4]);
        $hasIdx = ($flags & 0x80) !== 0;
        $hasCrc = ($flags & 0x40) !== 0;
        $size = $flags & 0x07;
        $off = ord($b[5]);
        if ($size < 1 || $size > 4 || $off < 1 || $off > 8) throw new \InvalidArgumentException('Unsupported bag of cells header.');
        if ($hasCrc && strrev(hash('crc32c', substr($b, 0, -4), true)) !== substr($b, -4)) throw new \InvalidArgumentException('Bag of cells checksum mismatch.');
        $p = 6;
        $read = function (int $n) use ($b, &$p): int {
            $v = 0;
            for ($i = 0; $i < $n; $i++) $v = ($v << 8) | ord($b[$p++]);
            return $v;
        };
        $cells = $read($size);
        $roots = $read($size);
        $read($size); // absent
        $read($off);  // total cells size
        $rootIdx = [];
        for ($i = 0; $i < $roots; $i++) $rootIdx[] = $read($size);
        if ($hasIdx) $p += $cells * $off;
        $raw = [];
        for ($i = 0; $i < $cells; $i++) {
            $d1 = ord($b[$p++]);
            $d2 = ord($b[$p++]);
            if ($d1 & 0x08) throw new \InvalidArgumentException('Exotic cells are not supported.');
            if ($d1 & 0x10) throw new \InvalidArgumentException('Cells with stored hashes are not supported.');
            $len = intdiv($d2 + 1, 2);
            $bits = '';
            for ($k = 0; $k < $len; $k++) $bits .= str_pad(decbin(ord($b[$p + $k])), 8, '0', STR_PAD_LEFT);
            $p += $len;
            if ($d2 % 2) $bits = substr(rtrim($bits, '0'), 0, -1);   // drop the completion tag
            $refs = [];
            for ($k = 0, $n = $d1 & 0x07; $k < $n; $k++) $refs[] = $read($size);
            $raw[$i] = [$bits, $refs];
        }
        $built = [];
        for ($i = $cells - 1; $i >= 0; $i--) {
            [$bits, $refs] = $raw[$i];
            $kids = [];
            foreach ($refs as $k) {
                if ($k <= $i || !isset($built[$k])) throw new \InvalidArgumentException('Bag of cells references out of order.');
                $kids[] = $built[$k];
            }
            $built[$i] = new TonCell($bits, $kids);
        }
        return $built[$rootIdx[0] ?? 0];
    }

    private static function uintBytes(int $v, int $n): string
    {
        $s = '';
        for ($i = $n - 1; $i >= 0; $i--) $s .= chr(($v >> (8 * $i)) & 0xff);
        return $s;
    }
}
