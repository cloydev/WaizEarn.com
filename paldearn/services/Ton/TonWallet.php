<?php
declare(strict_types=1);
namespace PaldEarn\Ton;

/**
 * TON wallet maths for the payout wallet (2026-11-13): recovery phrase → Ed25519 key, wallet address (W5 = v5r1, v4r2),
 * signed external messages and the TEP-74 jetton (USDT) transfer. Mirrors @ton/ton 15 / @ton/crypto; the layouts were
 * checked against their sources (WalletContractV5R1, createWalletTransfer, WalletV5R1Actions, hd/ed25519).
 * Signing needs PHP's sodium extension. Nothing here talks to the network (see TonCenter).
 */
final class TonWallet
{
    /** wallet-contract-v5 build (code hash 20834b7b…), as embedded in @ton/ton WalletContractV5R1. */
    public const V5R1_CODE_HEX = 'b5ee9c7241021401000281000114ff00f4a413f4bcf2c80b01020120020d020148030402dcd020d749c120915b8f6320d70b1f2082106578746ebd21821073696e74bdb0925f03e082106578746eba8eb48020d72101d074d721fa4030fa44f828fa443058bd915be0ed44d0810141d721f4058307f40e6fa1319130e18040d721707fdb3ce03120d749810280b99130e070e2100f020120050c020120060902016e07080019adce76a2684020eb90eb85ffc00019af1df6a2684010eb90eb858fc00201480a0b0017b325fb51341c75c875c2c7e00011b262fb513435c280200019be5f0f6a2684080a0eb90fa02c0102f20e011e20d70b1f82107369676ebaf2e08a7f0f01e68ef0eda2edfb218308d722028308d723208020d721d31fd31fd31fed44d0d200d31f20d31fd3ffd70a000af90140ccf9109a28945f0adb31e1f2c087df02b35007b0f2d0845125baf2e0855036baf2e086f823bbf2d0882292f800de01a47fc8ca00cb1f01cf16c9ed542092f80fde70db3cd81003f6eda2edfb02f404216e926c218e4c0221d73930709421c700b38e2d01d72820761e436c20d749c008f2e09320d74ac002f2e09320d71d06c712c2005230b0f2d089d74cd7393001a4e86c128407bbf2e093d74ac000f2e093ed55e2d20001c000915be0ebd72c08142091709601d72c081c12e25210b1e30f20d74a111213009601fa4001fa44f828fa443058baf2e091ed44d0810141d718f405049d7fc8ca0040048307f453f2e08b8e14038307f45bf2e08c22d70a00216e01b3b0f2d090e2c85003cf1612f400c9ed54007230d72c08248e2d21f2e092d200ed44d0d2005113baf2d08f54503091319c01810140d721d70a00f2e08ee2c8ca0058cf16c9ed5493f2c08de20010935bdb31e1d74cd0b4d6c35e';
    /** wallet v4r2 (code hash feb5ff68…), as embedded in @ton/ton WalletContractV4. */
    public const V4R2_CODE_B64 = 'te6ccgECFAEAAtQAART/APSkE/S88sgLAQIBIAIDAgFIBAUE+PKDCNcYINMf0x/THwL4I7vyZO1E0NMf0x/T//QE0VFDuvKhUVG68qIF+QFUEGT5EPKj+AAkpMjLH1JAyx9SMMv/UhD0AMntVPgPAdMHIcAAn2xRkyDXSpbTB9QC+wDoMOAhwAHjACHAAuMAAcADkTDjDQOkyMsfEssfy/8QERITAubQAdDTAyFxsJJfBOAi10nBIJJfBOAC0x8hghBwbHVnvSKCEGRzdHK9sJJfBeAD+kAwIPpEAcjKB8v/ydDtRNCBAUDXIfQEMFyBAQj0Cm+hMbOSXwfgBdM/yCWCEHBsdWe6kjgw4w0DghBkc3RyupJfBuMNBgcCASAICQB4AfoA9AQw+CdvIjBQCqEhvvLgUIIQcGx1Z4MesXCAGFAEywUmzxZY+gIZ9ADLaRfLH1Jgyz8gyYBA+wAGAIpQBIEBCPRZMO1E0IEBQNcgyAHPFvQAye1UAXKwjiOCEGRzdHKDHrFwgBhQBcsFUAPPFiP6AhPLassfyz/JgED7AJJfA+ICASAKCwBZvSQrb2omhAgKBrkPoCGEcNQICEekk30pkQzmkD6f+YN4EoAbeBAUiYcVnzGEAgFYDA0AEbjJftRNDXCx+AA9sp37UTQgQFA1yH0BDACyMoHy//J0AGBAQj0Cm+hMYAIBIA4PABmtznaiaEAga5Drhf/AABmvHfaiaEAQa5DrhY/AAG7SB/oA1NQi+QAFyMoHFcv/ydB3dIAYyMsFywIizxZQBfoCFMtrEszMyXP7AMhAFIEBCPRR8qcCAHCBAQjXGPoA0z/IVCBHgQEI9FHyp4IQbm90ZXB0gBjIywXLAlAGzxZQBPoCFMtqEssfyz/Jc/sAAgBsgQEI1xj6ANM/MFIkgQEI9Fnyp4IQZHN0cnB0gBjIywXLAlAFzxZQA/oCE8tqyx8Syz/Jc/sAAAr0AMntVA==';
    public const V5R1_CODE_HASH = '20834b7b72b112147e1b2fb457b84e74d1a30f04f737d4f62a668e9552d2b72f';
    public const V4R2_CODE_HASH = 'feb5ff6820e2ff0d9483e7e0d62c817d846789fb4ae580c878866d959dabd5c0';
    /** Send mode for the payout message: pay fees separately (1) + ignore errors (2; W5 requires it for externals). */
    public const SEND_MODE = 3;

