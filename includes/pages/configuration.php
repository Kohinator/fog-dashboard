<?php
declare(strict_types=1);

/** @var array<string, mixed> $data */
/** @var FogClient $fog */
$data = $data ?? [];

$sections = is_array($data['sections'] ?? null) ? $data['sections'] : [];
$install = is_array($data['installation'] ?? null) ? $data['installation'] : [];
$reviewNote = (string)($data['review_note'] ?? '');
$relatedDocs = is_array($data['related_docs'] ?? null) ? $data['related_docs'] : [];
$serverMeta = is_array($data['server_meta'] ?? null) ? $data['server_meta'] : $fog->serverMeta();
$settingsError = (string)($data['settings_error'] ?? '');
$cfg = Auth::currentConfig();
$accounts = Auth::accountList();
$isDemo = $fog->isDemoMode();
$h = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
?>
<div class="fc-page" id="configPage">
    <?php if ($isDemo): ?>
    <div class="demo-banner">
        <span class="demo-tag">DEMO DATA</span>
        <span>Dashboard je v demo režimu. Vyplňte připojení k FOG serveru níže a vypněte demo režim.</span>
        <span class="demo-time">NOT CONNECTED</span>
    </div>
    <?php endif; ?>

    <div class="page-header">
        <div>
            <h1 class="page-title">FOG configuration</h1>
            <p class="page-subtitle">Připojení dashboardu k FOG serveru a globální nastavení FOG (FOG Settings).</p>
        </div>
        <div class="header-buttons">
            <button type="button" class="btn btn-secondary" id="btnExportConfig">
                <svg width="14" height="14" viewBox="0 0 14 14" fill="none"><path d="M7 2.333v7.584m0-7.584L4.667 4.667M7 2.333l2.333 2.334M2.333 11.667h9.334" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
                <span>Export settings</span>
            </button>
            <button type="button" class="btn btn-primary" id="btnSaveConfigTop">
                <svg width="14" height="14" viewBox="0 0 14 14" fill="none"><path d="M2.5 7.5l3 3 6-6" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                <span>Save FOG settings</span>
            </button>
        </div>
    </div>

    <div class="fc-layout">
        <aside class="fc-subnav">
            <div class="fc-subnav-title">CONFIGURATION</div>
            <div class="fc-subnav-list" id="configSectionList">
                <button type="button" class="fc-subnav-item is-active" data-section="connection">Dashboard connection</button>
                <button type="button" class="fc-subnav-item" data-section="accounts">Dashboard accounts <span class="fx-count"><?= count($accounts) ?></span></button>
                <?php foreach ($sections as $sec): ?>
                    <button type="button" class="fc-subnav-item" data-section="<?= $h($sec['slug']) ?>">
                        <?= $h($sec['label']) ?> <span class="fx-count"><?= count($sec['settings']) ?></span>
                    </button>
                <?php endforeach; ?>
            </div>
        </aside>

        <div class="fc-main-col">
            <!-- Připojení dashboardu k FOG -->
            <div class="card fc-panel" data-panel="connection" id="connection">
                <div class="card-header">
                    <span class="card-title">Dashboard connection</span>
                    <span class="mono-meta"><?= $isDemo ? 'DEMO MODE' : 'LIVE MODE' ?></span>
                </div>
                <form class="fx-form-grid" id="connectionForm" autocomplete="off" onsubmit="return false;">
                    <label class="fg-field fx-span-2"><span>Adresa FOG serveru</span>
                        <input type="text" name="fog_url" value="<?= $h($cfg['FOG_URL']) ?>" placeholder="http://192.168.1.10" required>
                        <small class="fx-help">Bez <code>/fog</code> na konci, např. <code>http://192.168.1.10</code>.</small>
                    </label>
                    <label class="fg-field"><span>FOG API token</span>
                        <input type="password" name="api_token" value="" placeholder="<?= $cfg['FOG_API_TOKEN'] !== '' ? '•••••••• (uložen – prázdné = beze změny)' : 'vložte FOG_API_TOKEN' ?>">
                        <small class="fx-help">FOG Configuration → FOG Settings → API System → <code>FOG_API_TOKEN</code> (a zapněte <code>FOG_API_ENABLED</code>).</small>
                    </label>
                    <label class="fg-field"><span>User API token</span>
                        <input type="password" name="user_token" value="" placeholder="<?= $cfg['FOG_USER_TOKEN'] !== '' ? '•••••••• (uložen – prázdné = beze změny)' : 'vložte token uživatele' ?>">
                        <small class="fx-help">Users → váš uživatel → API Settings → zaškrtněte <em>User API Enabled</em> a zkopírujte token.</small>
                    </label>
                    <label class="fg-field"><span>Timeout (sekundy)</span>
                        <input type="number" name="timeout" min="2" max="60" value="<?= (int)$cfg['FOG_TIMEOUT'] ?>">
                    </label>
                    <div class="fx-checks">
                        <label class="fx-check"><input type="checkbox" name="demo" <?= $cfg['USE_DEMO_DATA'] ? 'checked' : '' ?>> <span>Demo režim (ukázková data, nic se neposílá na server)</span></label>
                        <label class="fx-check"><input type="checkbox" name="verify_ssl" <?= $cfg['FOG_VERIFY_SSL'] ? 'checked' : '' ?>> <span>Ověřovat SSL certifikát (jen pro https)</span></label>
                    </div>
                    <div class="fx-span-2 fx-btn-row">
                        <button type="button" class="btn btn-secondary" id="btnTestConnection">Otestovat připojení</button>
                        <button type="button" class="btn btn-primary" id="btnSaveConnection">Uložit připojení</button>
                    </div>
                    <div class="fx-span-2 fx-result" id="connectionResult" hidden></div>
                </form>
            </div>

            <!-- Účty pro přihlášení do dashboardu -->
            <div class="card fc-panel" data-panel="accounts" id="accounts" hidden>
                <div class="card-header">
                    <span class="card-title">Dashboard accounts</span>
                    <button type="button" class="btn btn-primary" id="btnAddAccount">Přidat účet</button>
                </div>
                <p class="fx-accounts-intro">
                    Účty pro přihlášení do tohoto dashboardu (nejsou to uživatelé FOG serveru).
                    Postup: vytvořte si vlastní účet, odhlaste se, přihlaste se jím a výchozí účet <strong>admin</strong> smažte.
                    Zapomenuté heslo: na serveru smažte soubor <code>accounts.local.php</code> – znovu pak platí admin / admin.
                </p>
                <table class="fi-table fx-accounts-table">
                    <thead><tr><th>Účet</th><th>Vytvořen</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($accounts as $acc): ?>
                        <tr>
                            <td>
                                <strong class="fg-mono"><?= $h($acc['name']) ?></strong>
                                <?php if ($acc['current']): ?><span class="fx-tag fx-tag--ok">přihlášen(a)</span><?php endif; ?>
                                <?php if ($acc['default']): ?><span class="fx-tag fx-tag--danger">výchozí heslo</span><?php endif; ?>
                            </td>
                            <td class="fg-mono"><?= $h($acc['created'] !== '' ? $acc['created'] : '—') ?></td>
                            <td>
                                <div class="fx-btn-row">
                                    <button type="button" class="btn btn-secondary" data-account-pass="<?= $h($acc['name']) ?>" data-current="<?= $acc['current'] ? '1' : '0' ?>">Změnit heslo</button>
                                    <button type="button" class="btn btn-secondary fx-text-danger" data-account-del="<?= $h($acc['name']) ?>" <?= ($acc['current'] || count($accounts) <= 1) ? 'disabled title="Přihlášený nebo poslední účet nelze smazat"' : '' ?>>Smazat</button>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Globální nastavení FOG -->
            <?php if ($settingsError !== ''): ?>
                <div class="card fc-panel" data-panel="__error" hidden>
                    <div class="fx-modal-error"><?= $h($settingsError) ?></div>
                </div>
            <?php endif; ?>
            <?php foreach ($sections as $sec): ?>
                <div class="card fc-panel" data-panel="<?= $h($sec['slug']) ?>" hidden>
                    <div class="card-header">
                        <span class="card-title"><?= $h($sec['label']) ?></span>
                        <input type="search" class="fx-settings-filter" placeholder="Filtrovat nastavení…">
                    </div>
                    <div class="fx-settings-list">
                        <?php foreach ($sec['settings'] as $st): ?>
                            <label class="fx-setting" data-search="<?= $h(strtolower($st['name'] . ' ' . $st['description'])) ?>">
                                <span class="fx-setting-name fg-mono"><?= $h($st['name']) ?></span>
                                <?php if ($st['description'] !== ''): ?><span class="fx-setting-desc"><?= $h($st['description']) ?></span><?php endif; ?>
                                <?php if (strlen($st['value']) > 80 || str_contains($st['value'], "\n")): ?>
                                    <textarea class="fc-input fg-mono fx-setting-input" rows="3" data-setting-id="<?= (int)$st['id'] ?>" data-original="<?= $h($st['value']) ?>"><?= $h($st['value']) ?></textarea>
                                <?php else: ?>
                                    <input type="<?= $st['secret'] ? 'password' : 'text' ?>" class="fc-input fg-mono fx-setting-input" data-setting-id="<?= (int)$st['id'] ?>" data-original="<?= $h($st['value']) ?>" value="<?= $h($st['value']) ?>" autocomplete="off">
                                <?php endif; ?>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endforeach; ?>

            <div class="card">
                <div class="fc-save-bar">
                    <span class="fc-unsaved-text" id="configDirtyLabel">No unsaved changes</span>
                    <div class="fx-btn-row" style="margin:0">
                        <button type="button" class="btn btn-secondary" id="btnDiscardConfig">Discard</button>
                        <button type="button" class="btn btn-primary" id="btnSaveConfigBottom">Save FOG settings</button>
                    </div>
                </div>
            </div>
        </div>

        <aside class="fc-side-col">
            <div class="card">
                <div class="card-header">
                    <span class="card-title">Installation</span>
                </div>
                <div class="fc-side-body">
                    <span class="fg-badge <?= ($install['status_badge'] ?? '') === 'Connection error' ? 'fg-badge--queued' : 'fg-badge--deploying' ?>">
                        <span class="fg-badge-dot"></span>
                        <?= $h($install['status_badge'] ?? '') ?>
                    </span>
                    <div class="fc-side-kv">
                        <div class="fc-side-row"><span>Server</span><strong class="fg-mono"><?= $h($install['server'] ?? '') ?></strong></div>
                        <div class="fc-side-row"><span>Address</span><strong class="fg-mono"><?= $h($install['address'] ?? '') ?></strong></div>
                        <div class="fc-side-row"><span>Settings</span><strong class="fg-mono"><?= (int)($data['settings_count'] ?? 0) ?></strong></div>
                    </div>
                    <div class="fc-side-foot">
                        <div><?= $h($install['snapshot_label'] ?? '') ?></div>
                        <div class="fg-mono"><?= $h($install['snapshot_time'] ?? '') ?></div>
                    </div>
                </div>
            </div>

            <div class="fi-tip-box">
                <div class="fi-tip-title">Review before applying</div>
                <div class="fi-tip-desc"><?= $h($reviewNote) ?></div>
            </div>

            <div class="card">
                <div class="card-header">
                    <span class="card-title">Related documentation</span>
                </div>
                <div class="fc-links-body">
                    <?php foreach ($relatedDocs as $docLink): ?>
                        <a href="<?= $h($docLink['url'] ?? '#') ?>" class="fc-doc-link" target="_blank" rel="noopener"><?= $h($docLink['label'] ?? '') ?> ↗</a>
                    <?php endforeach; ?>
                </div>
            </div>
        </aside>
    </div>

    <div class="tasks-footer-meta">
        <span><?= $h(($serverMeta['node'] ?? '') . ' · ' . ($serverMeta['ip'] ?? '') . ' · ' . ($serverMeta['version'] ?? '')) ?></span>
        <span><?= $h($serverMeta['label'] ?? '') ?></span>
    </div>
