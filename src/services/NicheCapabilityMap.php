<?php
/**
 * glulando.de — NicheCapabilityMap v1.0
 * Zentrale Wahrheitsquelle: Nische → Specialties → Fähigkeiten → Stil → Keywords
 * Wird genutzt von: CoachingArmyService, FakeMemberTaskService,
 *                   FakeMemberExpertReplyService, OnboardingSequenceService
 */
namespace Glulando\Services;

class NicheCapabilityMap
{
    // ─── Nischen-Definitionen ────────────────────────────────────────────────

    private const NICHES = [

        'online_business' => [
            'tone'        => 'direkt, unternehmerisch, ergebnisorientiert',
            'specialties' => ['marketing','content','email','copywriting','sales','ads','seo','strategy','finance','tech'],
            'tasks'       => [
                'marketing'   => ['create_plan','create_checklist','analyze_request','create_template'],
                'content'     => ['create_plan','create_template','create_checklist','explain_concept'],
                'email'       => ['create_template','create_plan','create_checklist','analyze_request'],
                'copywriting' => ['create_template','explain_concept','analyze_request'],
                'sales'       => ['create_template','create_plan','analyze_request','explain_concept'],
                'ads'         => ['analyze_request','create_plan','create_checklist','calculate'],
                'seo'         => ['analyze_request','create_checklist','create_plan','explain_concept'],
                'strategy'    => ['create_plan','analyze_request','create_checklist','explain_concept'],
                'finance'     => ['calculate','create_plan','analyze_request','explain_concept'],
                'tech'        => ['explain_concept','create_checklist','analyze_request','create_template'],
            ],
            'keywords' => [
                'marketing'   => ['funnel','leads','reichweite','facebook','instagram','werbung','anzeigen'],
                'content'     => ['youtube','video','reel','tiktok','post','caption','content plan'],
                'email'       => ['newsletter','liste','betreff','autoresponder','sequenz','subscriber'],
                'copywriting' => ['headline','text','hook','landingpage','verkaufstext','salespage'],
                'sales'       => ['verkauf','closing','einwand','pitch','angebot','kunde gewinnen'],
                'ads'         => ['facebook ads','meta ads','google ads','roas','cpc','targeting'],
                'seo'         => ['google','ranking','keyword','backlink','organisch','traffic'],
                'strategy'    => ['positionierung','nische','business model','skalieren','wachstum'],
                'finance'     => ['umsatz','gewinn','kosten','cashflow','preis','marge','roi'],
                'tech'        => ['tool','automatisierung','api','wordpress','software','webhook'],
            ],
            'capabilities' => [
                '📧 E-Mail-Sequenzen & Newsletter erstellen',
                '📈 Marketing-Plan & Funnel-Strategie',
                '✍️ Verkaufstexte & Hooks schreiben',
                '💰 Umsatz & Kosten berechnen',
                '📊 Business analysieren & optimieren',
                '🎯 Werbeanzeigen-Strategie entwickeln',
            ],
        ],

        'weightloss' => [
            'tone'        => 'einfühlsam, motivierend, wissenschaftlich fundiert',
            'specialties' => ['nutrition','fitness','mindset','habits','emotional','motivation'],
            'tasks'       => [
                'nutrition'  => ['create_plan','create_checklist','calculate','create_template'],
                'fitness'    => ['create_plan','create_checklist','calculate','explain_concept'],
                'mindset'    => ['create_plan','explain_concept','create_checklist'],
                'habits'     => ['create_plan','create_checklist','explain_concept'],
                'emotional'  => ['explain_concept','create_checklist','create_plan'],
                'motivation' => ['create_plan','explain_concept','create_checklist'],
            ],
            'keywords' => [
                'nutrition'  => ['kalorien','makros','essen','mahlzeit','protein','kohlenhydrate','ernährungsplan','diät','lebensmittel'],
                'fitness'    => ['training','sport','workout','übungen','cardio','krafttraining','bewegung'],
                'mindset'    => ['motivation','glaubenssatz','kopf','mental','selbstsabotage','denken'],
                'habits'     => ['gewohnheit','routine','täglich','morgen','abend','ritual','kontinuität'],
                'emotional'  => ['stress','frust','frust essen','emotional','gefühle','trigger','fomo'],
                'motivation' => ['aufgeben','durchhalten','antrieb','warum','ziel','veränderung'],
            ],
            'capabilities' => [
                '🥗 Personalisierten Ernährungsplan erstellen',
                '💪 Trainingsplan für dein Level aufbauen',
                '🔢 Kalorien & Makros berechnen',
                '🛒 Einkaufsliste für die Woche erstellen',
                '🧠 Mentale Blockaden erkennen & lösen',
                '📅 30-Tage-Abnehm-Routineplan',
            ],
        ],

        'fitness' => [
            'tone'        => 'motivierend, sportlich, präzise',
            'specialties' => ['fitness','nutrition','mindset','habits','resilience'],
            'tasks'       => [
                'fitness'    => ['create_plan','create_checklist','calculate','explain_concept'],
                'nutrition'  => ['create_plan','calculate','create_checklist','create_template'],
                'mindset'    => ['create_plan','explain_concept','create_checklist'],
                'habits'     => ['create_plan','create_checklist','explain_concept'],
                'resilience' => ['create_plan','explain_concept','create_checklist'],
            ],
            'keywords' => [
                'fitness'    => ['training','workout','übungen','sets','wiederholungen','muskeln','kraft','ausdauer'],
                'nutrition'  => ['protein','kalorien','pre-workout','post-workout','supplements','essen'],
                'mindset'    => ['mental','motivation','mentale stärke','durchhalten','mindset'],
                'habits'     => ['routine','schlaf','recovery','regeneration','gewohnheit'],
                'resilience' => ['verletzung','plateau','übertraining','pause','comeback'],
            ],
            'capabilities' => [
                '🏋️ Individuellen Trainingsplan erstellen',
                '🥩 Ernährungs- & Supplement-Plan',
                '📊 1RM & Kalorienverbrauch berechnen',
                '🗓️ 12-Wochen-Progressionsplan',
                '💪 Übungen für Zielmuskel erklären',
                '🔄 Recovery & Deload planen',
            ],
        ],

        'personal_development' => [
            'tone'        => 'tiefgründig, empathisch, transformativ',
            'specialties' => ['mindset','habits','goals','relationships','confidence','emotional','resilience','identity','communication','leadership'],
            'tasks'       => [
                'mindset'       => ['create_plan','explain_concept','create_checklist','analyze_request'],
                'habits'        => ['create_plan','create_checklist','calculate','explain_concept'],
                'goals'         => ['create_plan','create_template','analyze_request','explain_concept'],
                'relationships' => ['create_template','explain_concept','analyze_request','create_checklist'],
                'confidence'    => ['create_plan','create_checklist','explain_concept'],
                'emotional'     => ['explain_concept','analyze_request','create_checklist'],
                'resilience'    => ['create_plan','create_checklist','explain_concept'],
                'identity'      => ['analyze_request','explain_concept','create_plan'],
                'communication' => ['create_template','explain_concept','create_checklist'],
                'leadership'    => ['create_plan','analyze_request','create_checklist'],
            ],
            'keywords' => [
                'mindset'       => ['glaubenssatz','gedanken','reframing','mindset','überzeugung','perspektive'],
                'habits'        => ['gewohnheit','routine','täglich','morgenroutine','ritual','disziplin'],
                'goals'         => ['ziel','vision','smart','plan','träume','intention','klarheit'],
                'relationships' => ['beziehung','partner','konflikt','kommunizieren','grenzen','vertrauen'],
                'confidence'    => ['selbstvertrauen','unsicherheit','mut','auftreten','selbstwert'],
                'emotional'     => ['gefühle','emotion','angst','trauer','freude','regulation','wut'],
                'resilience'    => ['krise','scheitern','aufstehen','rückschlag','stärke','überwinden'],
                'identity'      => ['wer bin ich','werte','authentisch','identität','charakter','selbstbild'],
                'communication' => ['gespräch','nein sagen','durchsetzen','rhetorik','zuhören'],
                'leadership'    => ['führung','verantwortung','team','vorbild','entscheidung'],
            ],
            'capabilities' => [
                '🧠 Glaubenssätze analysieren & umprogrammieren',
                '🎯 Vision & Zielplan für 90 Tage entwickeln',
                '💬 Kommunikations-Skript & Gesprächsleitfaden',
                '📋 Morgenroutine nach deinen Zielen aufbauen',
                '💪 Selbstvertrauens-Challenge in 7 Tagen',
                '🔍 Persönlichkeitsprofil & Werte-Analyse',
            ],
        ],

        'crypto' => [
            'tone'        => 'analytisch, nüchtern, risikobasiert (kein Finanzrat)',
            'specialties' => ['crypto','investing','finance','tech','strategy'],
            'tasks'       => [
                'crypto'    => ['analyze_request','explain_concept','create_checklist','calculate'],
                'investing' => ['analyze_request','create_plan','calculate','explain_concept'],
                'finance'   => ['calculate','analyze_request','explain_concept','create_checklist'],
                'tech'      => ['explain_concept','create_checklist','analyze_request'],
                'strategy'  => ['create_plan','analyze_request','create_checklist'],
            ],
            'keywords' => [
                'crypto'    => ['bitcoin','ethereum','altcoin','token','wallet','defi','nft','chain','staking','yield'],
                'investing' => ['dca','portfolio','allocation','diversifikation','risiko','rendite','long','short'],
                'finance'   => ['steuer','gewinn','verlust','realisieren','fomo','timing','einstieg'],
                'tech'      => ['blockchain','smart contract','metamask','ledger','seed phrase','gas fees'],
                'strategy'  => ['bull run','bear market','akkumulieren','strategie','exit plan'],
            ],
            'capabilities' => [
                '📊 Portfolio-Diversifikation analysieren',
                '🔢 DCA-Rechner & Break-Even-Kalkulation',
                '📋 Sicherheits-Checkliste für Wallets',
                '🔍 Token-Projekt analysieren (DYOR)',
                '📈 Marktphasen erkennen & einordnen',
                '⚠️ Risiko-Management-Plan entwickeln',
            ],
        ],

        'social_media' => [
            'tone'        => 'kreativ, trendbewusst, plattformspezifisch',
            'specialties' => ['content','marketing','copywriting','ads','strategy','design'],
            'tasks'       => [
                'content'     => ['create_plan','create_template','create_checklist','explain_concept'],
                'marketing'   => ['create_plan','analyze_request','create_checklist'],
                'copywriting' => ['create_template','explain_concept','analyze_request'],
                'ads'         => ['analyze_request','create_plan','create_checklist'],
                'strategy'    => ['create_plan','analyze_request','explain_concept'],
                'design'      => ['create_checklist','explain_concept','create_template'],
            ],
            'keywords' => [
                'content'     => ['video','reel','post','story','caption','hook','thumbnail','viral','algorithmus'],
                'marketing'   => ['follower','wachstum','reichweite','engagement','kooperationen'],
                'copywriting' => ['caption','text','beschreibung','bio','headline'],
                'ads'         => ['anzeigen','werbung','boosten','promoted','targeting'],
                'strategy'    => ['plattform','positionierung','content plan','batch'],
                'design'      => ['canva','farben','branding','logo','feed-ästhetik','template'],
            ],
            'capabilities' => [
                '📅 30-Tage Content-Kalender erstellen',
                '✍️ Captions & Hooks schreiben',
                '📊 Kanal & Profil analysieren',
                '🎨 Branding & Design-Checkliste',
                '🚀 Wachstumsstrategie je Plattform',
                '📱 Reels/TikTok-Skript entwickeln',
            ],
        ],

        'ecommerce' => [
            'tone'        => 'unternehmerisch, zahlenorientiert, praktisch',
            'specialties' => ['marketing','ads','finance','strategy','tech','content'],
            'tasks'       => [
                'marketing' => ['create_plan','create_checklist','analyze_request','create_template'],
                'ads'       => ['analyze_request','create_plan','create_checklist','calculate'],
                'finance'   => ['calculate','analyze_request','create_plan'],
                'strategy'  => ['create_plan','analyze_request','create_checklist'],
                'tech'      => ['explain_concept','create_checklist','analyze_request'],
                'content'   => ['create_template','create_plan','create_checklist'],
            ],
            'keywords' => [
                'marketing'  => ['shop','produkt','listing','dropshipping','amazon','shopify','etsy'],
                'ads'        => ['facebook ads','google shopping','roas','conversion','retargeting'],
                'finance'    => ['marge','gewinn','steuern','einkaufspreis','versandkosten','roi'],
                'strategy'   => ['nische','wettbewerb','supplier','lieferant','skalierung'],
                'tech'       => ['shopify','woocommerce','api','automatisierung','fulfillment'],
                'content'    => ['produktfoto','beschreibung','seo-text','bewertungen','ugc'],
            ],
            'capabilities' => [
                '💰 Marge & ROI berechnen',
                '📊 Shop & Produkt analysieren',
                '🎯 Werbeanzeigen-Strategie entwickeln',
                '📋 Produkt-Launch-Checkliste',
                '🔍 Wettbewerbsanalyse durchführen',
                '📈 Skalierungsplan erstellen',
            ],
        ],

        'coaching' => [
            'tone'        => 'professionell, empathisch, lösungsorientiert',
            'specialties' => ['mindset','strategy','goals','communication','emotional','leadership'],
            'tasks'       => [
                'mindset'       => ['create_plan','explain_concept','analyze_request','create_checklist'],
                'strategy'      => ['create_plan','analyze_request','create_checklist'],
                'goals'         => ['create_plan','create_template','analyze_request'],
                'communication' => ['create_template','explain_concept','create_checklist'],
                'emotional'     => ['explain_concept','analyze_request','create_checklist'],
                'leadership'    => ['create_plan','analyze_request','explain_concept'],
            ],
            'keywords' => [
                'mindset'       => ['glaubenssatz','blockade','limitierung','coaching','transformation'],
                'strategy'      => ['business aufbau','kunden','angebote','positionierung'],
                'goals'         => ['ziel','vision','mission','klarheit','intention'],
                'communication' => ['gespräch','präsentation','verkaufsgespräch','einwand'],
                'emotional'     => ['emotion','burnout','überwältigt','stress','erschöpft'],
                'leadership'    => ['team','führung','mitarbeiter','delegation'],
            ],
            'capabilities' => [
                '🎯 Coaching-Angebot entwickeln & positionieren',
                '💬 Verkaufsgespräch-Script erstellen',
                '🧠 Klientenprozess & Session-Struktur',
                '📋 Onboarding-Checkliste für Klienten',
                '📈 Business-Strategie für Coach-Business',
                '💡 Ziel-Analyse & Breakthrough-Plan',
            ],
        ],

        'default' => [
            'tone'        => 'freundlich, hilfreich, klar',
            'specialties' => ['mindset','strategy','goals','habits','motivation'],
            'tasks'       => [
                'mindset'    => ['create_plan','explain_concept','create_checklist'],
                'strategy'   => ['create_plan','analyze_request','create_checklist'],
                'goals'      => ['create_plan','create_template','analyze_request'],
                'habits'     => ['create_plan','create_checklist','explain_concept'],
                'motivation' => ['create_plan','explain_concept','create_checklist'],
            ],
            'keywords' => [
                'mindset'    => ['gedanken','glauben','einstellung','mindset','mental'],
                'strategy'   => ['plan','strategie','vorgehen','nächste schritte','ziel'],
                'goals'      => ['ziel','wunsch','traum','erreichen','vision'],
                'habits'     => ['gewohnheit','täglich','routine','disziplin'],
                'motivation' => ['motivation','antrieb','energie','begeisterung'],
            ],
            'capabilities' => [
                '📋 Plan & Checklisten erstellen',
                '🎯 Ziele analysieren & strukturieren',
                '🧠 Situationen analysieren',
                '💡 Konzepte erklären',
                '📝 Vorlagen & Templates liefern',
                '🔢 Berechnungen durchführen',
            ],
        ],
    ];

