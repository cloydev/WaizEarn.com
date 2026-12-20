<?php
declare(strict_types=1);
/**
 * TON payout wallet maths (2026-11-13) — offline, CLI only, no recovery phrase involved.
 * Usage: php tests/ton-wallet-test.php   (needs the PHP sodium extension: php -d extension=sodium …)
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$_SERVER['REMOTE_ADDR'] = '127.0.0.1'; $_SERVER['HTTP_HOST'] = 'localhost';
require dirname(__DIR__) . '/bootstrap.php';
use PaldEarn\Ton\{TonCell, TonBuilder, TonWallet, TonPayout};

$pass = 0; $fail = 0;
function ok(bool $c, string $what): void { global $pass, $fail; if ($c) { $pass++; echo "  ok   $what\n"; } else { $fail++; echo "  FAIL $what\n"; } }

echo "Cells and bags of cells\n";
ok(bin2hex((new TonCell())->hash()) === '96a296d224f285c67bee93c30f8a309157f0daa35dc5b87e410b78630a09cfc7', 'empty cell hash');
ok(bin2hex(TonWallet::code('v5r1')->hash()) === TonWallet::V5R1_CODE_HASH, 'W5 code hash (BOC with CRC32C)');
ok(bin2hex(TonWallet::code('v4')->hash()) === TonWallet::V4R2_CODE_HASH, 'v4r2 code hash');
$c = TonWallet::code('v5r1');
ok(TonCell::fromBoc($c->toBoc())->hash() === $c->hash() && TonCell::fromBoc($c->toBoc(false))->hash() === $c->hash(), 'BOC round trip, with and without CRC');
$bad = $c->toBoc(); $bad[10] = chr(ord($bad[10]) ^ 1);
try { TonCell::fromBoc($bad); ok(false, 'a corrupted BOC is refused'); } catch (Throwable) { ok(true, 'a corrupted BOC is refused (CRC32C)'); }

echo "Addresses\n";
$raw = '0:' . str_repeat('a1', 32);
$uq = TonWallet::friendly($raw); $eq = TonWallet::friendly($raw, true); $tq = TonWallet::friendly($raw, false, true);
ok(str_starts_with($uq, 'UQ') && str_starts_with($eq, 'EQ') && str_starts_with($tq, '0Q'), 'UQ… (non-bounceable), EQ… (bounceable), 0Q… (testnet)');
ok(TonWallet::parseAddress($uq)['raw'] === $raw && TonWallet::parseAddress($eq)['raw'] === $raw && TonWallet::parseAddress($tq)['testnet'], 'every form parses back to the same raw address');
ok(TonWallet::parseAddress('EQCxE6mUtQJKFnGfaROTKOt1lZbDiiX1kCixRv7Nw2Id_sDs')['raw'] === '0:b113a994b5024a16719f69139328eb759596c38a25f59028b146fecdc3621dfe', 'USDT master → raw (as toncenter reports it)');
$typo = substr($uq, 0, -1) . ($uq[-1] === 'A' ? 'B' : 'A');
try { TonWallet::parseAddress($typo); ok(false, 'a mistyped address is refused'); } catch (DomainException) { ok(true, 'a mistyped address is refused (CRC16)'); }
ok(TonWallet::addressFromCell((new TonBuilder())->address($raw)->end()) === $raw, 'address through a cell and back');

echo "Keys, signatures and messages\n";
if (!TonWallet::sodiumReady()) { echo "  SKIP sodium extension is off (run with -d extension=sodium)\n"; }
else {
    $seed = random_bytes(32); $kp = TonWallet::keyPair($seed);
    $w5 = TonWallet::address('v5r1', $kp['public'], 'mainnet'); $w5t = TonWallet::address('v5r1', $kp['public'], 'testnet'); $w4 = TonWallet::address('v4', $kp['public'], 'mainnet');
    ok($w5 !== $w5t && $w5 !== $w4, 'W5 mainnet, W5 testnet and v4 are three different wallets for one key');
    $to = '0:' . str_repeat('b2', 32); $jw = '0:' . str_repeat('c3', 32);
    $jbody = TonWallet::jettonTransferBody(1234567890123, 2500000, $to, $w5, 1, 'memo 42');
    $s = $jbody->bits;
    ok(bindec(substr($s, 0, 32)) === 0x0f8a7ea5 && bindec(substr($s, 32, 64)) === 1234567890123, 'TEP-74 transfer: op and query id');
    ok(bindec(substr($s, 96, 4)) === 3 && bindec(substr($s, 100, 24)) === 2500000, 'TEP-74 transfer: amount 2.5 USDT as VarUInteger16');
    ok(count($jbody->refs) === 1 && substr($jbody->refs[0]->bits, 32) === (new TonBuilder())->bytes('memo 42')->end()->bits, 'the memo travels as a text comment');
    $body = TonWallet::signedBody('v5r1', 'mainnet', 7, time() + 60, TonWallet::internalMessage($jw, TonPayout::ATTACH_NANO, $jbody), $kp['secret']);
    $unsigned = new TonCell(substr($body->bits, 0, -512), $body->refs);
    $sig = (new TonCell(substr($body->bits, -512)))->dataBytes();
    ok(sodium_crypto_sign_verify_detached($sig, $unsigned->hash(), $kp['public']), 'W5: the signature covers the body hash and sits at the tail');
    ok(bindec(substr($body->bits, 0, 32)) === 0x7369676e && bindec(substr($body->bits, 32, 32)) === 2147483409 && bindec(substr($body->bits, 96, 32)) === 7, 'W5: "sign" op, wallet id 2147483409, seqno');
    $act = $body->refs[0];
    ok(bindec(substr($act->bits, 0, 32)) === 0x0ec3c86d && bindec(substr($act->bits, 32, 8)) === TonWallet::SEND_MODE && count($act->refs) === 2, 'W5: one send action, mode 3 (fees separately + ignore errors)');
    $b4 = TonWallet::signedBody('v4', 'mainnet', 3, time() + 60, TonWallet::internalMessage($jw, TonPayout::ATTACH_NANO, $jbody), $kp['secret']);
    ok(sodium_crypto_sign_verify_detached((new TonCell(substr($b4->bits, 0, 512)))->dataBytes(), (new TonCell(substr($b4->bits, 512), $b4->refs))->hash(), $kp['public']), 'v4: the signature sits in front');
    $ext = TonWallet::externalMessage($w5, $body);
    ok(substr($ext->bits, 0, 2) === '10' && TonCell::fromBoc($ext->toBoc())->hash() === $ext->hash(), 'external message: ext_in header, survives BOC');
    $seeds = TonWallet::keySeeds('abandon abandon abandon abandon abandon abandon abandon abandon abandon abandon abandon about');
    ok(isset($seeds['bip39']) && !isset($seeds['ton']) && strlen($seeds['bip39']) === 32, 'a 12-word phrase is read as BIP-39 (m/44\'/607\'/0\')');
    try { TonPayout::connect(['network' => 'mainnet', 'address' => TonWallet::friendly($w5), 'phrase' => 'abandon abandon abandon abandon abandon abandon abandon abandon abandon abandon abandon about'], 'test', 'test connect (nothing saved)'); ok(false, 'words that do not own the address are refused'); }
    catch (DomainException $e) { ok(str_contains($e->getMessage(), 'do not belong'), 'words that do not own the address are refused (nothing saved)'); }
}
echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
