/**
 * admin-home-context-chips.js v1.0
 * Ersetzt statische Chips durch datenbasierte, kontextabhängige Vorschläge.
 * Chips passen sich an: wenig Posts → "Post erstellen", keine Kurse → "Kurs anlegen", etc.
 */
(function(){
'use strict';

var _chipsLoaded = false;

/** Chip-Pool: Bedingung + Label + Aktion */
var CHIP_RULES = [
    // Credits kritisch
    { test: function(d){ return d.burn_rate && d.burn_rate.level === 'critical'; },
      chip: { l: '🚨 Credits aufladen', m: null, nav: '/admin/credits' }, priority: 1 },

    // Wenig Posts diese Woche
    { test: function(d){
        if (!d.sparklines || !d.sparklines.posts) return false;
        var total = d.sparklines.posts.reduce(function(a,b){return a+b.value},0);
        return total < 5;
      },
      chip: { l: '✍️ Post erstellen', m: 'Community-Post erstellen' }, priority: 3 },

    // Kein Funnel
    { test: function(d){ return d._dashboard && (d._dashboard.content?.funnels ?? 0) === 0; },
      chip: { l: '🚀 Ersten Funnel bauen', m: 'Funnel erstellen' }, priority: 4 },

    // Kein Kurs
    { test: function(d){ return d._dashboard && (d._dashboard.content?.courses ?? 0) === 0; },
      chip: { l: '📚 Kurs erstellen', m: 'Kurs erstellen' }, priority: 4 },

    // Viele inaktive Members
    { test: function(d){
        var ins = (d.insights || []).find(function(i){ return i.type === 'churn_warning'; });
        return !!ins;
      },
      chip: { l: '⚠️ Member-Analyse', m: null, nav: '/admin/members' }, priority: 5 },

    // Funnel-Anomalie
    { test: function(d){
        var ins = (d.insights || []).find(function(i){ return i.type === 'funnel_anomaly'; });
        return !!ins;
      },
      chip: { l: '📉 Funnel optimieren', m: null, nav: '/admin/funnels' }, priority: 5 },

    // Ghost Members
    { test: function(d){
        var ins = (d.insights || []).find(function(i){ return i.type === 'ghost_members'; });
        return !!ins;
      },
      chip: { l: '👻 Neue Member aktivieren', m: 'Wie kann ich neue Member besser onboarden?' }, priority: 6 },

    // Kurs-Abschlüsse → Gratulations-Post
    { test: function(d){
        var ins = (d.insights || []).find(function(i){ return i.type === 'course_completions'; });
        return !!ins;
      },
      chip: { l: '🎓 Gratulations-Post', m: 'Erstelle einen Gratulations-Post für Member die einen Kurs abgeschlossen haben' }, priority: 6 },

    // Immer verfügbar (Fallback-Chips)
    { test: function(){ return true; },
      chip: { l: '📊 Analytics', m: null, nav: '/admin/analytics' }, priority: 10 },
    { test: function(){ return true; },
      chip: { l: '💡 Quick-Wins', m: 'Was sind meine Top 3 Quick-Wins für heute?' }, priority: 10 },
    { test: function(){ return true; },
      chip: { l: '📝 Content-Idee', m: 'Gib mir eine Content-Idee für meine Community' }, priority: 11 },
    { test: function(){ return true; },
      chip: { l: '🔍 Wochenanalyse', m: 'Gib mir eine detaillierte Wochenanalyse' }, priority: 11 },
];

/**
 * Baut kontextabhängige Chips basierend auf Insights + Dashboard-Daten
 */
function buildContextChips(insightsData, dashboardData) {
    var data = Object.assign({}, insightsData || {});
    data._dashboard = dashboardData || {};

    var matched = [];
    CHIP_RULES.forEach(function(rule) {
        try {
            if (rule.test(data)) {
                matched.push({ chip: rule.chip, priority: rule.priority });
            }
        } catch(e) {}
    });

    // Sort by priority, take top 5
    matched.sort(function(a,b){ return a.priority - b.priority; });
    return matched.slice(0, 5).map(function(m){ return m.chip; });
}

/**
 * Rendert Chips in die Chat-Box
 */
function renderChips(chips) {
    var container = document.getElementById('ah-chips');
    if (!container) return;

    container.innerHTML = chips.map(function(c) {
        if (c.nav) {
            return '<button class="ah-chip ah-chip-ctx" data-nav="' + c.nav + '">' + c.l + '</button>';
        }
        return '<button class="ah-chip ah-chip-ctx" data-msg="' + H.esc(c.m || '') + '">' + c.l + '</button>';
    }).join('');

    // Bind events
    container.querySelectorAll('.ah-chip-ctx').forEach(function(btn) {
        btn.addEventListener('click', function() {
            if (btn.dataset.nav) {
                Router.navigate(btn.dataset.nav);
            } else if (btn.dataset.msg) {
                // Trigger chat message
                var input = document.getElementById('ah-input');
                if (input) {
                    input.value = btn.dataset.msg;
                    input.dispatchEvent(new Event('input'));
                    // Simulate Enter
                    var enterEvent = new KeyboardEvent('keydown', { key: 'Enter', bubbles: true });
                    input.dispatchEvent(enterEvent);
                }
            }
        });
    });
}

/**
 * Lädt Daten und rendert Chips
 */
async function loadAndRenderChips() {
    if (location.pathname !== '/admin/home') return;
    if (_chipsLoaded) return;
    _chipsLoaded = true;

    var insightsData = null;
    var dashboardData = null;

    try {
        // Insights parallel laden (evtl. schon von live-insights geladen)
        var results = await Promise.all([
            API.get('/admin/home-insights').catch(function(){ return null; }),
            API.get('/admin/dashboard').catch(function(){ return null; })
        ]);
        insightsData = results[0];
        dashboardData = results[1];
    } catch(e) {}

    var chips = buildContextChips(insightsData, dashboardData);
    if (chips.length) renderChips(chips);
}

/* CSS für kontextabhängige Chips */
var css = document.createElement('style');
css.id = 'ah-ctx-chips-css';
css.textContent = [
    '.ah-chip-ctx{transition:all .2s !important;position:relative}',
    '.ah-chip-ctx:first-child{border-color:#6366f1 !important;color:#4f46e5 !important;background:#eef2ff !important;font-weight:600 !important}',
    '.ah-chip-ctx:first-child:hover{background:#e0e7ff !important}',
].join('\n');
if (document.getElementById('ah-ctx-chips-css')) document.getElementById('ah-ctx-chips-css').remove();
document.head.appendChild(css);

/* Route-Watch */
var _lastP = '';
setInterval(function() {
    var p = location.pathname;
    if (p !== _lastP) { _lastP = p; _chipsLoaded = false; }
    if (p === '/admin/home' && !_chipsLoaded) {
        setTimeout(loadAndRenderChips, 2500);
    }
}, 400);

if (location.pathname === '/admin/home') {
    setTimeout(loadAndRenderChips, 2500);
}

})();