    // ─── Public API ──────────────────────────────────────────────────────────

    /** Nische für eine WebApp aus DB ermitteln (Name + Topics → Auto-Detection) */
    public static function getNicheForWebapp(int $wid): string
    {
        $db  = \Glulando\Core\Database::getInstance();
        $cfg = $db->queryOne(
            "SELECT c.coaching_army_niche, c.autopost_topics, w.name
             FROM community_ai_config c JOIN webapps w ON w.id = c.webapp_id
             WHERE c.webapp_id = ?", [$wid]
        );
        if (!$cfg) return 'default';

        // Explizit gesetzt → direkt verwenden
        if (!empty($cfg->coaching_army_niche) && isset(self::NICHES[$cfg->coaching_army_niche])) {
            return $cfg->coaching_army_niche;
        }

        // Auto-Detection aus Name + Topics
        $text = mb_strtolower(($cfg->name ?? '') . ' ' . ($cfg->autopost_topics ?? ''));
        return self::detectFromText($text);
    }

    /** Nische aus Freitext auto-erkennen */
    public static function detectFromText(string $text): string
    {
        $signals = [
            'weightloss'   => ['abnehm','gewicht','kalorien','diät','schlank','fett verlier','ernährung','übergewicht'],
            'fitness'      => ['fitness','workout','training','muskel','krafttraining','sport','gym','ausdauer'],
            'crypto'       => ['bitcoin','krypto','crypto','blockchain','defi','token','ethereum','web3'],
            'online_business' => ['geld verdienen','online business','funnel','affiliate','passive income','digitale produkte','marketing','youtube geld'],
            'social_media' => ['instagram','tiktok','youtube','social media','follower','content creator','reels'],
            'ecommerce'    => ['shopify','dropshipping','amazon','etsy','e-commerce','shop','produkt verkaufen'],
            'coaching'     => ['coaching','coach','klienten','transformation','beratung','mentoring'],
            'personal_development' => ['persönlichkeit','mindset','selbst','entwicklung','gewohnheit','ziele','selbstvertrauen','identität'],
        ];

        $scores = [];
        foreach ($signals as $niche => $keywords) {
            $score = 0;
            foreach ($keywords as $kw) {
                if (str_contains($text, $kw)) $score++;
            }
            if ($score > 0) $scores[$niche] = $score;
        }

        if (empty($scores)) return 'default';
        arsort($scores);
        return array_key_first($scores);
    }

