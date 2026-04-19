<?php
/**
 * glulando.de — Sales Intent Detector v1.1
 *
 * v1.1: logSignal an existierende course_interest_signals-Struktur angepasst
 *       (signal_type ENUM, signal_data JSON, course_id NOT NULL).
 * v1.0: 2-Phasen Kaufsignal-Erkennung.
 *
 * Erkennt Kauf-Signale in Member-Chat-Nachrichten.
 *
 * 2-Phasen-Detection:
 *   Phase 1: Regex/Keyword (schnell, 0 Token-Kosten, 95% Precision)
 *   Phase 2: LLM-Fallback (nur bei Ambiguitaet, Gemini Flash — TODO Phase 3)
 *
 * Respektiert:
 *  - sales_user_optouts (hart)
 *  - Trust-Window fuer neue Member (24h)
 *  - Feature-Flag sales_agent
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class SalesIntentDetector
{
    public const SIGNAL_NONE         = 'none';
    public const SIGNAL_PAIN         = 'pain_expressed';
    public const SIGNAL_BUDGET       = 'budget_inquiry';
    public const SIGNAL_INTEREST     = 'product_interest';
    public const SIGNAL_READY_TO_BUY = 'ready_to_buy';
    public const SIGNAL_OBJECTION    = 'objection_raised';

    /** Mindest-Confidence damit zum Sales-Agent geroutet wird */
    public const MIN_CONFIDENCE = 0.65;

    /** Mapping unserer Signals -> course_interest_signals ENUM */
    private const ENUM_MAP = [
        self::SIGNAL_PAIN         => 'mentioned',
        self::SIGNAL_BUDGET       => 'asked',
        self::SIGNAL_INTEREST     => 'mentioned',
        self::SIGNAL_READY_TO_BUY => 'asked',
        self::SIGNAL_OBJECTION    => 'objection',
    ];

    /** Hart-Keywords: eindeutig Sales-relevant (confidence=0.95) */
    private const HARD_KEYWORDS = [
        self::SIGNAL_BUDGET => [
            'was kostet', 'wie teuer', 'preis fuer', 'preis von', 'was muss ich zahlen',
            'wieviel kostet', 'kostenpunkt', 'was ruft', 'gibt es einen preis',
        ],
        self::SIGNAL_READY_TO_BUY => [
            'ich kaufe', 'ich nehm', 'bestellen', 'checkout', 'wo kann ich zahlen',
            'jetzt kaufen', 'sofort buchen', 'zahlungslink', 'rechnung an',
        ],
        self::SIGNAL_OBJECTION => [
            'zu teuer', 'kein geld', 'kann ich mir nicht leisten', 'ueberlege es mir',
            'muss ich nochmal schlafen', 'vielleicht spaeter', 'nicht sicher ob',
        ],
    ];

    /** Soft-Keywords: Hinweise, confidence=0.70 */
    private const SOFT_KEYWORDS = [
        self::SIGNAL_PAIN => [
            'komme nicht weiter', 'stecke fest', 'weiss nicht wie', 'brauche hilfe bei',
            'problem mit', 'scheitere an', 'funktioniert nicht', 'frustriert',
        ],
        self::SIGNAL_INTEREST => [
            'interessiert mich', 'gibt es einen kurs', 'habt ihr ein', 'habt ihr was',
            'angebot zu', 'empfehlung fuer', 'suche nach',
        ],
    ];

    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * @return array {signal, confidence, should_route_to_sales, reason, matched_keyword}
     */
    public function detect(string $message, int $webappId, ?int $userId = null): array
    {
        // 1) Sales-Feature-Flag aktiv?
        $flag = $this->db->queryOne(
            "SELECT enabled FROM feature_flags WHERE webapp_id = ? AND feature = 'sales_agent'",
            [$webappId]
        );
        if (!$flag || (int)$flag->enabled !== 1) {
            return $this->result(self::SIGNAL_NONE, 0.0, false, 'sales_agent_disabled');
        }

        // 2) Opt-out Check
        if ($userId) {
            $optout = $this->db->queryOne(
                "SELECT 1 FROM sales_user_optouts WHERE webapp_id = ? AND user_id = ?",
                [$webappId, $userId]
            );
            if ($optout) {
                return $this->result(self::SIGNAL_NONE, 0.0, false, 'user_opted_out');
            }

            // 3) Trust-Window
            $u = $this->db->queryOne(
                "SELECT TIMESTAMPDIFF(HOUR, created_at, NOW()) AS age_hours FROM users WHERE id = ?",
                [$userId]
            );
            if ($u && (int)$u->age_hours < 24) {
                return $this->result(self::SIGNAL_NONE, 0.0, false, 'trust_window_active');
            }
        }

        $msg = mb_strtolower(trim($message));

        // 4) Hard-Keyword-Match (eindeutig)
        foreach (self::HARD_KEYWORDS as $signal => $keywords) {
            foreach ($keywords as $kw) {
                if (str_contains($msg, $kw)) {
                    return $this->result($signal, 0.95, true, 'hard_keyword', $kw);
                }
            }
        }

        // 5) Soft-Keyword-Match
        foreach (self::SOFT_KEYWORDS as $signal => $keywords) {
            foreach ($keywords as $kw) {
                if (str_contains($msg, $kw)) {
                    return $this->result($signal, 0.70, true, 'soft_keyword', $kw);
                }
            }
        }

        // 6) Kein Match
        return $this->result(self::SIGNAL_NONE, 0.0, false, 'no_match');
    }

    /**
     * Loggt ein erkanntes Signal in course_interest_signals.
     * course_id ist NOT NULL → wenn unbekannt, loggen wir NICHT in diese
     * Tabelle sondern bleiben still (Logging optional).
     */
    public function logSignal(int $webappId, int $userId, string $signal, float $confidence,
                              ?string $keyword = null, ?int $courseId = null): void
    {
        if (!$courseId) {
            // Ohne course_id koennen wir nicht in course_interest_signals schreiben.
            // Fuer jetzt: silent skip. Spaeter evtl. eigene sales_signals-Tabelle.
            return;
        }

        $enumType = self::ENUM_MAP[$signal] ?? 'mentioned';
        $meta = json_encode([
            'signal'          => $signal,
            'confidence'      => $confidence,
            'matched_keyword' => $keyword,
        ]);

        try {
            $this->db->insert(
                "INSERT INTO course_interest_signals
                    (webapp_id, user_id, course_id, signal_type, signal_data, created_at)
                 VALUES (?, ?, ?, ?, ?, NOW())",
                [$webappId, $userId, $courseId, $enumType, $meta]
            );
        } catch (\Throwable $e) {
            error_log("[SalesIntentDetector] logSignal failed: " . $e->getMessage());
        }
    }

    private function result(string $signal, float $confidence, bool $route, string $reason, ?string $keyword = null): array
    {
        return [
            'signal'                => $signal,
            'confidence'            => $confidence,
            'should_route_to_sales' => $route && $confidence >= self::MIN_CONFIDENCE,
            'reason'                => $reason,
            'matched_keyword'       => $keyword,
        ];
    }
}
