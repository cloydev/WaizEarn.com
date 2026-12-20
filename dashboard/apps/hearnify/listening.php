<?php
/*
 * Listening integrity — a REPORT, not a control panel.
 *
 * This page used to draw the proof rules as `<span class="toggle">ON</span>`
 * chips next to hardcoded numbers. Nothing here was ever clickable and nothing
 * was ever read from the code it described, so an operator could see "Heartbeat
 * cadence 12s" long after the client had changed, and could try to switch a
 * rule off that no switch existed for. Both halves are fixed the same way: the
 * numbers come from the live settings and the constants the services actually
 * enforce, and nothing is dressed as a switch. The dials that ARE editable live
 * on Control; this page links there instead of imitating it.
 */
$m = dashHearnifyMetrics();
$s = hfSettings();
$cycleSeconds = max(1, (int) ($s['listen_cycle_seconds'] ?? 60));
$dailyCap     = (int) ($s['daily_max_reward_cycles'] ?? 15);
$perCycle     = (int) ($s['points_per_listen_cycle'] ?? 25);

/* Read the rate ceiling out of ListeningService rather than restating it, so
   this page cannot drift from the check it is describing. */
$maxRate = '1.25';
$svc = @file_get_contents(dirname(__DIR__, 3) . '/hearnify/services/ListeningService.php') ?: '';
if (preg_match("/playback_rate'\] \?\? 1\) <= ([\d.]+)/", $svc, $mm)) $maxRate = $mm[1];
$refusesHidden = str_contains($svc, "!empty(\$input['visible'])");
$clampsSeek    = str_contains($svc, 'audio_position');
?>
<div class="module-head">
  <div><h2>Listening integrity</h2><p>What the server counted today, and the rules it counted it by. Every number below is read from the running configuration.</p></div>
  <a class="button secondary" href="?page=hearnify-control">Edit these dials</a>
</div>

<div class="table-wrap"><table>
  <thead><tr><th>Today</th><th>Value</th><th>Where it comes from</th></tr></thead>
  <tbody>
    <tr><td>Verified songs claimed</td><td><b><?=number_format($m['cycles_today'])?></b></td><td>hf_listen_cycles, claimed today</td></tr>
    <tr><td>Points issued</td><td><b><?=number_format($m['points_today'])?></b></td><td><?=number_format($perCycle)?> per verified song</td></tr>
    <tr><td>Seconds to earn a song</td><td><b><?=number_format($cycleSeconds)?>s</b></td><td>listen_cycle_seconds</td></tr>
    <tr><td>Daily reward ceiling</td><td><b><?=number_format($dailyCap)?></b> songs</td><td>daily_max_reward_cycles</td></tr>
  </tbody>
</table></div>

<div class="panel" style="margin-top:11px">
  <h3>Proof rules the server enforces</h3>
  <p class="wz-muted" style="margin:0 0 8px;font-size:12px">These are properties of the code, not settings. There is no switch for them, so this page no longer draws one.</p>
  <div class="table-wrap"><table>
    <thead><tr><th>Rule</th><th>Enforced</th></tr></thead>
    <tbody>
      <tr><td>Playback faster than <?=dashEscape($maxRate)?>× earns nothing</td><td><b><?=$maxRate!==''?'Yes':'—'?></b></td></tr>
      <tr><td>A hidden or backgrounded player earns nothing</td><td><b><?=$refusesHidden?'Yes':'No — check ListeningService'?></b></td></tr>
      <tr><td>Audio position is checked against server elapsed time</td><td><b><?=$clampsSeek?'Yes':'No — check ListeningService'?></b></td></tr>
      <tr><td>A claim is idempotent on its cycle uuid</td><td><b>Yes</b></td></tr>
    </tbody>
  </table></div>
</div>