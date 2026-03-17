/* ============================================================
   Haushalts-Inventar – JavaScript
   ============================================================ */

// ── NAV TOGGLE ──
document.getElementById('navToggle')?.addEventListener('click', () => {
    document.getElementById('navLinks')?.classList.toggle('open');
});

// ── MODALS ──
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
        document.querySelectorAll('.modal-overlay').forEach(m => {
            if (m.style.display !== 'none') { m.style.display = 'none'; document.body.style.overflow = ''; }
        });
    }
});

// ── ADMIN TOGGLE ──
document.getElementById('adminToggle')?.addEventListener('click', e => {
    e.preventDefault();
    openModal('adminModal');
});

// ── TABS ──
document.querySelectorAll('.tab-btn').forEach(btn => {
    btn.addEventListener('click', () => {
        const group = btn.closest('[data-tabs]') || btn.parentElement.parentElement;
        const target = btn.dataset.tab;
        group.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
        group.querySelectorAll('.tab-panel').forEach(p => p.classList.remove('active'));
        btn.classList.add('active');
        document.getElementById(target)?.classList.add('active');
    });
});

// ── CONFIRM DELETE ──
document.querySelectorAll('[data-confirm]').forEach(el => {
    el.addEventListener('click', e => {
        if (!confirm(el.dataset.confirm || 'Wirklich löschen?')) e.preventDefault();
    });
});

// ── AUTO-DISMISS ALERTS ──
setTimeout(() => {
    document.querySelectorAll('.alert-success').forEach(a => {
        a.style.transition = 'opacity 0.5s';
        a.style.opacity = '0';
        setTimeout(() => a.remove(), 500);
    });
}, 4000);

// ── FILTER TABLE (live search) ──
function initTableFilter(inputId, tableId) {
    const input = document.getElementById(inputId);
    const table = document.getElementById(tableId);
    if (!input || !table) return;
    input.addEventListener('input', () => {
        const q = input.value.toLowerCase();
        table.querySelectorAll('tbody tr').forEach(row => {
            row.style.display = row.textContent.toLowerCase().includes(q) ? '' : 'none';
        });
    });
}

// ── DATE INPUT HELPER (dd.mm.yyyy → date input) ──
document.querySelectorAll('input[data-datepicker]').forEach(inp => {
    inp.addEventListener('blur', () => {
        const v = inp.value.trim();
        if (/^\d{2}\.\d{2}\.\d{4}$/.test(v)) {
            const [d, m, y] = v.split('.');
            inp.dataset.isoValue = `${y}-${m}-${d}`;
        }
    });
});

// ── BOOKING: Device list filter ──
function filterBookingDevices() {
    const etage   = document.getElementById('filter_etage')?.value || '';
    const raum    = document.getElementById('filter_raum')?.value  || '';
    const alteFilt= document.getElementById('filter_alte')?.checked;
    const source  = document.getElementById('filter_source')?.value || 'lager';

    const params = new URLSearchParams({ etage, raum, alte: alteFilt ? '1' : '', source });
    fetch('buchung.php?ajax=devices&' + params)
        .then(r => r.json())
        .then(data => {
            const list = document.getElementById('deviceList');
            if (!list) return;
            if (!data.length) {
                list.innerHTML = '<div class="empty-state"><p>Keine Geräte gefunden.</p></div>';
                return;
            }
            list.innerHTML = data.map(g => `
                <div class="device-row">
                    <div class="device-row-info">
                        <span class="device-row-name">${escHtml(g.bezeichnung)}</span>
                        <span class="device-row-meta">${escHtml(g.inventarnummer)}${g.seriennummer ? ' · SN: '+escHtml(g.seriennummer) : ''}</span>
                        ${g.current_room ? '<span class="history-room">📍 '+escHtml(g.current_room)+'</span>' : '<span class="text-muted small">📦 Lager</span>'}
                    </div>
                    <button type="button" class="btn btn-primary btn-sm" onclick="selectDevice(${g.id}, '${escHtml(g.bezeichnung)}', '${escHtml(g.inventarnummer)}')">
                        Auswählen
                    </button>
                </div>`).join('');
        });
}

function selectDevice(id, name, inv) {
    document.getElementById('selected_device_id').value   = id;
    document.getElementById('selected_device_name').textContent = name;
    document.getElementById('selected_device_inv').textContent  = inv;
    document.getElementById('deviceSelectArea').style.display = 'none';
    document.getElementById('bookingFormArea').style.display   = '';
}

function escHtml(s) {
    return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

// ── ETAGE/RAUM DROPDOWN KOPPLUNG ──
function bindEtageRaumFilter(etageId, raumId) {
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

document.addEventListener('DOMContentLoaded', () => {
    initTableFilter('globalSearch', 'mainTable');
    bindEtageRaumFilter('filter_etage', 'filter_raum');
    bindEtageRaumFilter('booking_etage', 'booking_raum');
});
