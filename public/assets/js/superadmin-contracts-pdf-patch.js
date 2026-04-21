/**
 * glulando — SuperAdmin Contracts PDF-Export Patch v1.0
 *
 * Ergaenzt in der /superadmin/contracts Seite:
 *  - PDF-Download-Button pro Vertrags-Zeile (oeffnet DSGVO-Nachweis
 *    als druckbares HTML in neuem Tab, Browser-Auto-Print)
 *  - "PDF" Spalte in der Vertragstabelle
 *
 * Strategie: MutationObserver (scoped, KEIN document.body subtree!)
 * auf #contracts-list und haengt PDF-Buttons nachtraeglich in die
 * Rows ein. So ueberschreibt dieser Patch NICHTS in superadmin-contracts.js.
 */
(function () {
    'use strict';

    const BASE = '/api/v1/superadmin/contracts';

    // Token aus State holen (wie in App-Konvention ueblich)
    function getToken() {
        return (window.State?.token) || localStorage.getItem('auth_token') || null;
    }

    // Oeffnet PDF-Endpoint in neuem Tab; nutzt fetch mit Auth-Header und
    // rendert die HTML-Antwort in einen neuen Tab via Blob-URL, damit
    // der Bearer-Token nicht in der URL landet.
    async function openContractPdf(contractId) {
        const token = getToken();
        if (!token) {
            window.Toast?.error?.('Nicht eingeloggt');
            return;
        }
        try {
            const res = await fetch(`${BASE}/${contractId}/pdf`, {
                headers: { 'Authorization': `Bearer ${token}` },
                credentials: 'same-origin'
            });
            if (!res.ok) {
                const msg = res.status === 404 ? 'Vertrag nicht gefunden' : `Fehler ${res.status}`;
                window.Toast?.error?.(msg);
                return;
            }
            const html = await res.text();
            const blob = new Blob([html], { type: 'text/html;charset=utf-8' });
            const url = URL.createObjectURL(blob);
            const tab = window.open(url, '_blank', 'noopener,noreferrer');
            if (!tab) {
                window.Toast?.error?.('Popup blockiert — bitte erlauben');
            }
            // Blob-URL nach 60s freigeben (Tab hat dann eigene Kopie)
            setTimeout(() => URL.revokeObjectURL(url), 60000);
        } catch (err) {
            console.error('[contracts-pdf] fetch failed', err);
            window.Toast?.error?.('PDF konnte nicht geladen werden');
        }
    }

    // Fuer jede Contract-Row einen PDF-Button am Ende anhaengen.
    // Idempotent: falls bereits vorhanden, nichts tun.
    function enhanceContractsTable(listEl) {
        const tables = listEl.querySelectorAll('table');
        tables.forEach(tbl => {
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
                // Contract-ID aus dem DOM schwer rauszubekommen — wir nutzen
                // stattdessen den Index vom geladenen Data-Blob ueber die
                // erste Zelle + signed_at. Einfacher: wir markieren die Zeile
                // beim naechsten Render via data-contract-id (siehe unten).
                const cid = row.dataset.contractId;
                if (!cid) return;
                const td = document.createElement('td');
                td.style.textAlign = 'right';
                td.innerHTML = `<button class="btn btn-sm" title="DSGVO-Nachweis als PDF" style="padding:4px 10px;font-size:12px;">📄 PDF</button>`;
                const btn = td.querySelector('button');
                btn.addEventListener('click', (e) => {
                    e.preventDefault();
                    openContractPdf(cid);
                });
                row.appendChild(td);
                row.dataset.pdfAdded = '1';
            });
        });
    }

    // Wir patchen die globale PageSAContracts-Funktion so, dass Rows
    // ein data-contract-id-Attribut bekommen. Dazu wrappen wir sie NACH
    // dem Laden (kleine, defensive Monkey-Patch-Variante).
    function patchRenderer() {
        if (typeof window.PageSAContracts !== 'function') {
            // Noch nicht geladen — spaeter versuchen
            return false;
        }
        if (window.PageSAContracts.__pdfPatched) return true;

        const orig = window.PageSAContracts;
        window.PageSAContracts = async function (routeParams, el) {
            await orig(routeParams, el);
            // Nach Originalrender: Contract-IDs aus API neu laden und Rows annotieren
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

    // Boot: versuche sofort zu patchen, sonst retry
    if (!patchRenderer()) {
        let tries = 0;
        const iv = setInterval(() => {
            tries++;
            if (patchRenderer() || tries > 30) clearInterval(iv);
        }, 200);
    }

    // Falls Route bereits aktiv ist (z.B. Hot-Reload), direkt versuchen zu enhancen
    document.addEventListener('DOMContentLoaded', () => {
        const list = document.getElementById('contracts-list');
        if (list) enhanceContractsTable(list);
    });

    console.log('[superadmin-contracts-pdf-patch] v1.0 loaded');
})();
