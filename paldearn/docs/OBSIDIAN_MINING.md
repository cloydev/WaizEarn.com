# Obsidian Mining — operator guide

Last updated 2026-11-17. Feature code: `services/ObsidianService.php`, `assets/js/views/obsidian.js`,
`assets/css/pald-obsidian.css`, migrations `database/migrations/038_obsidian_mining.sql` and `047_obsidian_global_score.sql`,
dashboard **Pald Earn → Economy → Obsidian Mining** (`assets/js/admin-mining.js`).

## What players get

- A full page (`#mining`) and a home card right after Room Ranking. Players can open both; starting mining, adding
  time, watching mining ads, doing mining tasks and preparing/activating a boost need **level 10** (enforced on the
  server). Converting and withdrawing keep their own rules (active account) — the mining level does not gate them.
- **One activation = 1 watched ad → 300 s of mining.** A Monetag + AdsGram pair is ONE watched ad. A separate AdsGram
  task is required for each activation when a mining task block is configured. Mining runs on the server:
  closing the app does not stop it. After a start or an "Add 5 min", the next activation opens
  after 180 s.
- **XP:** each finished 5-minute session gives a random 5–10 XP once (server-drawn).
- **Global ranking score:** each five-minute session gets a random 3,000–5,000 score target when it starts. The mining
  page counts from 1 toward that target during the session; the score enters the Global board only after settlement,
  once, in the Manila week when the session ends. Existing Global-board eligibility (10 ranked rounds) still applies.
- **Daily time:** 20 sessions (100 min). Sessions 1–10 pay the normal reward; session 11+ — or a day with 30+ watched
  ads — pays 50 % (never 25 %). The page does not show a prospective Obsidian amount; it shows the real balance, what
  the current run has actually earned, earning pace, timers and live Global-score progress. Terms are in "How it works".
- **×5 Boost:** 3 per day, 180 s each, only while mining is actually running. 3 watched ads + 3 AdsGram tasks prepare it
  (1 ad + 1 task = 1 minute). ×5 = base + 4 × base extra. It needs ≥ 180 s of funded mining left, else "Add mining time".
- **Convert:** 12,500 Points = 1 OBS · 1,000 Gold = 8 OBS (no Iron → OBS). **Withdraw:** USDT on TON only, minimum
  10 OBS (US$0.10), 100 OBS = US$1. The review shows gross, fee, net and destination before Confirm.

## Units (integers only)

| Quantity | Units |
| --- | ---: |
| 1 OBS | 10,000,000 (= 1e7 nano-USD) |
| 0.1000 OBS (normal 5-min reward) | 1,000,000 |
| 1 Point converted | 800 |
| 1 Gold (1 milli-Gold = 80) | 80,000 |
| 1 USDT micro-unit | 1,000 |
| 10 OBS minimum withdrawal | 100,000,000 |

At withdrawal `gross_micro = floor(units / 1000)`; any remainder stays in the player's balance (never burned or rounded up).

## How the money is backed

- **Base sessions need no admin seed deposit.** The exact configured reward is reserved when the activation is created,
  **before any ad**, and confirmed mining-ad value accrues to the mining budget automatically. A temporary negative
  balance records the ad-backed rewards already promised; later mining-ad value pays it down. The player can start
  without waiting for an operator to move cleared funds. Base mining is always open; the retired master switch cannot
  leave players on the "Mining is getting ready" screen. Account status, level 10, daily limit, cooldown, ad availability,
  and confirmed ad completion still apply.
- **Boosts also need no admin seed deposit.** The exact extra (4 × the base increments of the 180-s window, from the
  stored per-second schedule) is reserved while the boost is prepared, then corrected to its exact value at activation.
  The `obs-boost` budget may go negative; that tracks promised ad-backed rewards, and confirmed boost-ad value pays it
  down. Boosts remain available while mining is running and still require their configured ads and AdsGram tasks.
- Mining ads add their value share (after the watch-value funding curve) to the mining or boost budget. Conversions are
  not ad revenue and never fund a pool.
