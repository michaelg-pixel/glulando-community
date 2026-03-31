/**
 * admin-lp-builder-mobile-preview.js — Mobile Preview & Canvas Fix v1.1
 * v1.1: Fix text-align default mismatch (editor defaults center, preview had no default)
 * Fixes: Responsive font scaling in preview iframe + canvas overflow on mobile
 */
(function() {
if (typeof LPBuilder === 'undefined') return;

/* ── 1. Patch: Preview-iframe bekommt responsive Font-Regeln ── */
var _origPreview = LPBuilder.openPreview;
LPBuilder.openPreview = function() {
    _origPreview.call(LPBuilder);
    setTimeout(function() {
        var frame = document.getElementById('builder-preview-frame');
        if (!frame) return;
        var doc = frame.contentDocument || (frame.contentWindow && frame.contentWindow.document);
        if (!doc) return;
        var s = doc.createElement('style');
        s.textContent = [
            '/* Fix: Editor defaults headline text-align to center, preview must match */',
            '/* Inline styles (from elements with explicit textAlign) override this */',
            'h1,h2,h3,h4{text-align:center}',
            '',
            '@media(max-width:768px){',
            '  h1,h2,h3,[style*="font-size"]{max-width:100%;word-wrap:break-word;overflow-wrap:break-word}',
            '  h1{font-size:clamp(28px,6vw,48px)!important}',
            '  h2{font-size:clamp(24px,5vw,40px)!important}',
            '  h3{font-size:clamp(20px,4.5vw,32px)!important}',
            '  section{padding:32px 0!important}',
            '  .si{padding:0 16px!important}',
            '  [style*="font-size: 4"],[style*="font-size:4"],[style*="font-size: 5"],[style*="font-size:5"],[style*="font-size: 6"],[style*="font-size:6"]{',
            '    font-size:clamp(24px,6vw,48px)!important;line-height:1.2!important',
            '  }',
            '  [style*="font-size: 3"],[style*="font-size:3"]{',
            '    font-size:clamp(20px,5vw,36px)!important;line-height:1.3!important',
            '  }',
            '  [style*="padding: 60px"],[style*="padding:60px"]{padding:32px 0!important}',
            '  img{max-width:100%!important;height:auto!important}',
            '  a[style*="font-size"]{font-size:clamp(14px,3.5vw,18px)!important}',
            '}'
        ].join('\n');
        doc.head.appendChild(s);
    }, 150);
};

/* ── 2. CSS: Editor-Canvas mobile Constraints ── */
var css = document.createElement('style');
css.id = 'lpb-mobile-canvas-fix';
css.textContent = [
    '@media(max-width:768px){',
    '  #builder-canvas .b-el-content h1,',
    '  #builder-canvas .b-el-content h2,',
    '  #builder-canvas .b-el-content h3,',
    '  #builder-canvas .b-el-content [style*="font-size"]{',
    '    max-width:100%;word-wrap:break-word;overflow-wrap:break-word',
    '  }',
    '  #builder-canvas .b-el-content h1{font-size:clamp(22px,5vw,42px)!important;line-height:1.2!important}',
    '  #builder-canvas .b-el-content h2{font-size:clamp(20px,4.5vw,36px)!important;line-height:1.2!important}',
    '  #builder-canvas .b-el-content h3{font-size:clamp(18px,4vw,28px)!important;line-height:1.3!important}',
    '  #builder-canvas .b-section{overflow:hidden}',
    '  #builder-canvas .b-columns{grid-template-columns:1fr!important}',
    '  #builder-canvas .b-el-content img{max-width:100%!important;height:auto!important}',
    '  #builder-settings.open{max-height:55vh;box-shadow:0 -8px 30px rgba(0,0,0,.15)}',
    '  .builder-toolbar{height:auto;min-height:42px;padding:4px 6px}',
    '  .builder-toolbar .btn-group{order:10}',
    '  .b-preview-btn{padding:3px 6px!important}',
    '  .b-el-bar{font-size:9px;top:-22px;padding:1px 3px}',
    '}'
].join('\n');
document.head.appendChild(css);
})();