    public static function sodiumReady(): bool
    {
        return function_exists('sodium_crypto_sign_seed_keypair') && function_exists('sodium_crypto_sign_detached');
    }

    /**
     * Ed25519 seeds (32 bytes) a recovery phrase can stand for, by scheme:
     *  - 'bip39': TON multichain — BIP-39 seed (PBKDF2-HMAC-SHA512, 2048 rounds, salt "mnemonic") → SLIP-0010 Ed25519
     *    m/44'/607'/0' (Tonkeeper's 12-word phrases);
     *  - 'ton': TON-native 24 words — HMAC-SHA512(phrase) → PBKDF2 "TON default seed" ×100,000 (only when the phrase
     *    passes the TON "basic seed" check).
     * @return array<string,string>
     */
    public static function keySeeds(string $phrase, string $scheme = 'auto'): array
    {
        $words = preg_split('/\s+/', strtolower(trim($phrase))) ?: [];
        $words = array_values(array_filter($words, static fn($w) => $w !== ''));
        foreach ($words as $w) if (!preg_match('/^[a-z]{3,8}$/D', $w)) throw new \DomainException('The recovery phrase must be plain English words separated by spaces.');
        $joined = implode(' ', $words);
        $out = [];
        if (in_array($scheme, ['auto', 'bip39'], true) && in_array(count($words), [12, 15, 18, 21, 24], true)) {
            $seed = hash_pbkdf2('sha512', $joined, 'mnemonic', 2048, 64, true);
            $i = hash_hmac('sha512', $seed, 'ed25519 seed', true);
            [$k, $c] = [substr($i, 0, 32), substr($i, 32)];
            foreach ([44, 607, 0] as $index) {
                $i = hash_hmac('sha512', "\x00" . $k . pack('N', $index + 0x80000000), $c, true);
                [$k, $c] = [substr($i, 0, 32), substr($i, 32)];
            }
            $out['bip39'] = $k;
        }
        if (in_array($scheme, ['auto', 'ton'], true) && count($words) === 24) {
            $entropy = hash_hmac('sha512', '', $joined, true);
            if (ord(hash_pbkdf2('sha512', $entropy, 'TON seed version', 390, 64, true)[0]) === 0) {
                $out['ton'] = substr(hash_pbkdf2('sha512', $entropy, 'TON default seed', 100000, 64, true), 0, 32);
            }
        }
        if (!$out) throw new \DomainException('Enter the wallet’s 12 or 24 recovery words.');
        return $out;
    }

