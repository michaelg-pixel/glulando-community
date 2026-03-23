/**
 * admin-home-greeting-patch.js v3.4
 * v3.4: Prompt enthält gültige Routen-Liste → KI generiert nur echte Pfade
 * v3.3: dynamicGreeting als window.ahDynamicGreeting exponiert
 * v3.2: parseAndRenderActions + parallel fetch
 */
(function(){

var _running = false;

/* Gültige Routen für ##ACTIONS## targets */
var VALID_ROUTES = '/admin/courses,/admin/webinars,/admin/vsls,/admin/funnels,/admin/landing-pages,/admin/members,/admin/analytics,/admin/credits,/admin/branding,/admin/settings,/admin/support,/admin/push,/admin/rag,/admin/integrations,/admin/referral,/admin/gamification,/admin/telephony,/admin/spaces,/admin/booking,/admin/content,/admin/quizzes,/admin/coaching,/admin/behavioral,/feed,/dashboard';

function showSkeleton(bub){
    bub.innerHTML =
        '<span class="ah-skel ah-skel-l"></span>' +
        '<span class="ah-skel ah-skel-m"></span>' +
        '<span class="ah-skel ah-skel-s"></span>';
    injectSkeletonCSS();
}

function injectSkeletonCSS(){
    if(document.getElementById('ah-skel-css')) return;
    var s = document.createElement('style'); s.id = 'ah-skel-css';
    s.textContent =
        '.ah-skel{display:block;border-radius:6px;margin:5px 0;animation:ahSk 1.4s ease-in-out infinite}' +
        '.dark .ah-skel{background:rgba(255,255,255,0.07)}' +
        'body:not(.dark) .ah-skel{background:rgba(0,0,0,0.07)}' +
        '.ah-skel-l{height:14px;width:92%}.ah-skel-m{height:14px;width:75%}.ah-skel-s{height:14px;width:55%}' +
        '@keyframes ahSk{0%,100%{opacity:.5}50%{opacity:1}}';
    document.head.appendChild(s);
}

async function buildContext(){
    var wa = (typeof State !== 'undefined' && State.webapp) || {};
    var parts = ['Uhrzeit: ' + new Date().getHours() + ' Uhr'];
    if(wa.member_count !== undefined) parts.push('Members: ' + wa.member_count);

    var results = await Promise.allSettled([
        API.get('/credits/balance'),
        API.get('/admin/courses?limit=5')
    ]);

    var crRes = results[0];
    if(crRes.status === 'fulfilled' && crRes.value && typeof crRes.value.balance === 'number')
        parts.push('Credits: ' + crRes.value.balance);

    var coRes = results[1];
    if(coRes.status === 'fulfilled'){
        var list = Array.isArray(coRes.value?.data) ? coRes.value.data : (Array.isArray(coRes.value) ? coRes.value : []);
        parts.push('Kurse: ' + list.length + (list.length ? ' (' + list.slice(0,3).map(function(c){return c.title||'?';}).join(', ') + ')' : ''));
    }

    return {
        type: 'admin_home_greeting',
        page: '/admin/home',
        page_title: 'KI-Home',
        page_content: parts.join(' | ')
    };
}

async function dynamicGreeting(targetBub){
    if(location.pathname !== '/admin/home') return;
    if(_running) return;
    _running = true;

    var bub = targetBub || document.querySelector('#ah-msgs .ah-msg-ai:first-child .ah-bub');
    if(!bub){ _running = false; return; }

    showSkeleton(bub);

    var ctx;
    try { ctx = await buildContext(); }
    catch(_){ ctx = {type:'admin_home_greeting', page:'/admin/home', page_title:'KI-Home', page_content:''}; }

    /* v3.4: Prompt mit g\u00fcltigen Routen */
    var prompt = 'Begr\u00fc\u00dfe mich kurz (2-3 S\u00e4tze). Nenne relevante Daten. '
        + 'Dann 2-3 Vorschl\u00e4ge als ##ACTIONS##[{"label":"...","action":"navigate","target":"ROUTE"}]##ACTIONS##. '
        + 'WICHTIG: "target" MUSS exakt eine dieser Routen sein: ' + VALID_ROUTES + '. '
        + 'Wenn action="followup", ist target der Text der als Nachricht gesendet wird. '
        + 'Erfinde KEINE eigenen Pfade.';

    try {
        var res = await API.post('/bubble/message', { message: prompt, context: ctx });
        var finalBub = targetBub || document.querySelector('#ah-msgs .ah-msg-ai:first-child .ah-bub');
        if(finalBub && res?.message){
            var html = typeof renderMarkdown === 'function' ? renderMarkdown(res.message) : res.message;
            if(typeof window.parseAndRenderActions === 'function') html = window.parseAndRenderActions(html);
            finalBub.innerHTML = html;
        } else if(finalBub){
            finalBub.innerHTML = 'Hallo! Was m\u00f6chtest du heute angehen?';
        }
    } catch(_){
        var fallBub = targetBub || document.querySelector('#ah-msgs .ah-msg-ai:first-child .ah-bub');
        if(fallBub) fallBub.innerHTML = 'Hallo! Was m\u00f6chtest du heute angehen?';
    }

    _running = false;
}

window.ahDynamicGreeting = dynamicGreeting;

var _obsTriggered = false;
var _obs = new MutationObserver(function(muts){
    if(_obsTriggered || location.pathname !== '/admin/home') return;
    for(var i=0; i<muts.length; i++){
        for(var j=0; j<muts[i].addedNodes.length; j++){
            var n = muts[i].addedNodes[j];
            if(!n || n.nodeType !== 1) continue;
            if(n.id === 'ah-wrap' || n.querySelector?.('#ah-wrap')){
                _obsTriggered = true;
                _obs.disconnect();
                setTimeout(dynamicGreeting, 50);
                return;
            }
        }
    }
});
_obs.observe(document.body, {childList:true, subtree:true});

var _lastPath = location.pathname;
setInterval(function(){
    var p = location.pathname;
    if(p !== _lastPath){
        if(p === '/admin/home'){
            _obsTriggered = false;
            _running = false;
            setTimeout(dynamicGreeting, 100);
        }
        _lastPath = p;
    }
}, 400);

})();
