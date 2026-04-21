/**
 * glulando — SuperAdmin Contracts PDF-Export Patch v1.1
 *
 * v1.1: FIX Popup-Blocker — Tab wird sofort beim Klick geoeffnet
 *       (user-gesture preserved), dann async mit HTML gefuellt.
 *       v1.0 hatte fetch VOR window.open und wurde von Chrome/Safari geblockt.
 *
 * Ergaenzt in der /superadmin/contracts Seite:
 *  - PDF-Download-Button pro Vertrags-Zeile (oeffnet DSGVO-Nachweis
 *    als druckbares HTML in neuem Tab, Browser-Auto-Print)
 *  - "PDF" Spalte in der Vertragstabelle
 *
 * Strategie: Monkey-Patch der globalen PageSAContracts Funktion,
 * um data-contract-id auf Rows zu setzen — KEIN document.body MutationObserver.
 */
(function () {
    'use strict';

    const BASE = '/api/v1/superadmin/contracts';

    function getToken() {
        return (window.State?.token) || localStorage.getItem('auth_token') || null;
    }

    // Oeffnet PDF-Endpoint in neuem Tab.
    // WICHTIG: window.open() MUSS synchron im Click-Handler laufen (user-gesture),
    // sonst blockt der Browser. Danach async HTML nachladen und in den Tab schreiben.
    function openContractPdf(contractId) {
        const token = getToken();
        if (!token) {
            window.Toast?.error?.('Nicht eingeloggt');
            return;
        }

        // Tab sofort oeffnen (user-gesture!)
        const tab = window.open('about:blank', '_blank');
        if (!tab) {
            window.Toast?.error?.('Popup blockiert — bitte Popups fuer glulando.de erlauben');
            return;
        }

        // Loading-Placeholder im neuen Tab
        tab.document.open();
        tab.document.write(
            '<!DOCTYPE html><html><head><title>Vertrag wird geladen...</title>' +
            '<meta charset="utf-8"><style>body{font-family:-apple-system,sans-serif;' +
            'display:flex;align-items:center;justify-content:center;height:100vh;' +
            'margin:0;color:#64748b;background:#f4f4f5;font-size:14px;}</style></head>' +
            '<body>Vertrag wird geladen ...</body></html>'
        );
        tab.document.close();

        // Async HTML holen und in Tab schreiben
        fetch(`${BASE}/${contractId}/pdf`, {
            headers: { 'Authorization': `Bearer ${token}` },
            credentials: 'same-origin'
        })
        .then(res => {
            if (!res.ok) {
                throw new Error(res.status === 404 ? 'Vertrag nicht gefunden' : `Fehler ${res.status}`);
            }
            return res.text();
        })
        .then(html => {
            tab.document.open();
            tab.document.write(html);
            tab.document.close();
        })
        .catch(err => {
            console.error('[contracts-pdf] failed', err);
            tab.document.open();
            tab.document.write(
                '<!DOCTYPE html><html><body style="font-family:sans-serif;padding:40px;color:#b91c1c;">' +
                '<h2>Fehler beim Laden</h2><p>' + (err.message || 'Unbekannter Fehler') + '</p>' +
                '<button onclick="window.close()">Schliessen</button></body></html>'
            );
            tab.document.close();
            window.Toast?.error?.(err.message || 'PDF konnte nicht geladen werden');
        });
    }

    // Fuer jede Contract-Row einen PDF-Button am Ende anhaengen. Idempotent.
    function enhanceContractsTable(scopeEl) {
        if (!scopeEl) return;
        const tables = scopeEl.querySelectorAll('table');
        tables.forEach(tbl => {
            // Nur Contract-Tabellen (nicht die Unsigned-Tabelle) — erkennbar am
            // Vorhandensein von 'IP' oder 'Datum' im thead
            const headerText = tbl.querySelector('thead')?.textContent || '';
            if (!/IP|Datum|Unterzeichnet/i.test(headerText)) return;

            const thead = tbl.querySelector('thead tr');
            if (thead && !thead.dataset.pdfEnhanced) {
                const th = document.createElement('th');
                th.textContent = 'PDF';
                th.style.width = '80px';
                th.style.textAlign = 'right';
                thead.appendChild(th);
                thead.dataset.pdfEnhanced = '1';
            }
            const rows = tbl.querySelectorAll('tbody tr');
            rows.forEach(row => {
                if (row.dataset.pdfAdded) return;
                const cid = row.dataset.contractId;
                if (!cid) return;
                const td = document.createElement('td');
                td.style.textAlign = 'right';
                td.innerHTML = `<button class="btn btn-sm" title="DSGVO-Nachweis als PDF" style="padding:4px 10px;font-size:12px;white-space:nowrap;">📄 PDF</button>`;
                td.querySelector('button').addEventListener('click', (e) => {
                    e.preventDefault();
                    openContractPdf(cid);
                });
                row.appendChild(td);
                row.dataset.pdfAdded = '1';
            });
        });
    }

    // Patch der globalen PageSAContracts-Funktion: nach dem Originalrender
    // die Rows mit data-contract-id annotieren und Buttons einfuegen.
    function patchRenderer() {
        if (typeof window.PageSAContracts !== 'function') return false;
        if (window.PageSAContracts.__pdfPatched) return true;

        const orig = window.PageSAContracts;
        window.PageSAContracts = async function (routeParams, el) {
            await orig(routeParams, el);
            try {
                const data = await window.API.get('/superadmin/contracts');
                const list = data?.contracts || [];
                const tbody = el.querySelector('#contracts-list table tbody');
                if (!tbody) return;
                const rows = tbody.querySelectorAll('tr');
                rows.forEach((row, idx) => {
                    if (list[idx]?.id) row.dataset.contractId = list[idx].id;
                });
                enhanceContractsTable(el.querySelector('#contracts-list'));
            } catch (e) {
                console.warn('[contracts-pdf] enhance failed', e);
            }
        };
        window.PageSAContracts.__pdfPatched = true;
        return true;
    }

    if (!patchRenderer()) {
        let tries = 0;
        const iv = setInterval(() => {
            tries++;
            if (patchRenderer() || tries > 30) clearInterval(iv);
        }, 200);
    }

    console.log('[superadmin-contracts-pdf-patch] v1.1 loaded');
})();
