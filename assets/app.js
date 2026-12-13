/* ============================================================
   Haushalts-Inventar – JavaScript
   ============================================================ */

// ── THEME ────────────────────────────────────────────────────
function getTheme() {
    return document.documentElement.getAttribute('data-theme') || 'dark';
}
function setTheme(t) {
    document.documentElement.setAttribute('data-theme', t);
    document.cookie = 'theme=' + t + ';path=/;max-age=31536000;SameSite=Lax';
}
document.getElementById('themeToggle')?.addEventListener('click', () => {
    setTheme(getTheme() === 'dark' ? 'light' : 'dark');
});

// ── SCHRIFTGRÖSSE ────────────────────────────────────────────
(() => {
    const ctrl = document.querySelector('.font-size-ctrl');
    if (!ctrl) return;
    const steps = (ctrl.dataset.steps || '80,90,100,110,120,135,150').split(',').map(Number);
    const root  = document.documentElement;
    const label = document.getElementById('fontReset');
    const set = pct => {
        root.dataset.fontscale = pct;
        root.style.setProperty('--font-scale', (pct / 100).toFixed(2));
        if (label) label.textContent = pct + '%';
        document.getElementById('fontSmaller').disabled = pct <= steps[0];
        document.getElementById('fontLarger').disabled  = pct >= steps[steps.length - 1];
        document.cookie = 'fontscale=' + pct + ';path=/;max-age=31536000;SameSite=Lax';
    };
    const cur  = () => parseInt(root.dataset.fontscale || '100', 10);
    const move = dir => {
        const i = steps.indexOf(cur());
        const n = Math.min(steps.length - 1, Math.max(0, (i < 0 ? steps.indexOf(100) : i) + dir));
        set(steps[n]);
    };
    document.getElementById('fontSmaller')?.addEventListener('click', () => move(-1));
    document.getElementById('fontLarger')?.addEventListener('click',  () => move(1));
    label?.addEventListener('click', () => set(100));
    document.getElementById('fontSmaller').disabled = cur() <= steps[0];
    document.getElementById('fontLarger').disabled  = cur() >= steps[steps.length - 1];
})();

// ── MOBILE NAV ───────────────────────────────────────────────
document.getElementById('navToggle')?.addEventListener('click', () => {
    document.getElementById('navLinks')?.classList.toggle('open');
});
document.addEventListener('click', e => {
    if (!e.target.closest('#navLinks') && !e.target.closest('#navToggle')) {
        document.getElementById('navLinks')?.classList.remove('open');
    }
});

// ── USER DROPDOWN ────────────────────────────────────────────
document.getElementById('userMenuToggle')?.addEventListener('click', e => {
    e.stopPropagation();
    document.getElementById('userMenu')?.classList.toggle('open');
});
document.addEventListener('click', e => {
    if (!e.target.closest('.nav-user-wrap')) {
        document.getElementById('userMenu')?.classList.remove('open');
    }
});

// ── MODALS ───────────────────────────────────────────────────
function openModal(id) {
    const el = document.getElementById(id);
    if (el) { el.style.display = 'flex'; document.body.style.overflow = 'hidden'; }
}
function closeModal(id) {
    const el = document.getElementById(id);
    if (el) { el.style.display = 'none'; document.body.style.overflow = ''; }
}
document.addEventListener('click', e => {
    if (e.target.classList.contains('modal-overlay')) {
        e.target.style.display = 'none';
        document.body.style.overflow = '';
    }
});
document.addEventListener('keydown', e => {
    if (e.key === 'Escape') {
        document.querySelectorAll('.modal-overlay[style*="flex"]').forEach(m => {
            m.style.display = 'none';
        });
        document.body.style.overflow = '';
    }
});
document.getElementById('adminToggle')?.addEventListener('click', e => {
    e.preventDefault();
    openModal('adminModal');
});

