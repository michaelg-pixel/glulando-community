<?php
/**
 * glulando.de — NicheCapabilityMap v1.1
 * v1.1: DB-first — liest KI-generierte Profile aus niche_profiles vor hardcoded fallback
 * v1.0: Statische Nischen-Definitionen (Fallback)
 */
namespace Glulando\Services;

class NicheCapabilityMap
{
    /** Cache: wid → [nicheKey → profile] */
    private static array $cache = [];

    // ─── Hardcoded Fallback-Nischen ──────────────────────────────────────────
    private const NICHES = [
        'online_business' => [
            'tone'         => 'direkt, unternehmerisch, ergebnisorientiert',
            'specialties'  => ['marketing','content','email','copywriting','sales','ads','seo','strategy','finance','tech'],
            'tasks'        => ['marketing'=>['create_plan','create_checklist','analyze_request','create_template'],'content'=>['create_plan','create_template','create_checklist','explain_concept'],'email'=>['create_template','create_plan','create_checklist','analyze_request'],'copywriting'=>['create_template','explain_concept','analyze_request'],'sales'=>['create_template','create_plan','analyze_request','explain_concept'],'ads'=>['analyze_request','create_plan','create_checklist','calculate'],'seo'=>['analyze_request','create_checklist','create_plan','explain_concept'],'strategy'=>['create_plan','analyze_request','create_checklist','explain_concept'],'finance'=>['calculate','create_plan','analyze_request','explain_concept'],'tech'=>['explain_concept','create_checklist','analyze_request','create_template']],
            'keywords'     => ['marketing'=>['funnel','leads','reichweite','facebook','instagram','werbung'],'content'=>['youtube','video','reel','tiktok','post','caption'],'email'=>['newsletter','liste','betreff','autoresponder','sequenz'],'copywriting'=>['headline','hook','landingpage','verkaufstext','salespage'],'sales'=>['verkauf','closing','einwand','pitch','angebot'],'ads'=>['facebook ads','meta ads','google ads','roas','cpc'],'seo'=>['google','ranking','keyword','backlink','organisch'],'strategy'=>['positionierung','nische','business model','skalieren'],'finance'=>['umsatz','gewinn','kosten','cashflow','marge'],'tech'=>['tool','automatisierung','api','wordpress','software']],
            'capabilities' => ['📧 E-Mail-Sequenzen & Newsletter erstellen','📈 Marketing-Plan & Funnel-Strategie','✍️ Verkaufstexte & Hooks schreiben','💰 Umsatz & Kosten berechnen','📊 Business analysieren & optimieren','🎯 Werbeanzeigen-Strategie entwickeln'],
        ],
        'weightloss' => [
            'tone'         => 'einfühlsam, motivierend, wissenschaftlich fundiert',
            'specialties'  => ['nutrition','fitness','mindset','habits','emotional','motivation'],
            'tasks'        => ['nutrition'=>['create_plan','create_checklist','calculate','create_template'],'fitness'=>['create_plan','create_checklist','calculate','explain_concept'],'mindset'=>['create_plan','explain_concept','create_checklist'],'habits'=>['create_plan','create_checklist','explain_concept'],'emotional'=>['explain_concept','create_checklist','create_plan'],'motivation'=>['create_plan','explain_concept','create_checklist']],
            'keywords'     => ['nutrition'=>['kalorien','makros','essen','mahlzeit','protein','ernährungsplan','diät'],'fitness'=>['training','sport','workout','übungen','cardio','krafttraining'],'mindset'=>['motivation','glaubenssatz','mental','selbstsabotage'],'habits'=>['gewohnheit','routine','täglich','ritual'],'emotional'=>['stress','frust','emotional','gefühle','trigger'],'motivation'=>['aufgeben','durchhalten','antrieb','veränderung']],
            'capabilities' => ['🥗 Personalisierten Ernährungsplan erstellen','💪 Trainingsplan für dein Level aufbauen','🔢 Kalorien & Makros berechnen','🛒 Einkaufsliste für die Woche erstellen','🧠 Mentale Blockaden erkennen & lösen','📅 30-Tage-Abnehm-Routineplan'],
        ],
        'fitness' => [
            'tone'         => 'motivierend, sportlich, präzise',
            'specialties'  => ['fitness','nutrition','mindset','habits','resilience'],
            'tasks'        => ['fitness'=>['create_plan','create_checklist','calculate','explain_concept'],'nutrition'=>['create_plan','calculate','create_checklist','create_template'],'mindset'=>['create_plan','explain_concept','create_checklist'],'habits'=>['create_plan','create_checklist','explain_concept'],'resilience'=>['create_plan','explain_concept','create_checklist']],
            'keywords'     => ['fitness'=>['training','workout','sets','muskeln','kraft','ausdauer'],'nutrition'=>['protein','kalorien','supplements','essen'],'mindset'=>['mental','motivation','mentale stärke'],'habits'=>['routine','schlaf','recovery','regeneration'],'resilience'=>['verletzung','plateau','pause','comeback']],
            'capabilities' => ['🏋️ Individuellen Trainingsplan erstellen','🥩 Ernährungs- & Supplement-Plan','📊 1RM & Kalorienverbrauch berechnen','🗓️ 12-Wochen-Progressionsplan','💪 Übungen für Zielmuskel erklären','🔄 Recovery & Deload planen'],
        ],
        'personal_development' => [
            'tone'         => 'tiefgründig, empathisch, transformativ',
            'specialties'  => ['mindset','habits','goals','relationships','confidence','emotional','resilience','identity','communication','leadership'],
            'tasks'        => ['mindset'=>['create_plan','explain_concept','create_checklist','analyze_request'],'habits'=>['create_plan','create_checklist','calculate','explain_concept'],'goals'=>['create_plan','create_template','analyze_request','explain_concept'],'relationships'=>['create_template','explain_concept','analyze_request','create_checklist'],'confidence'=>['create_plan','create_checklist','explain_concept'],'emotional'=>['explain_concept','analyze_request','create_checklist'],'resilience'=>['create_plan','create_checklist','explain_concept'],'identity'=>['analyze_request','explain_concept','create_plan'],'communication'=>['create_template','explain_concept','create_checklist'],'leadership'=>['create_plan','analyze_request','create_checklist']],
            'keywords'     => ['mindset'=>['glaubenssatz','reframing','überzeugung','perspektive'],'habits'=>['gewohnheit','routine','morgenroutine','disziplin'],'goals'=>['ziel','vision','smart','intention','klarheit'],'relationships'=>['beziehung','partner','konflikt','grenzen'],'confidence'=>['selbstvertrauen','unsicherheit','mut','selbstwert'],'emotional'=>['emotion','angst','trauer','regulation'],'resilience'=>['krise','scheitern','rückschlag','stärke'],'identity'=>['werte','authentisch','identität','selbstbild'],'communication'=>['gespräch','nein sagen','rhetorik','zuhören'],'leadership'=>['führung','team','vorbild','entscheidung']],
            'capabilities' => ['🧠 Glaubenssätze analysieren & umprogrammieren','🎯 Vision & Zielplan für 90 Tage entwickeln','💬 Kommunikations-Skript & Gesprächsleitfaden','📋 Morgenroutine nach deinen Zielen aufbauen','💪 Selbstvertrauens-Challenge in 7 Tagen','🔍 Persönlichkeitsprofil & Werte-Analyse'],
        ],
        'crypto' => [
            'tone'         => 'analytisch, nüchtern, risikobasiert',
            'specialties'  => ['crypto','investing','finance','tech','strategy'],
            'tasks'        => ['crypto'=>['analyze_request','explain_concept','create_checklist','calculate'],'investing'=>['analyze_request','create_plan','calculate','explain_concept'],'finance'=>['calculate','analyze_request','explain_concept','create_checklist'],'tech'=>['explain_concept','create_checklist','analyze_request'],'strategy'=>['create_plan','analyze_request','create_checklist']],
            'keywords'     => ['crypto'=>['bitcoin','ethereum','altcoin','token','wallet','defi','staking'],'investing'=>['dca','portfolio','diversifikation','risiko','rendite'],'finance'=>['steuer','gewinn','verlust','fomo','timing'],'tech'=>['blockchain','smart contract','metamask','ledger','gas fees'],'strategy'=>['bull run','bear market','akkumulieren','exit plan']],
            'capabilities' => ['📊 Portfolio-Diversifikation analysieren','🔢 DCA-Rechner & Break-Even-Kalkulation','📋 Sicherheits-Checkliste für Wallets','🔍 Token-Projekt analysieren','📈 Marktphasen erkennen & einordnen','⚠️ Risiko-Management-Plan entwickeln'],
        ],
        'social_media' => [
            'tone'         => 'kreativ, trendbewusst, plattformspezifisch',
            'specialties'  => ['content','marketing','copywriting','ads','strategy','design'],
            'tasks'        => ['content'=>['create_plan','create_template','create_checklist','explain_concept'],'marketing'=>['create_plan','analyze_request','create_checklist'],'copywriting'=>['create_template','explain_concept','analyze_request'],'ads'=>['analyze_request','create_plan','create_checklist'],'strategy'=>['create_plan','analyze_request','explain_concept'],'design'=>['create_checklist','explain_concept','create_template']],
            'keywords'     => ['content'=>['video','reel','post','caption','hook','thumbnail','viral'],'marketing'=>['follower','wachstum','reichweite','engagement'],'copywriting'=>['caption','text','bio','headline'],'ads'=>['anzeigen','werbung','boosten','targeting'],'strategy'=>['plattform','positionierung','content plan'],'design'=>['canva','farben','branding','logo','feed']],
            'capabilities' => ['📅 30-Tage Content-Kalender erstellen','✍️ Captions & Hooks schreiben','📊 Kanal & Profil analysieren','🎨 Branding & Design-Checkliste','🚀 Wachstumsstrategie je Plattform','📱 Reels/TikTok-Skript entwickeln'],
        ],
        'ecommerce' => [
            'tone'         => 'unternehmerisch, zahlenorientiert, praktisch',
            'specialties'  => ['marketing','ads','finance','strategy','tech','content'],
            'tasks'        => ['marketing'=>['create_plan','create_checklist','analyze_request','create_template'],'ads'=>['analyze_request','create_plan','create_checklist','calculate'],'finance'=>['calculate','analyze_request','create_plan'],'strategy'=>['create_plan','analyze_request','create_checklist'],'tech'=>['explain_concept','create_checklist','analyze_request'],'content'=>['create_template','create_plan','create_checklist']],
            'keywords'     => ['marketing'=>['shop','produkt','dropshipping','amazon','shopify','etsy'],'ads'=>['roas','conversion','retargeting','google shopping'],'finance'=>['marge','gewinn','einkaufspreis','versandkosten','roi'],'strategy'=>['nische','wettbewerb','supplier','skalierung'],'tech'=>['woocommerce','api','automatisierung','fulfillment'],'content'=>['produktfoto','beschreibung','seo-text','ugc']],
            'capabilities' => ['💰 Marge & ROI berechnen','📊 Shop & Produkt analysieren','🎯 Werbeanzeigen-Strategie entwickeln','📋 Produkt-Launch-Checkliste','🔍 Wettbewerbsanalyse durchführen','📈 Skalierungsplan erstellen'],
        ],
        'coaching' => [
            'tone'         => 'professionell, empathisch, lösungsorientiert',
            'specialties'  => ['mindset','strategy','goals','communication','emotional','leadership'],
            'tasks'        => ['mindset'=>['create_plan','explain_concept','analyze_request','create_checklist'],'strategy'=>['create_plan','analyze_request','create_checklist'],'goals'=>['create_plan','create_template','analyze_request'],'communication'=>['create_template','explain_concept','create_checklist'],'emotional'=>['explain_concept','analyze_request','create_checklist'],'leadership'=>['create_plan','analyze_request','explain_concept']],
            'keywords'     => ['mindset'=>['glaubenssatz','blockade','coaching','transformation'],'strategy'=>['business aufbau','kunden','angebote','positionierung'],'goals'=>['ziel','vision','mission','klarheit'],'communication'=>['gespräch','präsentation','einwand'],'emotional'=>['emotion','burnout','stress','erschöpft'],'leadership'=>['team','führung','mitarbeiter']],
            'capabilities' => ['🎯 Coaching-Angebot entwickeln & positionieren','💬 Verkaufsgespräch-Script erstellen','🧠 Klientenprozess & Session-Struktur','📋 Onboarding-Checkliste für Klienten','📈 Business-Strategie für Coach-Business','💡 Ziel-Analyse & Breakthrough-Plan'],
        ],
        'default' => [
            'tone'         => 'freundlich, hilfreich, klar',
            'specialties'  => ['mindset','strategy','goals','habits','motivation'],
            'tasks'        => ['mindset'=>['create_plan','explain_concept','create_checklist'],'strategy'=>['create_plan','analyze_request','create_checklist'],'goals'=>['create_plan','create_template','analyze_request'],'habits'=>['create_plan','create_checklist','explain_concept'],'motivation'=>['create_plan','explain_concept','create_checklist']],
            'keywords'     => ['mindset'=>['gedanken','glauben','einstellung','mental'],'strategy'=>['plan','strategie','nächste schritte'],'goals'=>['ziel','wunsch','traum','vision'],'habits'=>['gewohnheit','täglich','routine'],'motivation'=>['motivation','antrieb','energie']],
            'capabilities' => ['📋 Plan & Checklisten erstellen','🎯 Ziele analysieren & strukturieren','🧠 Situationen analysieren','💡 Konzepte erklären','📝 Vorlagen & Templates liefern','🔢 Berechnungen durchführen'],
        ],
    ];

