<?php
class Auth
{
    public static function start(): void
    {
        if (session_status() === PHP_SESSION_NONE) session_start();
    }

    public static function login(array $user): void
    {
        self::start();
        $_SESSION['user'] = [
            'id'        => $user['id'],
            'branch_id' => $user['branch_id'],
            'name'      => $user['name'],
            'email'     => $user['email'],
            'role'      => $user['role'],
        ];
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
        session_destroy();
    }
}
