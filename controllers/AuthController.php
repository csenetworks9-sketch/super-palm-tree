<?php
class AuthController
{
    private BranchUser $users;
    private string $issuer;

    public function __construct()
    {
        $this->users = new BranchUser();
        $cfg = require __DIR__ . '/../config/app.php';
        $this->issuer = $cfg['totp_issuer'];
    }

    // ---------- Step 1: password ----------
    public function login(): void
    {
        $body = $this->jsonBody();
        $email    = trim($body['email'] ?? '');
        $password = $body['password'] ?? '';

        if ($email === '' || $password === '') {
            Response::error('Email and password required', 422);
        }

        $user = $this->users->verifyPassword($email, $password);
        if (!$user) Response::error('Invalid credentials', 401);

        // If 2FA is not enabled, log in directly.
        if ((int) $user['totp_enabled'] !== 1) {
            $this->users->touchLastLogin((int) $user['id']);
            Auth::login($user);
            Response::ok([
                'requires_2fa' => false,
                'user'         => $this->safeUser($user),
            ], 'Logged in');
        }

        // 2FA is enabled → require step 2.
        Auth::startPending2fa((int) $user['id']);
        Response::ok([
            'requires_2fa' => true,
        ], '2FA required');
    }

    // ---------- Step 2: TOTP or backup code ----------
    public function verify2fa(): void
    {
        $userId = Auth::pending2faUserId();
        if (!$userId) Response::error('No pending 2FA session', 401);

        $body = $this->jsonBody();
        $code = trim((string) ($body['code'] ?? ''));
        if ($code === '') Response::error('Code required', 422);

        $attempts = Auth::incrementPendingAttempts();
        if ($attempts > 5) {
            Auth::clearPending2fa();
            Response::error('Too many attempts. Please log in again.', 429);
        }

        // Try TOTP first, then backup code.
        $ok = $this->users->verifyTotp($userId, $code)
           || $this->users->verifyBackupCode($userId, $code);

        if (!$ok) Response::error('Invalid code', 401);

        $user = $this->users->find($userId);
        if (!$user || $user['status'] !== 'active') {
            Auth::clearPending2fa();
            Response::error('Account disabled', 403);
        }

        $this->users->touchLastLogin($userId);
        Auth::login($user);

        Response::ok([
            'requires_2fa' => false,
            'user'         => $this->safeUser($user),
        ], 'Logged in');
    }

    public function logout(): void
    {
        Auth::logout();
        Response::ok(null, 'Logged out');
    }

    public function me(): void
    {
        $u = Auth::require();
        $row = $this->users->find($u['id']);
        Response::ok($this->safeUser($row));
    }

    // ---------- 2FA management (must be logged in) ----------

    /** Step 1: generate secret, return otpauth URI for QR. NOT yet enabled. */
    public function setup2fa(): void
    {
        $u = Auth::require();

        // Re-running setup would replace the secret and switch 2FA off, so an
        // account that already has 2FA must disable it (with its password) first.
        $current = $this->users->find((int) $u['id']);
        if ($current && (int) $current['totp_enabled'] === 1) {
            Response::error('2FA is already enabled. Disable it first to set it up again.', 409);
        }

        try {
            $r = $this->users->beginTotpSetup((int) $u['id'], $this->issuer);
            $data = [
                'secret' => $r['secret'],
                'uri'    => $r['uri'],
                'qr_url' => null,
            ];
            // QR is generated on this server so the secret never leaves it.
            // (Needs `composer install`; otherwise the client can render `uri` itself.)
            if (QrCode::available()) {
                $data['qr_url'] = QrCode::pngDataUri($r['uri'], 240);   // usable directly as <img src>
            }
            Response::ok($data, 'Scan QR with your authenticator app, then confirm with a code');
        } catch (Throwable $e) {
            error_log('[2fa setup] ' . $e->getMessage());
            Response::error('Could not start 2FA setup', 400);
        }
    }

    /** Step 2: user submits 6-digit code → enable 2FA, return backup codes. */
    public function confirm2fa(): void
    {
        $u = Auth::require();
        $body = $this->jsonBody();
        $code = trim((string) ($body['code'] ?? ''));

        try {
            $r = $this->users->confirmTotpSetup((int) $u['id'], $code);
            Response::ok([
                'backup_codes' => $r['backup_codes'],
            ], '2FA enabled. Store backup codes safely — they will not be shown again.');
        } catch (InvalidArgumentException | RuntimeException $e) {
            Response::error($e->getMessage(), 422);   // "Invalid code" / "No pending TOTP setup"
        }
    }

    /** Disable 2FA (requires password re-verification). */
    public function disable2fa(): void
    {
        $u = Auth::require();
        $body = $this->jsonBody();
        $password = (string) ($body['password'] ?? '');

        if (!$this->users->disableTotp((int) $u['id'], $password)) {
            Response::error('Invalid password', 401);
        }
        Response::ok(null, '2FA disabled');
    }

    /** Regenerate backup codes (requires current TOTP code). */
    public function regenerateBackupCodes(): void
    {
        $u = Auth::require();
        $body = $this->jsonBody();
        $code = trim((string) ($body['code'] ?? ''));

        if (!$this->users->verifyTotp((int) $u['id'], $code)) {
            Response::error('Invalid 2FA code', 401);
        }
        $codes = $this->users->regenerateBackupCodes((int) $u['id']);
        Response::ok(['backup_codes' => $codes], 'New backup codes generated');
    }

    // ---------- helpers ----------

    private function jsonBody(): array
    {
        return Request::json();
    }

    private function safeUser(?array $u): array
    {
        if (!$u) return [];
        unset($u['password_hash'], $u['totp_secret'], $u['backup_codes'], $u['totp_last_used_at']);
        $u['totp_enabled'] = (int) ($u['totp_enabled'] ?? 0);
        return $u;
    }
}
