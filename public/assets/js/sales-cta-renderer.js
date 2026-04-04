/**
 * glulando.de — Sales CTA Renderer v1.0
 * Rendert Checkout-Links im Community-Feed als klickbare CTA-Buttons.
 * Trackt Klicks fuer Conversion-Feedback.
 */
(function() {
    'use strict';

    const CTA_REGEX = /(\u{1F449}\s*)(https?:\/\/[^\s<]+\/(?:courses\/\d+\/checkout|digistore24\.com\/product\/\d+|courses\/\d+))/gu;

    function renderCtaButtons(container) {
        if (!container) return;
        const comments = container.querySelectorAll('.comment-text, .post-text, .wa-msg-text');
        comments.forEach(el => {
            if (el.dataset.ctaRendered) return;
            const html = el.innerHTML;
            if (!html.includes('courses/') && !html.includes('digistore24')) return;

            el.innerHTML = html.replace(CTA_REGEX, (match, emoji, url) => {
                const label = url.includes('checkout') ? 'Jetzt starten' :
                              url.includes('digistore24') ? 'Zum Kurs' : 'Kurs ansehen';
                return `<a href="${url}" class="sales-cta-btn" data-cta-url="${url}" target="_blank" rel="noopener">${label} \u2192</a>`;
            });

            // Fallback: nackte URLs ohne Emoji-Prefix
            el.querySelectorAll('a:not(.sales-cta-btn)').forEach(a => {
                const href = a.href || '';
                if ((href.includes('/courses/') || href.includes('digistore24.com/product/')) && !a.classList.contains('sales-cta-btn')) {
                    a.classList.add('sales-cta-btn');
                    a.setAttribute('target', '_blank');
                    if (!a.textContent.includes('\u2192')) {
                        a.textContent = (href.includes('checkout') ? 'Jetzt starten' : 'Kurs ansehen') + ' \u2192';
                    }
                }
            });

            el.dataset.ctaRendered = '1';
        });
    }

    // Klick-Tracking
    document.addEventListener('click', function(e) {
        const btn = e.target.closest('.sales-cta-btn');
        if (!btn) return;
        const url = btn.dataset.ctaUrl || btn.href || '';
        const courseMatch = url.match(/courses\/(\d+)/);
        if (courseMatch) {
            fetch('/api/v1/sales/track-click', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + (localStorage.getItem('token') || '') },
                body: JSON.stringify({ course_id: parseInt(courseMatch[1]) })
            }).catch(() => {});
        }
    });

    // MutationObserver fuer dynamisch geladene Inhalte
    const observer = new MutationObserver(() => {
        renderCtaButtons(document.body);
    });
    observer.observe(document.body, { childList: true, subtree: true });

    // Initial
    document.addEventListener('DOMContentLoaded', () => renderCtaButtons(document.body));
    if (document.readyState !== 'loading') renderCtaButtons(document.body);
})();
