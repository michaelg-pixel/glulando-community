/**
 * gl-ar-ai-job.js v1.0 (22.11.2026)
 *
 * Gemeinsamer Zugang zum KI-Entwurf im Hintergrund (ArAiJobController).
 * Genutzt vom KI-Funnel und vom Hermes-Auftrag.
 *
 *   GLArAiJob.draft(url, extra, onTick) -> Promise<{draft, url, error}>
 *
 * Der Server arbeitet weiter, auch wenn das Handy sperrt. Hier wird nur
 * alle 4 s nachgefragt (im Hintergrund-Tab alle 15 s). Ein laufender Auftrag
 * ueberlebt ein Neuladen: die Job-Nummer liegt im sessionStorage, und
 * resume() nimmt ihn wieder auf.
 *
 * Faellt die Job-Route aus (aelterer Server), wird der alte Weg
 * /flows/ai/preview benutzt — es geht also nie weniger als vorher.
 */
(function () {
  'use strict';

  var SS = 'gl_ar_ai_job';
  var BASE = '/member/autoresponder/flows/ai';
  var MAX_MS = 8 * 60 * 1000;

  function sleep(ms) { return new Promise(function (r) { setTimeout(r, ms); }); }
  function remember(v) {
    try { if (v) sessionStorage.setItem(SS, JSON.stringify(v)); else sessionStorage.removeItem(SS); }
    catch (e) { /* still */ }
  }
  function remembered() {
    try { return JSON.parse(sessionStorage.getItem(SS) || 'null'); } catch (e) { return null; }
  }

  async function wait(id, onTick) {
    var t0 = Date.now();
    while (Date.now() - t0 < MAX_MS) {
      await sleep(document.hidden ? 15000 : 4000);
      API.lastError = '';
      var j = null;
      try { j = await API.get(BASE + '/jobs/' + id); } catch (e) { j = null; }
      if (!j) {
        // Netzfehler (z. B. Funkloch): weiterfragen, der Server arbeitet ja weiter.
        // Nur ein echtes "nicht gefunden" beendet das Warten.
        if (/nicht gefunden/i.test(API.lastError || '')) { remember(null); return { error: 'Der Auftrag ist nicht mehr vorhanden. Bitte neu starten.' }; }
        continue;
      }
      if (onTick) { try { onTick(j); } catch (e) { /* still */ } }
      if (j.status === 'done' && j.draft) { remember(null); return { draft: j.draft, url: j.url }; }
      if (j.status === 'failed') { remember(null); return { error: j.msg || 'Der Entwurf konnte nicht erstellt werden.' }; }
    }
    remember(null);
    return { error: 'Der Entwurf braucht ungewöhnlich lange. Bitte später noch einmal nachsehen oder neu starten.' };
  }

  async function draft(url, extra, onTick) {
    API.lastError = '';
    var s = null;
    try { s = await API.post(BASE + '/jobs', { url: url, extra: extra || '' }); } catch (e) { s = null; }

    if (!s || !s.job_id) {
      // Zu viele offene Auftraege u. a.: die Meldung des Servers gilt.
      // Gar keine Antwort der Route (404): alter Weg.
      var msg = API.lastError || '';
      if (!msg || /nicht gefunden|404/i.test(msg)) {
        API.lastError = '';
        var r = null;
        try { r = await API.post(BASE + '/preview', { url: url, extra: extra || '' }); } catch (e) { r = null; }
        if (r && r.draft) return { draft: r.draft, url: r.url || url };
        return { error: API.lastError || 'Der Entwurf konnte nicht erstellt werden.' };
      }
      return { error: msg };
    }
    remember({ id: s.job_id, url: url, extra: extra || '' });
    return wait(s.job_id, onTick);
  }

  /** Nimmt einen nach dem Neuladen noch laufenden Auftrag wieder auf. */
  function resume(onTick) {
    var r = remembered();
    if (!r || !r.id) return null;
    return wait(r.id, onTick).then(function (o) { o.url = o.url || r.url; return o; });
  }

  window.GLArAiJob = { draft: draft, resume: resume, pending: function () { return remembered(); } };
})();