// ── TABS ──────────────────────────────────────────────────────
document.querySelectorAll('.tab-btn').forEach(btn => {
    btn.addEventListener('click', () => {
        const group = btn.closest('[data-tabs]');
        group.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
        group.querySelectorAll('.tab-panel').forEach(p => p.classList.remove('active'));
        btn.classList.add('active');
        document.getElementById(btn.dataset.tab)?.classList.add('active');
    });
});

// ── CONFIRM DELETE ────────────────────────────────────────────
document.querySelectorAll('[data-confirm]').forEach(el => {
    el.addEventListener('click', e => {
        if (!confirm(el.dataset.confirm || 'Wirklich löschen?')) e.preventDefault();
    });
});

// ── AUTO-DISMISS ALERTS ───────────────────────────────────────
setTimeout(() => {
    document.querySelectorAll('.alert-success').forEach(a => {
        a.style.transition = 'opacity .5s';
        a.style.opacity = '0';
        setTimeout(() => a.remove(), 500);
    });
}, 4000);

// ── LIVE-FILTER TABELLE ───────────────────────────────────────
// Alle Filter-Kriterien auf einmal prüfen (Suche + Typ + Status)
function initLiveFilter(cfg) {
    const searchId = cfg.searchId;
    const selects  = cfg.selects  || [];   // [{id, col}]  col = spalten-Index (0-basiert) oder 'status'/'defekt'
    const tableId  = cfg.tableId;
    const rowClass = cfg.rowClass || null; // optionaler css-filter

    const searchEl = document.getElementById(searchId);
    const table    = document.getElementById(tableId);
    if (!table) return;

    const rows = Array.from(table.querySelectorAll('tbody tr'));

    function applyFilter() {
        const q       = (searchEl?.value || '').toLowerCase().trim();
        const filters = selects.map(s => ({
            el:  document.getElementById(s.id),
            col: s.col,
            type: s.type || 'text'
        }));

        let visible = 0;
        rows.forEach(row => {
            if (row.cells.length <= 1) return; // empty-state row

            // Text-Suche über gesamte Zeile
            const rowText = row.textContent.toLowerCase();
            if (q && !rowText.includes(q)) {
                row.style.display = 'none'; return;
            }

            // Select-Filter
            for (const f of filters) {
                const val = f.el?.value || '';
                if (!val) continue;

                if (f.type === 'status') {
                    const isDefekt   = row.classList.contains('row-defect');
                    const isRetired  = row.classList.contains('row-retired');
                    if (val === 'defekt'       && !isDefekt)  { row.style.display = 'none'; return; }
                    if (val === 'ausgemustert' && !isRetired) { row.style.display = 'none'; return; }
                    if (val === 'aktiv'        && (isDefekt || isRetired)) { row.style.display = 'none'; return; }
                    if (val === 'lager'        && !row.classList.contains('row-lager')) { row.style.display = 'none'; return; }
                } else {
                    // Text-Vergleich in der angegebenen Spalte
                    const cell = row.cells[f.col];
                    if (f.type === 'exact') {
                        if (!cell || cell.textContent.trim().toLowerCase() !== val.toLowerCase()) {
                            row.style.display = 'none'; return;
                        }
                        continue;
                    }
                    if (cell && !cell.textContent.toLowerCase().includes(val.toLowerCase())) {
                        row.style.display = 'none'; return;
                    }
                }
            }

            row.style.display = '';
            visible++;
        });

        // Selects visuell markieren wenn aktiv
        selects.forEach(s => {
            const el = document.getElementById(s.id);
            if (el) el.classList.toggle('filter-active', !!el.value);
        });

        // Empty-state anzeigen
        const tbody = table.querySelector('tbody');
        let noResults = tbody?.querySelector('.no-results-row');
        if (visible === 0 && rows.some(r => r.style.display !== 'none' || r.cells.length > 1)) {
            if (!noResults) {
                noResults = document.createElement('tr');
                noResults.className = 'no-results-row';
                noResults.innerHTML = `<td colspan="${rows[0]?.cells.length || 5}" style="text-align:center;padding:32px;color:var(--text-muted)">Keine Einträge gefunden</td>`;
                tbody.appendChild(noResults);
            }
            noResults.style.display = '';
        } else if (noResults) {
            noResults.style.display = 'none';
        }
    }

    if (searchEl) searchEl.addEventListener('input', applyFilter);
    selects.forEach(s => {
        const el = document.getElementById(s.id);
        if (el) el.addEventListener('change', applyFilter);
    });
}

