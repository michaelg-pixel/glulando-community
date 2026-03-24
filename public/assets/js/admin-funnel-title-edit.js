/**
 * admin-funnel-title-edit.js v1.1 — Inline-Edit fuer Funnel-Name
 * Klick auf Titel -> Input-Feld, Enter/Blur speichert
 */
(function(){

function getFunnelId(){
  var p = location.hash.replace(/^#/,'') || location.pathname || '';
  var m = p.match(/\/admin\/funnels\/(\d+)/);
  return m ? m[1] : null;
}

function tryBind(){
  var el = document.getElementById('fc2-title');
  if(!el || el.dataset.titleEdit) return;
  // Warten bis echter Titel geladen (nicht "Laden...")
  if(!el.textContent || el.textContent.indexOf('Laden') >= 0) return;
  el.dataset.titleEdit = '1';
  el.style.cursor = 'pointer';
  el.title = 'Klicken zum Umbenennen';
  el.addEventListener('click', function(e){
    e.stopPropagation();
    if(document.getElementById('fc2-title-input')) return;
    var raw = el.textContent.replace(/^\u270F\uFE0F\s*/, '').trim();
    doEdit(el, raw);
  });
}

function doEdit(el, currentText){
  var parent = el.parentElement;
  if(!parent) return;

  var input = document.createElement('input');
  input.type = 'text';
  input.value = currentText;
  input.id = 'fc2-title-input';
  input.style.cssText = 'font-size:14px;font-weight:600;font-family:inherit;'
    + 'color:' + getComputedStyle(el).color + ';'
    + 'background:transparent;border:none;border-bottom:2px solid #6c63ff;'
    + 'outline:none;padding:2px 4px;min-width:120px;max-width:300px;flex:1;';

  el.style.display = 'none';
  parent.insertBefore(input, el.nextSibling);
  input.focus();
  input.select();

  var done = false;

  function finish(doSave){
    if(done) return;
    done = true;
    var val = input.value.trim();
    input.remove();
    el.style.display = '';

    if(!doSave || !val || val === currentText){
      return;
    }

    var fid = getFunnelId();
    if(!fid) return;

    API.patch('/admin/funnels/' + fid, { title: val }).then(function(){
      el.textContent = '\u270F\uFE0F ' + val;
      Toast.success('Funnel umbenannt.');
    }).catch(function(){
      Toast.error('Umbenennen fehlgeschlagen.');
    });
  }

  input.addEventListener('keydown', function(e){
    if(e.key === 'Enter'){ e.preventDefault(); finish(true); }
    if(e.key === 'Escape'){ finish(false); }
  });
  input.addEventListener('blur', function(){ finish(true); });
}

// Polling statt MutationObserver - robuster
var iv = setInterval(function(){
  if(!document.getElementById('fc2')) {
    // Canvas nicht offen - reset fuer naechstes Mal
    return;
  }
  tryBind();
}, 500);

})();
