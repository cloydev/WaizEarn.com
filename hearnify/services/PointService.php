<?php
declare(strict_types=1);

final class PointService
{
    public function credit(int $userId, int $points, string $type, string $referenceId): int
    {
        if ($points <= 0) throw new InvalidArgumentException('Points must be positive.');
        if (!hfHasDatabase()) {
            $_SESSION['hf_demo']['points'] = (int) ($_SESSION['hf_demo']['points'] ?? 0) + $points;
            return (int) $_SESSION['hf_demo']['points'];
        }
        $db = getHearnifyDB();
        $db->beginTransaction();
        try {
            $exists = $db->prepare('SELECT id FROM hf_point_ledger WHERE reference_id = ? FOR UPDATE');
            $exists->execute([$referenceId]);
            if ($exists->fetch()) throw new DomainException('DUPLICATE_REFERENCE');
            $stmt = $db->prepare('UPDATE hf_users SET points_balance = points_balance + ? WHERE id = ?');
            $stmt->execute([$points, $userId]);
            $balance = (int) $db->query('SELECT points_balance FROM hf_users WHERE id = ' . (int) $userId)->fetchColumn();
            $ledger = $db->prepare('INSERT INTO hf_point_ledger (user_id, direction, points, balance_after, event_type, reference_id, created_at) VALUES (?, "credit", ?, ?, ?, ?, NOW())');
            $ledger->execute([$userId, $points, $balance, $type, $referenceId]);
            $db->commit();
            return $balance;
        } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
    }
}
