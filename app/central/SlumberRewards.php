<?php
declare(strict_types=1);

/**
 * Internal service for the WaizEarn hub database. No HTTP methods.
 * The verifier owns wh_sl_video_proofs. Only it may normalize provider evidence.
 * Call postVerifiedUnit inside its transaction after persisting the final reward.
 * Lock the same player row when reserving a funded order. The existing funded
 * order writer owns inventory, promotion budget and wallet journal mutations.
 */
final class SlumberRewards
{
    private const RATES = [0=>10000, 1000=>11000, 2000=>12000, 5000=>13000];

    public static function tier(int $n): array
    {
        if ($n < 0) throw new InvalidArgumentException('Negative video count');
        $bp=10000;
        $next=null;
        foreach (self::RATES as $threshold=>$value) {
            if ($threshold > $n) { $next=$threshold; break; }
            $bp=$value;
        }
        return ['verified'=>$n,'rate_bp'=>$bp,'next'=>$next];
    }

    /** Only a price for an eligible new funded order, after normal adjustments. */
    public static function price(int $units, int $base): array
    {
        if ($base <= 0 || $base%10 !== 0 || $base > intdiv(PHP_INT_MAX,13)*10) {
            throw new InvalidArgumentException('Invalid micro-LP base');
        }
        $terms=self::tier($units);
        $bonus=intdiv($base,10)*intdiv($terms['rate_bp']-10000,1000);
        return $terms+['base_micro_lp'=>$base,'bonus_micro_lp'=>$bonus,'total_micro_lp'=>$base+$bonus];
    }

    private static function one(PDO $db, string $sql, array $args): ?array
    {
        $cmd=$db->prepare($sql);
        $cmd->execute($args);
        return $cmd->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    private static function lockedUnits(PDO $db,int $player): int
    {
        if (!$db->inTransaction() || $db->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION) {
            throw new LogicException('Caller must own a transaction with exceptions enabled');
        }
        $lock=$db->getAttribute(PDO::ATTR_DRIVER_NAME)==='sqlite'?'':' FOR UPDATE';
        $row=self::one($db,'SELECT verified FROM wh_sl_progress WHERE player_id=?'.$lock,[$player]);
        if (!$row || $player<=0) throw new DomainException('No SlumberLoot player');
        return (int)$row['verified'];
    }

    /** Stable canonical reward-unit id, shared by every callback in its sequence. */
    public static function postVerifiedUnit(PDO $db,int $player,string $unit): bool
    {
        self::lockedUnits($db,$player);
        if (trim($unit)==='' || strlen($unit)>128) return false;
        $lock=$db->getAttribute(PDO::ATTR_DRIVER_NAME)==='sqlite'?'':' FOR UPDATE';
        $proof=self::one($db,'SELECT * FROM wh_sl_video_proofs WHERE unit_id=?'.$lock,[$unit]);
        if (!$proof || (int)$proof['player_id']!==$player ||
            $proof['app']!=='slumberloot' || $proof['surface']!=='telegram' ||
            $proof['format']!=='rewarded_video' || $proof['status']!=='credited' ||
            (int)$proof['is_demo']!==0 || trim($proof['evidence_id'])==='' ||
            !in_array($proof['placement'],['trip_energy','workshop_cotton'],true)) return false;
        if (self::one($db,'SELECT unit_id FROM wh_sl_credits WHERE unit_id=? OR evidence_id=?'.$lock,
            [$unit,$proof['evidence_id']])) return false;
        $db->prepare('INSERT INTO wh_sl_credits (unit_id,player_id,evidence_id) VALUES (?,?,?)')
           ->execute([$unit,$player,$proof['evidence_id']]);
        $db->prepare('UPDATE wh_sl_progress SET verified=verified+1 WHERE player_id=?')->execute([$player]);
        return true;
    }

    /** Read only the verified Telegram member's linked progress. No public user-id inputs. */
    public static function forTelegram(PDO $db, int $telegram): ?array
    {
        if ($telegram<=0) return null;
        $row=self::one($db,'SELECT verified FROM wh_sl_progress WHERE telegram_id=?',[$telegram]);
        return $row ? self::tier((int)$row['verified']) : null;
    }

    /** Each internal order id refers to one immutable server catalog offer. */
    public static function lockedOrder(PDO $db,int $player,string $order): ?array
    {
        $lock=$db->inTransaction() && $db->getAttribute(PDO::ATTR_DRIVER_NAME)!=='sqlite'?' FOR UPDATE':'';
        $row=self::one($db,'SELECT verified,rate_bp,base_micro_lp,bonus_micro_lp,total_micro_lp
           FROM wh_sl_order_terms WHERE order_id=? AND player_id=?'.$lock,[$order,$player]);
        return $row ? array_map('intval',$row) : null;
    }

    /**
     * Backend-only. The reserve function MUST book base and bonus under the same
     * database transaction, returning true on success. Any exception or false
     * result requires rollback by the caller. Never price again on delivery.
     */
    public static function reserveOrder(PDO $db,int $player,string $order,int $catalogBase,
                                        int $displayedRateBp,callable $reserve): array
    {
        if ($order==='' || strlen($order)>128) throw new InvalidArgumentException('Order id');
        $units=self::lockedUnits($db,$player);
        $prior=self::lockedOrder($db,$player,$order);
        if ($prior) {
            if ($prior['base_micro_lp']!==$catalogBase) throw new DomainException('Order mismatch');
            return $prior;
        }
        $price=self::price($units,$catalogBase);
        unset($price['next']);
        if ($price['rate_bp']!==$displayedRateBp) throw new DomainException('Review updated offer');
        $db->prepare('INSERT INTO wh_sl_order_terms
            (order_id,player_id,verified,rate_bp,base_micro_lp,bonus_micro_lp,total_micro_lp)
            VALUES (?,?,?,?,?,?,?)')->execute([$order,$player,$units,$price['rate_bp'],$catalogBase,
                $price['bonus_micro_lp'],$price['total_micro_lp']]);
        if ($reserve($db,$player,$order,$catalogBase,$price['bonus_micro_lp'])!==true) {
            throw new DomainException('Insufficient funding');
        }
        return $price;
    }
}
