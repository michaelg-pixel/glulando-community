/**
 * glulando SPA — member-course-reward-lock.js v1.0
 * Zeigt Lock-Overlay + Einlöse-Button auf Kurskarten die Punkte kosten.
 * Patcht die Kurs-Liste und Kurs-Detail-Seite.
 */

(function() {
    // ─── Kurs-Liste: Lock-Overlay auf gesperrten Kursen ─────
    const origFetch = window.fetch;
    window.fetch = function(...args) {
        return origFetch.apply(this, args).then(response => {
            const url = typeof args[0] === 'string' ? args[0] : args[0]?.url;
            if (!url) return response;

            // Kurs-Detail 403 abfangen
            if (url.match(/\/api\/v1\/courses\/\d+$/) && response.status === 403) {
                return response.clone().json().then(json => {
                    if (json?.data?.locked && json?.data?.reward) {
                        showCourseLockScreen(json.data.reward, json.data.member_balance || 0);
                    }
                    return response;
                }).catch(() => response);
            }
            return response;
        });
    };

    function showCourseLockScreen(reward, balance) {
        const canAfford = balance >= reward.points_cost;
        const deficit = reward.points_cost - balance;

        // Warte bis Content-Area da ist
        setTimeout(() => {
            const main = document.getElementById('main-content') || document.querySelector('.page-content');
            if (!main) return;

            main.innerHTML = `
            <div class="crl-lock-screen">
                <div class="crl-lock-card">
                    <div class="crl-lock-icon">\uD83D\uDD12</div>
                    <h2 class="crl-lock-title">Kurs gesperrt</h2>
                    <p class="crl-lock-desc">Dieser Kurs kann mit Punkten freigeschaltet werden.</p>
                    <div class="crl-lock-cost">
                        <span>\uD83E\uDE99</span>
                        <span>${reward.points_cost} Punkte</span>
                    </div>
                    <div class="crl-lock-balance">
                        Dein Guthaben: <strong>${balance.toLocaleString('de-DE')} Punkte</strong>
                    </div>
                    ${canAfford
                        ? `<button class="btn btn-primary btn-lg crl-redeem-btn" id="crl-redeem" style="width:100%;margin-top:16px;padding:14px;font-size:16px;">
                            \uD83C\uDF89 Jetzt freischalten
                        </button>`
                        : `<div class="crl-lock-deficit">
                            Dir fehlen noch <strong>${deficit}</strong> Punkte.
                            <a href="/rewards" style="color:var(--primary);font-weight:600;display:block;margin-top:8px;">
                                \u26A1 Punkte verdienen \u2192
                            </a>
                        </div>`}
                    <a href="/rewards" class="crl-rewards-link">\uD83C\uDFC6 Zur Rewards-\u00dcbersicht</a>
                </div>
            </div>`;

            if (canAfford) {
                document.getElementById('crl-redeem')?.addEventListener('click', async (e) => {
                    const btn = e.target;
                    if (!confirm('Wirklich einl\u00f6sen? Die Punkte werden abgezogen.')) return;
                    btn.disabled = true;
                    btn.innerHTML = '<span class="spinner-sm"></span> Wird freigeschaltet...';
                    const res = await API.post(`/gamification/redeem/${reward.id}`);
                    if (res) {
                        Toast.success('\uD83C\uDF89 Kurs freigeschaltet!');
                        // Seite neu laden um Kurs anzuzeigen
                        setTimeout(() => location.reload(), 500);
                    } else {
                        btn.disabled = false;
                        btn.textContent = 'Erneut versuchen';
                    }
                });
            }
        }, 200);
    }

    // ─── Kurs-Liste: Badge auf gesperrten Kurskarten ────────
    document.addEventListener('glulando:courses-rendered', () => {
        patchCourseCards();
    });

    // Auch per MutationObserver
    const obs = new MutationObserver(() => {
        if (location.pathname === '/courses' || location.pathname.startsWith('/dashboard')) {
            patchCourseCards();
        }
    });
    obs.observe(document.body, { childList: true, subtree: true });

    let lastPatch = 0;
    function patchCourseCards() {
        if (Date.now() - lastPatch < 500) return;
        lastPatch = Date.now();

        document.querySelectorAll('.course-card[data-locked="true"]:not(.crl-patched)').forEach(card => {
            card.classList.add('crl-patched');
            const cost = card.dataset.rewardCost;
            const rewardId = card.dataset.rewardId;
            if (!cost) return;

            // Lock-Badge hinzufügen
            const badge = document.createElement('div');
            badge.className = 'crl-card-badge';
            badge.innerHTML = `\uD83D\uDD12 \uD83E\uDE99 ${cost} Punkte`;
            card.style.position = 'relative';
            card.appendChild(badge);
        });
    }
})();
