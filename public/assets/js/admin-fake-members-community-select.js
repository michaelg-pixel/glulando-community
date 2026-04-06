/**
 * admin-fake-members-community-select.js v1.2
 * v1.2: Default = aktive Community aus Admin Home (window.__activeWebappId / State.webapp.id)
 * v1.1: webapp_id immer als Query-Param
 * Loads after: admin-fake-members.js
 */
(function(){
'use strict';

var _origLoad = window._loadFakeMembers;
if(!_origLoad) return;

var _selectedWid = 0;
var _communities = [];

var _origGet = API.get, _origPost = API.post, _origPatch = API.patch, _origDel = API.del;

function isFmUrl(url){ return typeof url === 'string' && url.indexOf('/fake-members') !== -1; }

function appendWid(url){
    if(!_selectedWid || !isFmUrl(url)) return url;
    var sep = url.indexOf('?') === -1 ? '?' : '&';
    return url + sep + 'webapp_id=' + _selectedWid;
}

API.get = function(url){ return _origGet.call(this, appendWid(url)); };
API.post = function(url, data){ return _origPost.call(this, appendWid(url), data); };
API.patch = function(url, data){ return _origPatch.call(this, appendWid(url), data); };
API.del = function(url){ return _origDel.call(this, appendWid(url)); };

/** Aktive Community aus Admin Home / State ermitteln */
function getActiveWid(){
    if(window.__activeWebappId) return parseInt(window.__activeWebappId);
    if(typeof State !== 'undefined' && State.webapp && State.webapp.id) return parseInt(State.webapp.id);
    return 0;
}

window._loadFakeMembers = async function(parentEl){
    try {
        var r = await _origGet.call(API, '/admin/fake-members/communities');
        _communities = r?.communities || [];
    } catch(e){ _communities = []; }

    if(_communities.length > 1){
        if(!_selectedWid){
            /* 1. Prioritaet: Aktive Community aus Admin Home Switch */
            var activeWid = getActiveWid();
            if(activeWid && _communities.find(function(c){ return c.id === activeWid; })){
                _selectedWid = activeWid;
            } else {
                /* 2. Fallback: Community mit meisten Fake Members */
                var best = _communities.slice().sort(function(a,b){
                    return (b.fake_count||0) - (a.fake_count||0);
                })[0];
                _selectedWid = best?.id || _communities[0]?.id || 0;
            }
        }

        var sel = document.getElementById('fmcs-wrap');
        if(!sel){
            sel = document.createElement('div');
            sel.id = 'fmcs-wrap';
            sel.style.cssText = 'margin-top:24px;margin-bottom:-8px';
            parentEl.appendChild(sel);
        }
        sel.innerHTML = buildSelector();
        bindSelector(parentEl);
    } else if(_communities.length === 1){
        _selectedWid = _communities[0].id;
    }

    _origLoad(parentEl);
};

function buildSelector(){
    var opts = _communities.map(function(c){
        var sel = c.id == _selectedWid;
        var emoji = c.emoji || '\uD83C\uDF0D';
        var badge = c.fake_count > 0
            ? '<span style="font-size:10px;padding:1px 5px;border-radius:8px;background:rgba(var(--primary-rgb,26,158,122),.1);color:var(--primary);font-weight:600;margin-left:4px">'+c.fake_count+'</span>'
            : '';
        return '<div class="fmcs-opt" data-wid="'+c.id+'" style="display:flex;align-items:center;gap:8px;padding:8px 12px;border-radius:10px;border:'+(sel?'2px solid var(--primary)':'1px solid var(--border,#e2e8f0)')+';cursor:pointer;background:'+(sel?'rgba(var(--primary-rgb,26,158,122),.05)':'transparent')+';transition:all .15s;-webkit-tap-highlight-color:transparent">'
            + '<span style="font-size:18px">'+emoji+'</span>'
            + '<div style="flex:1;min-width:0">'
            + '<div style="font-weight:600;font-size:13px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">'+H.esc(c.name)+badge+'</div>'
            + '<div style="font-size:11px;color:var(--text-muted)">'+H.esc(c.subdomain)+'.glulando.de</div>'
            + '</div>'
            + '<div style="width:10px;height:10px;border-radius:50%;background:'+(c.primary_color||'var(--primary)')+';flex-shrink:0"></div>'
            + '</div>';
    }).join('');

    return '<div class="card" style="margin-bottom:0"><div class="card-header" style="padding:12px 16px"><h3 style="margin:0;font-size:15px">\uD83C\uDFAF Community f\u00fcr Fake Members</h3></div>'
        + '<div class="card-body" style="padding:12px 16px">'
        + '<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(240px,1fr));gap:6px;max-height:240px;overflow-y:auto;-webkit-overflow-scrolling:touch">'
        + opts + '</div></div></div>';
}

function bindSelector(parentEl){
    document.querySelectorAll('.fmcs-opt').forEach(function(el){
        el.addEventListener('click', function(){
            var newWid = parseInt(el.dataset.wid);
            if(newWid === _selectedWid) return;
            _selectedWid = newWid;

            document.querySelectorAll('.fmcs-opt').forEach(function(o){
                var s = parseInt(o.dataset.wid) === _selectedWid;
                o.style.border = s ? '2px solid var(--primary)' : '1px solid var(--border,#e2e8f0)';
                o.style.background = s ? 'rgba(var(--primary-rgb,26,158,122),.05)' : 'transparent';
            });

            var old = document.getElementById('fm-section');
            if(old) old.remove();

            var name = _communities.find(function(c){return c.id===_selectedWid;})?.name || '';
            Toast.success('\u2705 ' + name);

            _origLoad(parentEl);
        });
    });
}

})();
