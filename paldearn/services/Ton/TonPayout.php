<?php
declare(strict_types=1);
namespace PaldEarn\Ton;

use PaldEarn\DB;
use PaldEarn\ProductService;
use PaldEarn\WalletService;

/**
 * The system payout wallet, connected from the dashboard (owner, 2026-11-13: "admin can add a wallet and connect it
 * and it shows active or failed to connect"; small amounts only). PHP signs USDT-on-TON payouts itself — no extra
 * server. The recovery phrase is used once to derive the key and is never stored: only the 32-byte key, encrypted
 * with the app key (AES-256-GCM, WalletService), and never sent to a browser.
 *
 * Every payout is built, signed and first EMULATED by the wallet contract on toncenter (a message the contract would
 * refuse is never broadcast). "Test mode" stops there; "Live" broadcasts. A payout is paid only when its trace shows
 * the recipient's USDT wallet accepting our internal_transfer with our query id and the exact amount; a message that
 * is not on chain after its 60-second lifetime is "expired" (proven never sent).
 */
final class TonPayout
{
    private const SCOPE = 'obs_payout_wallet';
    private const CHECK = 'obs_payout_wallet_check';
    private const SOURCE = 'ton_payout_source';
    public const USDT_MAINNET = 'EQCxE6mUtQJKFnGfaROTKOt1lZbDiiX1kCixRv7Nw2Id_sDs';
    public const ATTACH_NANO = 60000000;     // TON attached to the jetton transfer; the excess returns to the wallet
    public const MIN_GAS_NANO = 100000000;   // keep ≥ 0.1 TON for fees (0.15 when the first payout also deploys it)
    public const TTL = 60;                   // seconds a signed message stays valid

    /** The stored wallet (its key only as ciphertext). */
    public static function stored(): array
    {
        $w = ProductService::setting(self::SCOPE, []);
        return is_array($w) ? $w : [];
    }

    public static function connected(): bool
    {
        $w = self::stored();
        return !empty($w['key_cipher']) && !empty($w['raw']);
    }

    /**
     * Who pays TON payouts (owner, 2026-11-14: "admin can choose either the system wallet or a manual wallet — if the
     * system wallet has no balance, the admin uses his own wallet"):
     *  'system' — the connected wallet sends them by itself (when it is Live);
     *  'manual' — nothing is sent automatically: every TON payout waits for an operator, who sends it from their own
     *             wallet and records its transaction hash. Messages already on their way still settle on chain.
     */
    public static function source(): string
    {
        $s = ProductService::setting(self::SOURCE, []);
        // Explicit dashboard choice wins. A fresh install starts with operator-paid payouts so
        // a connected system wallet cannot send a withdrawal before the owner selects automation.
        return !is_array($s) || !in_array(($s['source'] ?? ''), ['system', 'manual'], true) ? 'manual' : (string) $s['source'];
    }

    public static function setSource(string $source, string $actor, string $reason): array
    {
        if (!in_array($source, ['system', 'manual'], true)) throw new \DomainException('Choose the system wallet or your own wallet.');
        if (mb_strlen(trim($reason)) < 5) throw new \DomainException('Enter an audit reason.');
        DB::run('INSERT INTO pe_config_v2(scope,payload,actor,reason,created_at) VALUES(?,?,?,?,UTC_TIMESTAMP())',
            [self::SOURCE, DB::json(['source' => $source, 'at' => gmdate('c'), 'by' => $actor]), $actor, $reason]);
        ProductService::audit($actor, 'payout_source:' . $source, $reason, []);
        return self::view();
    }

    /** Payouts go out by themselves: a connected wallet, in Live mode, chosen as the payer. */
    public static function automatic(): bool
    {
        return self::connected() && (self::stored()['mode'] ?? 'test') === 'live' && self::source() === 'system';
    }

    /** What the dashboard may see: never the key, never the API key. */
    public static function view(): array
    {
        $w = self::stored();
        $source = self::source();
        if (empty($w['key_cipher'])) return ['connected' => false, 'source' => $source, 'sodium' => TonWallet::sodiumReady(), 'usdt_master' => self::USDT_MAINNET];
        $check = ProductService::setting(self::CHECK, null);
        return ['connected' => true, 'source' => $source, 'sodium' => TonWallet::sodiumReady(), 'network' => $w['network'], 'address' => $w['address'], 'version' => $w['version'],
            'scheme' => $w['scheme'], 'mode' => $w['mode'] ?? 'test', 'jetton_master' => $w['jetton_master'], 'api_key' => !empty($w['api_key_cipher']),
            'connected_at' => $w['connected_at'] ?? '', 'connected_by' => $w['connected_by'] ?? '', 'check' => is_array($check) ? $check : null];
    }

