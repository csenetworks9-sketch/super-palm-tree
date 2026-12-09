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

    public function listByCustomer(string $nic): array
    {
        $stmt = $this->db->prepare("
            SELECT ed.*, e.title, e.event_date, e.RME_CODE, b.name AS branch_name
            FROM `EventData` ed
            JOIN `Events` e ON e.id = ed.event_id
            JOIN `Branches` b ON b.id = e.branch_id
            WHERE ed.NIC = :n
            ORDER BY e.event_date DESC
        ");
        $stmt->execute([':n' => $nic]);
        return $stmt->fetchAll();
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
