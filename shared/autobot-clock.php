<?php
declare(strict_types=1);

/** Calendar keys are Manila; DATETIME anchors are on the connection's clock. */
final class WaizAutobotClock
{
    public static function now(): DateTimeImmutable { return new DateTimeImmutable('now', new DateTimeZone('Asia/Manila')); }
    public static function week(DateTimeImmutable $at): array
    {
        $at=$at->setTimezone(new DateTimeZone('Asia/Manila'))->setTime(0,0);
        $start=$at->modify('-'.((int)$at->format('N')-1).' days');
        return ['key'=>'W'.$start->format('o-W'),'start'=>$start,'end'=>$start->modify('+7 days')];
    }
    public static function period(string $key): ?array
    {
        if(preg_match('/^[WI](\d{4})-(\d{2})$/',$key,$m)) {
            $s=self::now()->setISODate((int)$m[1],(int)$m[2],1)->setTime(0,0);
            if($s->format('o-W')!==$m[1].'-'.$m[2]) return null;
            return ['start'=>$s,'end'=>$s->modify('+7 days')];
        }
        if(preg_match('/^M(\d{4})-(0[1-9]|1[0-2])$/',$key,$m)) {
            $s=new DateTimeImmutable($m[1].'-'.$m[2].'-01',new DateTimeZone('Asia/Manila'));
            return ['start'=>$s,'end'=>$s->modify('+1 month')];
        }
        return null;
    }
    public static function offset(PDO $db): int { return (int)$db->query('SELECT TIMESTAMPDIFF(SECOND,UTC_TIMESTAMP(),NOW())')->fetchColumn(); }
    public static function toDb(DateTimeImmutable $at,int $offset): string { return gmdate('Y-m-d H:i:s',$at->getTimestamp()+$offset); }
    public static function fromDb(string $at,int $offset): DateTimeImmutable
    {
        return (new DateTimeImmutable($at,new DateTimeZone('UTC')))->modify(sprintf('%+d seconds',-$offset))->setTimezone(new DateTimeZone('Asia/Manila'));
    }
    /** Catch up complete intervals only, preserving the remainder and week boundary. */
    public static function due(?string $last,int $hours,array $period,DateTimeImmutable $now,int $offset): array
    {
        if($hours<1 || $now<$period['start'] || $period['end']<$now->modify('-6 weeks')) return [];
        if(!$last) return $now<$period['end'] ? [$now] : [];
        $anchor=max(self::fromDb($last,$offset)->getTimestamp(),$period['start']->getTimestamp());
        $end=min($now->getTimestamp(),$period['end']->getTimestamp()-1);
        $out=[];
        for($ts=$anchor+$hours*3600;$ts<=$end;$ts+=$hours*3600) $out[]=(new DateTimeImmutable('@'.$ts))->setTimezone(new DateTimeZone('Asia/Manila'));
        return $out;
    }
}
