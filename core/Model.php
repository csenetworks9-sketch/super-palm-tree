<?php
abstract class Model
{
    protected PDO $db;
    protected string $table = '';
    protected string $primaryKey = 'id';
    protected array $fillable = [];

    public function __construct()
    {
        $this->db = Database::pdo();
    }

    public function find(int|string $id): ?array
    {
        $stmt = $this->db->prepare("SELECT * FROM `{$this->table}` WHERE `{$this->primaryKey}` = :id LIMIT 1");
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function all(array $where = [], ?string $orderBy = null, int $limit = 100, int $offset = 0): array
    {
        [$clause, $params] = $this->buildWhere($where);
        $sql = "SELECT * FROM `{$this->table}` {$clause}";
        if ($orderBy) $sql .= " ORDER BY {$orderBy}";
        $sql .= " LIMIT :limit OFFSET :offset";

        $stmt = $this->db->prepare($sql);
        foreach ($params as $k => $v) $stmt->bindValue($k, $v);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function create(array $data): int
    {
        $data = $this->filterFillable($data);
        $cols = array_keys($data);
        $placeholders = array_map(fn($c) => ':' . $c, $cols);

        $sql = "INSERT INTO `{$this->table}` (`" . implode('`,`', $cols) . "`) VALUES (" . implode(',', $placeholders) . ")";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($data);
        return (int) $this->db->lastInsertId();
    }

    public function update(int|string $id, array $data): bool
    {
        $data = $this->filterFillable($data);
        if (empty($data)) return false;

        $sets = [];
        foreach (array_keys($data) as $c) $sets[] = "`{$c}` = :{$c}";
        $sql = "UPDATE `{$this->table}` SET " . implode(',', $sets) . " WHERE `{$this->primaryKey}` = :__id";

        $stmt = $this->db->prepare($sql);
        $data['__id'] = $id;
        return $stmt->execute($data);
    }

    public function delete(int|string $id): bool
    {
        $stmt = $this->db->prepare("DELETE FROM `{$this->table}` WHERE `{$this->primaryKey}` = :id");
        return $stmt->execute([':id' => $id]);
    }

    // ---- helpers ----
    protected function filterFillable(array $data): array
    {
        if (empty($this->fillable)) return $data;
        return array_intersect_key($data, array_flip($this->fillable));
    }

    protected function buildWhere(array $where): array
    {
        if (empty($where)) return ['', []];
        $parts = [];
        $params = [];
        foreach ($where as $col => $val) {
            $safeCol = preg_replace('/[^a-zA-Z0-9_]/', '', $col);
            if (is_null($val)) {
                $parts[] = "`{$safeCol}` IS NULL";
            } elseif (is_array($val)) {
                $in = [];
                foreach ($val as $i => $v) {
                    $key = ":w_{$safeCol}_{$i}";
                    $in[] = $key;
                    $params[$key] = $v;
                }
                $parts[] = "`{$safeCol}` IN (" . implode(',', $in) . ")";
            } else {
                $key = ":w_{$safeCol}";
                $parts[] = "`{$safeCol}` = {$key}";
                $params[$key] = $val;
            }
        }
        return ['WHERE ' . implode(' AND ', $parts), $params];
    }

    public function beginTransaction() { return $this->db->beginTransaction(); }
    public function commit()           { return $this->db->commit(); }
    public function rollBack()         { return $this->db->rollBack(); }
}