</div>

<script>
document.addEventListener("DOMContentLoaded", function () {
    const UI = window.FogUI;
    const dirtyLabel = document.getElementById('configDirtyLabel');
    const inputs = Array.from(document.querySelectorAll('.fx-setting-input'));
    const changed = () => inputs.filter((el) => el.value !== el.dataset.original);

    function refreshDirty() {
        const n = changed().length;
        dirtyLabel.textContent = n ? `${n} unsaved change(s)` : 'No unsaved changes';
        dirtyLabel.classList.toggle('is-dirty', n > 0);
        inputs.forEach((el) => el.classList.toggle('is-changed', el.value !== el.dataset.original));
    }
    inputs.forEach((el) => el.addEventListener('input', refreshDirty));

    // Přepínání sekcí
    function showSection(slug) {
        document.querySelectorAll('.fc-subnav-item').forEach((b) => b.classList.toggle('is-active', b.dataset.section === slug));
        document.querySelectorAll('.fc-panel').forEach((p) => { p.hidden = p.dataset.panel !== slug && !(slug !== 'connection' && p.dataset.panel === '__error'); });
    }
    document.querySelectorAll('.fc-subnav-item').forEach((btn) => btn.addEventListener('click', () => showSection(btn.dataset.section)));
    showSection('connection');

    // Filtrování nastavení
    document.querySelectorAll('.fx-settings-filter').forEach((f) => {
        f.addEventListener('input', () => {
            const q = f.value.toLowerCase();
            f.closest('.fc-panel').querySelectorAll('.fx-setting').forEach((row) => {
                row.style.display = row.dataset.search.includes(q) ? '' : 'none';
            });
        });
    });

    // Uložení FOG nastavení
    async function saveSettings() {
        const list = changed();
        if (!list.length) { UI.toast('Žádné změny k uložení.'); return; }
        const values = {};
        list.forEach((el) => { values[el.dataset.settingId] = el.value; });
        UI.confirmApi('Uložit nastavení FOG', `Zapsat <strong>${list.length}</strong> změn(y) do FOG serveru?<br><small>${list.map((el) => UI.esc(el.closest('.fx-setting').querySelector('.fx-setting-name').textContent)).join(', ')}</small>`, 'settings_save', { values }, { submitLabel: 'Uložit' });
    }
    document.getElementById('btnSaveConfigTop')?.addEventListener('click', saveSettings);
    document.getElementById('btnSaveConfigBottom')?.addEventListener('click', saveSettings);
    document.getElementById('btnDiscardConfig')?.addEventListener('click', () => {
        inputs.forEach((el) => { el.value = el.dataset.original; });
        refreshDirty();
        UI.toast('Změny zahozeny.');
    });

    // Export všech nastavení do JSON
    document.getElementById('btnExportConfig')?.addEventListener('click', () => {
        const out = {};
        document.querySelectorAll('.fc-panel[data-panel]').forEach((panel) => {
            const title = panel.querySelector('.card-title')?.textContent.trim();
            panel.querySelectorAll('.fx-setting').forEach((row) => {
                const input = row.querySelector('.fx-setting-input');
                if (!input || input.type === 'password') return;
                (out[title] = out[title] || {})[row.querySelector('.fx-setting-name').textContent.trim()] = input.dataset.original;
            });
        });
        UI.downloadFile('fog-settings-' + new Date().toISOString().slice(0, 10) + '.json', JSON.stringify(out, null, 2), 'application/json;charset=utf-8;');
    });

    // Připojení k FOG
    const form = document.getElementById('connectionForm');
    const result = document.getElementById('connectionResult');
    function formValues() {
        const fd = new FormData(form);
        return {
            fog_url: fd.get('fog_url') || '',
            api_token: fd.get('api_token') || '',
            user_token: fd.get('user_token') || '',
            timeout: Number(fd.get('timeout') || 10),
            demo: form.elements.demo.checked,
            verify_ssl: form.elements.verify_ssl.checked,
        };
    }
    function showResult(r) {
        result.hidden = false;
        result.className = 'fx-span-2 fx-result ' + (r.ok ? 'is-ok' : 'is-error');
        result.textContent = r.message || (r.ok ? 'OK' : 'Chyba');
    }
    document.getElementById('btnTestConnection')?.addEventListener('click', async (e) => {
        e.target.disabled = true;
        e.target.textContent = 'Testuji…';
        showResult(await UI.api('test_connection', formValues()));
        e.target.disabled = false;
        e.target.textContent = 'Otestovat připojení';
    });
    document.getElementById('btnSaveConnection')?.addEventListener('click', async (e) => {
        if (!form.reportValidity()) return;
        e.target.disabled = true;
        const r = await UI.api('save_connection', formValues());
        showResult(r);
        e.target.disabled = false;
        if (r.ok) setTimeout(() => location.reload(), 1200);
    });
    // Účty dashboardu
    const passFields = [
        { name: 'password', label: 'Nové heslo (min. 8 znaků)', type: 'password', required: true },
        { name: 'password2', label: 'Nové heslo znovu', type: 'password', required: true },
    ];
    document.getElementById('btnAddAccount')?.addEventListener('click', () => {
        UI.apiForm('Nový účet do dashboardu', 'account_create', [
            { name: 'name', label: 'Uživatelské jméno', type: 'text', required: true, placeholder: 'např. jnovak' },
            { name: 'password', label: 'Heslo (min. 8 znaků)', type: 'password', required: true },
            { name: 'password2', label: 'Heslo znovu', type: 'password', required: true },
        ], {}, { submitLabel: 'Vytvořit účet' });
    });
    document.querySelectorAll('[data-account-pass]').forEach((btn) => btn.addEventListener('click', () => {
        const name = btn.dataset.accountPass;
        const fields = btn.dataset.current === '1'
            ? [{ name: 'current', label: 'Současné heslo', type: 'password', required: true }, ...passFields]
            : passFields;
        UI.apiForm('Změnit heslo · ' + name, 'account_password', fields, { name }, { submitLabel: 'Změnit heslo' });
    }));
    document.querySelectorAll('[data-account-del]').forEach((btn) => btn.addEventListener('click', () => {
        const name = btn.dataset.accountDel;
        UI.confirmApi('Smazat účet', `Opravdu smazat účet <strong>${UI.esc(name)}</strong>? Tímto účtem se pak už nepůjde přihlásit.`, 'account_delete', { name }, { danger: true, submitLabel: 'Smazat účet' });
    }));

    if (location.hash === '#accounts') showSection('accounts');
    else if (location.hash === '#connection') showSection('connection');
});
</script>
