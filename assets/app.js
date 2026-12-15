(function () {
    'use strict';

    // -------------------------------------------------------------------------
    // 1. Sbalování / rozbalování sidebaru (#sidebarToggle)
    // -------------------------------------------------------------------------
    const sidebarToggle = document.getElementById('sidebarToggle');
    const appLayout = document.querySelector('.app-layout');
    if (sidebarToggle && appLayout) {
        if (localStorage.getItem('fog_sidebar_collapsed') === '1') {
            appLayout.classList.add('is-sidebar-collapsed');
        }
        sidebarToggle.addEventListener('click', () => {
            appLayout.classList.toggle('is-sidebar-collapsed');
            localStorage.setItem(
                'fog_sidebar_collapsed',
                appLayout.classList.contains('is-sidebar-collapsed') ? '1' : '0'
            );
        });
    }

    // -------------------------------------------------------------------------
    // 2. Univerzální modální okno a toast notifikace
    // -------------------------------------------------------------------------
    let modalBackdrop = document.getElementById('fogGlobalModalBackdrop');
    if (!modalBackdrop) {
        modalBackdrop = document.createElement('div');
        modalBackdrop.id = 'fogGlobalModalBackdrop';
        modalBackdrop.className = 'fg-modal-backdrop';
        modalBackdrop.innerHTML = `
            <div class="fg-modal" role="dialog" aria-modal="true" style="max-width: 480px;">
                <div class="fg-modal-header">
                    <h3 class="fg-modal-title" id="fogGlobalModalTitle">Action</h3>
                    <button type="button" class="fg-modal-close" id="fogGlobalModalClose">✕</button>
                </div>
                <form id="fogGlobalModalForm">
                    <div class="fg-modal-body" id="fogGlobalModalBody" style="display:flex;flex-direction:column;gap:12px;"></div>
                    <div class="fg-modal-footer">
                        <button type="button" class="fg-btn fg-btn-secondary" id="fogGlobalModalCancel">Cancel</button>
                        <button type="submit" class="fg-btn fg-btn-primary" id="fogGlobalModalSubmit">Confirm</button>
                    </div>
                </form>
            </div>
        `;
        document.body.appendChild(modalBackdrop);
    }

    const modalTitleEl = document.getElementById('fogGlobalModalTitle');
    const modalBodyEl = document.getElementById('fogGlobalModalBody');
    const modalFormEl = document.getElementById('fogGlobalModalForm');
    const modalSubmitEl = document.getElementById('fogGlobalModalSubmit');
    let currentModalSubmit = null;

    function closeGlobalModal() {
        modalBackdrop.classList.remove('is-open');
        currentModalSubmit = null;
    }

    document.getElementById('fogGlobalModalClose')?.addEventListener('click', closeGlobalModal);
    document.getElementById('fogGlobalModalCancel')?.addEventListener('click', closeGlobalModal);
    modalBackdrop.addEventListener('click', (e) => {
        if (e.target === modalBackdrop) closeGlobalModal();
    });
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') closeGlobalModal();
    });

    modalFormEl?.addEventListener('submit', (e) => {
        e.preventDefault();
        if (typeof currentModalSubmit === 'function') {
            const fd = new FormData(modalFormEl);
            currentModalSubmit(Object.fromEntries(fd.entries()));
        }
        closeGlobalModal();
    });

    function openGlobalModal({ title, fields = [], html = '', submitLabel = 'Save', onSubmit = null }) {
        modalTitleEl.textContent = title;
        modalSubmitEl.textContent = submitLabel;
        modalSubmitEl.style.display = onSubmit ? '' : 'none';

        if (html) {
            modalBodyEl.innerHTML = html;
        } else {
            modalBodyEl.innerHTML = fields.map((f) => {
                const val = String(f.value ?? '').replace(/"/g, '&quot;');
                if (f.type === 'select') {
                    const opts = (f.options || []).map((o) =>
                        `<option value="${o}" ${o === f.value ? 'selected' : ''}>${o}</option>`
                    ).join('');
                    return `<label style="display:flex;flex-direction:column;gap:4px;font-size:12px;font-weight:600;">
                        <span>${f.label}</span>
                        <select name="${f.name}" class="filter-select" style="border:1px solid #E0E6E9;border-radius:6px;padding:8px 10px;background:#fff;">${opts}</select>
                    </label>`;
                }
                return `<label style="display:flex;flex-direction:column;gap:4px;font-size:12px;font-weight:600;">
                    <span>${f.label}</span>
                    <input type="${f.type || 'text'}" name="${f.name}" value="${val}" placeholder="${f.placeholder || ''}" required
                        style="border:1px solid #E0E6E9;border-radius:6px;padding:8px 10px;font-size:12px;">
                </label>`;
            }).join('');
        }

        currentModalSubmit = onSubmit;
        modalBackdrop.classList.add('is-open');
    }

    function showToast(message) {
        let toast = document.getElementById('fogGlobalToast');
        if (!toast) {
            toast = document.createElement('div');
            toast.id = 'fogGlobalToast';
            toast.style.cssText = 'position:fixed;bottom:20px;right:20px;z-index:9999;background:#142226;color:#fff;padding:10px 14px;border-radius:8px;font-size:12px;box-shadow:0 8px 24px rgba(0,0,0,.18);border-left:3px solid #4AC4B1;transition:opacity .2s;';
            document.body.appendChild(toast);
        }
        toast.textContent = message;
        toast.style.opacity = '1';
        clearTimeout(toast._timer);
        toast._timer = setTimeout(() => {
            toast.style.opacity = '0';
        }, 3200);
    }

    function downloadFile(filename, content, mime = 'text/csv;charset=utf-8;') {
        const blob = new Blob([content], { type: mime });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = filename;
        document.body.appendChild(a);
        a.click();
        a.remove();
        URL.revokeObjectURL(url);
        showToast(`Downloaded ${filename}`);
    }

    function exportTableToCsv(tableSelector, filename) {
        const table = document.querySelector(tableSelector);
        if (!table) return false;
        const rows = Array.from(table.querySelectorAll('tr'))
            .filter((tr) => tr.style.display !== 'none')
            .map((tr) =>
                Array.from(tr.querySelectorAll('th, td'))
                    .map((c) => `"${c.innerText.trim().replace(/\s+/g, ' ').replace(/"/g, '""')}"`)
                    .join(',')
            );
        downloadFile(filename, rows.join('\n'));
        return true;
    }

    // -------------------------------------------------------------------------
    // 3. Nahrazení alert() na Overview a Storage + akce na ostatních stránkách
    // -------------------------------------------------------------------------
    window.triggerHostAction = function (action) {
        const hostName = document.getElementById('inspName')?.textContent?.trim() || 'LAB-A-013';
        const currentImg = document.getElementById('inspImage')?.textContent?.trim() || 'Win11-Edu-24H2';
        if (action === 'deploy' || action === 'capture') {
            openGlobalModal({
                title: `${action === 'deploy' ? 'Deploy image to' : 'Capture image from'} ${hostName}`,
                submitLabel: action === 'deploy' ? 'Queue deploy' : 'Queue capture',
                fields: [
                    { name: 'host', label: 'Target host', value: hostName },
                    { name: 'image', label: 'Image', type: 'select', value: currentImg, options: ['Win11-Edu-24H2', 'Win11-Library-24H2', 'Ubuntu-24.04-LTS'] },
                    { name: 'wol', label: 'Wake-on-LAN', type: 'select', value: 'Enabled', options: ['Enabled', 'Disabled'] }
                ],
                onSubmit: (vals) => {
                    showToast(`${action.toUpperCase()} queued for ${vals.host} (${vals.image}).`);
                }
            });
        } else {
            openGlobalModal({
                title: `Edit host · ${hostName}`,
                submitLabel: 'Save host',
                fields: [
                    { name: 'name', label: 'Hostname', value: hostName },
                    { name: 'ip', label: 'IP address', value: document.getElementById('inspIp')?.textContent?.trim() || '10.0.10.13' },
                    { name: 'image', label: 'Assigned image', value: currentImg }
                ],
                onSubmit: (vals) => {
                    if (document.getElementById('inspName')) document.getElementById('inspName').textContent = vals.name;
                    if (document.getElementById('inspIp')) document.getElementById('inspIp').textContent = vals.ip;
                    if (document.getElementById('inspImage')) document.getElementById('inspImage').textContent = vals.image;
                    showToast(`Host ${vals.name} updated.`);
                }
            });
        }
    };

    // Overview horní tlačítka (nahradí inline alert)
    document.querySelectorAll('.page-header .header-buttons button[onclick]').forEach((btn) => {
        const label = btn.textContent.trim();
        btn.removeAttribute('onclick');
        btn.addEventListener('click', () => {
            if (label.toLowerCase().includes('register') || label.toLowerCase().includes('host')) {
                openGlobalModal({
                    title: 'Register new host',
                    submitLabel: 'Register host',
                    fields: [
                        { name: 'hostname', label: 'Hostname', placeholder: 'LAB-A-025' },
                        { name: 'mac', label: 'Primary MAC address', placeholder: '00:1B:44:11:3A:B7' },
                        { name: 'group', label: 'Group', type: 'select', value: 'Computer Lab A', options: ['Computer Lab A', 'Computer Lab B', 'Staff'] }
                    ],
                    onSubmit: (v) => showToast(`Host ${v.hostname} (${v.mac}) registered into ${v.group}.`)
                });
            } else if (label.toLowerCase().includes('deploy')) {
                openGlobalModal({
                    title: 'Multicast group deployment',
                    submitLabel: 'Start deployment',
                    fields: [
                        { name: 'group', label: 'Target group', type: 'select', value: 'Computer Lab A', options: ['Computer Lab A', 'Computer Lab B', 'Staff'] },
                        { name: 'image', label: 'Image', type: 'select', value: 'Win11-Edu-24H2', options: ['Win11-Edu-24H2', 'Win11-Library-24H2', 'Ubuntu-24.04-LTS'] }
                    ],
                    onSubmit: (v) => showToast(`Multicast deployment queued for ${v.group} (${v.image}).`)
                });
            } else if (label.toLowerCase().includes('storage settings')) {
                openGlobalModal({
                    title: 'Storage & replication settings',
                    submitLabel: 'Save settings',
                    fields: [
                        { name: 'interval', label: 'Replication cycle (minutes)', value: '15' },
                        { name: 'bandwidth', label: 'Max replication rate (Mbps)', value: '500' }
                    ],
                    onSubmit: (v) => showToast(`Storage replication updated (${v.interval} min / ${v.bandwidth} Mbps).`)
                });
            } else if (label.toLowerCase().includes('add storage node')) {
                openGlobalModal({
                    title: 'Add storage node',
                    submitLabel: 'Add node',
                    fields: [
                        { name: 'name', label: 'Node name', placeholder: 'fog-branch-02' },
                        { name: 'ip', label: 'IP address', placeholder: '10.0.20.5' },
                        { name: 'path', label: 'Image path', value: '/images' }
                    ],
                    onSubmit: (v) => showToast(`Storage node ${v.name} (${v.ip}) added.`)
                });
            }
        });
    });

    // -------------------------------------------------------------------------
    // 4. Reálné CSV / JSON exporty a modály na Snapins, Printers, Users, Reports, Config, Docs
    // -------------------------------------------------------------------------
    document.getElementById('btnExportPrinters')?.addEventListener('click', () => {
        exportTableToCsv('.fi-table', 'fog-printers.csv');
    });
    document.getElementById('btnExportUsers')?.addEventListener('click', () => {
        exportTableToCsv('.fi-table', 'fog-users.csv');
    });
    document.getElementById('btnExportReport')?.addEventListener('click', () => {
        exportTableToCsv('.fr-tab-panel.is-active table, table', 'fog-deployment-report.csv');
    });
    document.querySelectorAll('.fr-export-card').forEach((card) => {
        card.addEventListener('click', () => {
            const kind = (card.getAttribute('data-export') || 'report').toLowerCase().replace(/\s+/g, '-');
            downloadFile(`fog-${kind}.csv`, 'Item,Status,Timestamp\n"LAB-A-013","Success","2026-10-24 14:18 UTC"\n');
        });
    });
    document.getElementById('btnExportConfig')?.addEventListener('click', () => {
        const payload = {};
        document.querySelectorAll('#configPage input, #configPage select').forEach((el, idx) => {
            const key = el.name || el.id || `setting_${idx}`;
            payload[key] = el.type === 'checkbox' ? el.checked : el.value;
        });
        downloadFile('fog-configuration.json', JSON.stringify(payload, null, 2), 'application/json;charset=utf-8;');
    });

    // Modály pro Snapins, Printers, Users, Reports
    const quickModals = {
        btnCreateSnapin: {
            title: 'Create snapin package',
            submitLabel: 'Create snapin',
            fields: [
                { name: 'name', label: 'Snapin name', placeholder: '7-Zip-24.08' },
                { name: 'installer', label: 'Installer file', placeholder: '7z2408-x64.msi' },
                { name: 'args', label: 'Silent arguments', value: '/qn /norestart' }
            ],
            msg: (v) => `Snapin "${v.name}" created.`
        },
        btnImportSnapin: {
            title: 'Import snapin definition',
            submitLabel: 'Import',
            fields: [{ name: 'source', label: 'Package URL or UNC path', placeholder: '\\\\fog-primary\\packages\\app.json' }],
            msg: (v) => `Imported snapin definition from ${v.source}.`
        },
        btnAddPrinter: {
            title: 'Add network printer',
            submitLabel: 'Add printer',
            fields: [
                { name: 'name', label: 'Printer alias', placeholder: 'LAB-B-PRN-01' },
                { name: 'ip', label: 'Printer IP', placeholder: '10.0.11.20' },
                { name: 'model', label: 'Driver / Model', placeholder: 'HP LaserJet Pro M404' }
            ],
            msg: (v) => `Printer "${v.name}" (${v.ip}) added.`
        },
        btnCreateUser: {
            title: 'Create console user',
            submitLabel: 'Create account',
            fields: [
                { name: 'username', label: 'Username', placeholder: 'tech.novak' },
                { name: 'display', label: 'Display name', placeholder: 'Jan Novák' },
                { name: 'role', label: 'Role', type: 'select', value: 'Technician', options: ['Administrator', 'Technician', 'Read-only auditor'] }
            ],
            msg: (v) => `Console user "${v.username}" (${v.role}) created.`
        },
        btnScheduleReport: {
            title: 'Schedule automated report',
            submitLabel: 'Save schedule',
            fields: [
                { name: 'recipient', label: 'Email recipient', placeholder: 'it-ops@school.local' },
                { name: 'cadence', label: 'Frequency', type: 'select', value: 'Weekly (Monday 07:00)', options: ['Daily (07:00)', 'Weekly (Monday 07:00)', 'Monthly (1st day)'] }
            ],
            msg: (v) => `Report scheduled (${v.cadence}) for ${v.recipient}.`
        }
    };

    Object.entries(quickModals).forEach(([id, cfg]) => {
        document.getElementById(id)?.addEventListener('click', () => {
            openGlobalModal({
                title: cfg.title,
                submitLabel: cfg.submitLabel,
                fields: cfg.fields,
                onSubmit: (v) => showToast(cfg.msg(v))
            });
        });
    });

    // Documentation: kliknutí na "Read guide ↗" otevře celý návod v modálním okně
    document.querySelectorAll('.fd-guide-card a').forEach((link) => {
        link.addEventListener('click', (e) => {
            e.preventDefault();
            const card = link.closest('.fd-guide-card');
            const title = card?.querySelector('h3, .fd-guide-title')?.textContent?.trim() || 'FOG Documentation';
            const body = card?.querySelector('p, .fd-guide-desc')?.textContent?.trim() || '';
            openGlobalModal({
                title,
                html: `<p style="margin:0;font-size:13px;line-height:1.55;color:#202B33;">${body}</p>
                       <div style="background:#F4F7F9;border:1px solid #E0E6E9;border-radius:6px;padding:10px;font-size:12px;color:#46535C;">
                           <strong>Checklist:</strong> Verify DHCP options 66/67, confirm storage node status on <code>fog-primary</code>, and verify target disk backup before starting imaging.
                       </div>`
            });
        });
    });
})();