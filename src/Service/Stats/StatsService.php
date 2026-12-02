<?php

namespace App\Service\Stats;

use App\Enum\CopyStatus;
use App\Enum\ReservationStatus;
use App\Enum\TransferStatus;
use Doctrine\DBAL\Connection;
use Symfony\Component\Clock\ClockInterface;

/**
 * Indicateurs du réseau. Requêtes SQL directes (agrégats) pour rester rapides.
 *
 * Taux de rotation = nombre de prêts sur la période / nombre d'exemplaires du fonds actif.
 */
class StatsService
{
    public function __construct(
        private readonly Connection $db,
        private readonly ClockInterface $clock,
    ) {
    }

    /** @return array<string, int> */
    public function kpis(): array
    {
        $now = $this->clock->now()->format('Y-m-d H:i:s');
        $q = fn (string $sql, array $p = []) => (int) $this->db->fetchOne($sql, $p);

        return [
            'copies' => $q('SELECT COUNT(*) FROM copy WHERE status NOT IN (?, ?)', [CopyStatus::PERDU->value, CopyStatus::RETIRE->value]),
            'members' => $q('SELECT COUNT(*) FROM member WHERE subscription_end >= CURDATE()'),
            'activeLoans' => $q('SELECT COUNT(*) FROM loan WHERE returned_at IS NULL'),
            'overdueLoans' => $q('SELECT COUNT(*) FROM loan WHERE returned_at IS NULL AND due_at < ?', [$now]),
            'waitingReservations' => $q('SELECT COUNT(*) FROM reservation WHERE status = ?', [ReservationStatus::EN_ATTENTE->value]),
            'readyReservations' => $q('SELECT COUNT(*) FROM reservation WHERE status = ?', [ReservationStatus::PRETE->value]),
            'pendingTransfers' => $q('SELECT COUNT(*) FROM transfer WHERE status = ?', [TransferStatus::EN_COURS->value]),
            'unpaidPenalties' => $q('SELECT COALESCE(SUM(amount), 0) FROM penalty WHERE paid_at IS NULL'),
        ];
    }

    /**
     * Rotation par type de document et par site sur les N derniers mois.
     *
     * @return list<array{type: string, site: string, copies: int, loans: int, rotation: float}>
     */
    public function rotation(int $months = 12): array
    {
        $since = $this->clock->now()->modify("-$months months")->format('Y-m-d H:i:s');
        $rows = $this->db->fetchAllAssociative(<<<SQL
            SELECT w.type, s.name AS site, COUNT(DISTINCT c.id) AS copies, COUNT(l.id) AS loans
            FROM copy c
            JOIN edition e ON e.id = c.edition_id
            JOIN work w ON w.id = e.work_id
            JOIN site s ON s.id = c.home_site_id
            LEFT JOIN loan l ON l.copy_id = c.id AND l.loaned_at >= :since
            WHERE c.status NOT IN ('perdu', 'retire')
            GROUP BY w.type, s.name
            ORDER BY w.type, s.name
            SQL, ['since' => $since]);

        return array_map(fn (array $r) => [
            'type' => $r['type'],
            'site' => $r['site'],
            'copies' => (int) $r['copies'],
            'loans' => (int) $r['loans'],
            'rotation' => $r['copies'] > 0 ? round($r['loans'] / $r['copies'], 2) : 0.0,
        ], $rows);
    }

    /** @return list<array{id: int, title: string, type: string, publisher: ?string, loans: int, copies: int}> */
    public function mostBorrowed(int $limit = 10, int $months = 12): array
    {
        $since = $this->clock->now()->modify("-$months months")->format('Y-m-d H:i:s');

        return $this->db->fetchAllAssociative(<<<SQL
            SELECT e.id, COALESCE(e.title, w.title) AS title, w.type, e.publisher,
                   COUNT(l.id) AS loans, COUNT(DISTINCT c.id) AS copies
            FROM loan l
            JOIN copy c ON c.id = l.copy_id
            JOIN edition e ON e.id = c.edition_id
            JOIN work w ON w.id = e.work_id
            WHERE l.loaned_at >= :since
            GROUP BY e.id, title, w.type, e.publisher
            ORDER BY loans DESC
            LIMIT $limit
            SQL, ['since' => $since]);
    }

    /**
     * Éditions présentes au fonds dont aucun exemplaire n'a jamais été emprunté.
     *
     * @return list<array{id: int, title: string, type: string, publisher: ?string, copies: int, acquired: ?string}>
     */
    public function neverBorrowed(int $limit = 50): array
    {
        return $this->db->fetchAllAssociative(<<<SQL
            SELECT e.id, COALESCE(e.title, w.title) AS title, w.type, e.publisher,
                   COUNT(c.id) AS copies, MIN(c.acquired_at) AS acquired
            FROM edition e
            JOIN work w ON w.id = e.work_id
            JOIN copy c ON c.edition_id = e.id AND c.status NOT IN ('perdu', 'retire')
            WHERE NOT EXISTS (SELECT 1 FROM loan l JOIN copy c2 ON c2.id = l.copy_id WHERE c2.edition_id = e.id)
            GROUP BY e.id, title, w.type, e.publisher
            ORDER BY acquired ASC
            LIMIT $limit
            SQL);
    }

    /** Prêts par mois sur 12 mois : ['2026-01' => 123, ...]. */
    public function loansPerMonth(int $months = 12): array
    {
        $since = $this->clock->now()->modify("-$months months")->format('Y-m-01');
        $rows = $this->db->fetchAllKeyValue(
            "SELECT DATE_FORMAT(loaned_at, '%Y-%m') AS m, COUNT(*) FROM loan WHERE loaned_at >= ? GROUP BY m ORDER BY m",
            [$since]
        );

        return array_map('intval', $rows);
    }
}
