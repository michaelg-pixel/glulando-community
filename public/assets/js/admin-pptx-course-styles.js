/**
 * glulando.de — PPTX Course Wizard Styles v1.1
 * v1.1: + Spinner fuer Bild-Generierung, slide-img-wrap
 */
(function(){
const css = `
#pcw-overlay{position:fixed;inset:0;z-index:9999;background:rgba(0,0,0,.6);display:flex;align-items:center;justify-content:center;opacity:0;transition:opacity .3s}
#pcw-overlay.pcw-visible{opacity:1}
.pcw-panel{background:var(--bg-primary,#fff);border-radius:16px;width:min(95vw,620px);max-height:90vh;display:flex;flex-direction:column;box-shadow:0 24px 64px rgba(0,0,0,.3);overflow:hidden}
.pcw-header{display:flex;align-items:center;justify-content:space-between;padding:14px 18px;border-bottom:1px solid var(--border-color,#e5e7eb)}
.pcw-header-left{display:flex;align-items:center;gap:8px;font-weight:600;font-size:15px}
.pcw-close{background:none;border:none;font-size:22px;cursor:pointer;color:var(--text-secondary,#666);padding:4px 8px;border-radius:8px}
.pcw-close:hover{background:var(--bg-hover,#f3f4f6)}
.pcw-body{flex:1;overflow-y:auto;padding:18px;-webkit-overflow-scrolling:touch}
.pcw-upload-zone{border:2px dashed var(--border-color,#d1d5db);border-radius:12px;padding:40px 24px;text-align:center;transition:border-color .2s,background .2s}
.pcw-upload-zone.pcw-drag{border-color:var(--primary,#6366f1);background:var(--primary-bg,#eef2ff)}
.pcw-upload-icon{font-size:40px;margin-bottom:8px}
.pcw-hint{color:var(--text-tertiary,#9ca3af);font-size:13px;margin-top:4px}
.pcw-btn{padding:8px 16px;border:1px solid var(--border-color,#d1d5db);border-radius:8px;background:var(--bg-primary,#fff);cursor:pointer;font-size:13px;font-weight:500;transition:all .15s}
.pcw-btn:hover{background:var(--bg-hover,#f3f4f6)}
.pcw-btn-primary{background:var(--primary,#6366f1);color:#fff;border-color:var(--primary,#6366f1)}
.pcw-btn-primary:hover{opacity:.9}
.pcw-btn-secondary{background:var(--bg-secondary,#f9fafb);border-color:var(--border-color,#d1d5db)}
.pcw-btn:disabled{opacity:.5;cursor:not-allowed}
.pcw-progress-wrap{text-align:center;padding:20px 0}
.pcw-progress-bar{height:6px;background:var(--bg-tertiary,#e5e7eb);border-radius:3px;overflow:hidden;margin:12px 0}
.pcw-progress-fill{height:100%;background:var(--primary,#6366f1);border-radius:3px;width:0;transition:width .4s}
.pcw-step-header{display:flex;align-items:center;gap:10px;margin-bottom:12px}
.pcw-title-input{flex:1;font-size:16px;font-weight:600;border:1px solid var(--border-color,#d1d5db);border-radius:8px;padding:8px 12px;background:var(--bg-primary,#fff);color:var(--text-primary,#111)}
.pcw-badge{background:var(--primary-bg,#eef2ff);color:var(--primary,#6366f1);padding:4px 10px;border-radius:20px;font-size:12px;font-weight:600;white-space:nowrap}
.pcw-actions-row{display:flex;gap:8px;margin-bottom:14px;flex-wrap:wrap}
.pcw-slides-list{display:flex;flex-direction:column;gap:12px}
.pcw-slide-card{border:1px solid var(--border-color,#e5e7eb);border-radius:10px;padding:12px;background:var(--bg-secondary,#f9fafb)}
.pcw-slide-header{display:flex;align-items:center;gap:8px;margin-bottom:8px}
.pcw-slide-num{width:26px;height:26px;border-radius:50%;background:var(--primary,#6366f1);color:#fff;display:flex;align-items:center;justify-content:center;font-size:12px;font-weight:700;flex-shrink:0}
.pcw-slide-title{flex:1;font-weight:500;border:1px solid transparent;border-radius:6px;padding:4px 8px;font-size:14px;background:transparent}
.pcw-slide-title:focus{border-color:var(--primary,#6366f1);background:var(--bg-primary,#fff);outline:none}
.pcw-slide-img-wrap{min-height:0}
.pcw-slide-img{width:100%;border-radius:8px;margin-bottom:8px;border:1px solid var(--border-color,#e5e7eb)}
.pcw-slide-fields{display:flex;flex-direction:column;gap:6px}
.pcw-slide-fields label{font-size:11px;font-weight:600;color:var(--text-secondary,#6b7280);text-transform:uppercase;letter-spacing:.3px}
.pcw-input-sm{border:1px solid var(--border-color,#d1d5db);border-radius:6px;padding:6px 10px;font-size:13px;background:var(--bg-primary,#fff);color:var(--text-primary,#111)}
.pcw-input-sm:focus,.pcw-script-area:focus{border-color:var(--primary,#6366f1);outline:none}
.pcw-script-area{border:1px solid var(--border-color,#d1d5db);border-radius:6px;padding:8px 10px;font-size:13px;resize:vertical;min-height:60px;font-family:inherit;background:var(--bg-primary,#fff);color:var(--text-primary,#111)}
.pcw-bottom-bar{display:flex;gap:8px;justify-content:flex-end;padding-top:14px;border-top:1px solid var(--border-color,#e5e7eb);margin-top:14px;position:sticky;bottom:0;background:var(--bg-primary,#fff);padding-bottom:4px}
.pcw-done{text-align:center;padding:40px 20px}
.pcw-done h3{margin:0 0 4px;font-size:18px}
.pcw-done-actions{margin-top:20px;display:flex;gap:8px;justify-content:center;flex-wrap:wrap}
.pcw-spinner{display:inline-block;width:16px;height:16px;border:2px solid #3b82f6;border-top-color:transparent;border-radius:50%;animation:pcw-spin .8s linear infinite}
@keyframes pcw-spin{to{transform:rotate(360deg)}}
@media(max-width:640px){.pcw-panel{width:100vw;height:100vh;max-height:100vh;border-radius:0}.pcw-body{padding:14px}}
body.dark .pcw-slide-card{background:var(--bg-tertiary,#1e1e1e)}
`;
const s=document.createElement('style');s.textContent=css;document.head.appendChild(s);
})();
