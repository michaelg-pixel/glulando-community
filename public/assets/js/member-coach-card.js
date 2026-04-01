/**
 * glulando.de — Member Coach Card v1.1
 * v1.1: Bugfix — nur auf Dashboard anzeigen, API-Response cachen
 * v1.0: Initial
 */

(function() {
    'use strict';

    var _coachCache = null;
    var _cacheTTL = 5 * 60 * 1000; // 5 Minuten
    var _cacheTime = 0;

    function isDashboard() {
        var p = location.pathname;
        return p === '/' || p === '/dashboard' || p === '/dashboard/';
    }

    async function loadCoachCard() {
        if (!isDashboard()) return;
        if (location.pathname.startsWith('/admin') || location.pathname.startsWith('/superadmin')) return;

        var coach, community;
        // Cache pruefen
        if (_coachCache && (Date.now() - _cacheTime) < _cacheTTL) {
            coach = _coachCache.coach;
            community = _coachCache.community;
        } else {
            try {
                var resp = await fetch('/api/v1/coach-profile');
                var json = await resp.json();
                if (!json.success || !json.data?.coach) return;
                coach = json.data.coach;
                community = json.data.community;
                _coachCache = { coach: coach, community: community };
                _cacheTime = Date.now();
            } catch (e) { return; }
        }

        if (!coach.display_name && !coach.bio) return;
        renderCoachCard(coach, community);
    }

    function renderCoachCard(coach, community) {
        if (document.getElementById('gl-coach-card')) return;

        var card = document.createElement('div');
        card.id = 'gl-coach-card';
        card.style.cssText = 'margin:16px;border-radius:16px;overflow:hidden;background:var(--bg,#fff);border:1px solid var(--border,#e5e7eb);box-shadow:0 2px 12px rgba(0,0,0,.06);';

        var headerBg = 'linear-gradient(135deg, var(--primary,#4F46E5) 0%, #7C3AED 100%)';
        var html = '<div style="background:' + headerBg + ';padding:20px 16px 48px;text-align:center;position:relative;">';
        if (community?.name) {
            html += '<div style="font-size:11px;color:rgba(255,255,255,.7);margin-bottom:8px;">' + esc(community.name) + '</div>';
        }
        html += '</div>';

        var avatarUrl = coach.avatar_url;
        html += '<div style="display:flex;justify-content:center;margin-top:-40px;position:relative;z-index:2;">';
        if (avatarUrl) {
            html += '<img src="' + esc(avatarUrl) + '" alt="Coach" style="width:80px;height:80px;border-radius:50%;object-fit:cover;border:3px solid var(--bg,#fff);box-shadow:0 2px 8px rgba(0,0,0,.15);">';
        } else {
            html += '<div style="width:80px;height:80px;border-radius:50%;background:var(--primary,#4F46E5);display:flex;align-items:center;justify-content:center;color:#fff;font-size:28px;font-weight:700;border:3px solid var(--bg,#fff);box-shadow:0 2px 8px rgba(0,0,0,.15);">' + (coach.display_name || 'C').charAt(0).toUpperCase() + '</div>';
        }
        html += '</div>';

        html += '<div style="padding:12px 16px 0;text-align:center;">';
        html += '<div style="font-size:18px;font-weight:700;color:var(--text,#1f2937);">' + esc(coach.display_name) + '</div>';
        if (coach.headline) {
            html += '<div style="font-size:13px;color:var(--text-secondary,#6b7280);margin-top:2px;">' + esc(coach.headline) + '</div>';
        }
        html += '</div>';

        var creds = coach.credentials || [];
        if (creds.length) {
            html += '<div style="display:flex;flex-wrap:wrap;gap:6px;justify-content:center;padding:10px 16px 0;">';
            creds.forEach(function(c) {
                var label = typeof c === 'string' ? c : (c.label || c.name || '');
                if (label) html += '<span style="font-size:11px;padding:3px 10px;border-radius:20px;background:var(--bg-secondary,#f3f4f6);color:var(--text-secondary,#6b7280);white-space:nowrap;">' + esc(label) + '</span>';
            });
            html += '</div>';
        }

        if (coach.bio) {
            var bioId = 'cc-bio-' + Date.now();
            html += '<div style="padding:12px 16px 0;">';
            html += '<p id="' + bioId + '" style="font-size:13px;line-height:1.6;color:var(--text,#1f2937);margin:0;display:-webkit-box;-webkit-line-clamp:3;-webkit-box-orient:vertical;overflow:hidden;">' + esc(coach.bio) + '</p>';
            html += '<button id="' + bioId + '-btn" style="background:none;border:none;color:var(--primary,#4F46E5);font-size:12px;cursor:pointer;padding:4px 0;display:none;">Mehr lesen</button>';
            html += '</div>';
            setTimeout(function() {
                var bioEl = document.getElementById(bioId);
                var btnEl = document.getElementById(bioId + '-btn');
                if (bioEl && btnEl && bioEl.scrollHeight > bioEl.clientHeight + 2) {
                    btnEl.style.display = 'inline';
                    btnEl.addEventListener('click', function() {
                        var expanded = bioEl.style.webkitLineClamp === 'unset';
                        bioEl.style.webkitLineClamp = expanded ? '3' : 'unset';
                        bioEl.style.overflow = expanded ? 'hidden' : 'visible';
                        btnEl.textContent = expanded ? 'Mehr lesen' : 'Weniger';
                    });
                }
            }, 100);
        }

        var social = coach.social_links || {};
        var socialEntries = Object.entries(social).filter(function(e) { return e[1]; });
        if (socialEntries.length) {
            html += '<div style="display:flex;gap:12px;justify-content:center;padding:12px 16px;">';
            socialEntries.forEach(function(entry) {
                var platform = entry[0];
                var url = entry[1];
                var icon = socialIcon(platform);
                html += '<a href="' + esc(url) + '" target="_blank" rel="noopener" style="color:var(--text-secondary,#6b7280);font-size:18px;text-decoration:none;transition:color .2s;" title="' + esc(platform) + '">' + icon + '</a>';
            });
            html += '</div>';
        }

        html += '<div style="height:12px;"></div>';
        card.innerHTML = html;

        var target = document.querySelector('.wa-feed, .community-feed, #dashboard-content, .main-content');
        if (target) {
            target.insertBefore(card, target.firstChild);
        }
    }

    function socialIcon(platform) {
        var p = platform.toLowerCase();
        if (p === 'instagram') return '\ud83d\udcf7';
        if (p === 'youtube') return '\u25b6\ufe0f';
        if (p === 'tiktok') return '\ud83c\udfb5';
        if (p === 'twitter' || p === 'x') return '\ud835\udd4f';
        if (p === 'linkedin') return '\ud83d\udcbc';
        if (p === 'facebook') return '\ud83d\udc64';
        if (p === 'website') return '\ud83c\udf10';
        return '\ud83d\udd17';
    }

    function esc(s) {
        if (!s) return '';
        var d = document.createElement('div');
        d.textContent = s;
        return d.innerHTML;
    }

    // Initiales Laden
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function() { setTimeout(loadCoachCard, 500); });
    } else {
        setTimeout(loadCoachCard, 500);
    }

    // SPA-Navigation: Card entfernen + bei Dashboard neu laden
    var origNav = window.Router?.navigate;
    if (origNav && !window._coachCardPatched) {
        window._coachCardPatched = true;
        var orig = Router.navigate;
        Router.navigate = function() {
            var el = document.getElementById('gl-coach-card');
            if (el) el.remove();
            var result = orig.apply(this, arguments);
            // Nur auf Dashboard neu laden (mit Delay fuer DOM-Update)
            setTimeout(function() {
                if (isDashboard()) loadCoachCard();
            }, 600);
            return result;
        };
    }
})();