    // ─── v1.1: DB-first loader ───────────────────────────────────────────────

    /**
     * Nischen-Profil laden: DB-generiert → hardcoded → default
     */
    private static function loadProfile(int $wid, string $nicheKey): array
    {
        $cacheKey = "{$wid}:{$nicheKey}";
        if (isset(self::$cache[$cacheKey])) return self::$cache[$cacheKey];

        // 1. Aus niche_profiles (KI-generiert)
        try {
            $db  = \Glulando\Core\Database::getInstance();
            $row = $db->queryOne(
                "SELECT specialties, tasks, keywords, tone, capabilities FROM niche_profiles WHERE webapp_id = ? AND niche_key = ? LIMIT 1",
                [$wid, $nicheKey]
            );
            if ($row) {
                $profile = [
                    'specialties'  => json_decode($row->specialties, true) ?? [],
                    'tasks'        => json_decode($row->tasks, true) ?? [],
                    'keywords'     => json_decode($row->keywords, true) ?? [],
                    'tone'         => $row->tone ?? '',
                    'capabilities' => json_decode($row->capabilities, true) ?? [],
                ];
                self::$cache[$cacheKey] = $profile;
                return $profile;
            }
        } catch (\Throwable $e) {}

        // 2. Hardcoded fallback
        $profile = self::NICHES[$nicheKey] ?? self::NICHES['default'];
        self::$cache[$cacheKey] = $profile;
        return $profile;
    }

