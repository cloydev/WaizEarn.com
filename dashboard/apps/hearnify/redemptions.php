<?php
require_once dirname(__DIR__, 2) . '/services/CloudConnectService.php';

$hfCloudMode = false;
$rows = [];
if (hfHasDatabase()) {
    $rows = getHearnifyDB()->query("SELECT r.request_uuid,r.user_id,r.points,r.cash_amount,r.fee_amount,r.net_amount,r.currency_code,r.method,r.payout_masked,r.payout_encrypted,r.status,r.created_at,r.updated_at,
               COALESCE(NULLIF(u.username,''),u.first_name) player_name
        FROM hf_redemptions r LEFT JOIN hf_users u ON u.id=r.user_id
        ORDER BY FIELD(r.status,'pending','reviewing','approved','paid','rejected','cancelled'),r.id DESC LIMIT 200")->fetchAll(PDO::FETCH_ASSOC);
    /* Full destination, no reveal step (owner, 2026-12-19: "easy to copy account number or address and see user account
       name"): decrypted here on the server for the rows shown, exactly as the main Redeem requests queue does
       (CompanyUserAdminService::queueAttachDest). The sealed column never reaches the HTML; nothing is written. Same
       audience as that queue: the main admin; any other role keeps the masked copy. */
    require_once dirname(__DIR__, 2) . '/services/HearnifyRedemptionService.php';
    $hfFullDest = function_exists('isMainAdmin') && isMainAdmin();
    foreach ($rows as &$hfRow) {
        $plain = $hfFullDest ? trim(str_replace("\r", '', hfAdminDecryptPayout((string) ($hfRow['payout_encrypted'] ?? '')))) : '';
        unset($hfRow['payout_encrypted']);
        $hfRow['_acct_name'] = ''; $hfRow['_acct'] = ''; $hfRow['_acct_label'] = '';
        if ($plain === '') continue;
        // The saved text reads "Account name: …" then "<Label>: <number>" (same split as CompanyUserAdminService::destSplit).
        if (preg_match('/^Account name:[ \t]*(.*)$/mi', $plain, $hfName)) {
            $hfRow['_acct_name'] = trim($hfName[1]);
            $hfRest = trim((string) preg_replace('/^Account name:.*$/mi', '', $plain));
            if (preg_match('/^([^:\n]{1,40}):[ \t]*(.+)$/m', $hfRest, $hfAcct)) { $hfRow['_acct'] = trim($hfAcct[2]); $hfRow['_acct_label'] = trim($hfAcct[1]); }
            else $hfRow['_acct'] = $hfRest;
        } else {
            $hfRow['_acct'] = $plain;
        }
        if (strcasecmp($hfRow['_acct_label'], 'QR code') === 0) $hfRow['_acct'] = '';
    }
    unset($hfRow);
} else {
    $rows = CloudConnectService::remoteQuery('hearnify', "SELECT request_uuid,user_id,points,cash_amount,fee_amount,net_amount,currency_code,method,payout_masked,status,created_at,updated_at
        FROM hf_redemptions ORDER BY id DESC LIMIT 200") ?? [];
    $connection = CloudConnectService::get('hearnify', 'database');
    $hfCloudMode = $connection !== null
        && ($connection['status'] ?? '') === 'connected'
        && in_array(($connection['provider'] ?? ''), ['worker', 'cloudflare_d1'], true);
}
$activeStatuses = ['pending', 'reviewing', 'approved'];
$pending = count(array_filter($rows, static fn(array $r): bool => in_array($r['status'], $activeStatuses, true)));
$points = array_sum(array_map(static fn(array $r): int => in_array($r['status'], $activeStatuses, true) ? (int) $r['points'] : 0, $rows));

require_once dirname(__DIR__, 3) . '/waiz-locale.php';
if (function_exists('hfLocaleEngine')) hfLocaleEngine();
$hfPointsPerPhp = 1500.0;
try {
    if (!$hfCloudMode) {
        $rate = getHearnifyDB()->query("SELECT setting_value FROM hf_reward_settings WHERE setting_key='ph_points_per_php' LIMIT 1")->fetchColumn();
    } else {
        $setting = CloudConnectService::remoteQuery('hearnify', "SELECT setting_value FROM hf_reward_settings WHERE setting_key='ph_points_per_php' LIMIT 1");
        $rate = $setting[0]['setting_value'] ?? null;
    }
    if (is_numeric($rate) && (float) $rate > 0) $hfPointsPerPhp = max(0.01, (float) $rate);
} catch (Throwable $e) { /* Use Hearnify's documented 1,500 points per peso default. */ }

foreach ($rows as &$row) {
    $cash = (float) ($row['cash_amount'] ?? 0);
    $net = (float) ($row['net_amount'] ?? 0);
    $coin = (int) ($row['points'] ?? 0);
    if ($cash > 0 || $net > 0 || $coin <= 0) continue;

    $currency = strtoupper((string) ($row['currency_code'] ?? 'PHP'));
    $grossPhp = round($coin / $hfPointsPerPhp, 2);
    $feeLocal = (float) ($row['fee_amount'] ?? 0);
    $feePhp = function_exists('waizConvertToPhp') ? waizConvertToPhp($feeLocal, $currency) : $feeLocal;
    $netPhp = max(0.0, $grossPhp - $feePhp);
    $fx = function_exists('waizCurrency') ? (float) (waizCurrency($currency)['rate'] ?? 1) : 1.0;
    $row['_estimated_net'] = round($netPhp * $fx, 2);
    $row['_estimated_gross'] = round($grossPhp * $fx, 2);
    $row['_estimated_php'] = $netPhp;
}
unset($row);
/**
 * The queue used to show POINTS only. A Hearn Cash payout carries no points at
 * all — it is money — so every one of them rendered as "0 pts" and the admin
 * could not see what they were approving. The cell now leads with the amount
 * that will actually be SENT, and states the fee that was deducted.
 */
$hfMoney = static function ($amount, string $code): string {
    $amount = (float) $amount;
    if (function_exists('waizFormatMoney') && $code !== '') return waizFormatMoney($amount, $code);
    return '₱' . number_format($amount, 2);
};
$hfExactMoney = static function ($amount, string $code): string {
    $currency=function_exists('waizCurrency')?waizCurrency($code):['symbol'=>'₱','step'=>1,'pos'=>'before','space'=>false];
    $dec=(float)($currency['step']??1)<=1?2:0;
    $number=number_format((float)$amount,$dec);
    $symbol=(string)($currency['symbol']??'₱');$gap=!empty($currency['space'])?' ':'';
    return ($currency['pos']??'before')==='after'?$number.$gap.$symbol:$symbol.$gap.$number;
};
?>
<div class="module-head"><div><span class="hero-kicker">HEARNIFY PAYOUTS</span><h2>Redemption queue</h2><p>Progress requests through review, approval, settlement, or an idempotent refund.</p></div><?php if($hfCloudMode):?><span class="badge safe">CLOUD DATABASE</span><?php endif?><span class="badge"><?=number_format($pending)?> ACTIVE</span></div>
<section class="redeem-queue-stats"><article><small>Active requests</small><strong><?=number_format($pending)?></strong></article><article><small>Points awaiting resolution</small><strong><?=number_format($points)?></strong></article><article><small>Visible history</small><strong><?=number_format(count($rows))?></strong></article></section>
<section class="panel compact"><div class="redeem-queue-tools"><input id="hfRedeemSearch" placeholder="Search request, user or account"><select id="hfRedeemFilter"><option value="active">Active first</option><option value="all">All statuses</option><option>pending</option><option>reviewing</option><option>approved</option><option>paid</option><option>rejected</option></select></div>
<?php if($hfCloudMode):?><div class="notice" role="status" style="margin:12px 0;padding:12px">This cloud connection can list requests but cannot safely run the approval, refund, or paid transaction. Connect Hearnify to its MySQL database in Database &amp; Storage to enable review actions.</div><?php endif?>
<div class="table-wrap"><table><thead><tr><th>Request</th><th>User</th><th>Value</th><th>Payout</th><th>Status</th><th>Submitted</th><th>Next action</th></tr></thead><tbody id="hfRedeemRows"><?php foreach($rows as $r):?><tr data-status="<?=dashEscape($r['status'])?>" data-uuid="<?=dashEscape($r['request_uuid'])?>" data-user="#<?=(int)$r['user_id']?>" data-points="<?=number_format((int)$r['points'])?> pts" data-method="<?=dashEscape(strtoupper($r['method']))?>" data-payout="<?=dashEscape(trim(($r['_acct_name']??'')!==''?$r['_acct_name'].' · ':'').(($r['_acct']??'')!==''?$r['_acct']:($r['payout_masked']?:'Protected')))?>" data-search="<?=dashEscape(strtolower($r['request_uuid'].' '.$r['user_id'].' '.($r['player_name']??'').' '.$r['payout_masked'].' '.($r['_acct']??'').' '.($r['_acct_name']??'').' '.$r['method'].' '.(string)($r['cash_amount']??'')))?>"><td><b><?=dashEscape(substr($r['request_uuid'],0,12))?></b><small><?=dashEscape($r['request_uuid'])?></small></td><td><?php if(trim((string)($r['player_name']??''))!==''):?><b><?=dashEscape((string)$r['player_name'])?></b><small>#<?=(int)$r['user_id']?></small><?php else:?>#<?=(int)$r['user_id']?><?php endif?></td><td><?php $cur=(string)($r['currency_code']??'PHP'); $gross=(float)($r['_estimated_gross']??$r['cash_amount']??0);
         $fee=(float)($r['fee_amount']??0); $net=(float)($r['_estimated_net']??$r['net_amount']??0); $estimated=isset($r['_estimated_net']); ?><b><?=dashEscape($estimated?$hfExactMoney($net,$cur):$hfMoney($net>0?$net:$gross,$cur))?></b><?php if($fee>0):?><small class="rc-fee"><?=dashEscape($estimated?$hfExactMoney($gross,$cur):$hfMoney($gross,$cur))?> &minus; <?=dashEscape($hfMoney($fee,$cur))?> fee</small><?php elseif((int)$r['points']>0):?><small><?=number_format((int)$r['points'])?> pts<?php if($estimated):?> · estimated ≈ <?=dashEscape($hfExactMoney((float)$r['_estimated_php'],'PHP'))?><?php endif?></small><?php endif?></td><td class="hf-pay"><b><?=dashEscape(strtoupper($r['method']))?></b><?php if(($r['_acct_name']??'')!==''):?><span class="rcx-namebox"><button type="button" class="rcx-name rcx-tap" data-hf-copy="<?=dashEscape($r['_acct_name'])?>" title="Copy the account name"><?=dashEscape($r['_acct_name'])?></button><button type="button" class="rcx-copy rcx-copy-sm" data-hf-copy="<?=dashEscape($r['_acct_name'])?>" aria-label="Copy the account name"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="9" y="9" width="11" height="11" rx="2.5"/><path d="M5 15V6a2 2 0 0 1 2-2h9"/></svg></button></span><?php endif?><?php if(($r['_acct']??'')!==''):?><span class="rcx-acct"><button type="button" class="rcx-tap" data-hf-copy="<?=dashEscape($r['_acct'])?>" title="Copy the account number"><code><?=dashEscape($r['_acct'])?></code></button><button type="button" class="rcx-copy" data-hf-copy="<?=dashEscape($r['_acct'])?>" aria-label="Copy the account number"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="9" y="9" width="11" height="11" rx="2.5"/><path d="M5 15V6a2 2 0 0 1 2-2h9"/></svg></button></span><?php elseif(($r['_acct_label']??'')!==''&&strcasecmp($r['_acct_label'],'QR code')===0):?><small>QR code — open the request in Redeem requests</small><?php else:?><span class="rcx-acct is-masked" title="<?=$hfCloudMode?'Only a masked copy is available over this cloud connection.':(empty($hfFullDest)?'Only the main admin sees full payout details.':'This server cannot read the saved destination (payout key missing or changed).')?>"><code><?=dashEscape($r['payout_masked']?:'Protected')?></code></span><?php endif?></td><td><span class="status <?=dashEscape($r['status'])?>"><?=dashEscape($r['status'])?></span></td><td><?=dashEscape($r['created_at'])?></td><td><div class="row-actions"><?php if($hfCloudMode):?><small>Read-only</small><?php else:?><?php if($r['status']==='pending'):?><button class="button ghost" data-redeem-action="review" data-id="<?=dashEscape($r['request_uuid'])?>">Start review</button><?php endif?><?php if(in_array($r['status'],['pending','reviewing'],true)):?><button class="button primary" data-redeem-action="approve" data-id="<?=dashEscape($r['request_uuid'])?>">Approve</button><button class="button ghost danger-text" data-redeem-action="reject" data-id="<?=dashEscape($r['request_uuid'])?>">Reject + refund</button><?php endif?><?php if($r['status']==='approved'):?><button class="button primary" data-redeem-action="paid" data-id="<?=dashEscape($r['request_uuid'])?>">Mark paid</button><?php endif?><?php if(in_array($r['status'],['paid','rejected','cancelled'],true)):?><small>Resolved <?=dashEscape((string)$r['updated_at'])?></small><?php endif?><?php endif?></div></td></tr><?php endforeach?><?php if(!$rows):?><tr><td colspan="7" class="empty-cell">No Hearnify redemptions yet.</td></tr><?php else:?><tr id="hfRedeemEmpty" hidden><td colspan="7" class="empty-cell">No requests match this search or filter.</td></tr><?php endif?></tbody></table></div></section>
<script>
(()=>{
const CSRF=<?=json_encode(hfCsrfToken())?>;
/* Each action states its verb, its finished tense and how the dialog frames the
   consequence, so the admin always reads the outcome before committing. */
const PLAN={
  review:{label:'Starting review',done:'Moved to review',status:'reviewing',tone:'info',icon:'shield',kicker:'HOLD FOR REVIEW',title:'Start reviewing this request?',message:'The request is parked in review while you verify the payout account. The requested balance stays held — nothing is paid yet.',go:'Start review'},
  approve:{label:'Approving',done:'Request approved',status:'approved',tone:'primary',icon:'check',kicker:'APPROVE PAYOUT',title:'Approve this redemption?',message:'Approving clears the request for settlement. Mark it paid only once the money has actually left your account.',go:'Approve request'},
  paid:{label:'Marking paid',done:'Marked as paid',status:'paid',tone:'success',icon:'cash',kicker:'SETTLE PAYOUT',title:'Confirm this payout was sent?',message:'This closes the request permanently. Only continue if the transfer is already completed on your payment app.',go:'Yes, it is paid'},
  reject:{label:'Rejecting',done:'Rejected and refunded',status:'rejected',tone:'danger',icon:'trash',kicker:'REJECT + REFUND',title:'Reject and refund this balance?',message:'The held points are returned to the user exactly once. Your note is stored with the request.',go:'Reject and refund'},
};
function statusPill(row,status){
  const cell=row.querySelector('.status');
  if(!cell)return;
  cell.className='status '+status+' ux-status-swap';
  cell.textContent=status;
  row.dataset.status=status;
}
document.querySelectorAll('[data-redeem-action]').forEach(button=>button.addEventListener('click',()=>{
  const action=button.dataset.redeemAction,plan=PLAN[action],row=button.closest('tr');
  if(!plan)return;
  WaizUX.run({
    trigger:button,
    scope:row,
    label:plan.label,
    done:plan.done,
    fail:'Could not update the request',
    subtitle:row?.dataset.user||'',
    confirm:{
      tone:plan.tone,icon:plan.icon,kicker:plan.kicker,title:plan.title,message:plan.message,confirmText:plan.go,
      facts:[['Request',(row?.dataset.uuid||'').slice(0,12)],['User',row?.dataset.user||'—'],['Value',row?.dataset.points||'—'],['Method',row?.dataset.method||'—'],['Payout account',row?.dataset.payout||'—']],
      ...(action==='reject'?{field:{type:'textarea',label:'Reason sent with the refund',placeholder:'e.g. Payout account name does not match the profile',maxlength:500,hint:'Optional — leave blank to refund without a note.'}}:{}),
      ...(action==='paid'?{field:{type:'text',label:'Payment provider transfer reference',placeholder:'Transaction or receipt ID',maxlength:191,required:true,hint:'Required. Enter the provider reference, not the recipient account number.'},note:'There is no undo for a settled payout.'}:{}),
    },
    task:async({value})=>{
      await WaizUX.request('api/hearnify/redemptions.php',{
        method:'POST',
        headers:{'Content-Type':'application/json','X-CSRF-Token':CSRF},
        body:JSON.stringify({csrf_token:CSRF,request_uuid:button.dataset.id,action,...(action==='paid'?{payment_reference:value||''}:{note:value||''})}),
      });
      if(row)statusPill(row,plan.status);
      return {message:`${row?.dataset.points||'Request'} · ${row?.dataset.user||''}`.trim()};
    },
    after:'refresh',
  });
}));
const search=document.getElementById('hfRedeemSearch'),filter=document.getElementById('hfRedeemFilter');
function filterHfRedeems(){
  const q=search.value.trim().toLowerCase(),v=filter.value;let shown=0;
  document.querySelectorAll('#hfRedeemRows tr[data-status]').forEach(row=>{
    const status=row.dataset.status,visible=(!q||row.dataset.search.includes(q))&&(v==='all'||(v==='active'&&['pending','reviewing','approved'].includes(status))||v===status);
    row.hidden=!visible;if(visible)shown++;
  });
  document.getElementById('hfRedeemEmpty')?.toggleAttribute('hidden',shown>0);
}
search.oninput=filterHfRedeems;filter.onchange=filterHfRedeems;filterHfRedeems();
/* Tap the account name, the number or its copy button: copied straight from the row, no reveal step. */
async function hfCopyText(text){
  try{await navigator.clipboard.writeText(text);return true;}
  catch(_){const t=document.createElement('textarea');t.value=text;t.setAttribute('readonly','');t.style.cssText='position:fixed;opacity:0;left:-9999px';
    document.body.appendChild(t);t.select();let ok=false;try{ok=document.execCommand('copy');}catch(__){}t.remove();return ok;}
}
document.getElementById('hfRedeemRows')?.addEventListener('click',async e=>{
  const btn=e.target.closest('[data-hf-copy]');if(!btn)return;
  const value=btn.dataset.hfCopy||'';if(!value)return;
  const isName=!!btn.closest('.rcx-namebox');
  if(await hfCopyText(value)){
    WaizUX.notify(isName?'Account name copied':'Account copied','success',value);
    const box=btn.closest('.rcx-acct, .rcx-namebox')||btn;box.classList.add('rcx-copied');setTimeout(()=>box.classList.remove('rcx-copied'),1400);
  }else WaizUX.notify('Could not copy','error','The browser blocked the clipboard. Try again.');
});
})();
</script>