    private static function save(array $w, string $actor, string $reason, string $event): void
    {
        if (mb_strlen(trim($reason)) < 5) throw new \DomainException('Enter an audit reason.');
        DB::run('INSERT INTO pe_config_v2(scope,payload,actor,reason,created_at) VALUES(?,?,?,?,UTC_TIMESTAMP())', [self::SCOPE, DB::json($w), $actor, $reason]);
        // The audit keeps what changed, never the encrypted key.
        ProductService::audit($actor, 'payout_wallet:' . $event, $reason, ['address' => $w['address'] ?? '', 'network' => $w['network'] ?? '', 'mode' => $w['mode'] ?? '']);
    }

    /**
     * Connect (or replace) the payout wallet: the words must control exactly the given address (TON 24-word or
     * BIP-39 12/24-word phrase, wallet W5 or v4). The phrase is dropped after the key is derived.
     */
    public static function connect(array $in, string $actor, string $reason): array
    {
        if (!TonWallet::sodiumReady()) throw new \DomainException('Turn on the PHP "sodium" extension on this server first (hosting panel → PHP extensions).');
        $network = ($in['network'] ?? 'mainnet') === 'testnet' ? 'testnet' : 'mainnet';
        $addr = TonWallet::parseAddress((string) ($in['address'] ?? ''));
        if ($addr['testnet'] && $network === 'mainnet') throw new \DomainException('That is a testnet address.');
        if (!str_starts_with($addr['raw'], '0:')) throw new \DomainException('Use a basechain (0:) wallet address.');
        $master = $network === 'mainnet' ? self::USDT_MAINNET : trim((string) ($in['jetton_master'] ?? ''));
        if ($master === '') throw new \DomainException('On testnet, enter the test jetton master address.');
        TonWallet::parseAddress($master);
        $found = [];
        foreach (TonWallet::keySeeds((string) ($in['phrase'] ?? '')) as $scheme => $seed) {
            $kp = TonWallet::keyPair($seed);
            foreach (['v5r1', 'v4'] as $v) if (TonWallet::address($v, $kp['public'], $network) === $addr['raw']) $found[] = [$scheme, $v, $seed, $kp['public']];
        }
        if (!$found) throw new \DomainException('These recovery words do not belong to that wallet address. Check the 12/24 words and the address.');
        if (count($found) > 1) throw new \DomainException('These words match that address in more than one way — contact support.');
        [$scheme, $version, $seed, $public] = $found[0];
        $old = self::stored();
        $apiKey = trim((string) ($in['api_key'] ?? ''));
        $w = ['network' => $network, 'raw' => $addr['raw'], 'address' => TonWallet::friendly($addr['raw'], false, $network === 'testnet'),
            'version' => $version, 'scheme' => $scheme, 'public_key' => bin2hex($public), 'key_cipher' => WalletService::encrypt(['seed' => base64_encode($seed)]),
            'api_key_cipher' => $apiKey !== '' ? WalletService::encrypt(['k' => $apiKey]) : (($old['raw'] ?? '') === $addr['raw'] ? ($old['api_key_cipher'] ?? '') : ''),
            'jetton_master' => $master, 'mode' => 'test', 'connected_at' => gmdate('c'), 'connected_by' => $actor];
        self::save($w, $actor, $reason, 'connect');
        return self::check();
    }

    public static function disconnect(string $actor, string $reason): array
    {
        if (!self::connected()) return ['connected' => false];
        $w = self::stored();
        self::save(['network' => $w['network'], 'address' => $w['address'], 'disconnected_at' => gmdate('c')], $actor, $reason, 'disconnect');
        DB::run('DELETE FROM pe_config_v2 WHERE scope=?', [self::CHECK]);
        return ['connected' => false];
    }

