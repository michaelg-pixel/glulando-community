/**
 * member-course-debug-patch.js — TEMP
 * Zeigt den exakten API-Fehler bei Kurs-Detail an
 * NACH member-pages.js laden, NACH Diagnose wieder entfernen
 */
(function(){
if(typeof Router==='undefined')return;

Router.add('/courses/:id', async function(params, el){
 var id = params.id;
 Layout.setTitle('Kurs');

 el.innerHTML = '<div style="padding:20px;font-family:monospace;font-size:13px;">' +
  '<div style="margin-bottom:12px;font-weight:700;font-size:16px">Kurs-Debug #' + H.esc(id) + '</div>' +
  '<div id="dbg-log" style="white-space:pre-wrap;background:#f5f5f5;padding:12px;border-radius:8px;max-height:80vh;overflow:auto;">Lade...</div></div>';

 var log = document.getElementById('dbg-log');
 function addLog(msg){ log.textContent += '\n' + msg; }

 addLog('State.token: ' + (State.token ? State.token.substring(0,20) + '...' : 'NULL'));
 addLog('API.base: ' + API.base);

 try {
  var url = API.base + '/courses/' + id;
  addLog('Fetching: ' + url);

  var headers = {'Content-Type':'application/json','Accept':'application/json'};
  if(State.token) headers['Authorization'] = 'Bearer ' + State.token;

  var res = await fetch(url, {method:'GET', headers:headers, credentials:'include'});
  addLog('Status: ' + res.status + ' ' + res.statusText);
  addLog('Content-Type: ' + (res.headers.get('content-type')||'none'));

  var text = await res.text();
  addLog('Body length: ' + text.length);
  addLog('Body (first 2000 chars):');
  addLog(text.substring(0, 2000));

  try {
   var json = JSON.parse(text);
   addLog('\nParsed JSON:');
   addLog('success: ' + json.success);
   addLog('message: ' + json.message);
   addLog('has data: ' + !!json.data);
   if(json.data) addLog('has course: ' + !!json.data.course);
  } catch(e) {
   addLog('\nJSON parse error: ' + e.message);
   addLog('Response is NOT valid JSON!');
  }
 } catch(e) {
  addLog('FETCH ERROR: ' + e.message);
 }

}, {auth:true});
})();
