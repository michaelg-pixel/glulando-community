/**
 * webinar-register-flow.js v1.0
 * 
 * Handles the webinar → community registration flow:
 * 1. On /register page: reads webinar params from URL, pre-fills form
 * 2. After successful registration: auto-joins webinar + schedules push reminders
 * 3. Redirects to /dashboard
 * 
 * Works together with webinar-landing.php which redirects to
 * /register?webinar_id=X&wdate=Y&wtime=Z&name=N&email=E
 */
(function(){
'use strict';

// Only run on /register
if(location.pathname !== '/register') return;

var params = new URLSearchParams(location.search);
var webinarId = params.get('webinar_id');
if(!webinarId) return;

var wDate = params.get('wdate') || '';
var wTime = params.get('wtime') || '';
var wName = params.get('name') || '';
var wEmail = params.get('email') || '';

// Store webinar context for after registration
sessionStorage.setItem('gl_webinar_join', JSON.stringify({
    webinar_id: webinarId,
    selected_date: wDate,
    selected_time: wTime
}));

// Pre-fill form fields when they appear
var fillTimer = setInterval(function(){
    var nameField = document.getElementById('reg-first');
    var emailField = document.getElementById('reg-email');
    if(!nameField || !emailField) return;
    clearInterval(fillTimer);

    if(wName && !nameField.value) nameField.value = wName;
    if(wEmail && !emailField.value) emailField.value = wEmail;

    // Focus password field since name+email are pre-filled
    var pwField = document.getElementById('register-password');
    if(pwField && wName && wEmail) setTimeout(function(){ pwField.focus(); }, 300);
}, 200);

// After 10s stop trying
setTimeout(function(){ clearInterval(fillTimer); }, 10000);

// Hook into successful registration to auto-join webinar
var origNavigate = null;
var hookTimer = setInterval(function(){
    if(typeof Router === 'undefined' || typeof State === 'undefined') return;
    if(Router._webinarFlowHooked) return;
    Router._webinarFlowHooked = true;
    clearInterval(hookTimer);

    // Watch for successful registration (token becomes available)
    var checkToken = setInterval(function(){
        if(!State.token) return;
        var ctx = sessionStorage.getItem('gl_webinar_join');
        if(!ctx) { clearInterval(checkToken); return; }

        var data;
        try { data = JSON.parse(ctx); } catch(e) { clearInterval(checkToken); return; }
        sessionStorage.removeItem('gl_webinar_join');
        clearInterval(checkToken);

        // Auto-join webinar
        fetch('/api/v1/webinars/' + data.webinar_id + '/register', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Authorization': 'Bearer ' + State.token
            },
            body: JSON.stringify({
                selected_date: data.selected_date,
                selected_time: data.selected_time
            })
        }).then(function(r){ return r.json(); }).then(function(res){
            if(res.success) {
                console.log('[WebinarFlow] Auto-joined webinar #' + data.webinar_id);
                if(typeof Toast !== 'undefined') {
                    Toast.success('Willkommen! Du bist f\u00fcr das Webinar angemeldet.');
                }
            }
        }).catch(function(e){
            console.warn('[WebinarFlow] Join error:', e);
        });
    }, 500);

    // Stop checking after 30s
    setTimeout(function(){ clearInterval(checkToken); }, 30000);
}, 150);

})();
