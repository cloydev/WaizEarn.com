<?php
declare(strict_types=1);
namespace PaldEarn\Ton;

/**
 * A small toncenter.com client (2026-11-13): API v2 for wallet state, get-methods, fee emulation and broadcasting,
 * API v3 for traces (the whole chain of transactions a payout caused). Without an API key toncenter allows one
 * request per second, so calls are spaced; with a key (from @tonapibot) they are not.
 */
final class TonCenter
{
    private static float $last = 0.0;

    public function __construct(private readonly string $network = 'mainnet', private readonly string $apiKey = '') {}

    private function base(string $v): string
    {
        return ($this->network === 'testnet' ? 'https://testnet.toncenter.com/api/' : 'https://toncenter.com/api/') . $v . '/';
    }

    private function call(string $url, ?array $post = null): array
    {
        if ($this->apiKey === '') { $wait = 1.1 - (microtime(true) - self::$last); if ($wait > 0) usleep((int) ($wait * 1e6)); }
        self::$last = microtime(true);
        if (!function_exists('curl_init')) throw new \RuntimeException('PHP cURL is required to reach the TON network.');
        $h = curl_init($url);
        $headers = ['Accept: application/json'];
        if ($this->apiKey !== '') $headers[] = 'X-API-Key: ' . $this->apiKey;
        $opt = [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_CONNECTTIMEOUT => 8];
        if ($post !== null) { $headers[] = 'Content-Type: application/json'; $opt[CURLOPT_POST] = true; $opt[CURLOPT_POSTFIELDS] = json_encode($post, JSON_UNESCAPED_SLASHES); }
        $opt[CURLOPT_HTTPHEADER] = $headers;
        curl_setopt_array($h, $opt);
        $raw = curl_exec($h);
        $code = (int) curl_getinfo($h, CURLINFO_HTTP_CODE);
        $err = curl_error($h);
        curl_close($h);
        if ($raw === false) throw new \RuntimeException('TON network unreachable: ' . $err);
        $out = json_decode((string) $raw, true);
        if (!is_array($out)) throw new \RuntimeException('TON API reply unreadable (HTTP ' . $code . ').');
        if ($code === 429) throw new \RuntimeException('TON API rate limit — add a toncenter API key.');
        return $out;
    }

    /** API v2: the result, or an exception with toncenter's error. */
    private function v2(string $method, ?array $post = null, array $query = []): mixed
    {
        $r = $this->call($this->base('v2') . $method . ($query ? '?' . http_build_query($query) : ''), $post);
        if (empty($r['ok'])) throw new \RuntimeException('TON API: ' . substr((string) ($r['error'] ?? $r['result'] ?? 'request failed'), 0, 300));
        return $r['result'];
    }

    /** ['state' => active|uninitialized|frozen, 'balance' => nanotons, 'code_hash' => hex|''] */
    public function account(string $address): array
    {
        $r = $this->v2('getAddressInformation', null, ['address' => $address]);
        $code = (string) ($r['code'] ?? '');
        $hash = $code !== '' ? bin2hex(TonCell::fromBoc((string) base64_decode($code))->hash()) : '';
        return ['state' => (string) ($r['state'] ?? 'uninitialized'), 'balance' => (int) ($r['balance'] ?? 0), 'code_hash' => $hash];
    }

    /** Run a get-method; $stack items are [type, value] as toncenter v2 expects. */
    public function getMethod(string $address, string $method, array $stack = []): array
    {
        $r = $this->v2('runGetMethod', ['address' => $address, 'method' => $method, 'stack' => $stack]);
        if ((int) ($r['exit_code'] ?? 0) !== 0) throw new \RuntimeException("get-method $method failed (exit code " . (int) $r['exit_code'] . ').');
        return $r['stack'] ?? [];
    }

    public static function num(array $item): int
    {
        if (($item[0] ?? '') !== 'num') throw new \UnexpectedValueException('Expected a number from the get-method.');
        $v = (string) $item[1];
        $neg = str_starts_with($v, '-');
        $n = (int) hexdec(ltrim(substr($v, $neg ? 1 : 0), '0x') ?: '0');
        return $neg ? -$n : $n;
    }

    public static function cell(array $item): TonCell
    {
        $b64 = is_array($item[1] ?? null) ? (string) ($item[1]['bytes'] ?? '') : (string) ($item[1] ?? '');
        return TonCell::fromBoc((string) base64_decode($b64));
    }

    /** The jetton wallet of $ownerRaw for $masterRaw, asked from the master contract itself. */
    public function jettonWallet(string $masterRaw, string $ownerRaw): string
    {
        $arg = base64_encode((new TonBuilder())->address($ownerRaw)->end()->toBoc());
        $stack = $this->getMethod($masterRaw, 'get_wallet_address', [['tvm.Slice', $arg]]);
        return TonWallet::addressFromCell(self::cell($stack[0] ?? []));
    }

    /** Jetton balance (smallest units); 0 while the jetton wallet does not exist yet. */
    public function jettonBalance(string $jettonWalletRaw): int
    {
        try { return self::num($this->getMethod($jettonWalletRaw, 'get_wallet_data')[0] ?? []); }
        catch (\Throwable) { return 0; }
    }

    public function seqno(string $walletRaw): int
    {
        return self::num($this->getMethod($walletRaw, 'seqno')[0] ?? []);
    }

    /** Emulate an external message against the wallet WITHOUT sending it (checks signature, seqno, wallet id). */
    public function emulate(string $walletRaw, TonCell $body, ?TonCell $init = null): array
    {
        return $this->v2('estimateFee', ['address' => $walletRaw, 'body' => base64_encode($body->toBoc()),
            'init_code' => $init ? base64_encode($init->refs[0]->toBoc()) : '', 'init_data' => $init ? base64_encode($init->refs[1]->toBoc()) : '',
            'ignore_chksig' => false]);
    }

    /** Broadcast a message; returns toncenter's message hash (base64). */
    public function send(TonCell $message): string
    {
        $r = $this->v2('sendBocReturnHash', ['boc' => base64_encode($message->toBoc())]);
        return (string) ($r['hash'] ?? '');
    }

    /** The trace started by an external message (all transactions it caused), or null if not indexed yet. */
    public function traceByMessage(string $hashHex): ?array
    {
        $r = $this->call($this->base('v3') . 'traces?' . http_build_query(['msg_hash' => base64_encode((string) hex2bin($hashHex)), 'limit' => 1]));
        // An error reply has no "traces" list at all. That is NOT "no trace": deciding a payout failed on it could pay twice.
        if (!isset($r['traces']) || !is_array($r['traces'])) throw new \RuntimeException('TON trace lookup failed: ' . mb_substr((string) json_encode($r), 0, 160));
        return $r['traces'][0] ?? null;
    }
}
