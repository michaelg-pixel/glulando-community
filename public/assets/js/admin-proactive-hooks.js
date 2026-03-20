/**
 * admin-proactive-hooks.js v1.0
 * Erkennt Admin/Member-Aktionen und triggert proaktive Agent-Nachrichten.
 * Monkey-patcht API.post um Responses abzufangen.
 */
(function () {
    if (typeof API === 'undefined') return;

    const origPost = API.post.bind(API);
    const origPatch = API.patch.bind(API);

    // Map: URL-Pattern → Event + Context-Extraktor
    const HOOKS = [
        { method: 'post', pattern: /\/admin\/funnels$/, event: 'funnel_created', ctx: r => ({ title: r?.data?.title || 'Neuer Funnel' }) },
        { method: 'post', pattern: /\/admin\/webinars/, event: 'webinar_created', ctx: r => ({ title: r?.data?.title || r?.data?.webinar?.title || 'Neues Webinar' }) },
        { method: 'post', pattern: /\/admin\/courses$/, event: 'course_created', ctx: r => ({ title: r?.data?.title || 'Neuer Kurs' }) },
        { method: 'post', pattern: /\/admin\/vsls$/, event: 'vsl_created', ctx: r => ({ title: r?.data?.title || 'Neues VSL' }) },
        { method: 'post', pattern: /\/admin\/landing-pages\/\d+\/publish/, event: 'page_published', ctx: r => ({ title: r?.data?.title || 'Seite' }) },
        { method: 'patch', pattern: /\/admin\/funnels\/\d+$/, event: 'funnel_published', condition: (body) => body?.status === 'active', ctx: (r, body) => ({ title: body?.title || 'Funnel' }) },
    ];

    API.post = async function (url, body, opts) {
        const res = await origPost(url, body, opts);
        checkHooks('post', url, res, body);
        return res;
    };

    API.patch = async function (url, body, opts) {
        const res = await origPatch(url, body, opts);
        checkHooks('patch', url, res, body);
        return res;
    };

    function checkHooks(method, url, res, body) {
        if (!res || res.error) return;
        for (const h of HOOKS) {
            if (h.method !== method) continue;
            if (!h.pattern.test(url)) continue;
            if (h.condition && !h.condition(body)) continue;
            const ctx = h.ctx ? h.ctx(res, body) : {};
            triggerProactive(h.event, ctx);
            break;
        }
    }

    async function triggerProactive(event, context) {
        try {
            await origPost('/api/v1/agent/proactive/trigger', { event, context });
        } catch (e) { /* silent — don't break main flow */ }
    }
})();
