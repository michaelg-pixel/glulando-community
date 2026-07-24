/**
 * community-widgets-dark-patch.js v1.0
 * Dark-Mode-Overrides fuer den Widget-Drawer + Pin-Sidebar.
 *
 * Problem: community-widgets-sidebar.js / -extras-patch.js rendern alle
 * Farben hart (inline + #cw-css) auf Light. Bei body.dark war u.a. der
 * Referral-Link (#f8fafc Box mit hellem Text) unlesbar.
 *
 * Loesung: reines CSS-Override unter body.dark. Keine Logik-Aenderung,
 * kein Re-Render, additiv. Deckt Inline-Styles via !important ab.
 */
(function(){
'use strict';

if(document.getElementById('cw-dark-css')) return;

var D = {
    bg:      '#111b21',  /* Drawer/Panel-Hintergrund */
    card:    '#1f2c34',  /* Card */
    card2:   '#182229',  /* eingebettete Boxen (Link, Slides) */
    border:  '#2a3942',
    text:    '#e9edef',
    muted:   '#8696a0',
    accent:  '#00a884'
};

var css = [
    /* --- Drawer + Spalten --- */
    'body.dark #cw-drawer{background:' + D.bg + ';color:' + D.text + '}',
    'body.dark #cw-dash-col{background:' + D.bg + ';border-left-color:' + D.border + '}',
    'body.dark .cw-drawer-head{border-bottom-color:' + D.border + '}',
    'body.dark .cw-drawer-close{color:' + D.muted + '}',

    /* --- Tabs --- */
    'body.dark .cw-tabs{border-bottom-color:' + D.border + '}',
    'body.dark .cw-tab{color:' + D.muted + '}',
    'body.dark .cw-tab.active{color:' + D.accent + ';background:rgba(0,168,132,.12)}',

    /* --- Cards --- */
    'body.dark .cw-card{background:' + D.card + ';border-color:' + D.border + ';color:' + D.text + '}',
    'body.dark .cw-h{color:' + D.text + '}',
    'body.dark .cw-h-handle{color:' + D.muted + '}',
    'body.dark .cw-h-actions button{color:' + D.muted + '}',
    'body.dark .cw-h-actions button:hover{background:' + D.card2 + ';color:' + D.text + '}',
    'body.dark .cw-section-label{color:' + D.muted + '}',
    'body.dark .cw-empty{color:' + D.muted + '}',

    /* --- Referral-Link-Box (Hauptproblem) --- */
    'body.dark .cw-card [style*="background:#f8fafc"],' +
    'body.dark .cw-card [style*="background:#f1f5f9"]{' +
        'background:' + D.card2 + ' !important;' +
        'border-color:' + D.border + ' !important;' +
        'color:' + D.text + ' !important}',
    'body.dark .cw-ref-pts{color:' + D.muted + '}',
    'body.dark .cw-ref-pts strong{color:' + D.text + '}',
    'body.dark .cw-ref-pts .cw-old-pts{color:' + D.muted + '}',

    /* --- Zeilen / Listen --- */
    'body.dark .cw-row{color:' + D.text + '}',
    'body.dark .cw-row .cw-av{background:' + D.card2 + ';color:' + D.text + '}',
    'body.dark .cw-row .cw-meta{color:' + D.muted + '}',
    'body.dark .cw-bar{background:' + D.card2 + '}',

    /* --- Events --- */
    'body.dark .cw-ev-row:hover{background:' + D.card2 + '}',
    'body.dark .cw-ev-thumb{background-color:' + D.card2 + ';color:' + D.muted + '}',
    'body.dark .cw-ev-title{color:' + D.text + ' !important}',

    /* --- Buttons / Links --- */
    'body.dark .cw-add-btn{background:transparent;border-color:' + D.border + ';color:' + D.muted + '}',
    'body.dark .cw-add-btn:hover{border-color:' + D.accent + ';color:' + D.accent + ';background:rgba(0,168,132,.10)}',
    'body.dark .cw-quick-link{background:' + D.card2 + ';border-color:' + D.border + ';color:' + D.text + '}',
    'body.dark .cw-quick-link:hover{border-color:' + D.accent + ';color:' + D.accent + '}',

    /* --- Formulare --- */
    'body.dark .cw-input{background:' + D.card2 + ';border-color:' + D.border + ';color:' + D.text + '}',
    'body.dark .cw-input::placeholder{color:' + D.muted + '}',

    /* --- Modals (Katalog / Editor) --- */
    'body.dark .cw-modal-inner{background:' + D.bg + ';color:' + D.text + '}',
    'body.dark .cw-modal-head{border-bottom-color:' + D.border + '}',
    'body.dark .cw-cat-item{background:' + D.card + ';border-color:' + D.border + '}',
    'body.dark .cw-cat-item:hover{border-color:' + D.accent + ';background:rgba(0,168,132,.10)}',

    /* --- Extras-Patch (Bestseller / Deal / Carousel / Trending) --- */
    'body.dark .cw-bs-item{border-bottom-color:' + D.border + ' !important}',
    'body.dark .cw-bs-item div[style*="color:#1e293b"]{color:' + D.text + ' !important}',
    'body.dark .cw-card a[style*="border-bottom:1px solid #f1f5f9"]{' +
        'border-bottom-color:' + D.border + ' !important}',
    'body.dark .cw-card a div[style*="color:#1e293b"]{color:' + D.text + ' !important}',
    'body.dark .cw-rec-img,' +
    'body.dark .cw-cs-slide img{background:' + D.card2 + ' !important}',
    'body.dark .cw-video-title{color:' + D.text + '}',
    'body.dark .cw-ad-disclosure{color:' + D.muted + '}',
    'body.dark .cw-ad-disclosure-info{color:' + D.muted + '}'
].join('\n');

var s = document.createElement('style');
s.id = 'cw-dark-css';
s.textContent = css;
document.head.appendChild(s);

})();
