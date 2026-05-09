/**
 * community-event-composer.js v1.0
 * Event-Space UX: Composer-Felder (Datum/Uhrzeit/Dauer/Ort/RSVP) + Card-Banner + RSVP-Buttons
 * Hookt sich \u00fcber window.GLEventUI in member-wa-space-feed.js v1.2 ein.
 */
(function(){
'use strict';

const DURATIONS = [15, 30, 45, 60, 90, 120, 180, 240];
const LOC_LBL = {online:'\u{1F4F9} Online', offline:'\u{1F4CD} Vor Ort', hybrid:'\u{1F500} Hybrid'};

window.GLEventUI = {
  _currentSpace: null,

  onSpaceOpen: function(item) {
    this._currentSpace = item;
    var self = this;
    setTimeout(function(){ self._updateComposerLabel(); }, 50);
  },

  isEventSpace: function(spaceCtx) {
    return !!(spaceCtx && spaceCtx.raw && spaceCtx.raw.space_type === 'event');
  },

  _updateComposerLabel: function() {
    if (!this.isEventSpace(this._currentSpace)) return;
    var btn = document.getElementById('sf-compose-btn');
    if (!btn) return;
    var info = btn.querySelector('div[style*="flex:1"]');
    if (info) {
      info.innerHTML = '<div style="font-size:14px;color:#065f46;font-weight:500">\u{1F4C5} Neuen Termin anlegen</div>'
                     + '<div style="font-size:11px;color:#6b7280">Datum, Uhrzeit, Ort + RSVP</div>';
    }
  },

  onComposerToggle: function(isOpen, spaceCtx) {
    if (!isOpen) return;
    if (!this.isEventSpace(spaceCtx)) return;
    this._injectComposerFields();
  },

  _injectComposerFields: function() {
    var comp = document.getElementById('sf-composer');
    if (!comp || comp.querySelector('.gl-evt-fields')) return;

    var ta = document.getElementById('sf-ta');
    if (ta) ta.placeholder = 'Worum geht es bei diesem Termin? (Beschreibung)';

    var sendBtn = document.getElementById('sf-send');
    if (sendBtn) sendBtn.textContent = 'Termin erstellen';

    var d = new Date();
    d.setDate(d.getDate() + 1);
    d.setHours(19, 0, 0, 0);
    var pad = function(n){return n<10?'0'+n:''+n;};
    var def = d.getFullYear()+'-'+pad(d.getMonth()+1)+'-'+pad(d.getDate())+'T'+pad(d.getHours())+':'+pad(d.getMinutes());

    var box = document.createElement('div');
    box.className = 'gl-evt-fields';
    box.style.cssText = 'padding:10px 14px;border-bottom:1px solid #e5e7eb;background:#f9fafb;display:flex;flex-wrap:wrap;gap:8px;font-size:13px;';

    var durationOpts = DURATIONS.map(function(m){
      return '<option value="'+m+'"'+(m===60?' selected':'')+'>'+(m>=60?(m/60+(m%60?'.'+(m%60/6):''))+'h':m+' Min')+'</option>';
    }).join('');

    box.innerHTML = ''
      + '<div style="flex:1 1 200px;min-width:140px"><label style="display:block;font-size:11px;color:#6b7280;margin-bottom:3px;font-weight:500">\u{1F4C5} Wann?</label>'
      + '<input type="datetime-local" id="evt-when" value="'+def+'" required style="width:100%;padding:7px 9px;border:1px solid #d1d5db;border-radius:7px;font-size:13px;font-family:inherit;box-sizing:border-box;background:#fff"></div>'
      + '<div style="flex:0 0 110px"><label style="display:block;font-size:11px;color:#6b7280;margin-bottom:3px;font-weight:500">\u23F1 Dauer</label>'
      + '<select id="evt-dur" style="width:100%;padding:7px 9px;border:1px solid #d1d5db;border-radius:7px;font-size:13px;font-family:inherit;background:#fff;box-sizing:border-box">'+durationOpts+'</select></div>'
      + '<div style="flex:0 0 120px"><label style="display:block;font-size:11px;color:#6b7280;margin-bottom:3px;font-weight:500">\u{1F4CD} Modus</label>'
      + '<select id="evt-loctype" style="width:100%;padding:7px 9px;border:1px solid #d1d5db;border-radius:7px;font-size:13px;font-family:inherit;background:#fff;box-sizing:border-box">'
      + '<option value="online">Online</option><option value="offline">Vor Ort</option><option value="hybrid">Hybrid</option></select></div>'
      + '<div style="flex:1 1 100%"><label style="display:block;font-size:11px;color:#6b7280;margin-bottom:3px;font-weight:500">\u{1F517} Link / Adresse <span style="color:#9ca3af;font-weight:400">(optional)</span></label>'
      + '<input type="text" id="evt-loc" placeholder="https://zoom.us/... oder Adresse" style="width:100%;padding:7px 9px;border:1px solid #d1d5db;border-radius:7px;font-size:13px;font-family:inherit;box-sizing:border-box"></div>'
      + '<label style="display:flex;align-items:center;gap:6px;cursor:pointer;flex:1 1 100%;font-size:12px;color:#374151;padding:4px 0;user-select:none">'
      + '<input type="checkbox" id="evt-rsvp" checked style="cursor:pointer"> Teilnehmer k\u00f6nnen zusagen (RSVP)</label>';

    comp.insertBefore(box, comp.firstChild);
  },

  enrichPostBody: function(body, spaceCtx) {
    if (!this.isEventSpace(spaceCtx)) return;
    var when = document.getElementById('evt-when');
    if (!when || !when.value) {
      try { Toast.error('Bitte Datum und Uhrzeit angeben'); } catch(e){}
      throw new Error('event_data_missing');
    }
    var dt = new Date(when.value);
    if (isNaN(dt.getTime())) {
      try { Toast.error('Ung\u00fcltiges Datum'); } catch(e){}
      throw new Error('event_data_invalid');
    }
    var loc = (document.getElementById('evt-loc')?.value || '').trim();
    var data = {
      starts_at: dt.toISOString(),
      duration_min: parseInt(document.getElementById('evt-dur')?.value || '60', 10),
      location_type: document.getElementById('evt-loctype')?.value || 'online',
      rsvp_enabled: !!document.getElementById('evt-rsvp')?.checked
    };
    if (loc) data.location = loc;
    body.event = data;
  },

  enrichCards: function(frag, posts) {
    var byId = {};
    (posts || []).forEach(function(p){ if (p && p.event) byId[p.id] = p; });
    if (!Object.keys(byId).length) return;
    var self = this;
    frag.querySelectorAll('.feed-post').forEach(function(card){
      var id = card.dataset.postId;
      var p = byId[id];
      if (p) self._renderEventBanner(card, p);
    });
  },

  _renderEventBanner: function(card, post) {
    var ev = post.event || {};
    var d = new Date(ev.starts_at);
    if (isNaN(d.getTime())) return;

    var months = ['JAN','FEB','MRZ','APR','MAI','JUN','JUL','AUG','SEP','OKT','NOV','DEZ'];
    var weekdays = ['So','Mo','Di','Mi','Do','Fr','Sa'];
    var pad = function(n){return n<10?'0'+n:''+n;};
    var monthLbl = months[d.getMonth()];
    var dayNum = d.getDate();
    var timeLbl = pad(d.getHours()) + ':' + pad(d.getMinutes());
    var dateLbl = weekdays[d.getDay()] + ', ' + dayNum + '. ' + months[d.getMonth()] + ' ' + d.getFullYear();

    var locTxt = '';
    if (ev.location) {
      var isUrl = /^https?:\/\//i.test(ev.location);
      var displayLoc = ev.location.length > 50 ? ev.location.slice(0,47)+'...' : ev.location;
      locTxt = isUrl
        ? '<a href="'+H.esc(ev.location)+'" target="_blank" rel="noopener" style="color:#00a884;text-decoration:none;word-break:break-all">'+H.esc(displayLoc)+'</a>'
        : H.esc(displayLoc);
    }
    var locTypeLbl = LOC_LBL[ev.location_type] || '';

    var banner = ''
      + '<div class="gl-evt-banner" style="margin:8px 14px 0;border-radius:12px;background:linear-gradient(135deg,#eef2ff,#f0fdf4);border:1px solid #c7d2fe;padding:10px 12px;display:flex;align-items:center;gap:12px">'
      + '<div style="flex:0 0 52px;background:#fff;border-radius:10px;padding:6px 4px;text-align:center;border:1px solid #e0e7ff;box-shadow:0 1px 2px rgba(0,0,0,.04)">'
      + '<div style="font-size:9px;color:#6366f1;font-weight:700;letter-spacing:.5px">'+monthLbl+'</div>'
      + '<div style="font-size:20px;font-weight:700;color:#1e293b;line-height:1">'+dayNum+'</div>'
      + '<div style="font-size:10px;color:#64748b;margin-top:2px">'+timeLbl+'</div></div>'
      + '<div style="flex:1;min-width:0;font-size:12px;line-height:1.45">'
      + '<div style="font-weight:600;color:#1e293b">'+H.esc(dateLbl)+', '+timeLbl+' Uhr</div>'
      + (ev.duration_min ? '<div style="color:#64748b;margin-top:1px">\u23F1 '+ev.duration_min+' Min'+(locTypeLbl?' \u00B7 '+locTypeLbl:'')+'</div>' : '')
      + (locTxt ? '<div style="color:#475569;margin-top:2px">'+locTxt+'</div>' : '')
      + '</div></div>';

    var counts = ev.rsvp_counts || {};
    var rsvpHtml = '';
    if (ev.rsvp_enabled) {
      rsvpHtml = '<div class="gl-evt-rsvp" data-post="'+post.id+'" style="display:flex;gap:6px;margin:8px 14px 0">'
        + this._rsvpBtn('going', '\u2705 Zusagen', ev.my_rsvp, counts.going)
        + this._rsvpBtn('maybe', '\u{1F914} Vielleicht', ev.my_rsvp, counts.maybe)
        + this._rsvpBtn('declined', '\u274C Absagen', ev.my_rsvp, counts.declined)
        + '</div>';
    }

    var body = card.querySelector('.wfc-body');
    if (!body) return;
    body.insertAdjacentHTML('beforebegin', banner);
    if (rsvpHtml) {
      body.insertAdjacentHTML('afterend', rsvpHtml);
      var rsvpEl = card.querySelector('.gl-evt-rsvp');
      if (rsvpEl) {
        var self = this;
        rsvpEl.querySelectorAll('button').forEach(function(btn){
          btn.addEventListener('click', function(e){
            e.preventDefault(); e.stopPropagation();
            self._sendRsvp(post.id, btn.dataset.status, rsvpEl);
          });
        });
      }
    }
  },

  _rsvpBtn: function(status, label, myRsvp, count) {
    var isMine = myRsvp === status;
    var colorMap = {going:'#00a884', maybe:'#f59e0b', declined:'#94a3b8'};
    var c = colorMap[status];
    var base = 'flex:1;padding:7px 4px;border-radius:8px;cursor:pointer;font-size:12px;font-family:inherit;transition:all .15s;white-space:nowrap';
    var style = isMine
      ? base + ';border:1px solid '+c+';background:'+c+';color:#fff;font-weight:600'
      : base + ';border:1px solid #d1d5db;background:#fff;color:#374151;font-weight:500';
    var cnt = count ? ' ('+count+')' : '';
    return '<button data-status="'+status+'"'+(isMine?' data-active="1"':'')+' style="'+style+'">'+label+cnt+'</button>';
  },

  _sendRsvp: async function(postId, newStatus, container) {
    var activeBtn = container.querySelector('button[data-active="1"]');
    var current = activeBtn ? activeBtn.dataset.status : null;
    var status = (current === newStatus) ? 'cancel' : newStatus;
    var btns = container.querySelectorAll('button');
    btns.forEach(function(b){ b.disabled = true; });
    try {
      var r = await API.post('/posts/'+postId+'/rsvp', {status: status});
      if (r) {
        try { Toast.success(status === 'cancel' ? 'Entfernt' : 'Gespeichert!'); } catch(e){}
        this._updateRsvpButtons(container, r.my_rsvp, r.counts || {});
      }
    } catch(e) {
      try { Toast.error('RSVP-Fehler'); } catch(e2){}
    }
    btns.forEach(function(b){ b.disabled = false; });
  },

  _updateRsvpButtons: function(container, myRsvp, counts) {
    var labels = {going:'\u2705 Zusagen', maybe:'\u{1F914} Vielleicht', declined:'\u274C Absagen'};
    var colorMap = {going:'#00a884', maybe:'#f59e0b', declined:'#94a3b8'};
    var base = 'flex:1;padding:7px 4px;border-radius:8px;cursor:pointer;font-size:12px;font-family:inherit;transition:all .15s;white-space:nowrap';
    container.querySelectorAll('button').forEach(function(btn){
      var st = btn.dataset.status;
      var isMine = myRsvp === st;
      var c = colorMap[st];
      var cnt = counts[st] || 0;
      btn.style.cssText = isMine
        ? base + ';border:1px solid '+c+';background:'+c+';color:#fff;font-weight:600'
        : base + ';border:1px solid #d1d5db;background:#fff;color:#374151;font-weight:500';
      btn.innerHTML = labels[st] + (cnt ? ' ('+cnt+')' : '');
      if (isMine) btn.setAttribute('data-active','1');
      else btn.removeAttribute('data-active');
    });
  }
};
})();
