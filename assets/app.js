/*
 * FOG Dashboard – společný JavaScript.
 * Všechna tlačítka posílají požadavky na api.php, které volá FOG REST API.
 */
(function () {
    'use strict';

    const CFG = window.FOG || { csrf: '', demo: true, api: 'api.php' };

    // =========================================================================
    // 1. Sbalování / rozbalování sidebaru
    // =========================================================================
    const sidebarToggle = document.getElementById('sidebarToggle');
    const appLayout = document.querySelector('.app-layout');
    if (sidebarToggle && appLayout) {
        if (localStorage.getItem('fog_sidebar_collapsed') === '1') {
            appLayout.classList.add('is-sidebar-collapsed');
        }
        sidebarToggle.addEventListener('click', () => {
            appLayout.classList.toggle('is-sidebar-collapsed');
            localStorage.setItem('fog_sidebar_collapsed', appLayout.classList.contains('is-sidebar-collapsed') ? '1' : '0');
        });
    }

    // =========================================================================
    // 2. Pomocné funkce
    // =========================================================================
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    async function api(action, params = {}) {
        let res;
        try {
            res = await fetch(CFG.api || 'api.php', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CFG.csrf || '' },
                body: JSON.stringify(Object.assign({ action }, params)),
            });
        } catch (e) {
            return { ok: false, message: 'Dashboard nedostupný: ' + e.message };
        }
        let json = null;
        try {
            json = await res.json();
        } catch (e) {
            return { ok: false, message: 'Neplatná odpověď serveru (HTTP ' + res.status + ').' };
        }
        if (res.status === 401) {
            setTimeout(() => location.reload(), 1500);
        }
        return json || { ok: false, message: 'Prázdná odpověď.' };
    }

    let listsPromise = null;
    function lists() {
        if (!listsPromise) {
            listsPromise = api('lists').then((r) => (r.ok ? r.data : {})).catch(() => ({}));
        }
        return listsPromise;
    }

    function toast(message, type = 'ok') {
        let el = document.getElementById('fogGlobalToast');
        if (!el) {
            el = document.createElement('div');
            el.id = 'fogGlobalToast';
            el.className = 'fx-toast';
            el.setAttribute('role', 'status');
            document.body.appendChild(el);
        }
        el.textContent = message;
        el.className = 'fx-toast is-visible ' + (type === 'error' ? 'is-error' : '');
        clearTimeout(el._timer);
        el._timer = setTimeout(() => el.classList.remove('is-visible'), type === 'error' ? 8000 : 4000);
    }

    function reloadSoon(delay = 900) {
        setTimeout(() => location.reload(), delay);
    }

    function downloadFile(filename, content, mime = 'text/csv;charset=utf-8;') {
        const blob = new Blob([mime.startsWith('text/csv') ? '﻿' + content : content], { type: mime });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = filename;
        document.body.appendChild(a);
        a.click();
        a.remove();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
        toast('Staženo: ' + filename);
    }

    function toCsv(rows) {
        return rows.map((r) => r.map((v) => '"' + String(v ?? '').replace(/\s+/g, ' ').trim().replace(/"/g, '""') + '"').join(',')).join('\n');
    }

    function exportTableToCsv(table, filename) {
        if (typeof table === 'string') table = document.querySelector(table);
        if (!table) {
            toast('Tabulka pro export nebyla nalezena.', 'error');
            return false;
        }
        const rows = Array.from(table.querySelectorAll('tr'))
            .filter((tr) => tr.style.display !== 'none' && !tr.hidden)
            .map((tr) => Array.from(tr.querySelectorAll('th, td')).map((c) => c.innerText));
        downloadFile(filename, toCsv(rows));
        return true;
    }

    const today = () => new Date().toISOString().slice(0, 10);

    // =========================================================================
    // 3. Univerzální modální okno s formulářem
    // =========================================================================
    const backdrop = document.createElement('div');
    backdrop.className = 'fg-modal-backdrop fx-modal-backdrop';
    backdrop.innerHTML = `
        <div class="fg-modal fx-modal" role="dialog" aria-modal="true">
            <div class="fx-modal-head">
                <h3 class="fg-modal-title" id="fxModalTitle"></h3>
                <button type="button" class="fg-modal-close" data-fx-close aria-label="Zavřít">✕</button>
            </div>
            <form class="fx-modal-form" id="fxModalForm" novalidate>
                <div class="fx-modal-body" id="fxModalBody"></div>
                <div class="fx-modal-error" id="fxModalError" hidden></div>
                <div class="fg-modal-footer fx-modal-footer">
                    <button type="button" class="fg-btn fg-btn-secondary" data-fx-close>Zrušit</button>
                    <button type="submit" class="fg-btn fg-btn-primary" id="fxModalSubmit">Uložit</button>
                </div>
            </form>
        </div>`;
    document.body.appendChild(backdrop);

    const mTitle = backdrop.querySelector('#fxModalTitle');
    const mBody = backdrop.querySelector('#fxModalBody');
    const mForm = backdrop.querySelector('#fxModalForm');
    const mError = backdrop.querySelector('#fxModalError');
    const mSubmit = backdrop.querySelector('#fxModalSubmit');
    let mHandler = null;
    let mBusy = false;

    function closeModal() {
        if (mBusy) return;
        backdrop.classList.remove('is-open');
        mHandler = null;
    }
    backdrop.querySelectorAll('[data-fx-close]').forEach((b) => b.addEventListener('click', closeModal));
    backdrop.addEventListener('mousedown', (e) => { if (e.target === backdrop) closeModal(); });
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && backdrop.classList.contains('is-open')) closeModal(); });

    function optionList(opts) {
        return (opts || []).map((o) => (typeof o === 'object' ? { value: String(o.value ?? o.id), label: String(o.label ?? o.name) } : { value: String(o), label: String(o) }));
    }

    function renderField(f, listData) {
        const id = 'fx_' + f.name;
        const req = f.required ? 'required' : '';
        const help = f.help ? `<small class="fx-help">${f.help}</small>` : '';
        let opts = f.options ? optionList(f.options) : [];
        if (f.list) opts = optionList(listData[f.list] || []);

        switch (f.type) {
            case 'hidden':
                return `<input type="hidden" name="${f.name}" value="${esc(f.value)}">`;
            case 'info':
                return `<div class="fx-info">${f.html || esc(f.text)}</div>`;
            case 'textarea':
                return `<label class="fg-field" for="${id}"><span>${esc(f.label)}</span>
                    <textarea id="${id}" name="${f.name}" rows="${f.rows || 3}" placeholder="${esc(f.placeholder)}" ${req}>${esc(f.value)}</textarea>${help}</label>`;
            case 'checkbox':
                return `<label class="fx-check"><input type="checkbox" name="${f.name}" value="1" ${f.value ? 'checked' : ''}> <span>${esc(f.label)}</span>${help}</label>`;
            case 'select': {
                const empty = f.empty !== undefined ? `<option value="">${esc(f.empty)}</option>` : '';
                const o = opts.map((x) => `<option value="${esc(x.value)}" ${String(f.value ?? '') === x.value ? 'selected' : ''}>${esc(x.label)}</option>`).join('');
                const none = !opts.length && f.list ? '<option value="" disabled>(žádné položky)</option>' : '';
                return `<label class="fg-field" for="${id}"><span>${esc(f.label)}</span>
                    <select id="${id}" name="${f.name}" ${req}>${empty}${o}${none}</select>${help}</label>`;
            }
            case 'multi': {
                const selected = new Set((f.value || []).map(String));
                const items = opts.map((x) => `<label class="fx-multi-item" data-label="${esc(x.label.toLowerCase())}">
                        <input type="checkbox" data-multi="${f.name}" value="${esc(x.value)}" ${selected.has(x.value) ? 'checked' : ''}> ${esc(x.label)}</label>`).join('');
                return `<div class="fg-field"><span>${esc(f.label)}</span>
                    <input type="search" class="fx-multi-filter" placeholder="Filtrovat…" data-multi-filter="${f.name}">
                    <div class="fx-multi" data-multi-box="${f.name}">${items || '<em class="fx-help">Žádné položky</em>'}</div>${help}</div>`;
            }
            default:
                return `<label class="fg-field" for="${id}"><span>${esc(f.label)}</span>
                    <input id="${id}" type="${f.type || 'text'}" name="${f.name}" value="${esc(f.value)}" placeholder="${esc(f.placeholder)}" ${req}
                    ${f.pattern ? `pattern="${esc(f.pattern)}"` : ''} ${f.min !== undefined ? `min="${f.min}"` : ''} autocomplete="off">${help}</label>`;
        }
    }

    /**
     * openModal({ title, fields, html, submitLabel, danger, onSubmit(values) -> Promise<{ok,message}>|void, reload })
     */
    async function openModal(opts) {
        mTitle.textContent = opts.title || '';
        mSubmit.textContent = opts.submitLabel || 'Uložit';
        mSubmit.className = 'fg-btn ' + (opts.danger ? 'fx-btn-danger' : 'fg-btn-primary');
        mSubmit.hidden = !opts.onSubmit;
        mSubmit.disabled = false;
        mError.hidden = true;
        backdrop.querySelector('.fx-modal').classList.toggle('is-wide', !!opts.wide);

        const needsLists = (opts.fields || []).some((f) => f.list);
        if (needsLists) {
            mBody.innerHTML = '<div class="fx-loading">Načítám data z FOG…</div>';
            backdrop.classList.add('is-open');
        }
        const listData = needsLists ? await lists() : {};
        mBody.innerHTML = (opts.html || '') + (opts.fields || []).map((f) => renderField(f, listData)).join('');
        mHandler = opts;
        backdrop.classList.add('is-open');

        mBody.querySelectorAll('[data-multi-filter]').forEach((inp) => {
            inp.addEventListener('input', () => {
                const q = inp.value.toLowerCase();
                mBody.querySelectorAll(`[data-multi-box="${inp.dataset.multiFilter}"] .fx-multi-item`).forEach((it) => {
                    it.style.display = it.dataset.label.includes(q) ? '' : 'none';
                });
            });
        });
        const first = mBody.querySelector('input:not([type=hidden]):not([type=checkbox]), select, textarea');
        if (first) setTimeout(() => first.focus(), 30);
    }

    function collectValues() {
        const values = {};
        new FormData(mForm).forEach((v, k) => { values[k] = v; });
        mForm.querySelectorAll('input[type=checkbox][name]').forEach((cb) => { values[cb.name] = cb.checked; });
        mForm.querySelectorAll('[data-multi-box]').forEach((box) => {
            const name = box.dataset.multiBox;
            values[name] = Array.from(box.querySelectorAll('input[data-multi]:checked')).map((c) => c.value);
        });
        return values;
    }

    mForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        if (!mHandler || !mHandler.onSubmit || mBusy) return;
        if (!mForm.checkValidity()) {
            mForm.reportValidity();
            return;
        }
        const values = collectValues();
        mBusy = true;
        const label = mSubmit.textContent;
        mSubmit.disabled = true;
        mSubmit.textContent = 'Pracuji…';
        mError.hidden = true;
        let result;
        try {
            result = await mHandler.onSubmit(values);
        } catch (err) {
            result = { ok: false, message: String(err && err.message ? err.message : err) };
        }
        mBusy = false;
        mSubmit.disabled = false;
        mSubmit.textContent = label;
        if (result && result.ok === false) {
            mError.textContent = result.message || 'Akce selhala.';
            mError.hidden = false;
            return;
        }
        const reload = mHandler.reload !== false;
        closeModal();
        if (result && result.message) toast(result.message);
        if (reload && result && result.ok) reloadSoon();
    });

    /** Formulář, který po odeslání zavolá api(action, {...fixed, ...values}). */
    function apiForm(title, action, fields, fixed = {}, extra = {}) {
        return openModal(Object.assign({
            title,
            fields,
            submitLabel: extra.submitLabel || 'Uložit',
            onSubmit: (v) => api(action, Object.assign({}, v, fixed)),
        }, extra));
    }

    /** Potvrzovací dialog pro jednoduchou akci. */
    function confirmApi(title, message, action, params, opts = {}) {
        return openModal({
            title,
            html: `<p class="fx-confirm-text">${message}</p>`,
            submitLabel: opts.submitLabel || 'Potvrdit',
            danger: !!opts.danger,
            onSubmit: () => api(action, params),
        });
    }

    // =========================================================================
    // 4. Akce pro všechna tlačítka
    // =========================================================================
    const idOf = (x) => Number(x && (x.id ?? x.host_id) || 0);
    const nameOf = (x) => (x && (x.name || x.username || x.host)) || ('#' + idOf(x));

    const A = {
        // ---------- HOSTY ----------
        registerHost() {
            apiForm('Registrovat nového hosta', 'host_create', [
                { name: 'name', label: 'Název hosta (max. 15 znaků)', placeholder: 'LAB-A-025', required: true, pattern: '[A-Za-z0-9_\\-]{1,15}' },
                { name: 'mac', label: 'Primární MAC adresa', placeholder: '00:1B:44:11:3A:B7', required: true },
                { name: 'image_id', label: 'Image', type: 'select', list: 'images', empty: '— bez image —' },
                { name: 'group_id', label: 'Skupina', type: 'select', list: 'groups', empty: '— bez skupiny —' },
                { name: 'description', label: 'Popis', type: 'textarea', rows: 2 },
            ], {}, { submitLabel: 'Registrovat' });
        },
        importHosts() {
            apiForm('Import hostů (CSV)', 'hosts_import', [
                { type: 'info', html: 'Jeden host na řádek: <code>MAC,název[,popis]</code> (formát exportu z FOG) nebo <code>název,MAC</code>.' },
                { name: 'csv', label: 'CSV data', type: 'textarea', rows: 8, required: true, placeholder: '00:11:22:33:44:55,LAB-A-030\n00:11:22:33:44:56,LAB-A-031' },
                { name: 'image_id', label: 'Image pro všechny', type: 'select', list: 'images', empty: '— bez image —' },
                { name: 'group_id', label: 'Skupina pro všechny', type: 'select', list: 'groups', empty: '— bez skupiny —' },
            ], {}, { submitLabel: 'Importovat', wide: true });
        },
        editHost(h) {
            apiForm('Upravit hosta · ' + nameOf(h), 'host_update', [
                { name: 'name', label: 'Název hosta', value: h.name, required: true, pattern: '[A-Za-z0-9_\\-]{1,15}' },
                { name: 'mac', label: 'Primární MAC', value: h.mac && h.mac !== '—' ? h.mac : '' },
                { name: 'ip', label: 'IP adresa (informativní)', value: h.ip && h.ip !== '—' ? h.ip : '' },
                { name: 'image_id', label: 'Přiřazený image', type: 'select', list: 'images', value: h.image_id, empty: '— žádný —' },
                { name: 'description', label: 'Popis', type: 'textarea', rows: 2, value: h.description || '' },
            ], { id: idOf(h) });
        },
        deleteHost(h) {
            confirmApi('Smazat hosta', `Opravdu smazat hosta <strong>${esc(nameOf(h))}</strong> z FOG? Tuto akci nelze vrátit.`, 'host_delete', { id: idOf(h) }, { danger: true, submitLabel: 'Smazat' });
        },
        deployHost(h) {
            apiForm('Deploy image → ' + nameOf(h), 'host_deploy', [
                { type: 'info', html: 'Host se po spuštění úlohy musí nabootovat ze sítě (PXE). Disk bude <strong>přepsán</strong>.' },
                { name: 'image_id', label: 'Image', type: 'select', list: 'images', value: h.image_id, required: true, empty: '— vyberte —' },
                { name: 'wol', label: 'Probudit hosta přes Wake-on-LAN', type: 'checkbox', value: true },
                { name: 'shutdown', label: 'Po dokončení vypnout', type: 'checkbox', value: false },
            ], { id: idOf(h) }, { submitLabel: 'Spustit deploy' });
        },
        captureHost(h) {
            apiForm('Capture image ← ' + nameOf(h), 'host_capture', [
                { type: 'info', html: 'Obsah disku hosta se uloží do vybraného image (<strong>přepíše</strong> ho).' },
                { name: 'image_id', label: 'Cílový image', type: 'select', list: 'images', value: h.image_id, required: true, empty: '— vyberte —' },
                { name: 'wol', label: 'Probudit hosta přes Wake-on-LAN', type: 'checkbox', value: true },
                { name: 'shutdown', label: 'Po dokončení vypnout', type: 'checkbox', value: false },
            ], { id: idOf(h) }, { submitLabel: 'Spustit capture' });
        },
        wolHost(h) {
            confirmApi('Wake-on-LAN', `Odeslat Wake-on-LAN na <strong>${esc(nameOf(h))}</strong>?`, 'host_wol', { id: idOf(h) }, { submitLabel: 'Probudit' });
        },
        inventoryHost(h) {
            confirmApi('Hardware inventura', `Spustit inventuru hardwaru na <strong>${esc(nameOf(h))}</strong>? Host nabootuje ze sítě.`, 'host_inventory', { id: idOf(h) }, { submitLabel: 'Spustit' });
        },
        snapinsHost(h) {
            confirmApi('Nasadit snapiny', `Nainstalovat všechny přiřazené snapiny na <strong>${esc(nameOf(h))}</strong>?`, 'host_snapins', { id: idOf(h) }, { submitLabel: 'Nasadit' });
        },
        bulkHosts(op, ids) {
            if (!ids.length) { toast('Nejdřív vyberte hosty.', 'error'); return; }
            const n = ids.length;
            if (op === 'deploy') {
                apiForm(`Deploy na ${n} hostů`, 'hosts_bulk', [
                    { type: 'info', html: 'Disky vybraných hostů budou <strong>přepsány</strong>.' },
                    { name: 'image_id', label: 'Image (prázdné = image přiřazený každému hostu)', type: 'select', list: 'images', empty: '— ponechat přiřazený —' },
                ], { op, ids }, { submitLabel: 'Spustit deploy' });
            } else if (op === 'group') {
                apiForm(`Přiřadit ${n} hostů do skupiny`, 'hosts_bulk', [
                    { name: 'group_id', label: 'Skupina', type: 'select', list: 'groups', required: true, empty: '— vyberte —' },
                ], { op, ids }, { submitLabel: 'Přiřadit' });
            } else if (op === 'delete') {
                confirmApi('Smazat hosty', `Opravdu smazat <strong>${n}</strong> hostů?`, 'hosts_bulk', { op, ids }, { danger: true, submitLabel: 'Smazat' });
            } else {
                const label = { wol: 'Wake-on-LAN', inventory: 'Inventura hardwaru' }[op] || op;
                confirmApi(label, `Spustit ${esc(label.toLowerCase())} pro <strong>${n}</strong> hostů?`, 'hosts_bulk', { op, ids }, { submitLabel: 'Spustit' });
            }
        },

        // ---------- SKUPINY ----------
        createGroup() {
            apiForm('Nová skupina', 'group_create', [
                { name: 'name', label: 'Název skupiny', required: true, placeholder: 'Computer Lab C' },
                { name: 'description', label: 'Popis', type: 'textarea', rows: 2, placeholder: 'Umístění, VLAN, poznámky…' },
            ], {}, { submitLabel: 'Vytvořit' });
        },
        editGroup(g) {
            apiForm('Upravit skupinu · ' + nameOf(g), 'group_update', [
                { name: 'name', label: 'Název skupiny', value: g.name, required: true },
                { name: 'description', label: 'Popis', type: 'textarea', rows: 2, value: g.description || '' },
            ], { id: idOf(g) });
        },
        deleteGroup(g) {
            confirmApi('Smazat skupinu', `Smazat skupinu <strong>${esc(nameOf(g))}</strong>? Hosté zůstanou zachováni.`, 'group_delete', { id: idOf(g) }, { danger: true, submitLabel: 'Smazat' });
        },
        deployGroup(g) {
            apiForm('Deploy na skupinu · ' + nameOf(g), 'group_deploy', [
                { type: 'info', html: `Disky všech <strong>${Number(g.hosts_count || 0)}</strong> hostů ve skupině budou <strong>přepsány</strong>.` },
                { name: 'image_id', label: 'Image (nastaví se všem členům)', type: 'select', list: 'images', empty: '— ponechat image hostů —' },
                { name: 'mode', label: 'Režim', type: 'select', value: 'unicast', options: [{ value: 'unicast', label: 'Unicast (každý host zvlášť)' }, { value: 'multicast', label: 'Multicast (všichni najednou)' }] },
            ], { id: idOf(g) }, { submitLabel: 'Spustit deploy' });
        },
        multicastDeploy() {
            apiForm('Nasadit image na skupinu', 'group_deploy', [
                { name: 'id', label: 'Cílová skupina', type: 'select', list: 'groups', required: true, empty: '— vyberte —' },
                { name: 'image_id', label: 'Image', type: 'select', list: 'images', empty: '— ponechat image hostů —' },
                { name: 'mode', label: 'Režim', type: 'select', value: 'multicast', options: [{ value: 'unicast', label: 'Unicast' }, { value: 'multicast', label: 'Multicast' }] },
            ], {}, { submitLabel: 'Spustit deploy' });
        },
        groupAddHosts(g) {
            apiForm('Přidat hosty do skupiny · ' + nameOf(g), 'group_add_hosts', [
                { name: 'host_ids', label: 'Hosté', type: 'multi', list: 'hosts', value: g.host_ids || [] },
            ], { id: idOf(g) }, { submitLabel: 'Uložit členy' });
        },
        groupSetImage(g) {
            apiForm('Nastavit image skupině · ' + nameOf(g), 'group_set_image', [
                { name: 'image_id', label: 'Image pro všechny členy', type: 'select', list: 'images', required: true, empty: '— vyberte —' },
            ], { id: idOf(g) });
        },
        wolGroup(g) {
            confirmApi('Wake-on-LAN skupiny', `Probudit všechny hosty ve skupině <strong>${esc(nameOf(g))}</strong>?`, 'group_wol', { id: idOf(g) }, { submitLabel: 'Probudit' });
        },

        // ---------- IMAGE ----------
        createImage() {
            apiForm('Nový image', 'image_create', [
                { name: 'name', label: 'Název image (bez mezer)', required: true, placeholder: 'Win11-Lab-25H1', pattern: '[A-Za-z0-9._\\-]{1,64}' },
                { name: 'os_id', label: 'Operační systém', type: 'select', list: 'os', value: '9' },
                { name: 'type_id', label: 'Typ image', type: 'select', list: 'imagetypes', value: '1' },
                { name: 'storagegroup_id', label: 'Storage skupina', type: 'select', list: 'storagegroups', value: '1' },
                { name: 'description', label: 'Popis', type: 'textarea', rows: 2 },
            ], {}, { submitLabel: 'Vytvořit image' });
        },
        editImage(i) {
            apiForm('Upravit image · ' + nameOf(i), 'image_update', [
                { name: 'name', label: 'Název', value: i.name, required: true },
                { name: 'os_id', label: 'Operační systém', type: 'select', list: 'os', value: i.os_id },
                { name: 'type_id', label: 'Typ image', type: 'select', list: 'imagetypes', value: i.type_id },
                { name: 'description', label: 'Popis', type: 'textarea', rows: 2, value: i.description || '' },
                { name: 'enabled', label: 'Image je povolený', type: 'checkbox', value: i.state !== 'Archived' },
            ], { id: idOf(i) });
        },
        deleteImage(i) {
            confirmApi('Smazat image', `Smazat definici image <strong>${esc(nameOf(i))}</strong>? Soubory na serveru zůstanou.`, 'image_delete', { id: idOf(i) }, { danger: true, submitLabel: 'Smazat' });
        },
        deployImage(i) {
            apiForm('Nasadit image · ' + nameOf(i), 'image_deploy', [
                { type: 'info', html: 'Vyberte <strong>buď</strong> hosta, <strong>nebo</strong> skupinu. Disk(y) budou přepsány.' },
                { name: 'host_id', label: 'Cílový host', type: 'select', list: 'hosts', empty: '— žádný —' },
                { name: 'group_id', label: 'Cílová skupina', type: 'select', list: 'groups', empty: '— žádná —' },
            ], { id: idOf(i) }, { submitLabel: 'Spustit deploy' });
        },
        captureImage(i) {
            apiForm('Capture do image · ' + nameOf(i), 'image_capture', [
                { type: 'info', html: 'Obsah disku zdrojového hosta se uloží do tohoto image.' },
                { name: 'host_id', label: 'Zdrojový host', type: 'select', list: 'hosts', required: true, empty: '— vyberte —' },
            ], { id: idOf(i) }, { submitLabel: 'Spustit capture' });
        },

        // ---------- ÚLOHY ----------
        createTask(preset = {}) {
            apiForm('Vytvořit úlohu', 'task_create', [
                { name: 'type', label: 'Operace', type: 'select', value: preset.type || 'deploy', options: [
                    { value: 'deploy', label: 'Deploy (nasadit image)' },
                    { value: 'capture', label: 'Capture (uložit image)' },
                    { value: 'multicast', label: 'Multicast deploy (jen skupina)' },
                    { value: 'wol', label: 'Wake-on-LAN' },
                    { value: 'inventory', label: 'Hardware inventura' },
                    { value: 'snapins', label: 'Nasadit všechny snapiny' },
                ] },
                { name: 'host_id', label: 'Host', type: 'select', list: 'hosts', value: preset.host_id || '', empty: '— žádný (použít skupinu) —' },
                { name: 'group_id', label: 'nebo skupina', type: 'select', list: 'groups', value: preset.group_id || '', empty: '— žádná —' },
                { name: 'image_id', label: 'Image (pro deploy/capture)', type: 'select', list: 'images', empty: '— ponechat přiřazený —' },
            ], {}, { submitLabel: 'Zařadit úlohu' });
        },
        cancelTask(t) {
            confirmApi('Zrušit úlohu', `Zrušit úlohu pro <strong>${esc(t.host || nameOf(t))}</strong>?`, 'task_cancel', { id: idOf(t) }, { danger: true, submitLabel: 'Zrušit úlohu' });
        },

        // ---------- SNAPINY ----------
        createSnapin() { A.editSnapin({ id: 0 }); },
        editSnapin(s) {
            const isNew = !idOf(s);
            apiForm(isNew ? 'Nový snapin' : 'Upravit snapin · ' + nameOf(s), 'snapin_save', [
                { name: 'name', label: 'Název', value: s.name || '', required: true },
                { name: 'file', label: 'Soubor instalátoru (v /opt/fog/snapins)', value: s.file || '', placeholder: '7z2408-x64.msi', required: isNew },
                { name: 'runWith', label: 'Spustit pomocí', value: s.runWith ?? (isNew ? 'msiexec.exe' : ''), placeholder: 'msiexec.exe / powershell.exe / cmd.exe' },
                { name: 'runWithArgs', label: 'Argumenty pro "spustit pomocí"', value: s.runWithArgs ?? (isNew ? '/i' : '') },
                { name: 'args', label: 'Argumenty instalátoru', value: s.args ?? (isNew ? '/qn /norestart' : '') },
                { name: 'timeout', label: 'Timeout (sekundy, 0 = bez limitu)', type: 'number', min: 0, value: s.timeout_raw ?? 0 },
                { name: 'reboot', label: 'Po instalaci restartovat', type: 'checkbox', value: !!s.reboot },
                isNew ? { name: 'storagegroupID', label: 'Storage skupina', type: 'select', list: 'storagegroups', value: '1' } : { type: 'hidden', name: '_', value: '' },
                isNew ? { type: 'info', html: 'Soubor instalátoru nahrajte na FOG server do <code>/opt/fog/snapins</code> (např. přes WinSCP) nebo ve FOG GUI.' } : { type: 'hidden', name: '_', value: '' },
            ], { id: idOf(s) }, { submitLabel: isNew ? 'Vytvořit' : 'Uložit' });
        },
        deleteSnapin(s) {
            confirmApi('Smazat snapin', `Smazat snapin <strong>${esc(nameOf(s))}</strong>?`, 'snapin_delete', { id: idOf(s) }, { danger: true, submitLabel: 'Smazat' });
        },
        assignSnapin(s, deployNow = false) {
            apiForm((deployNow ? 'Nasadit snapin · ' : 'Přiřadit snapin · ') + nameOf(s), 'snapin_assign', [
                { name: 'group_id', label: 'Celá skupina', type: 'select', list: 'groups', empty: '— žádná —' },
                { name: 'host_ids', label: 'a/nebo jednotliví hosté', type: 'multi', list: 'hosts' },
                { name: 'deploy_now', label: 'Hned nainstalovat (vytvořit úlohu)', type: 'checkbox', value: deployNow },
            ], { id: idOf(s) }, { submitLabel: deployNow ? 'Nasadit' : 'Přiřadit' });
        },

        // ---------- TISKÁRNY ----------
        addPrinter() { A.editPrinter({ id: 0 }); },
        editPrinter(p) {
            const isNew = !idOf(p);
            apiForm(isNew ? 'Přidat tiskárnu' : 'Upravit tiskárnu · ' + nameOf(p), 'printer_save', [
                { name: 'config', label: 'Typ', type: 'select', value: p.config || 'Local', options: [
                    { value: 'Local', label: 'TCP/IP (lokální port + ovladač)' },
                    { value: 'Network', label: 'Síťová (\\\\server\\fronta)' },
                    { value: 'iPrint', label: 'iPrint' },
                    { value: 'Cups', label: 'CUPS' },
                ] },
                { name: 'name', label: 'Název / alias tiskárny', value: p.name || '', required: true, placeholder: 'LAB-B-PRN-01' },
                { name: 'ip', label: 'IP adresa', value: p.ip || '', placeholder: '10.0.11.20' },
                { name: 'port', label: 'Port', value: p.port || '', placeholder: 'IP_10.0.11.20' },
                { name: 'model', label: 'Model ovladače (přesně jako v .inf)', value: p.model || '', placeholder: 'HP Universal Printing PCL 6' },
                { name: 'file', label: 'Cesta k .inf ovladači', value: p.file || '', placeholder: '\\\\server\\drivers\\hp\\hpcu245u.inf' },
                { name: 'description', label: 'Popis', type: 'textarea', rows: 2, value: p.description || '' },
            ], { id: idOf(p) }, { submitLabel: isNew ? 'Přidat' : 'Uložit' });
        },
        deletePrinter(p) {
            confirmApi('Smazat tiskárnu', `Smazat tiskárnu <strong>${esc(nameOf(p))}</strong>?`, 'printer_delete', { id: idOf(p) }, { danger: true, submitLabel: 'Smazat' });
        },
        assignPrinter(p) {
            apiForm('Přiřadit tiskárnu · ' + nameOf(p), 'printer_assign', [
                { name: 'group_id', label: 'Celá skupina', type: 'select', list: 'groups', empty: '— žádná —' },
                { name: 'host_ids', label: 'a/nebo jednotliví hosté', type: 'multi', list: 'hosts' },
                { name: 'is_default', label: 'Nastavit jako výchozí tiskárnu', type: 'checkbox', value: false },
            ], { id: idOf(p) }, { submitLabel: 'Přiřadit' });
        },

        // ---------- UŽIVATELÉ FOG ----------
        createUser() {
            apiForm('Nový uživatel FOG', 'user_save', [
                { name: 'name', label: 'Uživatelské jméno', required: true, placeholder: 'tech.novak' },
                { name: 'display', label: 'Zobrazované jméno', placeholder: 'Jan Novák' },
                { name: 'password', label: 'Heslo (min. 8 znaků)', type: 'password', required: true },
                { name: 'type', label: 'Typ účtu', type: 'select', value: '0', options: [{ value: '0', label: 'Administrátor (plný přístup)' }, { value: '1', label: 'Mobile / omezený' }] },
            ], { id: 0 }, { submitLabel: 'Vytvořit' });
        },
        editUser(u) {
            apiForm('Upravit uživatele · ' + nameOf(u), 'user_save', [
                { name: 'name', label: 'Uživatelské jméno', value: u.username, required: true },
                { name: 'display', label: 'Zobrazované jméno', value: u.display || '' },
                { name: 'type', label: 'Typ účtu', type: 'select', value: String(u.type ?? 0), options: [{ value: '0', label: 'Administrátor' }, { value: '1', label: 'Mobile / omezený' }] },
            ], { id: idOf(u) });
        },
        resetPassword(u) {
            apiForm('Nové heslo · ' + nameOf(u), 'user_save', [
                { name: 'password', label: 'Nové heslo (min. 8 znaků)', type: 'password', required: true },
            ], { id: idOf(u) }, { submitLabel: 'Změnit heslo', reload: false });
        },
        deleteUser(u) {
            confirmApi('Smazat uživatele', `Smazat uživatele FOG <strong>${esc(nameOf(u))}</strong>?`, 'user_delete', { id: idOf(u) }, { danger: true, submitLabel: 'Smazat' });
        },
        async userAudit(u) {
            openModal({ title: 'Historie · ' + nameOf(u), html: '<div class="fx-loading">Načítám…</div>', wide: true });
            const r = await api('user_history', { user: u.username || '' });
            const rows = (r.data || []).map((h) => `<tr><td class="fg-mono">${esc(h.time)}</td><td>${esc(h.action)}</td><td class="fg-mono">${esc(h.ip)}</td></tr>`).join('');
            mBody.innerHTML = r.ok
                ? (rows ? `<div class="fx-table-wrap"><table class="fi-table"><thead><tr><th>Čas</th><th>Akce</th><th>IP</th></tr></thead><tbody>${rows}</tbody></table></div>` : '<p>Žádné záznamy.</p>')
                : `<div class="fx-modal-error">${esc(r.message)}</div>`;
        },

        // ---------- STORAGE ----------
        addStorageNode() { A.editStorageNode({ id: 0 }); },
        editStorageNode(n) {
            const isNew = !idOf(n);
            apiForm(isNew ? 'Přidat storage node' : 'Upravit storage node · ' + nameOf(n), 'storagenode_save', [
                { name: 'name', label: 'Název nodu', value: n.name || '', required: true, placeholder: 'fog-branch-02' },
                { name: 'ip', label: 'IP adresa', value: n.ip || '', required: true, placeholder: '10.0.20.5' },
                { name: 'path', label: 'Cesta k image', value: n.path || '/images' },
                { name: 'storagegroupID', label: 'Storage skupina', type: 'select', list: 'storagegroups', value: n.storagegroup_id || '1' },
                { name: 'maxClients', label: 'Max. současných klientů', type: 'number', min: 1, value: n.max_clients || 10 },
                { name: 'user', label: 'FTP uživatel (z /opt/fog/.fogsettings)', value: '', placeholder: isNew ? 'fogproject' : '(beze změny)' },
                { name: 'pass', label: 'FTP heslo', type: 'password', value: '', placeholder: isNew ? '' : '(beze změny)' },
                { name: 'isMaster', label: 'Master node skupiny', type: 'checkbox', value: !!n.is_master },
                { name: 'isEnabled', label: 'Povolený', type: 'checkbox', value: isNew ? true : !!n.is_enabled },
            ], { id: idOf(n) }, { submitLabel: isNew ? 'Přidat' : 'Uložit' });
        },
        deleteStorageNode(n) {
            confirmApi('Odebrat storage node', `Odebrat node <strong>${esc(nameOf(n))}</strong> z FOG? Data na disku zůstanou.`, 'storagenode_delete', { id: idOf(n) }, { danger: true, submitLabel: 'Odebrat' });
        },
    };

    // checkboxy z formuláře posíláme jako 1/0
    const origApi = api;
    window.FogActions = A;
    window.FogUI = { api: origApi, toast, openModal, confirmApi, apiForm, downloadFile, exportTableToCsv, toCsv, esc, reloadSoon, lists };

    // =========================================================================
    // 5. Deklarativní napojení: <button data-fog-action="editHost" data-fog-item='{"id":1}'>
    // =========================================================================
    document.addEventListener('click', (e) => {
        const el = e.target.closest('[data-fog-action]');
        if (!el) return;
        e.preventDefault();
        e.stopPropagation();
        const fn = A[el.dataset.fogAction];
        if (typeof fn !== 'function') {
            toast('Neznámá akce: ' + el.dataset.fogAction, 'error');
            return;
        }
        let item = {};
        if (el.dataset.fogItem) {
            try { item = JSON.parse(el.dataset.fogItem); } catch (err) { item = {}; }
        } else if (el.dataset.fogFrom && typeof window[el.dataset.fogFrom] === 'function') {
            item = window[el.dataset.fogFrom]() || {};
        }
        fn(item, el.dataset.fogArg);
    });

    // Overview: tlačítka v inspektoru vybraného hosta
    window.triggerHostAction = function (action) {
        const h = window.fogSelectedHost || {};
        if (!idOf(h)) { toast('Nejdřív vyberte hosta.', 'error'); return; }
        const map = { deploy: 'deployHost', capture: 'captureHost', edit: 'editHost', wol: 'wolHost', delete: 'deleteHost', inventory: 'inventoryHost' };
        A[map[action]]?.(h);
    };

    // =========================================================================
    // 6. Exporty (CSV / JSON)
    // =========================================================================
    document.getElementById('btnExportPrinters')?.addEventListener('click', () => exportTableToCsv('.fi-table', `fog-printers-${today()}.csv`));
    document.getElementById('btnExportUsers')?.addEventListener('click', () => exportTableToCsv('.fi-table', `fog-users-${today()}.csv`));
    document.getElementById('btnExportReport')?.addEventListener('click', () => {
        const panel = document.querySelector('.fr-tab-panel.is-active table') || document.querySelector('.fr-tab-panel table');
        exportTableToCsv(panel, `fog-report-${today()}.csv`);
    });
    document.querySelectorAll('.fr-export-card').forEach((card) => {
        card.addEventListener('click', () => {
            const kind = (card.getAttribute('data-export') || '').toLowerCase();
            const panelName = kind.includes('inventory') ? 'inventory' : (kind.includes('image') ? 'images' : 'overview');
            const table = document.querySelector(`.fr-tab-panel[data-panel="${panelName}"] table`);
            exportTableToCsv(table, `fog-${panelName}-${today()}.csv`);
        });
    });

    // Documentation: "Read guide" → otevře oficiální dokumentaci FOG
    document.querySelectorAll('.fd-guide-card a').forEach((link) => {
        const href = link.getAttribute('href') || '';
        if (href === '' || href === '#') {
            link.setAttribute('href', 'https://docs.fogproject.org/');
            link.setAttribute('target', '_blank');
            link.setAttribute('rel', 'noopener');
        }
    });
})();
