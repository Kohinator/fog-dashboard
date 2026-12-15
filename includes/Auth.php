<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';

/**
 * Přihlášení do dashboardu, CSRF ochrana a ukládání lokální konfigurace.
 */
final class Auth
{
    public static function start(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
            session_start();
        }
        if (empty($_SESSION['fog_csrf'])) {
            $_SESSION['fog_csrf'] = bin2hex(random_bytes(32));
        }
    }

    public static function needsSetup(): bool
    {
        return (string)DASHBOARD_PASSWORD_HASH === '';
    }

    public static function isLoggedIn(): bool
    {
        return !empty($_SESSION['fog_logged_in']);
    }

    public static function userName(): string
    {
        return (string)($_SESSION['fog_user_name'] ?? DASHBOARD_USER);
    }

    public static function login(string $user, string $password): bool
    {
        if (self::needsSetup()) {
            return false;
        }
        $okUser = hash_equals((string)DASHBOARD_USER, $user);
        $okPass = password_verify($password, (string)DASHBOARD_PASSWORD_HASH);
        if ($okUser && $okPass) {
            session_regenerate_id(true);
            $_SESSION['fog_logged_in'] = true;
            $_SESSION['fog_user_name'] = $user;
            return true;
        }
        return false;
    }

    public static function logout(): void
    {
        $_SESSION = [];
        session_regenerate_id(true);
    }

    public static function csrfToken(): string
    {
        return (string)($_SESSION['fog_csrf'] ?? '');
    }

    public static function checkCsrf(?string $token): bool
    {
        return is_string($token) && $token !== '' && hash_equals(self::csrfToken(), $token);
    }

    /**
     * Aktuální hodnoty konfigurace (pro zobrazení v GUI).
     *
     * @return array<string, mixed>
     */
    public static function currentConfig(): array
    {
        return [
            'USE_DEMO_DATA' => (bool)USE_DEMO_DATA,
            'FOG_URL' => (string)FOG_URL,
            'FOG_API_TOKEN' => (string)FOG_API_TOKEN,
            'FOG_USER_TOKEN' => (string)FOG_USER_TOKEN,
            'FOG_VERIFY_SSL' => (bool)FOG_VERIFY_SSL,
            'FOG_TIMEOUT' => (int)FOG_TIMEOUT,
            'DASHBOARD_USER' => (string)DASHBOARD_USER,
            'DASHBOARD_PASSWORD_HASH' => (string)DASHBOARD_PASSWORD_HASH,
        ];
    }

    /**
     * Uloží změny do config.local.php (sloučí s aktuálními hodnotami).
     *
     * @param array<string, mixed> $changes
     */
    public static function saveLocalConfig(array $changes): bool
    {
        $values = array_merge(self::currentConfig(), $changes);
        $lines = [
            '<?php',
            '// Vygenerováno FOG Dashboardem (' . gmdate('Y-m-d H:i:s') . ' UTC). Obsahuje tajné tokeny – nesdílejte.',
            '',
        ];
        foreach ($values as $key => $value) {
            $lines[] = sprintf("define('%s', %s);", $key, var_export($value, true));
        }
        $file = dirname(__DIR__) . '/config.local.php';
        $ok = file_put_contents($file, implode("\n", $lines) . "\n", LOCK_EX) !== false;
        if ($ok && function_exists('opcache_invalidate')) {
            @opcache_invalidate($file, true);
        }
        return $ok;
    }
}