    /** Test mode (build, sign, emulate — nothing sent) or Live (broadcast). */
    public static function setMode(string $mode, string $actor, string $reason): array
    {
        $w = self::stored();
        if (empty($w['key_cipher'])) throw new \DomainException('Connect the payout wallet first.');
        $w['mode'] = $mode === 'live' ? 'live' : 'test';
        if ($w['mode'] === 'live') { $c = self::check(); if (($c['status'] ?? '') !== 'active') throw new \DomainException('The wallet is not active: ' . ($c['error'] ?? 'check it first') . '.'); }
        self::save($w, $actor, $reason, 'mode_' . $w['mode']);
        return self::view();
    }

    public static function setApiKey(string $key, string $actor, string $reason): array
    {
        $w = self::stored();
        if (empty($w['key_cipher'])) throw new \DomainException('Connect the payout wallet first.');
        $w['api_key_cipher'] = trim($key) !== '' ? WalletService::encrypt(['k' => trim($key)]) : '';
        self::save($w, $actor, $reason, 'api_key');
        return self::view();
    }

    private static function api(array $w): TonCenter
    {
        $key = !empty($w['api_key_cipher']) ? (string) (WalletService::decrypt((string) $w['api_key_cipher'])['k'] ?? '') : '';
        return new TonCenter((string) $w['network'], $key);
    }

    /** @return array{public:string,secret:string} — and proof that the stored key still controls the stored address */
    private static function keys(array $w): array
    {
        $seed = base64_decode((string) (WalletService::decrypt((string) $w['key_cipher'])['seed'] ?? ''), true);
        if ($seed === false || strlen($seed) !== 32) throw new \RuntimeException('The stored payout key cannot be read (was the app key changed?). Connect the wallet again.');
        $kp = TonWallet::keyPair($seed);
        if (TonWallet::address((string) $w['version'], $kp['public'], (string) $w['network']) !== $w['raw']) throw new \RuntimeException('The stored key does not match the wallet address. Connect the wallet again.');
        return $kp;
    }

    /** Live status for the dashboard: 'active' with balances and warnings, or 'failed' with the reason. Saved for display. */
    public static function check(): array
    {
        $w = self::stored();
        if (empty($w['key_cipher'])) return ['status' => 'not_connected'];
        try {
            if (!TonWallet::sodiumReady()) throw new \RuntimeException('PHP sodium extension is off on this server.');
            $kp = self::keys($w);
            $api = self::api($w);
            $acc = $api->account($w['raw']);
            if ($acc['state'] === 'frozen') throw new \RuntimeException('The wallet is frozen on chain.');
            $want = $w['version'] === 'v5r1' ? TonWallet::V5R1_CODE_HASH : TonWallet::V4R2_CODE_HASH;
            if ($acc['state'] === 'active' && $acc['code_hash'] !== $want) throw new \RuntimeException('The wallet on chain is not a ' . ($w['version'] === 'v5r1' ? 'W5' : 'v4') . ' wallet.');
            $jw = $api->jettonWallet(TonWallet::parseAddress((string) $w['jetton_master'])['raw'], $w['raw']);
            $usdt = $api->jettonBalance($jw);
            $seqno = $acc['state'] === 'active' ? $api->seqno($w['raw']) : 0;
            // USDT the wallet still has to send: Obsidian TON payouts (GCash/Maya/PayPal ones are paid by hand) and other apps' jobs.
            $waiting = (int) (DB::one("SELECT COALESCE(SUM(net_micro),0) n FROM pe_obs_payouts WHERE status IN ('queued','held','needs_funding') AND method='TON'")['n'] ?? 0)
                + (int) (DB::one("SELECT COALESCE(SUM(net_micro),0) n FROM pe_ton_jobs WHERE status IN ('queued','needs_funding')")['n'] ?? 0);
            $warn = [];
            if ($acc['balance'] < self::MIN_GAS_NANO + ($acc['state'] === 'active' ? 0 : 50000000)) $warn[] = 'Add TON for network fees (keep about 0.5–1 TON).';
            if ($acc['state'] !== 'active') $warn[] = 'Not deployed yet: it deploys itself with its first payout (it needs TON for that).';
            if ($usdt < $waiting) $warn[] = 'USDT is lower than the payouts waiting (' . number_format($waiting / 1e6, 2) . ' USDT).';
            $out = ['status' => 'active', 'at' => gmdate('c'), 'state' => $acc['state'], 'ton_nano' => $acc['balance'], 'usdt_micro' => $usdt,
                'waiting_micro' => $waiting, 'seqno' => $seqno, 'jetton_wallet' => TonWallet::friendly($jw, true, $w['network'] === 'testnet'), 'warnings' => $warn,
                'public_key_ok' => bin2hex($kp['public']) === ($w['public_key'] ?? '')];
        } catch (\Throwable $e) {
            $out = ['status' => 'failed', 'at' => gmdate('c'), 'error' => $e->getMessage()];
        }
        // Only the latest check is kept (pe_settings.v is too short for it).
        DB::run('DELETE FROM pe_config_v2 WHERE scope=?', [self::CHECK]);
        DB::run('INSERT INTO pe_config_v2(scope,payload,actor,reason,created_at) VALUES(?,?,?,?,UTC_TIMESTAMP())', [self::CHECK, DB::json($out), 'system', 'payout wallet check']);
        return $out;
    }

