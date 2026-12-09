<?php
class Event extends Model
{
    protected string $table = 'Events';
    protected array $fillable = [
        'RME_CODE', 'Q', 'title', 'description', 'event_date', 'participants',
        'conducted_by', 'mode', 'initiated_by', 'cost', 'branch_id', 'status'
    ];

    public function findByRmeCode(string $code): ?array
    {
        $stmt = $this->db->prepare("SELECT * FROM `Events` WHERE `RME_CODE` = :c LIMIT 1");
        $stmt->execute([':c' => $code]);
        return $stmt->fetch() ?: null;
    }

    /**
     * List events for a branch (or all for admin) with participant count.
     */
    public function listWithCounts(?int $branchId = null, array $filters = []): array
    {
        $sql = "
            SELECT e.*, b.name AS branch_name,
                   COUNT(ed.id) AS actual_participants
            FROM `Events` e
            LEFT JOIN `Branches` b ON b.id = e.branch_id
            LEFT JOIN `EventData` ed ON ed.event_id = e.id AND ed.status = 'active'
            WHERE 1=1
        ";
        $params = [];
        if ($branchId !== null) {
            $sql .= " AND e.branch_id = :bid";
            $params[':bid'] = $branchId;
        }
        if (!empty($filters['status'])) {
            $sql .= " AND e.status = :st";
            $params[':st'] = $filters['status'];
        }
        if (!empty($filters['from'])) {
            $sql .= " AND e.event_date >= :from";
            $params[':from'] = $filters['from'];
        }
        if (!empty($filters['to'])) {
            $sql .= " AND e.event_date <= :to";
            $params[':to'] = $filters['to'];
        }
        $sql .= " GROUP BY e.id, b.name ORDER BY e.event_date DESC, e.id DESC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }
}