- Each session has 300 one-second weights (150 pairs a / 2000−a, a ∈ 700…1300, shuffled; Σ = 300,000) derived from a
  stored seed — never rerolled. Credit is monotonic and ends exactly at the reserved amount.

## Payout safety gates (anti-bankruptcy, 2026-11-13)

Payouts can run without a person once the signer is live, so the server enforces (all editable in **Edit policy**):

| Gate | Default | Why |
| --- | --- | --- |
| Withdrawals per player per day | 1 | One exploited account cannot repeat cash-outs. |
| Withdrawal total per player per day | 5 USDT | One account cannot use the whole day's budget. |
| Largest single withdrawal | 20 USDT | Existing cap. |
| All withdrawals per day (everyone) | 100 USDT | Existing global circuit breaker. |
| Points/Gold → OBS per player per day | 50 OBS | A bug that inflates Points or Gold cannot become a fast cash-out. |
| Points/Gold → OBS for everyone per day | 10,000 OBS | Global ceiling on new withdrawable liability. |
| Hold a player's first payout | On | Status **held**: the sender never sees it until you press **Review → Release** (or refund). |
| Hold payouts above | 2 USDT | Large payouts get a human look first. |
| Hold accounts younger than | 7 days | Fresh multi-accounts cannot auto-cash-out. |
| Hold a new or changed payout address for | 24 hours | A stolen account cannot change the address and cash out at once (2026-11-13). |
| Hold an address another account also uses | On | One wallet farming many accounts is reviewed (keyed fingerprint of the raw address, never the address). |
| Hold when everyone requests more than this per hour | 30 USDT | A burst (bug, bot wave) stops for a human. |
| Send automatically after the checks | On | Off = every new payout waits for Review → Release. |

**Ledger integrity check** (2026-11-13) — when a payout is requested AND again right before the worker sends it, the
player's Obsidian must add up: the stored balance equals the sum of its ledger entries; every credit came from mining,
a boost, a capped Points/Gold conversion or a refund; mining credits in the last 24 h fit what the rules can pay; and
conversions fit the daily cap. Anything else (a minting bug, a balance edited outside the ledger, an odd credit) puts
the payout on **hold** with the reason — it is never sent automatically. Tests: `tests/obsidian-mining-test.php`.

Held payouts stay in the player's on-hold balance and show "Safety review" in their wallet. Refunding a held payout
returns the OBS once.

**Signer hardening** (2026-11-13, `C:/xampp/htdocs/waiz-signer`): the signer refuses to start unless the phrase controls
the configured hot-wallet address (`WAIZ_SIGNER_EXPECTED_ADDRESS`), supports Tonkeeper's 12-word phrases (BIP-39 →
SLIP-0010, `m/44'/607'/0'`) and 24-word TON phrases, keeps its own per-address/day and per-hour limits, gives every
message a 60-second lifetime, and reports `expired` only when a message is proven never processed — the dashboard then
shows it as *rejected before send* (Retry or Refund). `touch data/PAUSE` on the signer stops all sending.

## Setup checklist (production)

1. **Upload** the changed files. The migration applies itself on the first request (`Schema::ensure()`); check
   Dashboard → Pald Earn → Audit → migrations.