    /**
     * Build, sign and emulate one payout. Returns
     *   ['state'=>'ready', 'message'=>TonCell, 'hash', 'seqno', 'valid_until', 'from_jw', 'live'=>bool]
     *   | ['state'=>'rejected_before_send'|'needs_funding', 'reason'].
     * Throws only for passing trouble (network, emulation refusal) — nothing was sent then.
     */
    public static function prepare(array $po, string $destination, string $memo, array $policy): array
    {
        $w = self::stored();
        $reject = static fn(string $r) => ['state' => 'rejected_before_send', 'reason' => $r];
        $fund = static fn(string $r) => ['state' => 'needs_funding', 'reason' => $r];
        $testnet = $w['network'] === 'testnet';
        try { $dest = TonWallet::parseAddress($destination); } catch (\Throwable) { return $reject('invalid TON address'); }
        if ($dest['testnet'] !== $testnet && !preg_match('/^-?\d+:/', trim($destination))) return $reject('address is for the other network');
        if (!str_starts_with($dest['raw'], '0:')) return $reject('only basechain addresses');
        if ($dest['raw'] === $w['raw']) return $reject('destination is the payout wallet itself');
        if ($memo !== '' && (strlen($memo) > 120 || !preg_match('/^[\x20-\x7E]+$/D', $memo))) return $reject('memo must be up to 120 plain characters');
        $amount = (int) $po['net_micro'];
        $queryId = (int) $po['query_id'];
        if ($amount <= 0 || ($policy['max_request_micro'] > 0 && $amount > $policy['max_request_micro'])) return $reject('amount outside the payout limit');
        if ($queryId <= 0) return $reject('bad query id');
        $kp = self::keys($w);
        $api = self::api($w);
        $jw = $api->jettonWallet(TonWallet::parseAddress((string) $w['jetton_master'])['raw'], $w['raw']);
        if ($dest['raw'] === $jw) return $reject('destination is the payout USDT wallet');
        $acc = $api->account($w['raw']);
        if ($acc['state'] === 'frozen') return $fund('the payout wallet is frozen');
        $active = $acc['state'] === 'active';
        if ($active && $acc['code_hash'] !== ($w['version'] === 'v5r1' ? TonWallet::V5R1_CODE_HASH : TonWallet::V4R2_CODE_HASH)) return $reject('the wallet on chain is not the connected version');
        if ($acc['balance'] < self::MIN_GAS_NANO + ($active ? 0 : 50000000)) return $fund('TON for network fees is too low');
        if ($api->jettonBalance($jw) < $amount) return $fund('USDT balance is too low');
        $seqno = $active ? $api->seqno($w['raw']) : 0;
        $validUntil = time() + self::TTL;
        $body = TonWallet::jettonTransferBody($queryId, $amount, $dest['raw'], $w['raw'], 1, $memo);
        $signed = TonWallet::signedBody((string) $w['version'], (string) $w['network'], $seqno, $validUntil, TonWallet::internalMessage($jw, self::ATTACH_NANO, $body), $kp['secret']);
        $init = $active ? null : TonWallet::stateInit((string) $w['version'], $kp['public'], (string) $w['network']);
        $api->emulate($w['raw'], $signed, $init);   // the wallet contract must accept it before anything is sent
        $message = TonWallet::externalMessage($w['raw'], $signed, $init);
        return ['state' => 'ready', 'message' => $message, 'hash' => bin2hex($message->hash()), 'seqno' => $seqno, 'valid_until' => $validUntil,
            'from_jw' => $jw, 'live' => ($w['mode'] ?? 'test') === 'live'];
    }

