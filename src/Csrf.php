<?php

namespace Registry;

/**
 * Per-session CSRF token. Every state-changing POST must carry it.
 */
final class Csrf
{
    public static function token(): string
    {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }

        return $_SESSION['csrf_token'];
    }

    public static function field(): string
    {
        return '<input type="hidden" name="csrf_token" value="' . Support::e(self::token()) . '">';
    }

    public static function verify(): void
    {
        $submitted = $_POST['csrf_token'] ?? '';
        if (!is_string($submitted) || !hash_equals(self::token(), $submitted)) {
            http_response_code(419);
            exit('419 — Session expired or invalid request token. Go back and try again.');
        }
    }
}
