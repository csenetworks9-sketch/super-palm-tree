<?php
class BranchUser extends Model
{
    protected string $table = 'Branch_User';
    protected array $fillable = [
        'branch_id', 'name', 'phone', 'email', 'password_hash', 'role', 'status'
    ];

    public function findByEmail(string $email): ?array
    {
        $stmt = $this->db->prepare("SELECT * FROM `Branch_User` WHERE `email` = :e LIMIT 1");
        $stmt->execute([':e' => $email]);
        return $stmt->fetch() ?: null;
    }

    public function createUser(array $data): int
    {
        if (empty($data['password'])) throw new InvalidArgumentException('Password required');
        $data['password_hash'] = password_hash($data['password'], PASSWORD_DEFAULT);
        unset($data['password']);
        return $this->create($data);
    }

    public function updateUser(int $id, array $data): bool
    {
        if (!empty($data['password'])) {
            $data['password_hash'] = password_hash($data['password'], PASSWORD_DEFAULT);
        }
        unset($data['password']);
        return $this->update($id, $data);
    }

    public function verifyCredentials(string $email, string $password): ?array
    {
        $user = $this->findByEmail($email);
        if (!$user || $user['status'] !== 'active') return null;
        if (!password_verify($password, $user['password_hash'])) return null;

        $this->update((int) $user['id'], []); // no-op
        $this->db->prepare("UPDATE `Branch_User` SET `last_login` = NOW() WHERE `id` = :id")
                 ->execute([':id' => $user['id']]);
        return $user;
    }
}
