<?php

namespace Registry;

/**
 * Session-backed authentication with three roles.
 *
 *   admin     — everything, including user management
 *   clinician — create and edit clinical records
 *   viewer    — read-only access to dashboards and lists
 */
final class Auth
{
    public const ROLES = ['admin', 'clinician', 'viewer'];

    private static array $config = [];

    public static function boot(array $config): void
    {
        self::$config = $config;

        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        session_name($config['session']['name']);
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'httponly' => true,
            'samesite' => 'Lax',
            'secure'   => $config['session']['secure_cookie'],
        ]);
        session_start();

        // Idle timeout.
        $lifetime = $config['session']['lifetime'];
        if (isset($_SESSION['last_active']) && time() - $_SESSION['last_active'] > $lifetime) {
            self::logout();
        }
        $_SESSION['last_active'] = time();
    }

    /**
     * Verify credentials and start an authenticated session.
     * Returns null on success, or a human-readable error message.
     */
    public static function attempt(string $username, string $password): ?string
    {
        $user = Database::one('SELECT * FROM users WHERE username = ?', [$username]);

        // Always run a hash comparison so a missing user takes the same time as a wrong password.
        $hash = $user['password_hash'] ?? '$2y$12$invalidinvalidinvalidinvalidinvalidinvalidinvalidinvalidinv';

        if ($user && $user['locked_until'] !== null && strtotime($user['locked_until']) > time()) {
            $minutes = (int) ceil((strtotime($user['locked_until']) - time()) / 60);

            return "Account temporarily locked. Try again in {$minutes} minute(s).";
        }

        if (!password_verify($password, $hash) || !$user) {
            if ($user) {
                self::registerFailure($user);
            }

            return 'Invalid username or password.';
        }

        if (password_needs_rehash($hash, PASSWORD_DEFAULT)) {
            Database::update(
                'users',
                ['password_hash' => password_hash($password, PASSWORD_DEFAULT)],
                'id',
                $user['id']
            );
        }

        Database::update('users', ['failed_logins' => 0, 'locked_until' => null], 'id', $user['id']);

        session_regenerate_id(true);
        $_SESSION['user'] = [
            'id'        => (int) $user['id'],
            'username'  => $user['username'],
            'full_name' => $user['full_name'],
            'role'      => $user['role'],
        ];
        $_SESSION['last_active'] = time();

        Audit::record('login', 'user', (int) $user['id']);

        return null;
    }

    private static function registerFailure(array $user): void
    {
        $attempts = (int) $user['failed_logins'] + 1;
        $max      = self::$config['security']['max_login_attempts'];

        $data = ['failed_logins' => $attempts];
        if ($attempts >= $max) {
            $data['locked_until'] = date(
                'Y-m-d H:i:s',
                time() + self::$config['security']['lockout_seconds']
            );
            $data['failed_logins'] = 0;
        }

        Database::update('users', $data, 'id', $user['id']);
    }

    public static function logout(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
        }
        session_destroy();
    }

    public static function user(): ?array
    {
        return $_SESSION['user'] ?? null;
    }

    public static function check(): bool
    {
        return isset($_SESSION['user']);
    }

    public static function role(): string
    {
        return $_SESSION['user']['role'] ?? 'guest';
    }

    /** Clinicians and admins may write; viewers may not. */
    public static function canEdit(): bool
    {
        return in_array(self::role(), ['admin', 'clinician'], true);
    }

    public static function isAdmin(): bool
    {
        return self::role() === 'admin';
    }

    /** Redirect to login unless authenticated. */
    public static function requireLogin(): void
    {
        if (!self::check()) {
            header('Location: ' . Support::url('login'));
            exit;
        }
    }

    /** Abort with 403 unless the user may write. */
    public static function requireEdit(): void
    {
        self::requireLogin();
        if (!self::canEdit()) {
            http_response_code(403);
            exit('403 — Your account has read-only access.');
        }
    }

    public static function requireAdmin(): void
    {
        self::requireLogin();
        if (!self::isAdmin()) {
            http_response_code(403);
            exit('403 — Administrator access required.');
        }
    }
}