2. **AdsGram:** PaldEarn uses one Task block across partner tasks, Obsidian Mining and Room Ranking. Configure the shared
   block ID and its signed Reward URL under Dashboard → Pald Earn → Partner Tasks → Task 1; install that URL once in
   AdsGram and keep <code>[userId]</code> unchanged. Mining, room and partner-task arms keep their own reward rules and the server
   routes a completion to the latest action the player opened. The migration preserves slot-specific partner-task
   points and keeps retired IDs valid for outstanding callbacks. Do not activate the retired Task blocks as additional
   blocks. AdsGram requires the platform Web app URL to match the app's actual Telegram Mini App URL; see
   [AdsGram Task troubleshooting](https://docs.adsgram.ai/publisher/troubleshooting).
3. **Boosts need no reserve setup.** Once the player's mining is running, the configured ads and AdsGram tasks prepare
   the ×5 boost. Confirmed ad value continues to accrue to its tracked budget automatically.
4. **Fee policy:** withdrawals stay closed while the fee mode is `unset`. Recommended start: `operator` (you pay gas,
   no fee) if funded.
5. **Payouts — System payout wallet (2026-11-13, no extra server):** Dashboard → Pald Earn → Obsidian Mining →
   **System payout wallet → Connect wallet**. Enter the wallet's address and its 12/24 recovery words (Tonkeeper W5
   or v4). The app checks that the words own that address, keeps only the derived key **encrypted** (never the words,
   never shown again) and shows **Active** or **Failed to connect** with the reason, the live TON (fees) and USDT
   balances and warnings. Needs the PHP **sodium** extension (hPanel → PHP Configuration → Extensions). It starts in
   **Test mode**: each payout is built, signed and checked by the wallet contract (toncenter emulation), nothing is
   sent. **Switch to LIVE** when the wallet holds USDT and ~0.5–1 TON. Keep only small amounts in it (owner's rule:
   a few dollars); top it up from your main wallet. Optional: a toncenter API key (@tonapibot) for faster checks.
   How a live payout works: one message at a time; the payout row records the message hash, seqno and 60-second
   lifetime before the broadcast; it is **paid** only when the trace shows the recipient's USDT wallet accepting our
   `internal_transfer` with our query id and exact amount; a message not on chain after its lifetime is **expired**
   (proven never sent → Retry or Refund). The first payout also deploys the wallet. Tests: `tests/ton-wallet-test.php`.
   *Alternative for larger amounts:* the external signer (`C:/xampp/htdocs/waiz-signer`, key on a separate server,
   `config/obsidian-payout.local.php`) — used only when no wallet is connected here.
6. **Cron:** the existing maintenance worker (`MaintenanceService`) runs `ObsidianService::sweep()` — settlement,
   expired quotes and payouts. The dashboard's "Worker sweep" must stay under ~15 minutes old.

Never put a seed phrase or private key in PHP, SQL, JS, logs or screenshots. If one was ever shared in a chat or a
screenshot, treat that wallet as exposed: create a new payout wallet and move funds.

## Daily runbook

- Obsidian Mining card: **Mining now**, sessions, boosts, watched ads, players' OBS, holds, worker age.
- Funds: neither base mining nor boosts need an operator deposit. Negative `obs-mining` and `obs-boost` balances show
  outstanding ad-backed reward promises; confirmed mining-ad value pays them down.
- Payouts: nothing should sit in `uncertain`, `needs_funding` or `signing` for long.

## Reconciliation

- `pe_accounts` (asset `obsidian`): sum of `user:*` = players' OBS; `hold:obs-*` = withdrawals in flight.
- Every paid payout has `tx_hash` and an event trail in `pe_obs_payout_events` (append-only).
- `pe_obs_sessions.credited_units` + settled boosts = what the funds paid out (`awarded` on the budget rows).

## Incidents

| Situation | What to do |
| --- | --- |
| Signer down / timeout | Payouts become `uncertain`; the worker asks the signer for their status and never sends twice. Fix the signer; uncertain items resolve on the next sweep. |
| `uncertain` for long | Look the payout up on a TON explorer by query id/message hash. Found and correct → **Resolve → Mark paid** with the tx hash. Proven not sent → **Refund** (type `yes` after reconciliation). Never refund while it could still land. |
| `needs_funding` | Top up the payout wallet's USDT and TON gas, then **Resolve → Retry**. |
| Boost budget is negative | Boosts remain available while the player is mining; confirmed boost-ad value pays down the tracked ad-funded rewards. |
| Emergency stop | Edit policy → turn off activations / boost / convert / withdrawals (each separately), and set `enabled=false` in `obsidian-payout.local.php`. Active sessions and balances are untouched. |

## Tests

`php tests/obsidian-mining-test.php` (CLI only; everything runs in one rolled-back transaction).
