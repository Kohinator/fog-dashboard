<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';

/**
 * Přihlášení do dashboardu, účty, CSRF ochrana a ukládání lokální konfigurace.
 *
 * Účty jsou v souboru accounts.local.php (není v gitu). Dokud neexistuje,
 * platí jen výchozí účet admin / admin. Po přihlášení si v
 * FOG configuration → Dashboard accounts vytvoříte vlastní účet a výchozí
 * admin smažete (nebo mu změníte heslo).
 *
 * Zapomenuté heslo: smažte na serveru soubor accounts.local.php – znovu pak
 * platí výchozí admin / admin.
 */
final class Auth
{
    public const DEFAULT_USER = 'admin';
    public const DEFAULT_PASSWORD = 'admin';
    public const MIN_PASSWORD = 8;

    /** @var array<string, array{hash: string, default?: bool, created?: string}>|null */
    private static ?array $accounts = null;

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

    // ------------------------------------------------------------------
    // Účty
    // ------------------------------------------------------------------

    private static function accountsFile(): string
    {
        return dirname(__DIR__) . '/accounts.local.php';
    }

    /**
     * @return array<string, array{hash: string, default?: bool, created?: string}>
     */
    public static function accounts(): array
    {
        if (self::$accounts !== null) {
            return self::$accounts;
        }
        $list = [];
        $file = self::accountsFile();
        if (is_file($file)) {
            $loaded = include $file;
            if (is_array($loaded)) {
                foreach ($loaded as $name => $acc) {
                    if (is_string($name) && is_array($acc)) {
                        $list[$name] = [
                            'hash' => (string)($acc['hash'] ?? ''),
                            'default' => !empty($acc['default']),
                            'created' => (string)($acc['created'] ?? ''),
                        ];
                    }
                }
            }
        } elseif ((string)DASHBOARD_PASSWORD_HASH !== '') {
            // Převod účtu ze starší verze dashboardu (config.local.php).
            $list[(string)DASHBOARD_USER] = ['hash' => (string)DASHBOARD_PASSWORD_HASH, 'default' => false, 'created' => ''];
            self::$accounts = $list;
            self::saveAccounts($list);
        }
        if ($list === []) {
            $list[self::DEFAULT_USER] = ['hash' => '', 'default' => true, 'created' => ''];
        }
        return self::$accounts = $list;
    }

    /**
     * @param array<string, array{hash: string, default?: bool, created?: string}> $list
     */
    private static function saveAccounts(array $list): bool
    {
        $content = "<?php\n"
            . "// Účty FOG Dashboardu (vygenerováno " . gmdate('Y-m-d H:i:s') . " UTC). Hesla jsou uložena jako hash.\n"
            . "// Zapomenuté heslo: smažte tento soubor – znovu pak platí výchozí účet admin / admin.\n"
            . 'return ' . var_export($list, true) . ";\n";
        $file = self::accountsFile();
        $ok = file_put_contents($file, $content, LOCK_EX) !== false;
        if ($ok) {
            @chmod($file, 0640);
            if (function_exists('opcache_invalidate')) {
                @opcache_invalidate($file, true);
            }
            self::$accounts = $list;
        }
        return $ok;
    }

    /** Existuje účet s výchozím heslem (admin / admin)? */
    public static function usingDefaultAccount(): bool
    {
        foreach (self::accounts() as $acc) {
            if (!empty($acc['default'])) {
                return true;
            }
        }
        return false;
    }

    /**
     * Seznam účtů pro zobrazení v GUI.
     *
     * @return list<array{name: string, created: string, default: bool, current: bool}>
     */
    public static function accountList(): array
    {
        $out = [];
        foreach (self::accounts() as $name => $acc) {
            $out[] = [
                'name' => (string)$name,
                'created' => (string)($acc['created'] ?? ''),
                'default' => !empty($acc['default']),
                'current' => self::isLoggedIn() && (string)$name === self::userName(),
            ];
        }
        return $out;
    }

    private static function checkPassword(string $name, string $password): bool
    {
        $acc = self::accounts()[$name] ?? null;
        if ($acc === null) {
            password_verify($password, '$2y$10$hY/bNkhA3KH9kgZ/hXOIL.jtF7O4dhMn2tvr5ADVeek8xOMljKxuu'); // stejná doba odezvy
            return false;
        }
        if (!empty($acc['default'])) {
            return hash_equals(self::DEFAULT_PASSWORD, $password);
        }
        return $acc['hash'] !== '' && password_verify($password, $acc['hash']);
    }

    private static function validatePassword(string $password): string
    {
        if (strlen($password) < self::MIN_PASSWORD) {
            return 'Heslo musí mít alespoň ' . self::MIN_PASSWORD . ' znaků.';
        }
        if (hash_equals(self::DEFAULT_PASSWORD, $password)) {
            return 'Zvolte jiné heslo než výchozí.';
        }
        return '';
    }