    public static function broadcast(TonCell $message): string
    {
        return self::api(self::stored())->send($message);
    }

    /** Where a sent payout stands: confirmed (tx hash) · failed_confirmed · expired (proven never sent) · pending. */
    public static function confirm(array $po): array
    {
        $w = self::stored();
        $api = self::api($w);
        $trace = $api->traceByMessage((string) $po['message_hash']);
        if ($trace) {
            if (!empty($trace['is_incomplete'])) return ['state' => 'pending'];
            $txs = $trace['transactions'] ?? [];
            $ourJw = strtolower((string) $po['from_jw']);
            $root = $txs[$trace['transactions_order'][0] ?? ''] ?? null;
            if (!$root || !empty($root['description']['aborted'])) return ['state' => 'failed_confirmed', 'reason' => 'the wallet did not process the message'];
            $transfer = null;
            foreach ($txs as $tx) if (strtolower((string) ($tx['account'] ?? '')) === $ourJw && ($tx['in_msg']['opcode'] ?? '') === '0x0f8a7ea5') $transfer = $tx;
            if (!$transfer) return ['state' => 'failed_confirmed', 'reason' => 'no transfer left the wallet (fees or balance)'];
            if (!self::txOk($transfer)) return ['state' => 'failed_confirmed', 'reason' => 'our USDT wallet refused the transfer'];
            foreach ($txs as $tx) {
                if (($tx['in_msg']['opcode'] ?? '') !== '0x178d4519' || strtolower((string) ($tx['in_msg']['source'] ?? '')) !== $ourJw) continue;
                [$q, $amount] = self::internalTransfer((string) ($tx['in_msg']['message_content']['body'] ?? ''));
                if ($q !== (string) $po['query_id'] || $amount !== (int) $po['net_micro']) return ['state' => 'mismatch', 'reason' => 'the transfer on chain does not match this payout'];
                $hash = bin2hex((string) base64_decode((string) $tx['hash']));
                return self::txOk($tx) ? ['state' => 'confirmed', 'tx_hash' => $hash] : ['state' => 'failed_confirmed', 'reason' => 'the recipient USDT wallet failed; the tokens return', 'tx_hash' => $hash];
            }
            return ['state' => 'failed_confirmed', 'reason' => 'nothing reached the recipient'];
        }
        if (time() <= (int) $po['valid_until'] + 90) return ['state' => 'pending'];
        $acc = $api->account($w['raw']);
        $seqno = $acc['state'] === 'active' ? $api->seqno($w['raw']) : 0;
        // The wallet never used this message's seqno and its lifetime is over: it can never land — never sent.
        if ($seqno <= (int) $po['seqno']) return ['state' => 'expired'];
        // The seqno WAS used — by this message, or by another one sent from the same wallet (Tonkeeper) — and no trace of
        // this message is found yet. Never called a failure on that (a wrong guess would pay twice): after 15 minutes it is
        // flagged for a check of the wallet's history by hand, and the sender waits.
        if (time() > (int) $po['valid_until'] + 900) return ['state' => 'mismatch', 'reason' => 'the wallet used this message\'s seqno but no trace of it is found — check the wallet history'];
        return ['state' => 'pending'];
    }

    private static function txOk(array $tx): bool
    {
        $d = $tx['description'] ?? [];
        return empty($d['aborted']) && !empty($d['compute_ph']['success']) && (!isset($d['action']) || !empty($d['action']['success']));
    }

    /** internal_transfer#178d4519 query_id:uint64 amount:VarUInteger16 … → [query id (string), amount] */
    private static function internalTransfer(string $b64): array
    {
        try { $bits = TonCell::fromBoc((string) base64_decode($b64))->bits; } catch (\Throwable) { return ['', -1]; }
        if (strlen($bits) < 100 || bindec(substr($bits, 0, 32)) !== 0x178d4519) return ['', -1];
        $q = bindec(substr($bits, 32, 64));
        $len = bindec(substr($bits, 96, 4));
        $amount = $len ? bindec(substr($bits, 100, 8 * $len)) : 0;
        return [is_float($q) ? sprintf('%.0f', $q) : (string) $q, is_float($amount) ? -1 : (int) $amount];
    }
}
