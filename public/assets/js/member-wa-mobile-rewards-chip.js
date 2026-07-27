/**
 * member-wa-mobile-rewards-chip.js v2.7
 * v2.7 (2026-07-27): GUTHABEN vs. GESAMT-XP sichtbar getrennt. Seit
 *      GamificationService v1.9 ist das Level von den Lifetime-Punkten
 *      abhaengig, der Stern-Chip zeigt aber das ausgebbare Guthaben
 *      (verdient - eingeloest). Wer eingeloest hatte, sah im Sheet z.B.
 *      "Lvl 2" neben "472" bei einer Level-2-Schwelle von 1.000 — das
 *      wirkte wie ein Bug und fuehrte zu Rueckfragen im Chat. Neu:
 *      Statistik-Zeile in der Level-Box mit beiden Werten + kurzer
 *      Erklaerung, wenn bereits Punkte eingeloest wurden.
 *      Die Gesamt-XP werden aus dem levels-Block abgeleitet
 *      (next_level_at - points_to_next) — kein Backend-Change noetig.
 *      Fail-silent: fehlen die Felder, wird nur das Guthaben gezeigt.
 * v2.6 (2026-07-23): LEVEL-LEITER im Sheet. Mitglieder sahen bisher nur ihr
 *      aktuelles Level als Badge — was es noch zu erreichen gibt, war
 *      unsichtbar. Das ist der einzige Weg, auf dem Mitglieder ihre Punkte
 *      sehen (die /rewards-Seite wird von member-wa-nav-cleanup.js aus der
 *      Navigation entfernt), also gehoert die Uebersicht hierher.
 *      Neu: Fortschrittsbalken zur naechsten Stufe + aufklappbare Liste aller
 *      8 Stufen (erreicht / aktuell / gesperrt). Daten kommen aus
 *      /gamification/rewards (GamificationController v2.3) — kein
 *      zusaetzlicher Request. Fehlt der levels-Block (alter Backend-Stand),
 *      wird der ganze Abschnitt weggelassen; das Sheet funktioniert wie zuvor.
 * v2.5 (2026-07-21): Level-Abzeichen sichtbar. Der Chip zeigt jetzt neben den
 *      Punkten das aktuelle Level ("Lvl N") als kleines Badge — vorher war das
 *      Level nur im aufklappbaren my_points-Widget sichtbar. balance() liefert
 *      dazu level + level_name (GamificationController v2.2). Sheet-Header zeigt
 *      zusaetzlich den Level-Namen.
 * v2.4 (2026-05-26): Boot-Race-Fix - clearInterval erst NACH erfolgreichem init()
 *      + auf State.user.role warten.
 * v2.3 (2026-05-11): POLL_MS 60s -> 20s + gulu:points-changed listener.
 * v2.2: Echte Umlaute statt ae/oe/ue
 * v2.1: Chip jetzt auch auf Desktop sichtbar
 * v2.0: Eigenstaendiges Mobile-Bottom-Sheet
 */