    // ─── Public API ──────────────────────────────────────────────────────────

    /** Nische für eine WebApp ermitteln — mit DB-Check für generierte Niches */
    public static function getNicheForWebapp(int $wid): string
    {
        try {
            $db  = \Glulando\Core\Database::getInstance();
            $cfg = $db->queryOne(
                "SELECT c.coaching_army_niche, c.autopost_topics, w.name
                 FROM community_ai_config c JOIN webapps w ON w.id = c.webapp_id
                 WHERE c.webapp_id = ?", [$wid]
            );
            if (!$cfg) return 'default';

            // Explizit gesetzt → prüfen ob in DB oder hardcoded
            if (!empty($cfg->coaching_army_niche)) return $cfg->coaching_army_niche;

            // Auto-Detection
            $text = mb_strtolower(($cfg->name ?? '') . ' ' . ($cfg->autopost_topics ?? ''));
            return self::detectFromText($text);
        } catch (\Throwable $e) { return 'default'; }
    }

    /** Nische existiert (hardcoded oder in DB) */
    public static function exists(string $niche): bool
    {
        if (isset(self::NICHES[$niche])) return true;
        // DB-Prüfung nicht nötig — loadProfile handled das
        return false;
    }

    public static function detectFromText(string $text): string
    {
        $signals = [
            'weightloss'          => ['abnehm','gewicht','kalorien','diät','schlank','übergewicht'],
            'fitness'             => ['fitness','workout','training','muskel','krafttraining','sport','gym'],
            'crypto'              => ['bitcoin','krypto','crypto','blockchain','defi','token','ethereum'],
            'online_business'     => ['geld verdienen','online business','funnel','affiliate','passive income','digitale produkte'],
            'social_media'        => ['instagram','tiktok','youtube','social media','follower','content creator'],
            'ecommerce'           => ['shopify','dropshipping','amazon','etsy','e-commerce','shop'],
            'coaching'            => ['coaching','coach','klienten','transformation','beratung','mentoring'],
            'personal_development'=> ['persönlichkeit','mindset','selbst','entwicklung','selbstvertrauen','identität'],
        ];
        $scores = [];
        foreach ($signals as $niche => $keywords) {
            $score = 0;
            foreach ($keywords as $kw) { if (str_contains($text, $kw)) $score++; }
            if ($score > 0) $scores[$niche] = $score;
        }
        if (empty($scores)) return 'default';
        arsort($scores);
        return array_key_first($scores);
    }