// ── ETAGE/RAUM KOPPLUNG ──────────────────────────────────────
function bindEtageRaum(etageId, raumId) {
    const etageEl = document.getElementById(etageId);
    const raumEl  = document.getElementById(raumId);
    if (!etageEl || !raumEl) return;
    etageEl.addEventListener('change', () => {
        const etage = etageEl.value;
        Array.from(raumEl.options).forEach(opt => {
            if (!opt.value) return;
            opt.hidden = etage ? (opt.dataset.etage !== etage) : false;
        });
        if (raumEl.options[raumEl.selectedIndex]?.hidden) raumEl.value = '';
    });
}

// ── BUCHUNG: Gerätliste via AJAX ─────────────────────────────
function filterBookingDevices() {
    const etage  = document.getElementById('filter_etage')?.value || '';
    const raum   = document.getElementById('filter_raum')?.value  || '';
    const alte   = document.getElementById('filter_alte')?.checked ? '1' : '';
    const source = document.getElementById('filter_source')?.value || 'lager';

    const params = new URLSearchParams({ etage, raum, alte, source });
    fetch('buchung.php?ajax=devices&' + params)
        .then(r => r.json())
        .then(data => {
            const list = document.getElementById('deviceList');
            if (!list) return;
            if (!data.length) {
                list.innerHTML = '<div class="empty-state" style="padding:20px"><p>Keine Geräte gefunden</p></div>';
                return;
            }
            list.innerHTML = '<div class="device-select-card">'
                + data.map(g => `
                <div class="device-row">
                    <div class="device-row-info">
                        <span class="device-row-name">${escHtml(g.bezeichnung)}</span>
                        <span class="device-row-meta">${escHtml(g.inventarnummer)}${g.seriennummer ? ' · SN: ' + escHtml(g.seriennummer) : ''}</span>
                        ${g.current_room
                            ? '<span class="history-room">📍 ' + escHtml(g.current_room) + '</span>'
                            : '<span class="text-muted small">📦 Lager</span>'}
                    </div>
                    <button type="button" class="btn btn-primary btn-sm"
                            onclick="selectDevice(${g.id},'${escAttr(g.bezeichnung)}','${escAttr(g.inventarnummer)}')">
                        Auswählen
                    </button>
                </div>`).join('')
                + '</div>';
        })
        .catch(() => {
            const list = document.getElementById('deviceList');
            if (list) list.innerHTML = '<div class="empty-state" style="padding:20px"><p>Fehler beim Laden</p></div>';
        });
}

function selectDevice(id, name, inv) {
    document.getElementById('selected_device_id').value = id;
    document.getElementById('selected_device_name').textContent = name;
    document.getElementById('selected_device_inv').textContent  = inv;
    document.getElementById('deviceSelectArea').style.display   = 'none';
    document.getElementById('bookingFormArea').style.display    = '';
}

function escHtml(s) {
    return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}
