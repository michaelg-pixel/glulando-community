/**
 * chat-v3-enhance.js — Streaming (SSE) + Seiten-Kontext-Awareness
 * Laedt NACH chat-v3.js — patcht send() fuer SSE und injiziert Seitenkontext
 */

(function() {
    // Warte bis chat-v3 geladen
    const origAdd = Router.add;
    let chatHandler = null;

    // Fange den PageChatV3 handler ab und wrappe ihn
    Router.add = function(path, handler, opts) {
        if (path === '/chat') {
            chatHandler = handler;
            origAdd.call(Router, path, async function(_, el) {
                await chatHandler(_, el);
                patchChat(el);
            }, opts);
        } else {
            origAdd.call(Router, path, handler, opts);
        }
    };

    function patchChat(el) {
        const M = document.getElementById('cv3m');
        const I = document.getElementById('cv3i');
        const T = document.getElementById('cv3t');
        const S = document.getElementById('cv3s');
        if (!M || !I || !S) return;

        // ═══ SEITEN-KONTEXT ERKENNUNG ═══
        function getPageContext() {
            const hash = location.hash.replace('#', '') || '/';
            const map = {
                '/dashboard': 'dashboard', '/community': 'community', '/courses': 'courses',
                '/credits': 'credits', '/content': 'content', '/crm': 'crm',
                '/webinars': 'webinars', '/affiliate': 'affiliate'
            };
            let type = 'page';
            for (const [prefix, t] of Object.entries(map)) {
                if (hash.startsWith(prefix)) { type = t; break; }
            }
            // Kurs-Detail erkennen
            if (hash.match(/^\/courses\/\d+/)) type = 'course';
            if (hash.match(/^\/webinar\//)) type = 'webinar';
            // Landing Page erkennen (oeffentlich)
            const lpMatch = hash.match(/^\/p\/([a-z0-9-]+)/);
            if (lpMatch) type = 'landing_page';

            // Seiteninhalt sammeln (max 2000 Zeichen)
            const mainContent = document.querySelector('#app-content, [data-page], main, .page-content');
            let pageContent = '';
            if (mainContent) {
                // Nur sichtbaren Text, kein Chat-Bereich
                const clone = mainContent.cloneNode(true);
                clone.querySelectorAll('.cv3, .chat-wrap, script, style, nav').forEach(n => n.remove());
                pageContent = (clone.textContent || '').replace(/\s+/g, ' ').trim().slice(0, 2000);
            }

            const pageTitle = document.querySelector('h1, h2, .page-title, [data-title]');
            return {
                type,
                page: hash,
                page_title: pageTitle ? pageTitle.textContent.trim().slice(0, 100) : '',
                page_content: pageContent
            };
        }

        // ═══ SSE STREAMING — Ueberschreibt send() ═══
        // Zugriff auf chat-v3 interne Funktionen via globale Referenzen
        const origSendClick = S.onclick;
        const origKeydown = I.onkeydown;

        // Entferne alte Event Listener und setze neue
        const newS = S.cloneNode(true);
        S.parentNode.replaceChild(newS, S);
        const newI = I.cloneNode(true);
        I.parentNode.replaceChild(newI, I);

        // Interne State-Referenzen aus chat-v3 (via DOM)
        function getAgent() {
            const active = document.querySelector('.cv3-ag .ab.on');
            return active ? active.dataset.k : 'coach';
        }
        function getAgentName() {
            const active = document.querySelector('.cv3-ag .ab.on');
            return active ? active.textContent.trim() : 'KI-Coach';
        }
        function getAvatarHtml(s) {
            const img = document.querySelector('.cv3-wel img, .cb.a .an img');
            if (img) return `<img src="${img.src}" style="width:${s}px;height:${s}px;border-radius:50%;object-fit:cover;flex-shrink:0">`;
            return `<span style="font-size:${Math.round(s*0.7)}px">&#129302;</span>`;
        }

        let streaming = false;

        async function streamSend(text) {
            const msg = text || newI.value.trim();
            if (!text) newI.value = '';
            newI.style.height = 'auto';
            if (!msg) return;
            if (streaming) return;

            // User-Bubble
            M.innerHTML += `<div class="cb u">${H.esc(msg)}</div>`;
            M.scrollTop = M.scrollHeight;
            T.classList.remove('hidden');
            newS.disabled = true;
            streaming = true;

            const usePro = document.getElementById('cv3pro')?.checked;
            const body = { message: msg, agent: getAgent(), context: getPageContext() };
            if (usePro) body.use_pro = true;

            // AI-Bubble vorbereiten
            const aiId = 'ai-' + Date.now();
            M.innerHTML += `<div class="cb a" id="${aiId}"><div class="an">${getAvatarHtml(18)} ${H.esc(getAgentName())}</div><div class="ct" id="${aiId}-t"></div></div>`;
            M.scrollTop = M.scrollHeight;
            const textEl = document.getElementById(aiId + '-t');

            let fullText = '';
            let success = false;

            try {
                const res = await fetch(API.base + '/chat/stream', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + State.token },
                    body: JSON.stringify(body)
                });

                if (!res.ok || !res.body) throw new Error('Stream nicht verfuegbar');

                const reader = res.body.getReader();
                const decoder = new TextDecoder();
                let buffer = '';

                while (true) {
                    const { done, value } = await reader.read();
                    if (done) break;
                    buffer += decoder.decode(value, { stream: true });

                    const lines = buffer.split('\n');
                    buffer = lines.pop() || '';

                    for (const line of lines) {
                        if (line.startsWith('event: token')) continue;
                        if (line.startsWith('data: ') && !line.includes('"error"') && !line.includes('"credits"')) {
                            const token = line.slice(6);
                            fullText += token;
                            textEl.innerHTML = renderMarkdown(fullText);
                            M.scrollTop = M.scrollHeight;
                            success = true;
                        }
                        if (line.startsWith('event: done')) {
                            // Naechste data: Zeile hat credits
                        }
                        if (line.startsWith('event: error')) {
                            // Naechste data: hat Fehlermeldung
                        }
                        if (line.startsWith('data: {')) {
                            try {
                                const meta = JSON.parse(line.slice(6));
                                if (meta.error) throw new Error(meta.error);
                                if (meta.credits) {
                                    const inf = document.getElementById(aiId);
                                    if (inf) inf.innerHTML += `<div style="font-size:11px;color:var(--text-muted);margin-top:4px">${meta.model || ''} &middot; ${meta.credits.used} Cr</div>`;
                                }
                            } catch(e) {}
                        }
                    }
                }
            } catch (err) {
                // Fallback: normaler POST ohne Streaming
                if (!success) {
                    const aiEl = document.getElementById(aiId);
                    if (aiEl) aiEl.remove();
                    const res = await API.post('/chat/message', body);
                    if (res?.message) {
                        M.innerHTML += `<div class="cb a"><div class="an">${getAvatarHtml(18)} ${H.esc(getAgentName())}</div><div class="ct">${renderMarkdown(res.message)}</div><div style="font-size:11px;color:var(--text-muted);margin-top:4px">${res.model||''} &middot; ${res.credits?.used||0} Cr</div></div>`;
                    }
                }
            }

            T.classList.add('hidden');
            newS.disabled = false;
            streaming = false;
            M.scrollTop = M.scrollHeight;

            // Quick-Reply Erkennung auf gestreamten Text
            if (fullText) {
                const qrMatch = fullText.match(/(\[([^\]]{2,50})\]\s*){2,}$/);
                if (qrMatch) {
                    const replies = [...qrMatch[0].matchAll(/\[([^\]]{2,50})\]/g)].map(x => x[1]);
                    const clean = fullText.slice(0, fullText.length - qrMatch[0].length).trim();
                    textEl.innerHTML = renderMarkdown(clean);
                    const qrDiv = document.createElement('div');
                    qrDiv.className = 'cv3-qr';
                    qrDiv.innerHTML = replies.map(r => `<button data-r="${H.esc(r)}">${H.esc(r)}</button>`).join('');
                    qrDiv.querySelectorAll('button').forEach(b => b.addEventListener('click', () => streamSend(b.dataset.r)));
                    document.getElementById(aiId).appendChild(qrDiv);
                }
            }
        }

        newS.addEventListener('click', () => streamSend());
        newI.addEventListener('input', () => { newI.style.height='auto'; newI.style.height=Math.min(newI.scrollHeight,100)+'px'; });
        newI.addEventListener('keydown', e => { if (e.key==='Enter' && !e.shiftKey) { e.preventDefault(); streamSend(); } });

        // Voice-Button re-binden falls vorhanden
        const mic = document.getElementById('cv3mic');
        if (mic && (window.SpeechRecognition || window.webkitSpeechRecognition)) {
            const SR = window.SpeechRecognition || window.webkitSpeechRecognition;
            const rc = new SR(); rc.lang='de-DE'; rc.continuous=false; rc.interimResults=true;
            let rec=false;
            mic.addEventListener('click', () => { if(rec){rc.stop();return;} rc.start(); rec=true; mic.classList.add('rec'); });
            rc.onresult = e => { newI.value=Array.from(e.results).map(r=>r[0].transcript).join(''); newI.dispatchEvent(new Event('input')); };
            rc.onend = () => { rec=false; mic.classList.remove('rec'); };
            rc.onerror = () => { rec=false; mic.classList.remove('rec'); };
        }

        // Welcome-Buttons auch mit streamSend verbinden
        M.querySelectorAll('.cv3-qr button[data-r]').forEach(b => {
            const nb = b.cloneNode(true);
            b.parentNode.replaceChild(nb, b);
            nb.addEventListener('click', () => streamSend(nb.dataset.r));
        });
    }
})();
