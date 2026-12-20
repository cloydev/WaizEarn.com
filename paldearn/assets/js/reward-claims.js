// Every claim screen uses this flow; the server binds the watch to its exact reward.
export function isRewardClaim(action,input={}){
 return ['chest.claim','energy.claim','game.reward'].includes(action)   // welcome.claim: no video since 2026-11-14
  ||action==='mission.claim'&&input.kind!=='checkin';
}

export function createRewardClaims({request,play,wait,consent}){
 let busy=false;
 return async function claim(action,input={}){
  if(busy)throw Error('Finish the current reward claim first.');
  busy=true;
  try{
   const offer=await request('reward.prepare',{claim_action:action,claim_input:input});
   if(!offer.required)return await request(action,input);
   if(offer.status!=='credited'){
    if(!offer.completed){
     if(action==='game.finish'&&consent&&!await consent()){
      await request('ad.failed',{id:offer.ymid,reason:'cancelled'});
      throw Error('Your round is saved. Watch a video when you are ready to collect its rewards.');
     }
     const result=await play(offer,'claim_'+action.replace(/[^a-z0-9_-]/gi,'_'));
     if(result.error&&!result.pending&&!result.delivered)throw result.error;
    }
    const status=await wait(offer.ymid);
    if(status?.status!=='credited')throw Error(status?.status==='pending'||!status
     ?'Your video confirmation is pending. Retry this claim to check it without losing the reward.'
     :'The video was not completed. Your reward stays ready to claim.');
   }
   return await request(action,{...input,ad_id:offer.ymid});
  }finally{busy=false;}
 };
}