    /** @return array{ok: bool, message: string} */
    public static function createAccount(string $name, string $password, string $password2): array
    {
        $name = trim($name);
        if (!preg_match('/^[A-Za-z0-9._@-]{3,40}$/', $name)) {
            return ['ok' => false, 'message' => 'Jméno musí mít 3–40 znaků (písmena bez diakritiky, čísla, . _ - @).'];
        }
        $list = self::accounts();
        foreach (array_keys($list) as $existing) {
            if (strcasecmp((string)$existing, $name) === 0) {
                return ['ok' => false, 'message' => "Účet {$name} už existuje."];
            }
        }
        if (($err = self::validatePassword($password)) !== '') {
            return ['ok' => false, 'message' => $err];
        }
        if ($password !== $password2) {
            return ['ok' => false, 'message' => 'Hesla se neshodují.'];
        }
        $list[$name] = ['hash' => password_hash($password, PASSWORD_DEFAULT), 'default' => false, 'created' => date('Y-m-d H:i')];
        if (!self::saveAccounts($list)) {
            return ['ok' => false, 'message' => 'Nelze zapsat accounts.local.php – zkontrolujte práva k zápisu do složky dashboardu.'];
        }
        $msg = "Účet {$name} byl vytvořen.";
        if (self::usingDefaultAccount()) {
            $msg .= ' Odhlaste se, přihlaste se novým účtem a výchozí účet admin smažte.';
        }
        return ['ok' => true, 'message' => $msg];
    }

    /** @return array{ok: bool, message: string} */
    public static function deleteAccount(string $name): array
    {
        $list = self::accounts();
        if (!isset($list[$name])) {
            return ['ok' => false, 'message' => 'Účet neexistuje.'];
        }
        if ($name === self::userName()) {
            return ['ok' => false, 'message' => 'Nemůžete smazat účet, kterým jste právě přihlášen(a). Přihlaste se jiným účtem.'];
        }
        if (count($list) <= 1) {
            return ['ok' => false, 'message' => 'Poslední účet nelze smazat.'];
        }
        unset($list[$name]);
        if (!self::saveAccounts($list)) {
            return ['ok' => false, 'message' => 'Nelze zapsat accounts.local.php.'];
        }
        return ['ok' => true, 'message' => "Účet {$name} byl smazán."];
    }

    /** @return array{ok: bool, message: string} */
    public static function setPassword(string $name, string $password, string $password2, string $current = ''): array
    {
        $list = self::accounts();
        if (!isset($list[$name])) {
            return ['ok' => false, 'message' => 'Účet neexistuje.'];
        }
        if ($name === self::userName() && !self::checkPassword($name, $current)) {
            return ['ok' => false, 'message' => 'Současné heslo nesouhlasí.'];
        }
        if (($err = self::validatePassword($password)) !== '') {
            return ['ok' => false, 'message' => $err];
        }
        if ($password !== $password2) {
            return ['ok' => false, 'message' => 'Hesla se neshodují.'];
        }
        $list[$name]['hash'] = password_hash($password, PASSWORD_DEFAULT);
        $list[$name]['default'] = false;
        if (!self::saveAccounts($list)) {
            return ['ok' => false, 'message' => 'Nelze zapsat accounts.local.php.'];
        }
        if ($name === self::userName()) {
            $_SESSION['fog_sig'] = self::signature($name); // tato relace zůstává přihlášená
        }
        return ['ok' => true, 'message' => "Heslo účtu {$name} bylo změněno."];
    }

    // ------------------------------------------------------------------
    // Přihlášení
    // ------------------------------------------------------------------

    /** Otisk účtu – po změně hesla nebo smazání účtu přestanou staré relace platit. */
    private static function signature(string $name): string
    {
        $acc = self::accounts()[$name] ?? null;
        if ($acc === null) {
            return '';
        }
        return hash('sha256', $name . '|' . $acc['hash'] . '|' . (!empty($acc['default']) ? 'default' : ''));
    }

    public static function isLoggedIn(): bool
    {
        if (empty($_SESSION['fog_logged_in'])) {
            return false;
        }
        $sig = self::signature((string)($_SESSION['fog_user_name'] ?? ''));
        return $sig !== '' && hash_equals($sig, (string)($_SESSION['fog_sig'] ?? ''));
    }

    public static function userName(): string
    {
        return (string)($_SESSION['fog_user_name'] ?? '');
    }

    public static function login(string $user, string $password): bool
    {
        if (!self::checkPassword($user, $password)) {
            return false;
        }
        session_regenerate_id(true);
        $_SESSION['fog_logged_in'] = true;
        $_SESSION['fog_user_name'] = $user;
        $_SESSION['fog_sig'] = self::signature($user);
        return true;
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

    // ------------------------------------------------------------------
    // Lokální konfigurace (připojení k FOG)
    // ------------------------------------------------------------------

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
        ];
    }

    /**
     * Uloží změny do config.local.php (sloučí s aktuálními hodnotami).
     *
     * @param array<string, mixed> $changes
     */
    public static function saveLocalConfig(array $changes): bool
    {
        self::accounts(); // případný převod starého účtu proběhne dřív, než se config přepíše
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
