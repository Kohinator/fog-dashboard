<?php
declare(strict_types=1);

/** @var array<string, mixed> $data */
$data = $data ?? [];

$banner = is_array($data['demo_banner'] ?? null) ? $data['demo_banner'] : [
    'badge' => 'DEMO DATA',
    'text' => 'Illustrative environment. No live server is connected.',
    'meta' => 'SNAPSHOT · 24 OCT 2026, 14:32 UTC',
];
$sections = is_array($data['sections'] ?? null) ? $data['sections'] : [];
$identity = is_array($data['server_identity'] ?? null) ? $data['server_identity'] : [];
$imaging = is_array($data['imaging_defaults'] ?? null) ? $data['imaging_defaults'] : [];
$install = is_array($data['installation'] ?? null) ? $data['installation'] : [];
$reviewNote = (string)($data['review_note'] ?? 'These are illustrative settings.');
$relatedDocs = is_array($data['related_docs'] ?? null) ? $data['related_docs'] : [];
$serverMeta = is_array($data['server_meta'] ?? null) ? $data['server_meta'] : [
    'node' => 'fog-primary',
    'ip' => '10.0.0.1',
    'version' => 'v1.5.10',
    'label' => 'ILLUSTRATIVE SNAPSHOT · NOT CONNECTED',
];
?>
<div class="fc-page" id="configPage">
    <div class="demo-banner">
        <span class="demo-tag"><?= htmlspecialchars((string)$banner['badge'], ENT_QUOTES, 'UTF-8') ?></span>
        <span><?= htmlspecialchars((string)$banner['text'], ENT_QUOTES, 'UTF-8') ?></span>
        <span class="demo-time"><?= htmlspecialchars((string)$banner['meta'], ENT_QUOTES, 'UTF-8') ?></span>
    </div>

    <div class="page-header">
        <div>
            <h1 class="page-title">FOG configuration</h1>
            <p class="page-subtitle">Server identity, boot defaults and imaging behavior for this FOG installation.</p>
        </div>
        <div class="header-buttons">
            <button type="button" class="btn btn-secondary" id="btnExportConfig">
                <svg width="14" height="14" viewBox="0 0 14 14" fill="none"><path d="M7 2.333v7.584m0-7.584L4.667 4.667M7 2.333l2.333 2.334M2.333 11.667h9.334" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
                <span>Export settings</span>
            </button>
            <button type="button" class="btn btn-primary" id="btnSaveConfigTop">
                <svg width="14" height="14" viewBox="0 0 14 14" fill="none"><path d="M2.5 7.5l3 3 6-6" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                <span>Save settings</span>
            </button>
        </div>
    </div>

    <div class="fc-feedback" id="configFeedback" hidden></div>

    <div class="fc-layout">
        <aside class="fc-subnav">
            <div class="fc-subnav-title">CONFIGURATION</div>
            <div class="fc-subnav-list" id="configSectionList">
                <?php foreach ($sections as $idx => $sec): ?>
                    <button type="button" class="fc-subnav-item <?= $idx === 0 ? 'is-active' : '' ?>" data-section="<?= htmlspecialchars((string)($sec['slug'] ?? 'general'), ENT_QUOTES, 'UTF-8') ?>">
                        <?= htmlspecialchars((string)($sec['label'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                    </button>
                <?php endforeach; ?>
            </div>
            <div class="fc-subnav-foot">
                <div class="fg-mono">FOG v1.5.10</div>
                <div>Local server settings</div>
            </div>
        </aside>

        <div class="fc-main-col">
            <div class="card">
                <div class="card-header">
                    <span class="card-title">Server identity</span>
                    <span class="mono-meta" id="configActiveSectionLabel">General settings</span>
                </div>
                <div class="fc-form-body">
                    <div class="fc-two-col">
                        <div class="fc-field">
                            <label class="fc-label" for="cfgHostname">Server hostname</label>
                            <input type="text" class="fc-input fg-mono" id="cfgHostname" value="<?= htmlspecialchars((string)($identity['hostname'] ?? 'fog-primary'), ENT_QUOTES, 'UTF-8') ?>">
                            <span class="fc-hint">Name used in the console and logs.</span>
                        </div>
                        <div class="fc-field">
                            <label class="fc-label" for="cfgIpv4">Server IPv4 address</label>
                            <input type="text" class="fc-input fg-mono" id="cfgIpv4" value="<?= htmlspecialchars((string)($identity['ipv4'] ?? '10.0.0.1'), ENT_QUOTES, 'UTF-8') ?>">
                            <span class="fc-hint">FOG_WEB_HOST and imaging services.</span>
                        </div>
                    </div>

                    <div class="fc-two-col">
                        <div class="fc-field">
                            <label class="fc-label" for="cfgWebRoot">Web root</label>
                            <input type="text" class="fc-input fg-mono" id="cfgWebRoot" value="<?= htmlspecialchars((string)($identity['web_root'] ?? '/fog/'), ENT_QUOTES, 'UTF-8') ?>">
                        </div>
                        <div class="fc-field">
                            <label class="fc-label" for="cfgProtocol">Web protocol</label>
                            <select class="fc-select fg-mono" id="cfgProtocol">
                                <option value="HTTP · port 80" selected><?= htmlspecialchars((string)($identity['web_protocol'] ?? 'HTTP · port 80'), ENT_QUOTES, 'UTF-8') ?></option>
                                <option value="HTTPS · port 443">HTTPS · port 443</option>
                            </select>
                        </div>
                    </div>

                    <div class="fc-two-col">
                        <div class="fc-field">
                            <label class="fc-label" for="cfgTimezone">Time zone</label>
                            <select class="fc-select fg-mono" id="cfgTimezone">
                                <option value="UTC" selected><?= htmlspecialchars((string)($identity['timezone'] ?? 'UTC'), ENT_QUOTES, 'UTF-8') ?></option>
                                <option value="Europe/Prague">Europe/Prague</option>
                            </select>
                        </div>
                        <div class="fc-field">
                            <label class="fc-label" for="cfgStorageGroup">Default storage group</label>
                            <select class="fc-select fg-mono" id="cfgStorageGroup">
                                <option value="default" selected><?= htmlspecialchars((string)($identity['default_storage_group'] ?? 'default'), ENT_QUOTES, 'UTF-8') ?></option>
                                <option value="lab-b">lab-b</option>
                            </select>
                        </div>
                    </div>

                    <div class="fc-inline-note">Changing the server address also requires DHCP, TFTP and storage node configuration updates.</div>
                </div>
            </div>

            <div class="card">
                <div class="card-header">
                    <span class="card-title">Imaging &amp; boot defaults</span>
                    <span class="mono-meta">FOG settings</span>
                </div>
                <div class="fc-form-body">
                    <div class="fc-two-col">
                        <div class="fc-field">
                            <label class="fc-label" for="cfgKernel">Kernel</label>
                            <input type="text" class="fc-input fg-mono" id="cfgKernel" value="<?= htmlspecialchars((string)($imaging['kernel'] ?? 'bzImage'), ENT_QUOTES, 'UTF-8') ?>">
                            <span class="fc-hint">64-bit FOG Linux kernel.</span>
                        </div>
                        <div class="fc-field">
                            <label class="fc-label" for="cfgInitImage">Init image</label>
                            <input type="text" class="fc-input fg-mono" id="cfgInitImage" value="<?= htmlspecialchars((string)($imaging['init_image'] ?? 'init.xz'), ENT_QUOTES, 'UTF-8') ?>">
                            <span class="fc-hint">FOS imaging environment.</span>
                        </div>
                    </div>

                    <div class="fc-two-col">
                        <div class="fc-field">
                            <label class="fc-label" for="cfgCompression">Compression</label>
                            <select class="fc-select fg-mono" id="cfgCompression">
                                <option value="zstd · level 6" selected><?= htmlspecialchars((string)($imaging['compression'] ?? 'zstd · level 6'), ENT_QUOTES, 'UTF-8') ?></option>
                                <option value="zstd · level 11">zstd · level 11</option>
                                <option value="gzip · level 5">gzip · level 5</option>
                            </select>
                        </div>
                        <div class="fc-field">
                            <label class="fc-label" for="cfgPxeTimeout">PXE menu timeout</label>
                            <input type="text" class="fc-input fg-mono" id="cfgPxeTimeout" value="<?= htmlspecialchars((string)($imaging['pxe_timeout'] ?? '3 seconds'), ENT_QUOTES, 'UTF-8') ?>">
                        </div>
                    </div>

                    <div class="fc-toggle-list">
                        <div class="fc-toggle-row">
                            <div>
                                <div class="fc-toggle-title">Enable host registration</div>
                                <div class="fc-hint">Allow new hosts to register from the PXE menu.</div>
                            </div>
                            <label class="fc-switch">
                                <input type="checkbox" class="fc-cfg-control" id="cfgHostReg" <?= !empty($imaging['enable_host_reg']) ? 'checked' : '' ?>>
                                <span class="fc-slider"></span>
                            </label>
                        </div>
                        <div class="fc-toggle-row">
                            <div>
                                <div class="fc-toggle-title">Wake on LAN before scheduled tasks</div>
                                <div class="fc-hint">Send a magic packet when a scheduled deployment starts.</div>
                            </div>
                            <label class="fc-switch">
                                <input type="checkbox" class="fc-cfg-control" id="cfgWol" <?= !empty($imaging['wake_on_lan']) ? 'checked' : '' ?>>
                                <span class="fc-slider"></span>
                            </label>
                        </div>
                        <div class="fc-toggle-row">
                            <div>
                                <div class="fc-toggle-title">Require confirmation for quick deployment</div>
                                <div class="fc-hint">Show a confirmation before starting an interactive deploy.</div>
                            </div>
                            <label class="fc-switch">
                                <input type="checkbox" class="fc-cfg-control" id="cfgConfirm" <?= !empty($imaging['require_confirm']) ? 'checked' : '' ?>>
                                <span class="fc-slider"></span>
                            </label>
                        </div>
                    </div>
                </div>

                <div class="fc-save-bar">
                    <span class="fc-unsaved-text" id="configDirtyLabel">No unsaved changes</span>
                    <div class="header-buttons">
                        <button type="button" class="btn btn-secondary" id="btnDiscardConfig">Discard</button>
                        <button type="button" class="btn btn-primary" id="btnSaveConfigBottom">Save settings</button>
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
                    <span class="fg-badge fg-badge--deploying">
                        <span class="fg-badge-dot"></span>
                        <?= htmlspecialchars((string)($install['status_badge'] ?? 'Demo environment'), ENT_QUOTES, 'UTF-8') ?>
                    </span>
                    <div class="fc-side-kv">
                        <div class="fc-side-row"><span>Version</span><strong class="fg-mono"><?= htmlspecialchars((string)($install['version'] ?? 'v1.5.10'), ENT_QUOTES, 'UTF-8') ?></strong></div>
                        <div class="fc-side-row"><span>Server</span><strong class="fg-mono"><?= htmlspecialchars((string)($install['server'] ?? 'fog-primary'), ENT_QUOTES, 'UTF-8') ?></strong></div>
                        <div class="fc-side-row"><span>Address</span><strong class="fg-mono"><?= htmlspecialchars((string)($install['address'] ?? '10.0.0.1'), ENT_QUOTES, 'UTF-8') ?></strong></div>
                        <div class="fc-side-row"><span>Node role</span><strong><?= htmlspecialchars((string)($install['node_role'] ?? 'Master'), ENT_QUOTES, 'UTF-8') ?></strong></div>
                    </div>
                    <div class="fc-side-foot">
                        <div><?= htmlspecialchars((string)($install['snapshot_label'] ?? 'Snapshot'), ENT_QUOTES, 'UTF-8') ?></div>
                        <div class="fg-mono"><?= htmlspecialchars((string)($install['snapshot_time'] ?? '24 Oct 2026 · 14:32 UTC'), ENT_QUOTES, 'UTF-8') ?></div>
                    </div>
                </div>
            </div>

            <div class="fi-tip-box">
                <div class="fi-tip-title">Review before applying</div>
                <div class="fi-tip-desc"><?= htmlspecialchars($reviewNote, ENT_QUOTES, 'UTF-8') ?></div>
            </div>

            <div class="card">
                <div class="card-header">
                    <span class="card-title">Related documentation</span>
                </div>
                <div class="fc-links-body">
                    <?php foreach ($relatedDocs as $docLink): ?>
                        <a href="<?= htmlspecialchars((string)($docLink['url'] ?? '?page=documentation'), ENT_QUOTES, 'UTF-8') ?>" class="fc-doc-link">
                            <?= htmlspecialchars((string)($docLink['label'] ?? ''), ENT_QUOTES, 'UTF-8') ?> ↗
                        </a>
                    <?php endforeach; ?>
                    <div class="fc-links-foot">Keep a configuration export before changing network or boot settings.</div>
                </div>
            </div>
        </aside>
    </div>

    <div class="tasks-footer-meta">
        <span><?= htmlspecialchars((string)($serverMeta['node'] ?? 'fog-primary'), ENT_QUOTES, 'UTF-8') ?> · <?= htmlspecialchars((string)($serverMeta['ip'] ?? '10.0.0.1'), ENT_QUOTES, 'UTF-8') ?> · <?= htmlspecialchars((string)($serverMeta['version'] ?? 'v1.5.10'), ENT_QUOTES, 'UTF-8') ?></span>
        <span><?= htmlspecialchars((string)($serverMeta['label'] ?? 'ILLUSTRATIVE SNAPSHOT · NOT CONNECTED'), ENT_QUOTES, 'UTF-8') ?></span>
    </div>
</div>

<script>
(function() {
    const dirtyLabel = document.getElementById('configDirtyLabel');
    const feedback = document.getElementById('configFeedback');
    const sectionLabel = document.getElementById('configActiveSectionLabel');
    const controls = document.querySelectorAll('#configPage input, #configPage select');

    function showNotice(msg) {
        if (!feedback) return;
        feedback.hidden = false;
        feedback.textContent = msg;
    }

    function markDirty() {
        if (dirtyLabel) dirtyLabel.textContent = 'Unsaved changes';
    }

    controls.forEach((ctrl) => {
        ctrl.addEventListener('change', markDirty);
        if (ctrl.tagName === 'INPUT' && ctrl.type === 'text') {
            ctrl.addEventListener('input', markDirty);
        }
    });

    document.querySelectorAll('.fc-subnav-item').forEach((btn) => {
        btn.addEventListener('click', () => {
            document.querySelectorAll('.fc-subnav-item').forEach((b) => b.classList.remove('is-active'));
            btn.classList.add('is-active');
            if (sectionLabel) sectionLabel.textContent = btn.textContent.trim();
        });
    });

    function saveSettings() {
        if (dirtyLabel) dirtyLabel.textContent = 'No unsaved changes';
        showNotice('Configuration snapshot updated locally (no live server changes sent in demo mode).');
    }

    document.getElementById('btnSaveConfigTop')?.addEventListener('click', saveSettings);
    document.getElementById('btnSaveConfigBottom')?.addEventListener('click', saveSettings);
    document.getElementById('btnDiscardConfig')?.addEventListener('click', () => {
        if (dirtyLabel) dirtyLabel.textContent = 'No unsaved changes';
        showNotice('Pending changes discarded.');
    });
    document.getElementById('btnExportConfig')?.addEventListener('click', () => {
        showNotice('Configuration JSON/settings export prepared.');
    });
})();
</script>