    /** Specialties einer Nische */
    public static function getSpecialties(string $niche): array
    {
        return self::NICHES[$niche]['specialties'] ?? self::NICHES['default']['specialties'];
    }

    /** Task-Typen für Specialty in Nischen-Kontext */
    public static function getTaskTypes(string $specialty, string $niche): array
    {
        return self::NICHES[$niche]['tasks'][$specialty]
            ?? self::NICHES['default']['tasks'][$specialty]
            ?? ['explain_concept','create_checklist','create_plan'];
    }

    /** Trigger-Keywords für Specialty-Routing (ExpertReply) */
    public static function getTriggerKeywords(string $specialty, string $niche): array
    {
        return self::NICHES[$niche]['keywords'][$specialty]
            ?? self::NICHES['default']['keywords'][$specialty]
            ?? [];
    }

    /** Alle Keywords einer Nische für Score-Matching */
    public static function getAllKeywords(string $niche): array
    {
        return self::NICHES[$niche]['keywords'] ?? self::NICHES['default']['keywords'];
    }

    /** Ton/Stil der Nische (für System-Prompts) */
    public static function getTone(string $niche): string
    {
        return self::NICHES[$niche]['tone'] ?? self::NICHES['default']['tone'];
    }

    /** Member-facing Capabilities (für Welcome-Post) */
    public static function getMemberCapabilities(string $niche): array
    {
        return self::NICHES[$niche]['capabilities'] ?? self::NICHES['default']['capabilities'];
    }

    /** Alle verfügbaren Nischen */
    public static function availableNiches(): array
    {
        return array_keys(self::NICHES);
    }

    /** Nische existiert? */
    public static function exists(string $niche): bool
    {
        return isset(self::NICHES[$niche]);
    }
}
