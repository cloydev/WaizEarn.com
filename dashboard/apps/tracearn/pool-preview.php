<?php
if(!isset($amounts)||!$amounts||!function_exists('dashAuthenticated')||!dashAuthenticated()||!isMainAdmin()){http_response_code(403);return;}
?>
<section class="td-panel" id="tr-simulator">
<h3>Reward budget check · simulation only</h3>
<p>Enter one period of finalized funds in whole centavos, after creator shares. Exclude pending reports and ad counts. Use only funds assigned to this competition. Nothing is saved or paid.</p>
<div class="td-grid">
<?php foreach(['Cleared funds','Costs and reversals','Existing obligations and reserve','Hard spending cap','Days to cover'] as $i=>$caption):?>
<label><?=$caption?><input type="number" required value="<?=$i===4?1:0?>" min="<?=$i===4?1:0?>" step="1" max="<?=$i===4?366:1000000000?>"></label>
<?php endforeach?>
</div>
<p>Test limit of 10% of the remaining funds, subject to the lower hard cap. Eight windows per day. Remainders stay unspent.</p>
<output aria-live="polite">No live payout budget.</output>
</section>
<script>
(()=>{
 const panel=document.getElementById('tr-simulator'),inputs=[...panel.querySelectorAll('input')],out=panel.querySelector('output')
 function preview(){
  if(inputs.some(i=>!i.validity.valid)){out.textContent='Check all amounts and the number of days.';return}
  const [funds,cost,held,cap,days]=inputs.map(i=>i.valueAsNumber)
  const remain=Math.max(0,funds-cost-held),windows=8*days
  const per=Math.floor(Math.min(cap,Math.floor(remain/10))/windows)
  out.textContent='Available after deductions · '+remain.toLocaleString()+' centavos. Limit per round · '+per.toLocaleString()+' centavos. Maximum across '+windows+' rounds · '+(per*windows).toLocaleString()+' centavos. Live spending stays off.'
 }
 panel.addEventListener('input',preview);preview()
})()
</script>
