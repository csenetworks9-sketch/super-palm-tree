<?php
class AuthController
{
    private BranchUser $users;

    public function __construct() { $this->users = new BranchUser(); }

    public function login(): void
    {
        $body = json_decode(file_get_contents('php://input'), true) ?: [];
        $email    = trim($body['email'] ?? '');
        $password = $body['password'] ?? '';

        if ($email === '' || $password === '') {
            Response::error('Email and password required', 422);
        }

        $user = $this->users->verifyCredentials($email, $password);
        if (!$user) Response::error('Invalid credentials', 401);

        Auth::login($user);
        unset($user['password_hash']);
        Response::ok($user, 'Logged in');
    }

    public function logout(): void
    {
        Auth::logout();
        Response::ok(null, 'Logged out');
    }

    public function me(): void
    {
        Response::ok(Auth::require());
    }
}
