<?php
class BranchUser extends Model
{
    protected string $table = 'Branch_User';
    protected array $fillable = [
        'branch_id', 'name', 'phone', 'email', 'password_hash',
        'role', 'status',
        'totp_secret', 'totp_enabled', 'totp_confirmed_at',
        'backup_codes', 'totp_last_used_at',
    ];

    public function findByEmail(string $email): ?array
    {
        $stmt = $this->db->prepare("SELECT * FROM `Branch_User` WHERE `email` = :e LIMIT 1");
        $stmt->execute([':e' => $email]);
        return $stmt->fetch() ?: null;
    }

    public function findById(int $id): ?array
    {
        return $this->find($id);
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

    /**
     * Verify email+password ONLY. Does NOT check 2FA.
     * Returns the user row (including totp_* fields) if credentials OK.
     */
    public function verifyPassword(string $email, string $password): ?array
    {
        $user = $this->findByEmail($email);
        if (!$user || $user['status'] !== 'active') return null;
        if (!password_verify($password, $user['password_hash'])) return null;
        return $user;
    }

    public function touchLastLogin(int $id): void
    {
        $this->db->prepare("UPDATE `Branch_User` SET `last_login` = NOW() WHERE `id` = :id")
                 ->execute([':id' => $id]);
    }

    // ---------- TOTP management ----------

    /** Returns plaintext decrypted TOTP secret (or null if none). */
    public function getTotpSecret(int $id): ?string
    {
        $u = $this->find($id);
        if (!$u || empty($u['totp_secret'])) return null;
        return Crypto::decrypt($u['totp_secret']);
    }

    /**
     * Generate and store a NEW pending secret (not yet enabled).
     * Returns the plaintext secret + provisioning URI.
     */
    public function beginTotpSetup(int $id, string $issuer): array
    {
        $user   = $this->find($id);
        if (!$user) throw new RuntimeException('User not found');

        $secret = Totp::generateSecret(20);
        $this->update($id, [
            'totp_secret'       => Crypto::encrypt($secret),
            'totp_enabled'      => 0,
            'totp_confirmed_at' => null,
            'backup_codes'      => null,
        ]);

        return [
            'secret' => $secret,
            'uri'    => Totp::provisioningUri($secret, $user['email'], $issuer),
        ];
    }

    /**
     * Confirm pending setup by verifying a code. On success: enable 2FA,
     * generate backup codes, return plaintext backup codes (show once!).
     */
    public function confirmTotpSetup(int $id, string $code): array
    {
        $secret = $this->getTotpSecret($id);
        if (!$secret) throw new RuntimeException('No pending TOTP setup');

        if (!Totp::verify($secret, $code, 1)) {
            throw new InvalidArgumentException('Invalid code');
        }

        [$plain, $hashedJson] = self::generateBackupCodes(10);

        $this->update($id, [
            'totp_enabled'      => 1,
            'totp_confirmed_at' => date('Y-m-d H:i:s'),
            'backup_codes'      => $hashedJson,
            'totp_last_used_at' => null,
        ]);

        return ['backup_codes' => $plain];
    }

    /**
     * Verify a TOTP code with replay protection.
     * Returns true if valid AND not reused within the same step.
     */
    public function verifyTotp(int $id, string $code): bool
    {
        $user = $this->find($id);
        if (!$user || (int) $user['totp_enabled'] !== 1) return false;

        $secret = Crypto::decrypt($user['totp_secret'] ?? '');
        if (!$secret) return false;

        if (!Totp::verify($secret, $code, 1)) return false;

        // Replay protection: reject if same 30s window as last accepted.
        // Timestamps are stored and compared in UTC so the database's and PHP's
        // time zones can never disagree.
        $currentStep = Totp::currentStep();
        if (!empty($user['totp_last_used_at'])) {
            $lastTs = strtotime($user['totp_last_used_at'] . ' UTC');
            if ($lastTs !== false && $currentStep <= intdiv($lastTs, 30)) return false;
        }

        $this->db->prepare("
            UPDATE `Branch_User`
            SET `totp_last_used_at` = :ts
            WHERE `id` = :id
        ")->execute([':ts' => gmdate('Y-m-d H:i:s'), ':id' => $id]);

        return true;
    }

    /** Consume a single-use backup code. Returns true if valid. */
    public function verifyBackupCode(int $id, string $code): bool
    {
        $user = $this->find($id);
        if (!$user || empty($user['backup_codes'])) return false;

        $hashes = json_decode($user['backup_codes'], true);
        if (!is_array($hashes)) return false;

        $code = strtoupper(str_replace([' ', '-'], '', $code));
        $matched = false;
        foreach ($hashes as $i => $hash) {
            if (password_verify($code, $hash)) {
                unset($hashes[$i]);
                $matched = true;
                break;
            }
        }
        if (!$matched) return false;

        $this->update($id, [
            'backup_codes' => json_encode(array_values($hashes)),
        ]);
        return true;
    }

    public function regenerateBackupCodes(int $id): array
    {
        [$plain, $hashedJson] = self::generateBackupCodes(10);
        $this->update($id, ['backup_codes' => $hashedJson]);
        return $plain;
    }

    public function disableTotp(int $id, string $password): bool
    {
        $user = $this->find($id);
        if (!$user) return false;
        if (!password_verify($password, $user['password_hash'])) return false;

        $this->update($id, [
            'totp_secret'       => null,
            'totp_enabled'      => 0,
            'totp_confirmed_at' => null,
            'backup_codes'      => null,
            'totp_last_used_at' => null,
        ]);
        return true;
    }

    // ---------- internals ----------

    /** @return array{0: string[], 1: string} [plaintext_codes, hashed_json] */
    private static function generateBackupCodes(int $count): array
    {
        $plain  = [];
        $hashed = [];
        for ($i = 0; $i < $count; $i++) {
            $c = strtoupper(bin2hex(random_bytes(5)));      // 10-char hex
            $c = substr($c, 0, 5) . '-' . substr($c, 5, 5); // XXXXX-XXXXX
            $plain[]  = $c;
            $hashed[] = password_hash(str_replace('-', '', $c), PASSWORD_DEFAULT);
        }
        return [$plain, json_encode($hashed)];
    }
}
