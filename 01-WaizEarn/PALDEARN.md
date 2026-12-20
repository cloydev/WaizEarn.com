# PaldEarn • withdrawal repair

## Reproduce the complaint

A user with the required balance selects $2 and sees a rejection. Reproduce against fixtures before editing. Distinguish a failing quote from a failing confirmation or a rejection by the payout method. Collect the redacted request ID, endpoint, status, domain reason, current rules, gross, fee, net, spendable Blue, weekly usage and eligibility decision. Never record wallet numbers, email, tokens or Telegram initData. Test both channels with the same player.

An isolated PHP CLI probe of the checked-out defaults found a concrete conflict. It did not query the database or exercise a real withdrawal. The actual user's reason still needs confirmation.

| Original test at ₱60 per dollar, no previous usage | Listed | Meets minimum | Net after 10% | Fits weekly room |
|---|---|---|---|---|
| $1, no qualifying friends | No | No | ₱54 | Yes |
| $2, no qualifying friends | Yes | Yes | ₱108 | No, ₱60 available |
| $2, two qualifying friends | Yes | Yes | ₱108 | No, ₱100 available |
| $2, three qualifying friends | Yes | Yes | ₱108 | Yes, ₱120 available |

Run the [read-only CLI probe](tests/paldearn-defaults.php) from the WaizEarn checkout, with the kit outside the web root. Compare to [captured output](tests/baseline.csv).

```powershell
Set-Location -LiteralPath 'C:\xampp\htdocs\_public_html'
& 'C:\xampp\php\php.exe' -n 'FULL_PATH_TO_EXTRACTED_KIT\tests\paldearn-defaults.php'
```

The probe deliberately calls the **shared default** allowance, with no saved settings and fixed FX. Preserve it as pre-change evidence. Add independent post-change integration tests through the real PaldEarn-specific configuration and API. Never change a global default to make this probe green.

The [proposal simulation](tests/paldearn-proposal.php) applies the proposed ₱120 base in process memory, modeling the two denominations and $1 minimum. Run it the same way. See [seven expected decisions](tests/proposal.csv). Its first row deliberately has an invalid amount to test the minimum. The fixture covers the fee and allowance arithmetic only. It does not install a fix or prove that a payment provider accepts a withdrawal.

## Fix every gate

1. Follow paldearn/api/index.php around lines 39–40 through RecoveryService::needEmail, wallet ownership, method and FX validation, quote, confirmation and response rendering. Inspect RECEIPT_EMAIL_REQUIRED, expired or used quotes, pending holds, allowed denominations, minimum net by payment rail and missing payout details. A user with nominal balance may lack available funds. Surface the exact safe reason and recovery action. Resolve other reproducible defects without bypassing validation. Preserve 409 vs validation vs system failure behavior, retain the request ID and hide stack traces.
2. In paldearn/services/WalletService.php around lines 36–54 and 105–109 set MIN_WITHDRAW_MICRO to 100000000. Keep BLUE_MICRO_USD_NANO = 10. One dollar is 100 Blue, 100,000,000 micro-Blue and 1,000,000,000 USD nano-units. Use integer arithmetic, exact decimal wire strings and BigInt in the client. The minimum applies before the fee. Keep the configured FX, maximums, fee and rounding policy. Do not reduce the requested $2 to $1.
3. Review paldearn/services/RedeemService.php around lines 15 and 51–85. Add $1 to CASH_USD and the active cash list with 100 Blue and the correct existing ID convention. Include $2 and all previously valid options. Saved redeem_catalog can override defaults. Implement an idempotent versioned update with a preview, backup, transaction, uniqueness check and settings-cache invalidation. Preserve custom items, order and other active/paused states. Report a conflicting disabled or customized $1 entry for explicit resolution instead of silently duplicating it. Verify cashAmounts() and rules() agree on both platforms.
4. Resolve weekly_allowance in PaldEarn's own settings path. Set its base_php to 120 for fresh installs and migrate the existing PaldEarn base to 120 with an audited prior value. Preserve per_friend_php, friend_days, max_php and all recorded usage. Flag inconsistent overrides, e.g. an existing positive cap under 120. Keep the shared defaults in shared/weekly-allowance.php unchanged for Learnify and Hearnify. Trace every PaldEarn allowance reader including dashboard previews, wallet, bootstrap, legacy redemption, reports and help through the same resolver. Preserve the default +₱20 per qualifying friend over 30 days and ₱600 ceiling. Count payouts already used this Manila week across channels and redemption types. Respect the current inclusion rules for queued, paid, rejected, cancelled, failed, refunded and legacy transactions. Do not reset the week.
5. Use the same basis for quote, confirm and weekly history. At the fixture rate $2 gross is ₱120, the fee is ₱12, the payout is ₱108 and the remaining allowance is ₱12. Distinguish the current weekly allowance conversion from payment FX. Prevent disagreement at rounding boundaries. Check that saved withdraw_fee and live catalog settings reach the UI and server. Show the fee, amount received, allowance remaining, first limiting factor and reset time before confirm. Update paldearn/assets/js/views/redeem.js, paldearn/assets/js/views/money.js near line 7, app.js near line 218, cached builds, translations and shared/payout-rules.php around 156–184 as appropriate. Find stale minimums and inaccurate fee-free claims specifically in PaldEarn. Never replace every occurrence of 2.
6. Preserve DB::tx, consistent profile/quote/account lock ordering, quote ownership, expiry and idempotency. Recheck available balance, effective rules, weekly room and live eligibility while locked. For stale economics require a fresh quote. Trace pe_quotes, pe_accounts, pe_redeem, pe_withdrawals_v2 and LedgerService to ensure one hold, one withdrawal and one counted amount on retries. A denial must leave zero additional debit or reservation. Give each server reason a safe explanation and next action, including receipt email setup. Log a correlation ID on unexpected failures.

## Required new tests

Reuse the same fixture clock, FX and percentage as above. Run each successful case on fresh eligible accounts, zero invites, an active payment rail with verified wallet and receipt email, and sufficient spendable funds. Validate the API, UI, database and money movements together.

| Request or condition | Expected result |
|---|---|
| 99,999,999 micro-Blue requested | Reject below minimum with no write |
| $1 with exactly 100 Blue | Quote and confirm, ₱60 gross, ₱6 fee, ₱54 net, ₱66 room left |
| $2 with exactly 200 Blue | Quote and confirm, ₱108 net, ₱12 room left |
| $2 with ₱12 used, then repeat with ₱12.01 used | Exact boundary succeeds, one centavo over fails |
| $1 with ₱66 used, then repeat with ₱66.01 used | First succeeds and second fails |
| $2 with only 199.999999 Blue spendable | Insufficient balance, no hold |
| Stale quote, bad method, disabled amount, missing email, wrong wallet, low rail net | Distinct reasons, safe correction, no debit |
| Simultaneous web and Telegram confirmations, duplicate callback, request timeout | One successful effect per logical action, no overspending |
| Prior legacy usage, cancelled payout, Sunday to Monday in Asia/Manila | Correct weekly sum and reset, without duplication |
| Stored catalog, fresh defaults, cache reload, migration run twice, downgrade | Same approved settings or precise restored prior state |
| Learnify and Hearnify snapshots | No change in limits, fees, economics or Telegram behavior |

Test a supported $1 method end to end in a sandbox. If all real payout rails have a higher floor, do not promise delivery. Report the specific incompatible method and configuration. Do not send live funds.
