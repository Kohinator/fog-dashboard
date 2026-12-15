<?php
declare(strict_types=1);

/**
 * JSON endpoint pro všechna tlačítka v GUI.
 *
 * Požadavek: POST api.php, hlavička X-CSRF-Token, tělo JSON {"action": "...", ...parametry}
 * Odpověď:   {"ok": true|false, "message": "...", "data": ...}
 */

require_once __DIR__ . '/includes/Auth.php';
require_once __DIR__ . '/includes/FogClient.php';

Auth::start();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function respond(array $payload, int $code = 200): never
{
    http_response_code($code);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    respond(['ok' => false, 'message' => 'Použijte POST.'], 405);
}
if (!Auth::isLoggedIn()) {
    respond(['ok' => false, 'message' => 'Nejste přihlášen(a). Obnovte stránku a přihlaste se.'], 401);
}
if (!Auth::checkCsrf($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
    respond(['ok' => false, 'message' => 'Neplatný bezpečnostní token. Obnovte stránku (F5).'], 403);
}

$input = json_decode((string)file_get_contents('php://input'), true);
if (!is_array($input)) {
    respond(['ok' => false, 'message' => 'Neplatná data požadavku.'], 400);
}

$action = (string)($input['action'] ?? '');
$int = static fn(string $k): int => (int)($input[$k] ?? 0);
$str = static fn(string $k): string => trim((string)($input[$k] ?? ''));
$bool = static fn(string $k): bool => !empty($input[$k]) && $input[$k] !== '0' && $input[$k] !== 'false';
$ids = static function (string $k) use ($input): array {
    $v = $input[$k] ?? [];
    if (is_string($v)) {
        $v = preg_split('/[\s,]+/', $v) ?: [];
    }
    return array_values(array_filter(array_map('intval', is_array($v) ? $v : [$v])));
};

$fog = new FogClient();

try {
    $result = match ($action) {
        // --- obecné ---
        'lists' => ['ok' => true, 'message' => '', 'data' => $fog->getLists()],
        'test_connection' => (static function () use ($str, $int, $bool): array {
            $url = rtrim($str('fog_url'), '/');
            if ($url !== '' && !preg_match('#^https?://#i', $url)) {
                $url = 'http://' . $url;
            }
            $api = $str('api_token') !== '' ? $str('api_token') : (string)FOG_API_TOKEN;
            $user = $str('user_token') !== '' ? $str('user_token') : (string)FOG_USER_TOKEN;
            $client = new FogClient($url !== '' ? $url : null, $api, $user, false);
            return $client->testConnection();
        })(),
        'save_connection' => (static function () use ($str, $int, $bool): array {
            $url = rtrim($str('fog_url'), '/');
            if ($url === '') {
                return ['ok' => false, 'message' => 'Zadejte adresu FOG serveru.'];
            }
            if (!preg_match('#^https?://#i', $url)) {
                $url = 'http://' . $url;
            }
            if (!filter_var($url, FILTER_VALIDATE_URL)) {
                return ['ok' => false, 'message' => 'Neplatná adresa FOG serveru.'];
            }
            $changes = [
                'FOG_URL' => $url,
                'USE_DEMO_DATA' => $bool('demo'),
                'FOG_VERIFY_SSL' => $bool('verify_ssl'),
                'FOG_TIMEOUT' => max(2, min(60, $int('timeout') ?: 10)),
            ];
            // Prázdné pole tokenu = ponechat stávající hodnotu.
            if ($str('api_token') !== '') {
                $changes['FOG_API_TOKEN'] = $str('api_token');
            }
            if ($str('user_token') !== '') {
                $changes['FOG_USER_TOKEN'] = $str('user_token');
            }
            if (!Auth::saveLocalConfig($changes)) {
                return ['ok' => false, 'message' => 'Nelze zapsat config.local.php – zkontrolujte práva k zápisu do složky dashboardu.'];
            }
            return ['ok' => true, 'message' => 'Připojení uloženo.' . ($changes['USE_DEMO_DATA'] ? ' Demo režim je zapnutý.' : ' Dashboard teď používá živá data z FOG.')];
        })(),
        'change_password' => (static function () use ($input): array {
            $current = (string)($input['current'] ?? '');
            $new = (string)($input['password'] ?? '');
            if (!password_verify($current, (string)DASHBOARD_PASSWORD_HASH)) {
                return ['ok' => false, 'message' => 'Současné heslo nesouhlasí.'];
            }
            if (strlen($new) < 8) {
                return ['ok' => false, 'message' => 'Nové heslo musí mít alespoň 8 znaků.'];
            }
            $ok = Auth::saveLocalConfig(['DASHBOARD_PASSWORD_HASH' => password_hash($new, PASSWORD_DEFAULT)]);
            return $ok ? ['ok' => true, 'message' => 'Heslo do dashboardu bylo změněno.'] : ['ok' => false, 'message' => 'Nelze zapsat config.local.php.'];
        })(),

        // --- hosty ---
        'host_create' => $fog->createHost($str('name'), $str('mac'), $int('image_id'), $int('group_id'), $str('description')),
        'host_update' => $fog->updateHost($int('id'), array_filter([
            'name' => $input['name'] ?? null,
            'ip' => $input['ip'] ?? null,
            'description' => $input['description'] ?? null,
            'imageID' => isset($input['image_id']) && $input['image_id'] !== '' ? (int)$input['image_id'] : null,
            'mac' => $input['mac'] ?? null,
        ], static fn($v): bool => $v !== null)),
        'host_delete' => $fog->deleteHost($int('id')),
        'host_deploy' => $fog->imageTaskForHost($int('id'), $int('image_id'), 'deploy', $bool('wol'), $bool('shutdown')),
        'host_capture' => $fog->imageTaskForHost($int('id'), $int('image_id'), 'capture', $bool('wol'), $bool('shutdown')),
        'host_wol' => $fog->hostTask($int('id'), FogClient::TASK_WAKEUP),
        'host_inventory' => $fog->hostTask($int('id'), FogClient::TASK_INVENTORY, ['wol' => 1]),
        'host_snapins' => $fog->hostTask($int('id'), FogClient::TASK_ALL_SNAPINS, ['deploySnapins' => -1]),
        'hosts_bulk' => match ($str('op')) {
            'deploy' => $fog->bulkHostTask($ids('ids'), FogClient::TASK_DEPLOY, $int('image_id')),
            'wol' => $fog->bulkHostTask($ids('ids'), FogClient::TASK_WAKEUP),
            'inventory' => $fog->bulkHostTask($ids('ids'), FogClient::TASK_INVENTORY),
            'group' => $fog->assignHostsToGroup($ids('ids'), $int('group_id')),
            'delete' => (static function () use ($fog, $ids): array {
                $n = 0;
                $err = '';
                foreach ($ids('ids') as $id) {
                    $r = $fog->deleteHost($id);
                    $r['ok'] ? $n++ : $err = $r['message'];
                }
                return ['ok' => $err === '', 'message' => "Smazáno {$n} hostů." . ($err !== '' ? " Chyba: {$err}" : '')];
            })(),
            default => ['ok' => false, 'message' => 'Neznámá hromadná akce.'],
        },
        'hosts_import' => (static function () use ($fog, $input): array {
            $csv = (string)($input['csv'] ?? '');
            $groupId = (int)($input['group_id'] ?? 0);
            $imageId = (int)($input['image_id'] ?? 0);
            $ok = 0;
            $errors = [];
            foreach (preg_split('/\r\n|\r|\n/', $csv) ?: [] as $lineNo => $line) {
                $line = trim($line);
                if ($line === '' || str_starts_with($line, '#')) {
                    continue;
                }
                $cols = str_getcsv(str_replace(';', ',', $line));
                // Podporováno: "MAC,název" (formát exportu FOG) i "název,MAC"
                [$a, $b] = [trim($cols[0] ?? ''), trim($cols[1] ?? '')];
                $macFirst = (bool)preg_match('/^([0-9a-f]{2}[:-]){5}[0-9a-f]{2}$/i', $a);
                if (!$macFirst && strtolower($a) === 'mac') {
                    continue; // hlavička
                }
                [$mac, $name] = $macFirst ? [$a, $b] : [$b, $a];
                $r = $fog->createHost($name, $mac, $imageId, $groupId, trim($cols[2] ?? ''));
                $r['ok'] ? $ok++ : $errors[] = 'řádek ' . ($lineNo + 1) . ': ' . $r['message'];
            }
            return [
                'ok' => $ok > 0 || $errors === [],
                'message' => "Importováno {$ok} hostů." . ($errors ? ' Chyby (' . count($errors) . '): ' . implode(' | ', array_slice($errors, 0, 3)) : ''),
            ];
        })(),

        // --- skupiny ---
        'group_create' => $fog->createGroup($str('name'), $str('description')),
        'group_update' => $fog->updateGroup($int('id'), $str('name'), $str('description')),
        'group_delete' => $fog->deleteGroup($int('id')),
        'group_deploy' => $fog->deployGroup($int('id'), $int('image_id'), $str('mode') === 'multicast'),
        'group_wol' => $fog->groupTask($int('id'), FogClient::TASK_WAKEUP),
        'group_set_image' => $fog->setGroupImage($int('id'), $int('image_id')),
        'group_add_hosts' => $fog->assignHostsToGroup($ids('host_ids'), $int('id')),
        'group_remove_host' => $fog->removeHostFromGroup($int('host_id'), $int('id')),

        // --- image ---
        'image_create' => $fog->createImage($str('name'), $int('os_id') ?: 9, $int('type_id') ?: 1, $str('description'), $int('storagegroup_id') ?: 1),
        'image_update' => $fog->updateImage($int('id'), [
            'name' => $str('name'),
            'description' => $input['description'] ?? null,
            'osID' => $input['os_id'] ?? '',
            'imageTypeID' => $input['type_id'] ?? '',
            'isEnabled' => isset($input['enabled']) ? ($bool('enabled') ? 1 : 0) : '',
        ]),
        'image_delete' => $fog->deleteImage($int('id')),
        'image_deploy' => $fog->triggerImageTask($int('id'), 'deploy', $int('host_id'), $int('group_id')),
        'image_capture' => $fog->triggerImageTask($int('id'), 'capture', $int('host_id')),

        // --- úlohy ---
        'task_cancel' => $fog->cancelTask($int('id')),
        'task_create' => (static function () use ($fog, $str, $int): array {
            $type = $str('type');
            $hostId = $int('host_id');
            $groupId = $int('group_id');
            $imageId = $int('image_id');
            if ($groupId > 0 && $hostId === 0) {
                return match ($type) {
                    'deploy' => $fog->deployGroup($groupId, $imageId),
                    'multicast' => $fog->deployGroup($groupId, $imageId, true),
                    'wol' => $fog->groupTask($groupId, FogClient::TASK_WAKEUP),
                    'inventory' => $fog->groupTask($groupId, FogClient::TASK_INVENTORY),
                    'snapins' => $fog->groupTask($groupId, FogClient::TASK_ALL_SNAPINS),
                    default => ['ok' => false, 'message' => 'Tuto operaci nelze spustit pro skupinu (capture jen pro jednoho hosta).'],
                };
            }
            return match ($type) {
                'deploy' => $fog->imageTaskForHost($hostId, $imageId, 'deploy'),
                'capture' => $fog->imageTaskForHost($hostId, $imageId, 'capture'),
                'wol' => $fog->hostTask($hostId, FogClient::TASK_WAKEUP),
                'inventory' => $fog->hostTask($hostId, FogClient::TASK_INVENTORY, ['wol' => 1]),
                'snapins' => $fog->hostTask($hostId, FogClient::TASK_ALL_SNAPINS, ['deploySnapins' => -1, 'wol' => 1]),
                default => ['ok' => false, 'message' => 'Neznámý typ úlohy.'],
            };
        })(),

        // --- snapiny ---
        'snapin_save' => $fog->saveSnapin($int('id'), $input),
        'snapin_delete' => $fog->deleteSnapin($int('id')),
        'snapin_assign' => $fog->assignSnapin($int('id'), $ids('host_ids'), $int('group_id'), $bool('deploy_now')),

        // --- tiskárny ---
        'printer_save' => $fog->savePrinter($int('id'), $input),
        'printer_delete' => $fog->deletePrinter($int('id')),
        'printer_assign' => $fog->assignPrinter($int('id'), $ids('host_ids'), $int('group_id'), $bool('is_default')),

        // --- uživatelé ---
        'user_save' => $fog->saveUser($int('id'), $input),
        'user_delete' => $fog->deleteUser($int('id')),
        'user_history' => ['ok' => true, 'message' => '', 'data' => $fog->getHistory($str('user'), 100)],

        // --- storage ---
        'storagenode_save' => $fog->saveStorageNode($int('id'), $input),
        'storagenode_delete' => $fog->deleteStorageNode($int('id')),

        // --- nastavení FOG ---
        'settings_save' => $fog->saveSettings(is_array($input['values'] ?? null) ? $input['values'] : []),

        default => ['ok' => false, 'message' => 'Neznámá akce: ' . $action],
    };
} catch (Throwable $e) {
    respond(['ok' => false, 'message' => 'Chyba serveru: ' . $e->getMessage()], 500);
}

respond($result);
