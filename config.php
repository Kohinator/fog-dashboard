<?php
declare(strict_types=1);

/*
 * Výchozí nastavení FOG Dashboardu.
 *
 * Neupravujte prosím tento soubor ručně – připojení k FOG serveru se nastavuje
 * přímo v GUI (stránka "FOG configuration" → "Dashboard connection").
 * GUI ukládá hodnoty do souboru config.local.php, který má přednost.
 *
 * Kde vzít tokeny ve FOG:
 *   - FOG_API_TOKEN : FOG Configuration → FOG Settings → API System → FOG_API_TOKEN
 *                     (zapněte také FOG_API_ENABLED)
 *   - FOG_USER_TOKEN: Users → (váš uživatel) → API Settings → User API Token
 *                     (zaškrtněte "User API Enabled")
 */

if (is_file(__DIR__ . '/config.local.php')) {
    require_once __DIR__ . '/config.local.php';
}

if (!defined('USE_DEMO_DATA')) {
    define('USE_DEMO_DATA', true);
}
if (!defined('FOG_URL')) {
    define('FOG_URL', 'http://10.0.0.1');
}
if (!defined('FOG_API_TOKEN')) {
    define('FOG_API_TOKEN', '');
}
if (!defined('FOG_USER_TOKEN')) {
    define('FOG_USER_TOKEN', '');
}
if (!defined('FOG_VERIFY_SSL')) {
    define('FOG_VERIFY_SSL', false);
}
if (!defined('FOG_TIMEOUT')) {
    define('FOG_TIMEOUT', 10);
}
// Účty dashboardu jsou v accounts.local.php (spravují se v GUI: FOG configuration → Dashboard accounts).
// Na začátku platí výchozí účet admin / admin. Tyto dvě hodnoty slouží jen k převodu účtu ze starší verze.
if (!defined('DASHBOARD_USER')) {
    define('DASHBOARD_USER', 'admin');
}
if (!defined('DASHBOARD_PASSWORD_HASH')) {
    define('DASHBOARD_PASSWORD_HASH', '');
}
