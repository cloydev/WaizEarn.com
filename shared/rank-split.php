<?php
declare(strict_types=1);
/** Shared ranking rewards: decreasing at every paid rank, with exact integer totals.
 * Ranks 1–3 share 30%; remaining paid ranks share 70%. Sparse/tiny boards adjust
 * the group split when required to keep higher ranks above lower ranks.
 */
if (!function_exists('waizRankWeights')) {

/** Legacy weights retained for compatibility; pool payouts use waizRankShares. */
function waizRankWeights(int $n): array
{
    $w = [];
    for ($i = 1; $i <= $n; $i++) $w[] = $i === 1 ? 3000 : ($i === 2 ? 2000 : ($i === 3 ? 1500 : ($i <= 10 ? 500 : ($i <= 30 ? 100 : 40))));
    return $w;
}

function waizRankDivide(int $pool, array $weights): array
{
    if (!$weights || $pool <= 0) return array_fill(0, count($weights), 0);
    $total = array_sum($weights);
    $out = []; $rem = [];
    foreach ($weights as $i => $w) {
        $out[$i] = intdiv($pool, $total) * $w + intdiv(($pool % $total) * $w, $total);
        $rem[$i] = (($pool % $total) * $w) % $total;
    }
    $left = $pool - array_sum($out);
    uksort($rem, static fn($a, $b) => ($rem[$b] <=> $rem[$a]) ?: ($a <=> $b));
    foreach (array_keys($rem) as $i) { if ($left-- <= 0) break; $out[$i]++; }
    ksort($out);
    return $out;
}

 /** Allocate a descending reward to every rank, preserving the exact funded total.
  * Top three share 30% using 5:4:3 weights; remaining ranks share 70% using
  * descending weights. A one-unit staircase prevents rounding ties. Sparse or
  * tiny pools adjust the group allocation when 30/70 cannot preserve rank order. */
 function waizRankAllocate(int $pool,int $players): array {
  if($players<=0)return [];
  if($pool<=0)return array_fill(0,$players,0);
  if($players<=3)return waizRankedDivide($pool,array_slice([5,4,3],0,$players));
  $rest=$players-3;$restWeights=range($rest,1);$restBase=intdiv($rest*($rest-1),2);
  $positive=$pool>=intdiv($players*($players+1),2);$topMinimum=$positive?6:3;$restMinimum=$restBase+($positive?$rest:0);
  $top=waizRankDivide($pool,[30,70])[0];
  $allocate=static fn(int $amount):array=>array_merge(waizRankedDivide($amount,[5,4,3]),waizRankedDivide($pool-$amount,$restWeights));
  if($top>=$topMinimum&&$pool-$top>=$restMinimum){
   $shares=$allocate($top);if($shares[2]>$shares[3])return $shares;
  }
  // Monotone floor/ceiling bounds avoid rounding changes during the search.
  $ordered=static function(int $amount)use($pool,$rest,$restBase):bool{
   $extra=$amount-3;$topMin=intdiv($extra,12)*3+intdiv(($extra%12)*3,12);
   $extra=$pool-$amount-$restBase;$weight=intdiv($rest*($rest+1),2);
   $restMax=$rest-1+intdiv($extra,$weight)*$rest+intdiv(($extra%$weight)*$rest,$weight)+((($extra%$weight)*$rest)%$weight>0?1:0);
   return $topMin>$restMax;
  };
  $low=max($topMinimum,$top);$high=$pool-$restMinimum;
  if($low>$high||!$ordered($high))return waizRankedDivide($pool,range($players,1));
  while($low<$high){$mid=$low+intdiv($high-$low,2);if($ordered($mid))$high=$mid;else $low=$mid+1;}
  return $allocate($low);
 }
 /** Reserve n,...,1 units when funded, or n-1,...,0 for a smaller pool. */
 function waizRankedDivide(int $pool,array $weights): array {
  $n=count($weights);$base=intdiv($n*($n+1),2);$last=1;
  if($pool<$base){$base-=$n;$last=0;}
  if($pool<$base)return waizRankDivide($pool,$weights);
  $out=waizRankDivide($pool-$base,$weights);
  foreach($out as $i=>&$amount)$amount+=$n-$i-1+$last;unset($amount);
  return $out;
 }

/** Each rank's share (index zero is #1), bounded by the configured paid cutoff. */
function waizRankShares(int $pool,int $participants,int $places): array
{
    $n=max(0,min($participants,$places));
    return $n===0||$pool<=0?[]:waizRankAllocate($pool,$n);
}

/** Turn configured per-place budgets into a descending ladder, preserving every asset total. The configured shape is
 *  kept (owner, 2026-11-25: "the ranking prize from the dashboard, like 5000 points, is not displaying"): a place set on
 *  its own pays exactly what was entered, and only a band of equal amounts is spread so each place differs. A shape that
 *  cannot be kept (rising amounts, no room) falls back to dividing the whole budget as before. */
function waizRankPrizeLadder(array $rows,array $units): array
{
    ksort($rows,SORT_NUMERIC);
    foreach($units as $field=>$scale){
        $amounts=[];
        foreach($rows as $row)$amounts[]=$scale===1?max(0,(int)($row[$field]??0)):max(0,(int)round((float)($row[$field]??0)*$scale));
        $shares=waizRankKeepShape($amounts)??waizRankAllocate(array_sum($amounts),count($rows));$i=0;
        foreach($rows as &$row){$value=$shares[$i++]??0;$row[$field]=$scale===1?$value:$value/$scale;}unset($row);
    }
    return $rows;
}

/** Configured amounts, kept where they already decrease. Each run of equal amounts (e.g. #4–10 at 1,000 each) becomes an
 *  even staircase around its value — at most 20% either side and never past half the gap to its neighbours — so its
 *  total is exact and every place still pays more than the one below. Null when that is not possible. */
function waizRankKeepShape(array $a): ?array
{
    $n=count($a);
    if($n===0)return [];
    for($i=0;$i<$n;$i++)if($a[$i]<=0||($i>0&&$a[$i]>$a[$i-1]))return null;
    $bands=[];
    for($i=0;$i<$n;$i=$j+1){$j=$i;while($j+1<$n&&$a[$j+1]===$a[$i])$j++;$bands[]=[$i,$j];}
    $out=$a;
    foreach($bands as $k=>[$from,$to]){
        $m=$to-$from+1;
        if($m===1)continue;
        $v=$a[$from];
        $above=$k>0?$a[$bands[$k-1][0]]:null;
        $below=$k+1<count($bands)?$a[$bands[$k+1][0]]:0;
        $room=min($above===null?PHP_INT_MAX:intdiv($above-$v,2),intdiv($v-$below,2),intdiv($v,5));
        $step=intdiv(2*max(0,$room-1),$m-1);
        if($m%2===0)$step-=$step%2;   // an even band needs an even step so every amount stays whole
        if($step<($m%2===0?2:1))return null;
        for($x=0;$x<$m;$x++)$out[$from+$x]=$v+intdiv(($m-1-2*$x)*$step,2);
    }
    for($i=1;$i<$n;$i++)if($out[$i]>=$out[$i-1]||$out[$i]<=0)return null;
    return array_sum($out)===array_sum($a)?$out:null;
}

/** Reject a published budget that cannot represent a different positive reward at each paid place. */
function waizRankAssertDistinct(array $rows,array $units): void
{
    $seen=[];
    foreach($rows as $row){
        $values=[];
        foreach($units as $field=>$scale)$values[]=$scale===1?(int)($row[$field]??0):(int)round((float)($row[$field]??0)*$scale);
        $key=implode(':',$values);
        if(array_sum($values)<=0||isset($seen[$key]))throw new DomainException('Increase the prize budget or reduce the enabled paid places so every position has a different positive reward.');
        $seen[$key]=true;
    }
}

}