    /** @return array{public:string,secret:string} */
    public static function keyPair(string $seed32): array
    {
        if (!self::sodiumReady()) throw new \RuntimeException('PHP sodium extension is required to sign TON payouts (enable it in the hosting PHP settings).');
        $kp = sodium_crypto_sign_seed_keypair($seed32);
        return ['public' => sodium_crypto_sign_publickey($kp), 'secret' => sodium_crypto_sign_secretkey($kp)];
    }

    public static function walletId(string $version, string $network): int
    {
        if ($version === 'v5r1') return $network === 'testnet' ? 2147483645 : 2147483409; // client context, workchain 0
        return 698983191;
    }

    public static function code(string $version): TonCell
    {
        static $codes = [];
        return $codes[$version] ??= TonCell::fromBoc($version === 'v5r1' ? hex2bin(self::V5R1_CODE_HEX) : base64_decode(self::V4R2_CODE_B64));
    }

    public static function stateInit(string $version, string $publicKey, string $network): TonCell
    {
        $data = $version === 'v5r1'
            ? (new TonBuilder())->uint(1, 1)->uint(0, 32)->uint(self::walletId('v5r1', $network), 32)->bytes($publicKey)->bit(0)->end()
            : (new TonBuilder())->uint(0, 32)->uint(698983191, 32)->bytes($publicKey)->bit(0)->end();
        // split_depth: none · special: none · code · data · library: none
        return (new TonBuilder())->bit(0)->bit(0)->bit(1)->ref(self::code($version))->bit(1)->ref($data)->bit(0)->end();
    }

    /** The wallet's raw address ("0:hex"). */
    public static function address(string $version, string $publicKey, string $network): string
    {
        return '0:' . bin2hex(self::stateInit($version, $publicKey, $network)->hash());
    }

    // ------------------------------------------------------------------------------------------------ addresses
    /** @return array{0:int,1:string} workchain and lowercase hex hash */
    public static function splitRaw(string $raw): array
    {
        if (!preg_match('/^(-?\d+):([0-9a-fA-F]{64})$/D', $raw, $m)) throw new \InvalidArgumentException('Not a raw TON address.');
        return [(int) $m[1], strtolower($m[2])];
    }

    /** Friendly (UQ…/EQ…, url-safe or not) or raw → ['raw','testnet','bounceable']; checks the CRC. */
    public static function parseAddress(string $addr): array
    {
        $addr = trim($addr);
        if (preg_match('/^-?\d+:[0-9a-fA-F]{64}$/D', $addr)) { [$wc, $hex] = self::splitRaw($addr); return ['raw' => $wc . ':' . $hex, 'testnet' => false, 'bounceable' => true]; }
        $b = base64_decode(strtr($addr, '-_', '+/'), true);
        if ($b === false || strlen($b) !== 36) throw new \DomainException('Enter a valid TON address.');
        if (substr($b, 34) !== pack('n', self::crc16(substr($b, 0, 34)))) throw new \DomainException('That TON address has a checksum error.');
        $tag = ord($b[0]);
        if (!in_array($tag & 0x7f, [0x11, 0x51], true)) throw new \DomainException('Enter a valid TON address.');
        $wc = ord($b[1]); if ($wc > 127) $wc -= 256;
        return ['raw' => $wc . ':' . bin2hex(substr($b, 2, 32)), 'testnet' => ($tag & 0x80) !== 0, 'bounceable' => ($tag & 0x7f) === 0x11];
    }

    public static function friendly(string $raw, bool $bounceable = false, bool $testnet = false): string
    {
        [$wc, $hex] = self::splitRaw($raw);
        $b = chr(($bounceable ? 0x11 : 0x51) | ($testnet ? 0x80 : 0)) . chr($wc & 0xff) . hex2bin($hex);
        return strtr(base64_encode($b . pack('n', self::crc16($b))), '+/', '-_');
    }

