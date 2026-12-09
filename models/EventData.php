<?php
class EventData extends Model
{
    protected string $table = 'EventData';
    protected array $fillable = [
        'event_id', 'NIC', 'TITLE', 'CLIENT_NAME', 'SURNAME', 'OCCUPATION',
        'PHONE_NO', 'ADDRESS1', 'ADDRESS2', 'ADDRESS3', 'TOWN', 'COUNTRY',
        'EMAIL', 'status'
    ];

    /**
     * Register a participant. If NIC given, upserts NIC_DATA first (in same transaction).
     */
    public function registerParticipant(int $eventId, array $data): int
    {
        $this->beginTransaction();
        try {
            if (!empty($data['NIC'])) {
                (new NicData())->upsertFromNic($data['NIC']);
            }
            $data['event_id'] = $eventId;
            $data['status']   = $data['status'] ?? 'active';
            $id = $this->create($data);
            $this->commit();
            return $id;
        } catch (Throwable $e) {
            $this->rollBack();
            throw $e;
        }
    }

    public function listByEvent(int $eventId, bool $includeRemoved = false): array
    {
        $sql = "
            SELECT ed.*, nd.B_Day, nd.Gender,
                   TIMESTAMPDIFF(YEAR, nd.B_Day, CURDATE()) AS age
            FROM `EventData` ed
            LEFT JOIN `NIC_DATA` nd ON nd.NIC = ed.NIC
            WHERE ed.event_id = :eid
        ";
        if (!$includeRemoved) $sql .= " AND ed.status = 'active'";
        $sql .= " ORDER BY ed.id";

        $stmt = $this->db->prepare($sql);
        $stmt->execute([':eid' => $eventId]);
        return $stmt->fetchAll();
    }

    /**
     * Participation history for one NIC. Pass $branchId to limit it to one branch.
     */
    public function listByCustomer(string $nic, ?int $branchId = null): array
    {
        $sql = "
            SELECT ed.*, e.title, e.event_date, e.RME_CODE, b.name AS branch_name
            FROM `EventData` ed
            JOIN `Events` e ON e.id = ed.event_id
            JOIN `Branches` b ON b.id = e.branch_id
            WHERE ed.NIC = :n
        ";
        $params = [':n' => $nic];
        if ($branchId !== null) {
            $sql .= " AND e.branch_id = :bid";
            $params[':bid'] = $branchId;
        }
        $sql .= " ORDER BY e.event_date DESC, ed.id DESC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Update a participant. If the NIC changes, NIC_DATA is upserted in the same transaction.
     * The event a participant belongs to can never be changed here.
     */
    public function updateParticipant(int $id, array $data): bool
    {
        unset($data['id'], $data['event_id']);

        $this->beginTransaction();
        try {
            if (!empty($data['NIC'])) {
                (new NicData())->upsertFromNic($data['NIC']);
            }
            $ok = $this->update($id, $data);
            $this->commit();
            return $ok;
        } catch (Throwable $e) {
            $this->rollBack();
            throw $e;
        }
    }

    public function softRemove(int $id): bool
    {
        return $this->update($id, ['status' => 'removed']);
    }

    public function restore(int $id): bool
    {
        return $this->update($id, ['status' => 'active']);
    }
}
