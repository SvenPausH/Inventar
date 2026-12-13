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
                } else {
                    // Text-Vergleich in der angegebenen Spalte
                    const cell = row.cells[f.col];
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

// ── INIT ──────────────────────────────────────────────────────
document.addEventListener('DOMContentLoaded', () => {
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

    // Etage/Raum Kopplung
    bindEtageRaum('filter_etage', 'filter_raum');
    bindEtageRaum('booking_etage', 'booking_raum');

    // Buchung initiale Geräteliste laden
    if (document.getElementById('deviceList')) {
        filterBookingDevices();
    }
});
