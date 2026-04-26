/**
 * gc-room-style-fix.js v1.0
 * Fix: User-Bubbles haben dunklen Hintergrund mit dunklem Text — unleserlich.
 * Setzt klare Farben für AI- und User-Bubbles.
 */

(function() {
    if (document.getElementById('gc-room-style-fix')) return;
    const s = document.createElement('style');
    s.id = 'gc-room-style-fix';
    s.textContent = `
    /* User-Bubble: hell, lesbar */
    .gc-room .gc-msg--user .gc-msg__body {
        background: #F3F4F6;
        color: #111827;
        padding: 8px 12px;
        border-radius: 12px;
        max-width: 75%;
    }
    .gc-room .gc-msg--user .gc-msg__name {
        color: #6B7280;
        font-size: 11px;
        font-weight: 600;
        margin-bottom: 2px;
    }
    .gc-room .gc-msg--user .gc-msg__text {
        color: #111827;
        font-size: 14px;
        line-height: 1.45;
        word-wrap: break-word;
    }
    /* Eigene Nachricht: leichte Akzent-Hintergrund + rechts */
    .gc-room .gc-msg--own {
        flex-direction: row-reverse;
    }
    .gc-room .gc-msg--own .gc-msg__body {
        background: #DBEAFE;
        color: #1E3A8A;
    }
    .gc-room .gc-msg--own .gc-msg__name { color: #3B82F6; }
    .gc-room .gc-msg--own .gc-msg__text { color: #1E3A8A; }

    /* AI-Bubble: lila Akzent */
    .gc-room .gc-msg--ai .gc-msg__body {
        background: #F5F3FF;
        color: #1F2937;
        padding: 10px 14px;
        border-radius: 12px;
        border-left: 3px solid #8B5CF6;
        max-width: 85%;
    }
    .gc-room .gc-msg--ai .gc-msg__name {
        color: #7C3AED;
        font-size: 12px;
        font-weight: 700;
        margin-bottom: 4px;
    }
    .gc-room .gc-msg--ai .gc-msg__text {
        color: #1F2937;
        font-size: 14px;
        line-height: 1.5;
    }

    /* Layout pro Message-Row */
    .gc-room .gc-msg {
        display: flex;
        gap: 8px;
        margin-bottom: 10px;
        align-items: flex-start;
    }
    .gc-room .gc-msg__avatar {
        width: 32px;
        height: 32px;
        border-radius: 50%;
        background: #10B981;
        color: #fff;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 12px;
        font-weight: 700;
        flex-shrink: 0;
    }
    .gc-room .gc-msg--ai .gc-msg__avatar {
        background: linear-gradient(135deg, #8B5CF6, #6366F1);
    }

    /* Mobile */
    @media (max-width: 480px) {
        .gc-room .gc-msg__body { max-width: 80%; font-size: 13px; }
        .gc-room .gc-msg__avatar { width: 28px; height: 28px; font-size: 11px; }
    }
    `;
    document.head.appendChild(s);
    console.log('[gc-room-style-fix] v1.0 ready');
})();
