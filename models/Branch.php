<?php
class Branch extends Model
{
    protected string $table = 'Branches';
    protected array $fillable = ['code', 'name', 'address', 'phone', 'email', 'status'];

    public function findByCode(string $code): ?array
    {
        $stmt = $this->db->prepare("SELECT * FROM `Branches` WHERE `code` = :c LIMIT 1");
        $stmt->execute([':c' => $code]);
        return $stmt->fetch() ?: null;
    }
}