function escAttr(s) {
    return String(s).replace(/'/g,"\\'");
}

// ── TABELLEN: Sortierung per Klick auf Spaltenkopf ──
function lsGet(key) { try { return JSON.parse(localStorage.getItem(key)); } catch (e) { return null; } }
function lsSet(key, val) { try { localStorage.setItem(key, JSON.stringify(val)); } catch (e) {} }

function tableKey(table) { return table.dataset.tableKey || table.id || location.pathname; }

function sortTable(table, idx, dir) {
    const ths   = Array.from(table.tHead.rows[0].cells);
    const th    = ths[idx];
    const type  = th.dataset.type || 'text';
    const tbody = table.tBodies[0];
    const rows  = Array.from(tbody.rows).filter(r => !r.querySelector('td[colspan]'));
    const coll  = new Intl.Collator('de', { numeric: true, sensitivity: 'base' });
    const val   = r => {
        const c = r.cells[idx];
        if (!c) return '';
        const v = c.dataset.sort !== undefined ? c.dataset.sort : c.textContent.trim();
        return v === '–' ? '' : v;
    };
    rows.sort((a, b) => {
        const va = val(a), vb = val(b);
        // leere Werte immer ans Ende
        if (va === '' && vb === '') return 0;
        if (va === '') return 1;
        if (vb === '') return -1;
        const r = type === 'num' ? (parseFloat(va) - parseFloat(vb)) : coll.compare(va, vb);
        return dir === 'asc' ? r : -r;
    });
    rows.forEach(r => tbody.appendChild(r));
    ths.forEach(h => h.classList.remove('sort-asc', 'sort-desc'));
    th.classList.add('sort-' + dir);
    table.dataset.sortIdx = idx;
    table.dataset.sortDir = dir;
}

function initSortableTable(table) {
    if (!table.tHead) return;
    const key = 'inv_sort_' + tableKey(table);
    const ths = Array.from(table.tHead.rows[0].cells);
    ths.forEach((th, idx) => {
        if (th.hasAttribute('data-nosort')) return;
        th.classList.add('sortable');
        th.title = 'Klicken zum Sortieren';
        th.addEventListener('click', () => {
            const dir = (table.dataset.sortIdx == idx && table.dataset.sortDir === 'asc') ? 'desc' : 'asc';
            sortTable(table, idx, dir);
            lsSet(key, { col: th.dataset.col || String(idx), dir });
        });
    });
    // gespeicherte Sortierung wiederherstellen
    const saved = lsGet(key);
    if (saved && saved.col) {
        const idx = ths.findIndex((th, i) => (th.dataset.col || String(i)) === saved.col);
        if (idx >= 0 && !ths[idx].hasAttribute('data-nosort')) sortTable(table, idx, saved.dir === 'desc' ? 'desc' : 'asc');
    }
}

// ── TABELLEN: Spalten ein-/ausblenden (Hamburger im Tabellenkopf, wie in Winbox) ──
function initColumnChooser(table) {
    if (!table.id || !table.tHead) return;
    const key   = 'inv_cols_' + tableKey(table);
    const ths   = Array.from(table.tHead.rows[0].cells);
    const cols  = ths.map((th, i) => ({ th, i, col: th.dataset.col })).filter(c => c.col);
    const deflt = cols.filter(c => c.th.hasAttribute('data-hidden')).map(c => c.col);
    let hidden  = lsGet(key);
    if (!Array.isArray(hidden)) hidden = deflt.slice();

    const style = document.createElement('style');
    document.head.appendChild(style);
    const apply = () => {
        style.textContent = cols.filter(c => hidden.includes(c.col)).map(c =>
            `#${table.id} > thead > tr > th:nth-child(${c.i + 1}),` +
            `#${table.id} > tbody > tr > td:nth-child(${c.i + 1}):not([colspan]){display:none}`
        ).join('\n');
    };
    apply();

    const host = table.querySelector('th[data-columns-menu]');
    if (!host) return;
    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'col-menu-btn';
    btn.title = 'Spalten ein-/ausblenden';
    btn.innerHTML = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="4" y1="6" x2="20" y2="6"/><line x1="4" y1="12" x2="20" y2="12"/><line x1="4" y1="18" x2="20" y2="18"/></svg>';
    host.appendChild(btn);

    // Menü hängt am <body>, damit es nicht von .card (overflow:hidden) abgeschnitten wird
    const menu = document.createElement('div');
    menu.className = 'col-chooser-menu';
    menu.hidden = true;
    menu.innerHTML = `
        <div class="col-chooser-title">Spalten</div>
        <div class="col-chooser-list"></div>
        <div class="col-chooser-actions">
            <button type="button" class="btn btn-secondary btn-sm" data-act="all">Alle</button>
            <button type="button" class="btn btn-secondary btn-sm" data-act="reset">Standard</button>
        </div>`;
    document.body.appendChild(menu);
    const list = menu.querySelector('.col-chooser-list');

    const render = () => {
        list.innerHTML = cols.map(c => `
            <label class="form-check">
                <input type="checkbox" value="${escHtml(c.col)}" ${hidden.includes(c.col) ? '' : 'checked'}>
                <span>${escHtml(c.th.textContent.trim())}</span>
            </label>`).join('');
    };
    const place = () => {
        const r = btn.getBoundingClientRect();
        menu.style.maxHeight = '';
        const below = window.innerHeight - r.bottom - 12;
        const above = r.top - 12;
        let mh = menu.offsetHeight;
        let top;
        if (mh <= below || below >= above) {
            // unterhalb des Buttons, notfalls mit Scrollbalken
            if (mh > below) { menu.style.maxHeight = below + 'px'; mh = below; }
            top = r.bottom + 4;
        } else {
            // oberhalb des Buttons
            if (mh > above) { menu.style.maxHeight = above + 'px'; mh = above; }
            top = r.top - mh - 4;
        }
        const mw = menu.offsetWidth;
        let left = r.right - mw;
        if (left + mw > window.innerWidth - 8) left = window.innerWidth - mw - 8;
        if (left < 8) left = 8;
        menu.style.left = left + 'px';
        menu.style.top  = top + 'px';
    };
    const close = () => { menu.hidden = true; btn.classList.remove('open'); };
    render();

    list.addEventListener('change', e => {
        const cb = e.target;
        if (cb.type !== 'checkbox') return;
        hidden = hidden.filter(h => h !== cb.value);
        if (!cb.checked) hidden.push(cb.value);
        lsSet(key, hidden); apply();
    });
    menu.querySelector('[data-act="all"]').addEventListener('click', () => {
        hidden = []; lsSet(key, hidden); apply(); render();
    });
    menu.querySelector('[data-act="reset"]').addEventListener('click', () => {
        hidden = deflt.slice();
        try { localStorage.removeItem(key); } catch (e) {}
        apply(); render();
    });
    btn.addEventListener('click', e => {
        e.stopPropagation();          // kein Sortieren beim Klick aufs Menü
        if (menu.hidden) { menu.hidden = false; btn.classList.add('open'); place(); }
        else close();
    });
    menu.addEventListener('click', e => e.stopPropagation());
    document.addEventListener('click', close);
    document.addEventListener('keydown', e => { if (e.key === 'Escape') close(); });
    window.addEventListener('resize', close);
    window.addEventListener('scroll', () => { if (!menu.hidden) place(); }, true);
}

// ── INIT ──────────────────────────────────────────────────────
document.addEventListener('DOMContentLoaded', () => {
    // Spaltenauswahl + Sortierung (Geräte, Lager, Räume)
    document.querySelectorAll('table[data-columns]').forEach(initColumnChooser);
    document.querySelectorAll('table[data-sortable]').forEach(initSortableTable);

    // Geräte-Liste: Live-Filter für Suche + Typ + Status
    initLiveFilter({
        searchId: 'globalSearch',
        tableId:  'mainTable',
        selects: [
            { id: 'filterTyp',    col: 2,  type: 'text'   },
            { id: 'filterStatus', col: 7,  type: 'status' },
        ]
    });

    // Lager-Liste
    initLiveFilter({
        searchId: 'globalSearch',
        tableId:  'lagerTable',
        selects: [
            { id: 'filterTyp', col: 2, type: 'text' }
        ]
    });

    // Räume-Liste
    initLiveFilter({
        searchId: 'globalSearch',
        tableId:  'raeumeTable',
        selects: [
            { id: 'filterEtage', col: 1, type: 'exact' }
        ]
    });

    // Etage/Raum Kopplung
    bindEtageRaum('filter_etage', 'filter_raum');
    bindEtageRaum('booking_etage', 'booking_raum');

    // Buchung initiale Geräteliste laden
    if (document.getElementById('deviceList')) {
        filterBookingDevices();
    }
});
