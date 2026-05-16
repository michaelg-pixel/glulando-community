/**
 * glulando — Member Profile Export v2.0 (2026-05-16)
 *
 * v2.0: Wahl-Modal mit zwei DSGVO-konformen Export-Formaten:
 *   - 📄 Lesbare Übersicht (PDF) → öffnet neues Tab mit formatiertem
 *     HTML, das via Strg+P / Cmd+P als PDF gespeichert werden kann.
 *     Erfüllt DSGVO Art. 15 (Auskunftsrecht).
 *   - 📦 JSON-Datei → klassischer Download (maschinenlesbar).
 *     Erfüllt DSGVO Art. 20 (Datenübertragbarkeit).
 *
 * v1.0: Anchor-in-DOM Fix für JSON-Export.
 */
(function(){
'use strict';

function shortDate(){
  var d = new Date();
  return d.getFullYear() + '-' +
    String(d.getMonth()+1).padStart(2,'0') + '-' +
    String(d.getDate()).padStart(2,'0');
}

function escapeHtml(s){
  if (s === null || s === undefined) return '';
  return String(s).replace(/[&<>"']/g, function(c){
    return { '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;' }[c];
  });
}

function fmtDate(d){
  if (!d) return '';
  try { return new Date(d).toLocaleString('de-DE'); } catch(e) { return d; }
}

function downloadJson(data){
  var json = JSON.stringify(data, null, 2);
  var blob = new Blob([json], { type: 'application/json;charset=utf-8' });
  var url  = URL.createObjectURL(blob);
  var a = document.createElement('a');
  a.href = url;
  a.download = 'meine-daten-' + shortDate() + '.json';
  a.style.display = 'none';
  document.body.appendChild(a);
  a.click();
  setTimeout(function(){
    try { document.body.removeChild(a); } catch(e){}
    try { URL.revokeObjectURL(url); } catch(e){}
  }, 100);
}

function section(title, count, html){
  return '<section><h2>' + escapeHtml(title) +
    (count !== undefined ? ' <span class="cnt">(' + count + ')</span>' : '') +
    '</h2>' + (html || '<p class="empty">Keine Eintr\u00e4ge.</p>') + '</section>';
}

function listTable(rows, cols){
  if (!rows || !rows.length) return '';
  var head = cols.map(function(c){ return '<th>' + escapeHtml(c.label) + '</th>'; }).join('');
  var body = rows.map(function(r){
    return '<tr>' + cols.map(function(c){
      var v = r[c.key];
      if (c.key === 'created_at' || c.key === 'requested_at') v = fmtDate(v);
      return '<td>' + escapeHtml(v) + '</td>';
    }).join('') + '</tr>';
  }).join('');
  return '<table><thead><tr>' + head + '</tr></thead><tbody>' + body + '</tbody></table>';
}

function buildHtmlReport(data){
  var u = data.user_profile || {};
  var name = [u.first_name, u.last_name].filter(Boolean).join(' ') || u.email || 'Unbekannt';
  var now = new Date().toLocaleString('de-DE');

  var profile =
    '<dl>' +
      '<dt>Name</dt><dd>' + escapeHtml(name) + '</dd>' +
      '<dt>E-Mail</dt><dd>' + escapeHtml(u.email) + '</dd>' +
      '<dt>Rolle</dt><dd>' + escapeHtml(u.role) + '</dd>' +
      '<dt>Registriert seit</dt><dd>' + fmtDate(u.created_at) + '</dd>' +
      '<dt>Letzter Login</dt><dd>' + fmtDate(u.last_login_at) + '</dd>' +
    '</dl>';

  var posts = listTable(data.posts, [
    {key:'created_at', label:'Datum'}, {key:'content', label:'Inhalt'}
  ]);
  var comments = listTable(data.comments, [
    {key:'created_at', label:'Datum'}, {key:'content', label:'Kommentar'}
  ]);
  var chats = listTable((data.chat_messages || []).slice(0, 50), [
    {key:'created_at', label:'Datum'}, {key:'role', label:'Rolle'}, {key:'content', label:'Nachricht'}
  ]);
  var consents = listTable(data.consents, [
    {key:'created_at', label:'Datum'}, {key:'consent_type', label:'Typ'},
    {key:'action', label:'Aktion'}, {key:'version', label:'Version'}
  ]);
  var notifications = listTable((data.notifications || []).slice(0, 30), [
    {key:'created_at', label:'Datum'}, {key:'title', label:'Titel'}, {key:'message', label:'Nachricht'}
  ]);
  var credits = listTable(data.credit_history, [
    {key:'created_at', label:'Datum'}, {key:'type', label:'Typ'},
    {key:'amount', label:'Menge'}, {key:'description', label:'Beschreibung'}
  ]);
  var tickets = listTable(data.support_tickets, [
    {key:'created_at', label:'Datum'}, {key:'subject', label:'Betreff'}, {key:'status', label:'Status'}
  ]);

  var chatNote = (data.chat_messages && data.chat_messages.length > 50)
    ? '<p class="note">Nur die letzten 50 Nachrichten gezeigt. Vollst\u00e4ndig im JSON-Export.</p>' : '';
  var notifNote = (data.notifications && data.notifications.length > 30)
    ? '<p class="note">Nur die letzten 30 Benachrichtigungen gezeigt. Vollst\u00e4ndig im JSON-Export.</p>' : '';

  var css = 'body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;color:#1e293b;max-width:900px;margin:0 auto;padding:24px;line-height:1.5;}' +
    'h1{font-size:24px;margin:0 0 4px;color:#0f172a;}' +
    '.subtitle{color:#64748b;font-size:13px;margin:0 0 20px;}' +
    '.actions{position:sticky;top:0;background:#fff;padding:12px 0;border-bottom:1px solid #e2e8f0;margin-bottom:20px;display:flex;gap:8px;flex-wrap:wrap;z-index:10;}' +
    '.actions button{padding:10px 18px;border:none;border-radius:8px;font-weight:600;cursor:pointer;font-size:14px;}' +
    '.btn-print{background:#4f46e5;color:#fff;}' +
    '.btn-json{background:#0f172a;color:#fff;}' +
    'section{margin:24px 0;page-break-inside:avoid;}' +
    'h2{font-size:17px;color:#0f172a;border-bottom:2px solid #e2e8f0;padding-bottom:6px;margin:0 0 12px;}' +
    '.cnt{color:#94a3b8;font-weight:400;font-size:14px;}' +
    'dl{margin:0;display:grid;grid-template-columns:140px 1fr;gap:6px 16px;font-size:14px;}' +
    'dt{color:#64748b;}' +
    'dd{margin:0;}' +
    'table{width:100%;border-collapse:collapse;font-size:12px;margin-top:4px;}' +
    'th{text-align:left;background:#f8fafc;padding:8px;border:1px solid #e2e8f0;font-weight:600;}' +
    'td{padding:6px 8px;border:1px solid #e2e8f0;vertical-align:top;max-width:400px;word-wrap:break-word;}' +
    '.empty{color:#94a3b8;font-style:italic;font-size:13px;}' +
    '.note{color:#94a3b8;font-size:12px;font-style:italic;}' +
    '@media print { .actions{display:none;} body{padding:0;} }' +
    '@media (max-width:600px){dl{grid-template-columns:1fr;}td{font-size:11px;}}';

  return '<!DOCTYPE html><html lang="de"><head><meta charset="utf-8">' +
    '<title>Meine Daten — glulando</title>' +
    '<meta name="viewport" content="width=device-width,initial-scale=1">' +
    '<style>' + css + '</style></head><body>' +
    '<div class="actions">' +
      '<button class="btn-print" onclick="window.print()">\uD83D\uDDA8\uFE0F Als PDF drucken/speichern</button>' +
      '<button class="btn-json" id="btn-json-dl">\uD83D\uDCE6 Als JSON herunterladen</button>' +
    '</div>' +
    '<h1>Meine Daten — DSGVO-Export</h1>' +
    '<p class="subtitle">Export erstellt am ' + escapeHtml(now) +
      ' &middot; gem\u00e4\u00df Art. 15 / Art. 20 DSGVO</p>' +
    section('Profil', null, profile) +
    section('Posts', (data.posts || []).length, posts) +
    section('Kommentare', (data.comments || []).length, comments) +
    section('Chat-Verl\u00e4ufe', (data.chat_messages || []).length, chats + chatNote) +
    section('Einwilligungen', (data.consents || []).length, consents) +
    section('Benachrichtigungen', (data.notifications || []).length, notifications + notifNote) +
    section('Credit-Verlauf', (data.credit_history || []).length, credits) +
    section('Support-Tickets', (data.support_tickets || []).length, tickets) +
    '<script>' +
      'document.getElementById("btn-json-dl").addEventListener("click",function(){' +
        'var data=' + JSON.stringify(data).replace(/<\/script/gi, '<\\/script') + ';' +
        'var blob=new Blob([JSON.stringify(data,null,2)],{type:"application/json"});' +
        'var url=URL.createObjectURL(blob);' +
        'var a=document.createElement("a");a.href=url;' +
        'a.download="meine-daten-' + shortDate() + '.json";' +
        'document.body.appendChild(a);a.click();' +
        'setTimeout(function(){a.remove();URL.revokeObjectURL(url);},100);' +
      '});' +
    '<\/script></body></html>';
}

function openHtmlReport(data){
  var win = window.open('', '_blank');
  if (!win) {
    if (typeof Toast !== 'undefined' && Toast.error) {
      Toast.error('Popup blockiert. Bitte Popups f\u00fcr glulando.de erlauben.');
    }
    return;
  }
  win.document.open();
  win.document.write(buildHtmlReport(data));
  win.document.close();
}

function openChoiceModal(){
  if (document.getElementById('gl-export-modal')) return;
  var ov = document.createElement('div');
  ov.id = 'gl-export-modal';
  ov.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.55);z-index:9999;display:flex;align-items:center;justify-content:center;padding:16px;';
  ov.innerHTML =
    '<div style="background:#fff;border-radius:14px;max-width:440px;width:100%;padding:24px;box-shadow:0 20px 48px rgba(0,0,0,.2);">' +
      '<h2 style="margin:0 0 6px;font-size:19px;color:#1e293b;">Daten exportieren</h2>' +
      '<p style="font-size:13px;color:#64748b;margin:0 0 18px;">Welches Format m\u00f6chtest du?</p>' +
      '<button id="gl-ex-pdf" style="display:block;width:100%;padding:14px 16px;margin-bottom:10px;border:1px solid #e2e8f0;background:#fff;border-radius:10px;text-align:left;cursor:pointer;font-size:14px;">' +
        '<div style="font-weight:600;color:#1e293b;">\uD83D\uDCC4 Lesbare \u00dcbersicht (PDF)</div>' +
        '<div style="font-size:12px;color:#64748b;margin-top:4px;">\u00d6ffnet eine \u00fcbersichtliche Seite zum Drucken oder Speichern als PDF</div>' +
      '</button>' +
      '<button id="gl-ex-json" style="display:block;width:100%;padding:14px 16px;margin-bottom:14px;border:1px solid #e2e8f0;background:#fff;border-radius:10px;text-align:left;cursor:pointer;font-size:14px;">' +
        '<div style="font-weight:600;color:#1e293b;">\uD83D\uDCE6 JSON-Datei (technisch)</div>' +
        '<div style="font-size:12px;color:#64748b;margin-top:4px;">Maschinenlesbar nach DSGVO Art. 20 \u2014 f\u00fcr Datenmigration</div>' +
      '</button>' +
      '<button id="gl-ex-cancel" style="display:block;width:100%;padding:10px;border:none;background:transparent;color:#64748b;border-radius:8px;cursor:pointer;font-size:13px;">Abbrechen</button>' +
    '</div>';
  document.body.appendChild(ov);

  function close(){ ov.remove(); }
  ov.addEventListener('click', function(e){ if (e.target === ov) close(); });
  document.getElementById('gl-ex-cancel').addEventListener('click', close);

  async function fetchData(){
    if (typeof Toast !== 'undefined' && Toast.info) Toast.info('Sammle deine Daten...');
    try {
      return await API.get('/privacy/my-data');
    } catch (err) {
      if (typeof Toast !== 'undefined' && Toast.error) {
        Toast.error('Fehler beim Export: ' + (err && err.message ? err.message : 'unbekannt'));
      }
      return null;
    }
  }

  document.getElementById('gl-ex-pdf').addEventListener('click', async function(){
    var d = await fetchData(); close();
    if (d) openHtmlReport(d);
  });
  document.getElementById('gl-ex-json').addEventListener('click', async function(){
    var d = await fetchData(); close();
    if (d) {
      downloadJson(d);
      if (typeof Toast !== 'undefined' && Toast.success) Toast.success('JSON-Download gestartet.');
    }
  });
}

document.addEventListener('click', function(e){
  var btn = e.target && e.target.closest && e.target.closest('#export-data');
  if (!btn) return;
  e.preventDefault();
  e.stopImmediatePropagation();
  openChoiceModal();
}, true);

})();