    // ─── Nischen-Daten (wid-aware für DB-Profile) ───────────────────────────

    public static function getSpecialties(string $niche, int $wid = 0): array
    {
        if ($wid) return self::loadProfile($wid, $niche)['specialties'] ?? self::NICHES['default']['specialties'];
        return self::NICHES[$niche]['specialties'] ?? self::NICHES['default']['specialties'];
    }

    public static function getTaskTypes(string $specialty, string $niche, int $wid = 0): array
    {
        $profile = $wid ? self::loadProfile($wid, $niche) : (self::NICHES[$niche] ?? self::NICHES['default']);
        return $profile['tasks'][$specialty] ?? self::NICHES['default']['tasks'][$specialty] ?? ['explain_concept','create_checklist','create_plan'];
    }

    public static function getAllKeywords(string $niche, int $wid = 0): array
    {
        if ($wid) return self::loadProfile($wid, $niche)['keywords'] ?? [];
        return self::NICHES[$niche]['keywords'] ?? self::NICHES['default']['keywords'];
    }

    public static function getTone(string $niche, int $wid = 0): string
    {
        if ($wid) return self::loadProfile($wid, $niche)['tone'] ?? self::NICHES['default']['tone'];
        return self::NICHES[$niche]['tone'] ?? self::NICHES['default']['tone'];
    }

    public static function getMemberCapabilities(string $niche, int $wid = 0): array
    {
        if ($wid) return self::loadProfile($wid, $niche)['capabilities'] ?? self::NICHES['default']['capabilities'];
        return self::NICHES[$niche]['capabilities'] ?? self::NICHES['default']['capabilities'];
    }

    public static function availableNiches(): array { return array_keys(self::NICHES); }
}