    public static function crc16(string $data): int
    {
        $crc = 0;
        for ($i = 0, $n = strlen($data); $i < $n; $i++) {
            $crc ^= ord($data[$i]) << 8;
            for ($j = 0; $j < 8; $j++) $crc = ($crc & 0x8000) ? (($crc << 1) ^ 0x1021) & 0xffff : ($crc << 1) & 0xffff;
        }
        return $crc;
    }

    /** Read an addr_std from the start of a cell (a get-method's slice result). */
    public static function addressFromCell(TonCell $c): string
    {
        $b = $c->bits;
        if (strlen($b) < 267 || substr($b, 0, 3) !== '100') throw new \UnexpectedValueException('The reply is not a standard TON address.');
        $wc = bindec(substr($b, 3, 8)); if ($wc > 127) $wc -= 256;
        $hex = '';
        for ($i = 11; $i < 267; $i += 4) $hex .= dechex(bindec(substr($b, $i, 4)));
        return $wc . ':' . $hex;
    }

    // ------------------------------------------------------------------------------------------------ messages
    /** TEP-74 transfer: op, query id, amount, recipient owner, excess back to us, no custom payload, forward TON, memo. */
    public static function jettonTransferBody(int $queryId, int $amount, string $toRaw, string $responseRaw, int $forwardTon, string $memo = ''): TonCell
    {
        $fwd = $memo !== '' ? (new TonBuilder())->uint(0, 32)->bytes($memo)->end() : null;
        return (new TonBuilder())->uint(0x0f8a7ea5, 32)->uint($queryId, 64)->coins($amount)->address($toRaw)->address($responseRaw)
            ->bit(0)->coins($forwardTon)->maybeRef($fwd)->end();
    }

    /** MessageRelaxed sent by the wallet: internal, bounceable, src addr_none, no state init, body as a reference. */
    public static function internalMessage(string $toRaw, int $valueNano, TonCell $body, bool $bounce = true): TonCell
    {
        return (new TonBuilder())->bit(0)->bit(1)->bit($bounce)->bit(0)->address(null)->address($toRaw)
            ->coins($valueNano)->bit(0)->coins(0)->coins(0)->uint(0, 64)->uint(0, 32)->bit(0)->bit(1)->ref($body)->end();
    }

    /** The signed external body: W5 signs and appends the signature at the tail; v4 puts it in front. */
    public static function signedBody(string $version, string $network, int $seqno, int $validUntil, TonCell $msg, string $secretKey, int $mode = self::SEND_MODE): TonCell
    {
        if (!self::sodiumReady()) throw new \RuntimeException('PHP sodium extension is required to sign TON payouts.');
        if ($version === 'v5r1') {
            $outList = (new TonBuilder())->ref(new TonCell())->uint(0x0ec3c86d, 32)->uint($mode, 8)->ref($msg)->end();
            $unsigned = (new TonBuilder())->uint(0x7369676e, 32)->uint(self::walletId('v5r1', $network), 32)->uint($validUntil, 32)
                ->uint($seqno, 32)->maybeRef($outList)->bit(0)->end();
            return (new TonBuilder())->cell($unsigned)->bytes(sodium_crypto_sign_detached($unsigned->hash(), $secretKey))->end();
        }
        $unsigned = (new TonBuilder())->uint(698983191, 32)->uint($validUntil, 32)->uint($seqno, 32)->uint(0, 8)->uint($mode, 8)->ref($msg)->end();
        return (new TonBuilder())->bytes(sodium_crypto_sign_detached($unsigned->hash(), $secretKey))->cell($unsigned)->end();
    }

    /** The external message to the wallet (with its state init the first time, which deploys it). */
    public static function externalMessage(string $walletRaw, TonCell $body, ?TonCell $init = null): TonCell
    {
        $b = (new TonBuilder())->uint(2, 2)->address(null)->address($walletRaw)->coins(0);
        $b = $init ? $b->bit(1)->bit(1)->ref($init) : $b->bit(0);
        return $b->bit(1)->ref($body)->end();
    }
}