(function(){
'use strict';
if(typeof API==='undefined') return;

var POLL_MS = 20000;
var chip = null;
var lastBalance = null;
var lastLevel = null;
var lastLevelName = 'Einsteiger';
var booted = false;

function isMember(){
    return typeof State!=='undefined' && State.user && State.user.role==='member';
}

function escHtml(s){
    return String(s||'').replace(/[&<>"']/g, function(c){
        return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];
    });
}

// v2.6: Tausendertrennung — bei Schwellen wie 300000 sonst unlesbar
function fmtPts(n){
    return (parseInt(n,10)||0).toLocaleString('de-DE');
}

function injectCSS(){
    if(document.getElementById('m-rew-chip-css')) return;
    var s = document.createElement('style');
    s.id = 'm-rew-chip-css';
    s.textContent = [
        '#m-rew-chip{position:fixed;top:12px;right:18px;z-index:998;',
        'background:linear-gradient(135deg,#00a884,#22d3ee);color:#fff;',
        'padding:6px 12px;border-radius:16px;font-size:13px;font-weight:700;',
        'display:flex;align-items:center;gap:5px;cursor:pointer;',
        'box-shadow:0 3px 10px rgba(0,168,132,.35);user-select:none;',
        'transition:transform .15s ease,opacity .2s ease;border:none;',
        'font-family:inherit;line-height:1.2;-webkit-tap-highlight-color:transparent}',
        '#m-rew-chip:hover{transform:translateY(-1px);box-shadow:0 4px 14px rgba(0,168,132,.45)}',
        '#m-rew-chip:active{transform:scale(.94)}',
        '#m-rew-chip.m-rew-pulse{animation:m-rew-pulse .5s ease}',
        '@keyframes m-rew-pulse{0%{transform:scale(1)}50%{transform:scale(1.15)}100%{transform:scale(1)}}',
        '#m-rew-chip .m-rew-ico{font-size:14px;line-height:1}',
        // v2.5: Level-Badge im Chip
        '#m-rew-chip .m-rew-lvl{background:rgba(255,255,255,.25);border-radius:9px;',
        'padding:1px 7px;font-size:11px;font-weight:700;line-height:1.4;white-space:nowrap}',
        '@media(max-width:768px){#m-rew-chip{top:8px;right:56px;padding:5px 10px;font-size:12px;border-radius:14px}',
        '#m-rew-chip .m-rew-lvl{font-size:10px;padding:1px 6px}}',
        '#m-rew-chip.m-rew-hidden{opacity:0;pointer-events:none}',
        '@supports(top:env(safe-area-inset-top)){#m-rew-chip{top:calc(12px + env(safe-area-inset-top))}',
        '@media(max-width:768px){#m-rew-chip{top:calc(8px + env(safe-area-inset-top))}}}',
        '.m-rew-sheet{position:fixed;inset:0;background:rgba(0,0,0,.55);z-index:9999;',
        'display:flex;align-items:flex-end;justify-content:center}',
        '.m-rew-sheet-inner{background:#fff;border-radius:20px 20px 0 0;width:100%;max-width:540px;',
        'max-height:90vh;overflow-y:auto;animation:m-rew-slide .3s ease-out;',
        'padding-bottom:env(safe-area-inset-bottom)}',
        '@keyframes m-rew-slide{from{transform:translateY(100%)}to{transform:translateY(0)}}',
        '@media(min-width:769px){.m-rew-sheet{align-items:center;padding:20px}',
        '.m-rew-sheet-inner{border-radius:18px;animation:m-rew-fade .25s ease-out}',
        '@keyframes m-rew-fade{from{opacity:0;transform:scale(.96)}to{opacity:1;transform:scale(1)}}}',
        '.m-rew-sheet-head{padding:18px 20px 14px;display:flex;align-items:center;justify-content:space-between;',
        'border-bottom:1px solid #eee;position:sticky;top:0;background:#fff;z-index:1}',
        '.m-rew-sheet-head h2{margin:0;font-size:18px;font-weight:700;display:flex;align-items:center;gap:8px;flex-wrap:wrap}',
        '.m-rew-sheet-head .m-rew-bal-big{margin-left:8px;background:linear-gradient(135deg,#FFD700,#FFA500);',
        'color:#5a3a00;padding:3px 10px;border-radius:11px;font-size:13px;font-weight:700}',
        '.m-rew-sheet-head .m-rew-lvl-big{background:linear-gradient(135deg,#00a884,#22d3ee);',
        'color:#fff;padding:3px 10px;border-radius:11px;font-size:12px;font-weight:700}',
        '.m-rew-sheet-x{background:none;border:none;font-size:24px;cursor:pointer;color:#667781;',
        'line-height:1;padding:0;width:32px;height:32px}',
        '.m-rew-sheet-body{padding:8px 0 20px}',
        // ── v2.6: Level-Fortschritt + Leiter ──────────────────
        '.m-rew-lvlbox{margin:12px 16px;padding:14px;border-radius:12px;',
        'background:linear-gradient(135deg,#00a884,#22d3ee);color:#fff;',
        'box-shadow:0 2px 6px rgba(0,168,132,.28)}',
        '.m-rew-lvlbox-top{display:flex;align-items:baseline;justify-content:space-between;gap:8px;',
        'margin-bottom:8px;flex-wrap:wrap}',
        '.m-rew-lvlbox-now{font-size:14px;font-weight:700;line-height:1.3}',
        '.m-rew-lvlbox-pct{font-size:12px;opacity:.9;font-weight:700}',
        '.m-rew-lvlbar{background:rgba(255,255,255,.25);border-radius:6px;height:7px;overflow:hidden}',
        '.m-rew-lvlbar-fill{background:#fff;height:100%;width:0;transition:width .5s ease}',
        '.m-rew-lvlbox-next{font-size:12px;opacity:.95;margin-top:7px;line-height:1.4}',
        // ── v2.7: Guthaben vs. Gesamt-XP ──────────────────────
        '.m-rew-lvlbox-stats{display:flex;flex-wrap:wrap;gap:8px;margin-top:10px;padding-top:10px;',
        'border-top:1px solid rgba(255,255,255,.28)}',
        '.m-rew-stat{flex:1 1 46%;min-width:118px;background:rgba(255,255,255,.16);border-radius:9px;',
        'padding:7px 10px;line-height:1.25}',
        '.m-rew-stat-val{font-size:15px;font-weight:800;display:block}',
        '.m-rew-stat-lbl{font-size:11px;opacity:.92;display:block;margin-top:1px}',
        '.m-rew-lvlbox-hint{font-size:11px;opacity:.9;margin-top:8px;line-height:1.4}',
        '.m-rew-lvltoggle{margin:0 16px 12px;padding:10px 14px;border-radius:12px;',
        'background:#f7f8fa;display:flex;align-items:center;gap:10px;cursor:pointer;',
        'user-select:none;border:1px solid #eaecef}',
        '.m-rew-lvltoggle-txt{flex:1;font-size:13px;font-weight:600;color:#1f2937}',
        '.m-rew-lvltoggle-chev{font-size:13px;color:#667781;transition:transform .25s ease}',
        '.m-rew-lvltoggle.m-rew-lvl-open .m-rew-lvltoggle-chev{transform:rotate(180deg)}',
        '.m-rew-lvllist{margin:0 16px 12px;background:#f7f8fa;border-radius:12px;',
        'max-height:0;overflow:hidden;transition:max-height .35s ease}',
        '.m-rew-lvllist.m-rew-lvl-show{max-height:900px}',
        '.m-rew-lvlrow{display:flex;align-items:center;gap:10px;padding:9px 14px;',
        'border-bottom:1px solid #eaecef}',
        '.m-rew-lvlrow:last-child{border-bottom:none}',
        '.m-rew-lvlrow.is-current{background:rgba(0,168,132,.08)}',
        '.m-rew-lvlrow-mark{font-size:14px;width:20px;text-align:center;flex-shrink:0}',
        '.m-rew-lvlrow-name{flex:1;min-width:0;font-size:13px;line-height:1.3}',
        '.m-rew-lvlrow.is-current .m-rew-lvlrow-name{font-weight:800;color:#00a884}',
        '.m-rew-lvlrow.is-done .m-rew-lvlrow-name{color:#1f2937;font-weight:600}',
        '.m-rew-lvlrow.is-locked .m-rew-lvlrow-name{color:#9ca3af}',
        '.m-rew-lvlrow-min{font-size:11px;font-weight:700;flex-shrink:0;color:#667781}',
        '.m-rew-lvlrow.is-current .m-rew-lvlrow-min{color:#00a884}',
        '.m-rew-lvlrow.is-locked .m-rew-lvlrow-min{color:#9ca3af}',
        // ── bestehend ─────────────────────────────────────────
        '.m-rew-earn{margin:12px 16px;padding:12px 14px;border-radius:12px;',
        'background:linear-gradient(135deg,#10B981,#06B6D4);color:#fff;cursor:pointer;',
        'display:flex;align-items:center;gap:10px;box-shadow:0 2px 6px rgba(16,185,129,.3);',
        'user-select:none}',
        '.m-rew-earn-ico{font-size:22px}',
        '.m-rew-earn-txt{flex:1;font-size:14px;font-weight:600;line-height:1.3}',
        '.m-rew-earn-txt small{display:block;font-weight:400;opacity:.92;font-size:12px;margin-top:2px}',
        '.m-rew-earn-chev{font-size:16px;transition:transform .25s ease}',
        '.m-rew-earn.m-rew-earn-open .m-rew-earn-chev{transform:rotate(180deg)}',
        '.m-rew-earn-list{margin:0 16px 12px;background:#f7f8fa;border-radius:12px;',
        'padding:6px 0;max-height:0;overflow:hidden;transition:max-height .35s ease}',
        '.m-rew-earn-list.m-rew-earn-show{max-height:1500px}',
        '.m-rew-earn-cat{padding:10px 14px 4px;font-size:11px;font-weight:700;text-transform:uppercase;',
        'color:#667781;letter-spacing:.5px}',
        '.m-rew-earn-rule{display:flex;align-items:center;gap:10px;padding:8px 14px;',
        'border-bottom:1px solid #eaecef}',
        '.m-rew-earn-rule:last-child{border-bottom:none}',
        '.m-rew-earn-rule-ico{font-size:18px;width:24px;text-align:center;flex-shrink:0}',
        '.m-rew-earn-rule-info{flex:1;min-width:0}',
        '.m-rew-earn-rule-label{font-size:13px;font-weight:600;color:#1f2937;line-height:1.3}',
        '.m-rew-earn-rule-meta{font-size:11px;color:#667781;margin-top:1px}',
        '.m-rew-earn-rule-pts{background:linear-gradient(135deg,#FFD700,#FFA500);color:#5a3a00;',
        'padding:3px 9px;border-radius:10px;font-size:12px;font-weight:700;flex-shrink:0;line-height:1}',
        '.m-rew-section-title{padding:14px 20px 8px;font-size:13px;font-weight:700;',
        'text-transform:uppercase;color:#667781;letter-spacing:.5px}',
        '.m-rew-card{display:flex;gap:12px;padding:12px 16px;border-bottom:1px solid #f0f2f5;',
        'align-items:center}',
        '.m-rew-card:last-child{border-bottom:none}',
        '.m-rew-card-ico{width:42px;height:42px;border-radius:10px;display:flex;align-items:center;',
        'justify-content:center;font-size:22px;flex-shrink:0;',
        'background:linear-gradient(135deg,#7C3AED,#EC4899);color:#fff}',
        '.m-rew-card-info{flex:1;min-width:0}',
        '.m-rew-card-title{font-size:14px;font-weight:600;line-height:1.3}',
        '.m-rew-card-desc{font-size:12px;color:#667781;margin-top:2px;line-height:1.4}',
        '.m-rew-card-btn{padding:8px 14px;border-radius:10px;border:none;cursor:pointer;',
        'font-size:13px;font-weight:600;font-family:inherit;flex-shrink:0;',
        'background:linear-gradient(135deg,#FFD700,#FFA500);color:#5a3a00;line-height:1}',
        '.m-rew-card-btn:disabled{opacity:.45;cursor:not-allowed;background:#e5e7eb;color:#9ca3af}',
        '.m-rew-card-btn:active:not(:disabled){transform:scale(.95)}',
        '.m-rew-card-btn:hover:not(:disabled){transform:translateY(-1px);box-shadow:0 3px 8px rgba(255,165,0,.4)}',
        '.m-rew-empty{padding:40px 20px;text-align:center;color:#667781;font-size:14px}',
    ].join('');
    document.head.appendChild(s);
}

function createChip(){
    if(chip) return;
    chip = document.createElement('button');
    chip.id = 'm-rew-chip';
    chip.type = 'button';
    chip.setAttribute('aria-label', 'Punkte, Level und Belohnungen');
    chip.innerHTML = '<span class="m-rew-ico">\u2B50</span><span id="m-rew-bal">--</span>' +
        '<span class="m-rew-lvl" id="m-rew-lvl" style="display:none"></span>';
    document.body.appendChild(chip);

    var handler = function(e){
        if(e) { e.preventDefault(); e.stopPropagation(); }
        openSheet();
    };
    chip.addEventListener('click', handler);
    chip.addEventListener('touchend', handler, { passive: false });
}

function applyLevelBadge(){
    var el = document.getElementById('m-rew-lvl');
    if(!el) return;
    if(lastLevel && lastLevel >= 1){
        el.textContent = 'Lvl ' + lastLevel;
        el.title = lastLevelName || '';
        el.style.display = '';
    } else {
        el.style.display = 'none';
    }
}

async function openSheet(){
    if(document.querySelector('.m-rew-sheet')) return;

    var lvlBig = (lastLevel && lastLevel >= 1)
        ? '<span class="m-rew-lvl-big" id="m-rew-lvl-big">Lvl ' + lastLevel + ' \u00B7 ' + escHtml(lastLevelName) + '</span>'
        : '';

    var sheet = document.createElement('div');
    sheet.className = 'm-rew-sheet';
    sheet.innerHTML =
        '<div class="m-rew-sheet-inner">' +
        '<div class="m-rew-sheet-head">' +
        '<h2>\u{1F381} Belohnungen ' + lvlBig +
        ' <span class="m-rew-bal-big" id="m-rew-bal-big" title="Verf\u00FCgbares Guthaben">\u2026</span></h2>' +
        '<button class="m-rew-sheet-x" data-x>\u00D7</button>' +
        '</div>' +
        '<div class="m-rew-sheet-body" id="m-rew-sheet-body">' +
        '<div class="m-rew-empty">Lade\u2026</div>' +
        '</div></div>';
    document.body.appendChild(sheet);

    var close = function(){ sheet.remove(); };
    sheet.querySelector('[data-x]').addEventListener('click', close);
    sheet.addEventListener('click', function(e){ if(e.target===sheet) close(); });

    var rewardsP = API.get('/gamification/rewards').catch(function(){ return null; });
    var earnP = API.get('/gamification/earn-rules').catch(function(){ return null; });

    var rd = await rewardsP;
    var ed = await earnP;

    var balance = (rd && typeof rd.balance === 'number') ? rd.balance : 0;
    var rewards = (rd && rd.rewards) || [];
    var earnRules = (ed && (ed.rules || ed.earn_rules || ed.items)) || [];
    var levels = (rd && rd.levels) || null;   // v2.6

    var balBig = document.getElementById('m-rew-bal-big');
    if(balBig) balBig.textContent = '\u2B50 ' + fmtPts(balance);

    // v2.6: Header-Badge nachziehen, falls balance() noch nicht gepollt hat
    if(levels && levels.level){
        lastLevel = levels.level;
        if(levels.level_name) lastLevelName = levels.level_name;
        var lb = document.getElementById('m-rew-lvl-big');
        if(lb) lb.textContent = 'Lvl ' + lastLevel + ' \u00B7 ' + lastLevelName;
        applyLevelBadge();
    }

    var body = document.getElementById('m-rew-sheet-body');
    if(!body) return;
    body.innerHTML =
        renderLevelSection(levels, balance) +
        renderEarnSection(earnRules) +
        renderRewardsSection(rewards, balance);

    // v2.6: Balken erst nach dem Einfuegen setzen -> Animation laeuft sichtbar
    var fill = body.querySelector('.m-rew-lvlbar-fill');
    if(fill){
        var pct = parseInt(fill.getAttribute('data-pct'), 10) || 0;
        setTimeout(function(){ fill.style.width = pct + '%'; }, 60);
    }

    var lvlToggle = body.querySelector('.m-rew-lvltoggle');
    var lvlList = body.querySelector('.m-rew-lvllist');
    if(lvlToggle && lvlList){
        lvlToggle.addEventListener('click', function(){
            lvlToggle.classList.toggle('m-rew-lvl-open');
            lvlList.classList.toggle('m-rew-lvl-show');
        });
    }

    var earnBanner = body.querySelector('.m-rew-earn');
    var earnList = body.querySelector('.m-rew-earn-list');
    if(earnBanner && earnList){
        earnBanner.addEventListener('click', function(){
            earnBanner.classList.toggle('m-rew-earn-open');
            earnList.classList.toggle('m-rew-earn-show');
        });
    }

    body.querySelectorAll('[data-redeem]').forEach(function(btn){
        btn.addEventListener('click', async function(){
            var id = btn.getAttribute('data-redeem');
            var cost = parseInt(btn.getAttribute('data-cost'),10) || 0;
            if(!confirm('Diese Belohnung f\u00FCr ' + cost + ' Punkte einl\u00F6sen?')) return;
            btn.disabled = true;
            btn.textContent = '\u2026';
            try{
                var res = await API.post('/gamification/redeem/' + id);
                if(res){
                    if(typeof Toast !== 'undefined') Toast.success(res.effect && res.effect.message || 'Eingel\u00F6st!');
                    close();
                    setTimeout(updateBalance, 500);
                }
            } catch(e){
                if(typeof Toast !== 'undefined') Toast.error('Einl\u00F6sung fehlgeschlagen');
                btn.disabled = false;
                btn.textContent = cost + ' P einl\u00F6sen';
            }
        });
    });
}

// v2.7: Gesamt-XP (Lifetime) aus dem levels-Block ableiten.
// Bevorzugt das Backend-Feld, sonst rechnerisch aus der naechsten Schwelle.
// Gibt null zurueck, wenn beides fehlt (z.B. Max-Level bei altem Backend).
function lifetimeXp(lv){
    if(!lv) return null;
    if(typeof lv.lifetime_points === 'number') return lv.lifetime_points;
    if(typeof lv.next_level_at === 'number' && typeof lv.points_to_next === 'number'){
        return lv.next_level_at - lv.points_to_next;
    }
    return null;
}

// v2.6: Fortschritt zur naechsten Stufe + aufklappbare Stufen-Leiter.
// v2.7: + Guthaben/Gesamt-XP-Statistik, damit "Lvl 2 bei 472 Punkten"
//       nicht mehr wie ein Fehler aussieht.
// Fehlt der levels-Block (alter Backend-Stand), wird nichts gerendert.
function renderLevelSection(lv, balance){
    if(!lv || !lv.level) return '';

    var pct = Math.max(0, Math.min(100, parseInt(lv.level_progress, 10) || 0));
    var isMax = lv.is_max_level === true;
    var bal = parseInt(balance, 10) || 0;
    var xp = lifetimeXp(lv);

    var nextLine = isMax
        ? '\u{1F451} H\u00F6chste Stufe erreicht'
        : 'Noch <b>' + fmtPts(lv.points_to_next) + '</b> Punkte bis Lvl ' + (lv.level + 1) +
          (lv.next_level_name ? ' \u00B7 ' + escHtml(lv.next_level_name) : '');

    var stats =
        '<div class="m-rew-lvlbox-stats">' +
        '<div class="m-rew-stat">' +
        '<span class="m-rew-stat-val">\u2B50 ' + fmtPts(bal) + '</span>' +
        '<span class="m-rew-stat-lbl">Guthaben zum Einl\u00F6sen</span>' +
        '</div>' +
        (xp === null ? '' :
            '<div class="m-rew-stat">' +
            '<span class="m-rew-stat-val">\u{1F3C6} ' + fmtPts(xp) + '</span>' +
            '<span class="m-rew-stat-lbl">Gesamt-XP (z\u00E4hlt f\u00FCrs Level)</span>' +
            '</div>') +
        '</div>';

    var hint = (xp !== null && xp > bal)
        ? '<div class="m-rew-lvlbox-hint">Eingel\u00F6ste Punkte kosten dich kein Level \u2014 dein Level richtet sich nach den Gesamt-XP.</div>'
        : '';

    var box =
        '<div class="m-rew-lvlbox">' +
        '<div class="m-rew-lvlbox-top">' +
        '<span class="m-rew-lvlbox-now">Lvl ' + lv.level + ' \u00B7 ' + escHtml(lv.level_name || '') + '</span>' +
        '<span class="m-rew-lvlbox-pct">' + pct + '%</span>' +
        '</div>' +
        '<div class="m-rew-lvlbar"><div class="m-rew-lvlbar-fill" data-pct="' + pct + '"></div></div>' +
        '<div class="m-rew-lvlbox-next">' + nextLine + '</div>' +
        stats + hint +
        '</div>';

    var ladder = lv.ladder;
    if(!ladder || !ladder.length) return box;

    var rows = '';
    ladder.forEach(function(l){
        var cls, mark;
        if(lv.level > l.lv){ cls = 'is-done';    mark = '\u2705'; }
        else if(lv.level === l.lv){ cls = 'is-current'; mark = '\u{1F4CD}'; }
        else { cls = 'is-locked';  mark = '\u{1F512}'; }
        rows +=
            '<div class="m-rew-lvlrow ' + cls + '">' +
            '<div class="m-rew-lvlrow-mark">' + mark + '</div>' +
            '<div class="m-rew-lvlrow-name">Lvl ' + l.lv + ' \u00B7 ' + escHtml(l.name) + '</div>' +
            '<div class="m-rew-lvlrow-min">' + (l.min === 0 ? 'Start' : fmtPts(l.min)) + '</div>' +
            '</div>';
    });

    return box +
        '<div class="m-rew-lvltoggle">' +
        '<div class="m-rew-lvltoggle-txt">\u{1F3C6} Alle ' + ladder.length + ' Stufen ansehen</div>' +
        '<div class="m-rew-lvltoggle-chev">\u25BC</div>' +
        '</div>' +
        '<div class="m-rew-lvllist">' + rows + '</div>';
}

function renderEarnSection(rules){
    if(!rules || !rules.length) return '';
    var groups = {};
    rules.forEach(function(r){
        var c = r.category || 'special';
        if(!groups[c]) groups[c] = [];
        groups[c].push(r);
    });
    var labels = {
        'daily': 'T\u00E4glich', 'engage': 'Aktivit\u00E4t', 'learn': 'Lernen',
        'once': 'Einmalig', 'special': 'Besondere Aktionen'
    };
    var listHtml = '';
    ['daily','engage','learn','once','special'].forEach(function(c){
        if(!groups[c]) return;
        listHtml += '<div class="m-rew-earn-cat">' + escHtml(labels[c] || c) + '</div>';
        groups[c].forEach(function(r){
            var meta = '';
            if(r.is_once == 1) meta = 'Einmalig';
            else if(r.max_per_day) meta = 'Max ' + r.max_per_day + '/Tag';
            listHtml +=
                '<div class="m-rew-earn-rule">' +
                '<div class="m-rew-earn-rule-ico">' + escHtml(r.icon || '\u{2B50}') + '</div>' +
                '<div class="m-rew-earn-rule-info">' +
                '<div class="m-rew-earn-rule-label">' + escHtml(r.label) + '</div>' +
                (meta ? '<div class="m-rew-earn-rule-meta">' + meta + '</div>' : '') +
                '</div>' +
                '<div class="m-rew-earn-rule-pts">+' + (parseInt(r.points,10) || 0) + '</div>' +
                '</div>';
        });
    });
    return '<div class="m-rew-earn">' +
           '<div class="m-rew-earn-ico">\u{1F4A1}</div>' +
           '<div class="m-rew-earn-txt">So verdienst du Punkte<small>Tippe um die ' + rules.length + ' Aktionen zu sehen</small></div>' +
           '<div class="m-rew-earn-chev">\u{25BC}</div>' +
           '</div>' +
           '<div class="m-rew-earn-list">' + listHtml + '</div>';
}

function renderRewardsSection(rewards, balance){
    if(!rewards || !rewards.length){
        return '<div class="m-rew-empty">Aktuell sind keine Belohnungen verf\u00FCgbar.</div>';
    }
    var html = '<div class="m-rew-section-title">\u{1F3C6} Belohnungen einl\u00F6sen</div>';
    rewards.forEach(function(r){
        var cost = parseInt(r.points_cost, 10) || 0;
        var canAfford = balance >= cost;
        var alreadyRedeemed = parseInt(r.already_redeemed||0) > 0;
        var repeatableTypes = ['post_boost','super_like','coach_dm','ai_premium','coaching_discount','multiplier','referral_boost'];
        var isRepeatable = repeatableTypes.indexOf(r.reward_type) !== -1;
        var maxedOut = r.max_redemptions && r.current_redemptions >= r.max_redemptions;
        var disabled = !canAfford || (alreadyRedeemed && !isRepeatable) || maxedOut;
        var btnText = cost + ' P einl\u00F6sen';
        if(maxedOut) btnText = 'Ausverkauft';
        else if(alreadyRedeemed && !isRepeatable) btnText = '\u2713 Eingel\u00F6st';
        else if(!canAfford) btnText = 'Brauchst ' + fmtPts(cost - balance) + ' P';
        html +=
            '<div class="m-rew-card">' +
            '<div class="m-rew-card-ico">' + escHtml(rewardIcon(r.reward_type)) + '</div>' +
            '<div class="m-rew-card-info">' +
            '<div class="m-rew-card-title">' + escHtml(r.title) + '</div>' +
            (r.description ? '<div class="m-rew-card-desc">' + escHtml(r.description) + '</div>' : '') +
            '</div>' +
            '<button class="m-rew-card-btn" data-redeem="' + r.id + '" data-cost="' + cost + '"' +
            (disabled ? ' disabled' : '') + '>' + btnText + '</button>' +
            '</div>';
    });
    return html;
}

function rewardIcon(type){
    var map = {
        'badge':'\u{1F3C6}', 'avatar_frame':'\u{1F31F}', 'post_boost':'\u{1F451}',
        'coach_dm':'\u{1F4DC}', 'multiplier':'\u{1F680}', 'referral_boost':'\u{1F465}',
        'super_like':'\u{2728}', 'ai_premium':'\u{1F916}', 'pdf_unlock':'\u{1F4C4}',
        'event_vip':'\u{1F39F}', 'coaching_discount':'\u{1F4B0}', 'space_premium':'\u{1F511}'
    };
    return map[type] || '\u{1F381}';
}

async function updateBalance(){
    if(!isMember()) return;
    try{
        var data = await API.get('/gamification/balance');
        var balance = (data && typeof data.points === 'number') ? data.points : null;
        // v2.5: Level-Info uebernehmen (fail-silent -> alte Werte behalten)
        if(data && typeof data.level === 'number' && data.level >= 1){
            var lvlChanged = data.level !== lastLevel;
            lastLevel = data.level;
            if(data.level_name) lastLevelName = data.level_name;
            if(lvlChanged) applyLevelBadge();
        }
        if(balance === null) return;
        if(balance !== lastBalance){
            var prev = lastBalance;
            lastBalance = balance;
            var bal = document.getElementById('m-rew-bal');
            if(bal){
                bal.textContent = balance;
                if(prev !== null && balance > prev && chip){
                    chip.classList.add('m-rew-pulse');
                    setTimeout(function(){ chip.classList.remove('m-rew-pulse'); }, 600);
                }
            }
        }
    } catch(e){}
}

function init(){
    if(booted) return;
    if(!isMember()) return;
    booted = true;
    injectCSS();
    createChip();
    updateBalance();
    setInterval(updateBalance, POLL_MS);
    // v2.3: Sofort-Refresh wenn Punkte vergeben werden (Trigger aus member-points-toast.js)
    window.addEventListener('gulu:points-changed', function(){
        setTimeout(updateBalance, 300);
    });
}

// v2.4: erst clearen wenn init() erfolgreich gebootet hat + auf role warten
var bootInt = setInterval(function(){
    if(typeof State!=='undefined' && State.user && State.user.role){
        init();
        if(booted) clearInterval(bootInt);
    }
}, 500);

})();
