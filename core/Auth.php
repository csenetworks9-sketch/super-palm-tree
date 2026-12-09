<?php
class Auth
{
    public static function start(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start([
                'cookie_httponly' => true,
                'cookie_samesite' => 'Lax',
                'cookie_secure'   => !empty($_SERVER['HTTPS']),
                'use_strict_mode' => true,
            ]);
        }
    }

    /** Fully authenticated session (after 2FA). */
    public static function login(array $user): void
    {
        self::start();
        session_regenerate_id(true);
        $_SESSION['user'] = [
            'id'        => (int) $user['id'],
            'branch_id' => (int) $user['branch_id'],
            'name'      => $user['name'],
            'email'     => $user['email'],
            'role'      => $user['role'],
        ];
        unset($_SESSION['pending_2fa']);
    }

    /**
     * Record a pending 2FA state after password verified.
     * Session is marked authenticated ONLY after TOTP verification.
     */
    public static function startPending2fa(int $userId): void
    {
        self::start();
        session_regenerate_id(true);
        $_SESSION['pending_2fa'] = [
            'user_id' => $userId,
            'at'      => time(),
            'attempts'=> 0,
        ];
    }

    public static function pending2faUserId(): ?int
    {
        self::start();
        $p = $_SESSION['pending_2fa'] ?? null;
        if (!$p) return null;

        // 5-minute window to complete 2FA
        if (time() - $p['at'] > 300) {
            unset($_SESSION['pending_2fa']);
            return null;
        }
        return (int) $p['user_id'];
    }

    public static function incrementPendingAttempts(): int
    {
        self::start();
        if (!isset($_SESSION['pending_2fa'])) return 0;
        return ++$_SESSION['pending_2fa']['attempts'];
    }

    public static function clearPending2fa(): void
    {
        self::start();
        unset($_SESSION['pending_2fa']);
    }

    public static function user(): ?array
    {
        self::start();
        return $_SESSION['user'] ?? null;
    }

    public static function require(): array
    {
        $u = self::user();
        if (!$u) Response::error('Unauthenticated', 401);
        return $u;
    }

    public static function requireAdmin(): array
    {
        $u = self::require();
        if ($u['role'] !== 'admin') Response::error('Forbidden', 403);
        return $u;
    }

    public static function logout(): void
    {
        self::start();
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000,
                $p['path'], $p['domain'], $p['secure'], $p['httponly']);
        }
        session_destroy();
    }
}
