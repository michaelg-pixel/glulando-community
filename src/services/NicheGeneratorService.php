<?php
/**
 * glulando.de — NicheGeneratorService v1.0
 * KI generiert aus einem Freitext-Input eine vollständige Nischen-Konfiguration:
 * Specialties, Keywords, Task-Typen, Ton, Capabilities, Agent-Bios.
 * Wird in niche_profiles gespeichert und von NicheCapabilityMap genutzt.
 */
namespace Glulando\Services;

use Glulando\Core\Database;

class NicheGeneratorService
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /**
     * Haupteinstieg: Nische aus Freitext generieren und speichern.
     * @param int    $wid         WebApp-ID
     * @param string $description Freitext z.B. "Keto-Diät für Frauen über 40"
     * @param int    $agentCount  Wie viele Fake-Experts erstellt werden sollen
     * @return array ['niche_key', 'specialties', 'agents_created', 'profile']
     */
    public function generateAndSave(int $wid, string $description, int $agentCount = 12): array
    {
        // 1. Bestehenden Profile prüfen (Regenerierung wenn gewünscht)
        $nicheKey = $this->slugify($description);
        $existing = $this->db->queryOne(
            "SELECT * FROM niche_profiles WHERE webapp_id = ? AND niche_key = ?",
            [$wid, $nicheKey]
        );

        if ($existing) {
            $profile = $this->decodeProfile($existing);
        } else {
            // 2. KI generiert Nischen-Profil
            $profile = $this->generateProfile($wid, $description);
            if (!$profile) throw new \RuntimeException("KI-Generierung fehlgeschlagen.");

            // 3. In DB speichern
            $this->saveProfile($wid, $nicheKey, $description, $profile);
        }

        // 4. community_ai_config updaten
        $this->db->execute(
            "UPDATE community_ai_config SET coaching_army_niche = ?, coaching_army_mode = 1 WHERE webapp_id = ?",
            [$nicheKey, $wid]
        );

        // 5. Fake-Expert-Agents erstellen (falls $agentCount > 0)
        $agentsCreated = 0;
        if ($agentCount > 0) {
            $agentsCreated = $this->createExpertAgents($wid, $profile, $agentCount);
        }

        return [
            'niche_key'      => $nicheKey,
            'niche_label'    => $profile['niche_label'],
            'specialties'    => $profile['specialties'],
            'agents_created' => $agentsCreated,
            'profile'        => $profile,
        ];
    }

    /**
     * KI generiert strukturiertes Nischen-Profil als JSON
     */
    private function generateProfile(int $wid, string $description): ?array
    {
        $sys = <<<PROMPT
Du bist ein Experte für Community-Aufbau und KI-Agent-Design.
Analysiere die folgende Community-Nische und erstelle ein vollständiges Experten-Profil.

Antworte NUR mit einem validen JSON-Objekt. Kein Text davor oder danach. Kein Markdown.

COMMUNITY-BESCHREIBUNG: "{$description}"

Erstelle dieses JSON:
{
  "niche_label": "Kurzer Name der Nische (max 5 Wörter)",
  "tone": "Beschreibung des idealen Kommunikationsstils (1 Satz)",
  "specialties": ["specialty_1", "specialty_2", ..., "specialty_8-12"],
  "tasks": {
    "specialty_1": ["create_plan", "create_checklist", "calculate", "analyze_request", "create_template", "explain_concept"],
    ...
  },
  "keywords": {
    "specialty_1": ["keyword1", "keyword2", "keyword3", "keyword4", "keyword5"],
    ...
  },
  "capabilities": [
    "Emoji + konkrete Fähigkeit die Member nutzen können",
    ...
  ],
  "agent_bios": {
    "specialty_1": {
      "name_suggestions": ["Vorname1", "Vorname2", "Vorname3"],
      "bio": "1-2 Sätze Expertise-Beschreibung in Ich-Form",
      "expertise_prompt": "System-Prompt für diesen Experten (2-3 Sätze)"
    },
    ...
  }
}

REGELN:
- Specialty-Keys: lowercase, underscore statt Leerzeichen, englisch oder deutsch
- 8-12 Specialties je nach Nischen-Tiefe
- Tasks: nur aus ['create_plan','create_checklist','analyze_request','create_template','explain_concept','calculate']
- Keywords: 5-8 echte Begriffe die Members in dieser Nische nutzen würden
- Capabilities: 5-7 member-facing Aussagen mit passendem Emoji
- agent_bios: authentische, spezialisierte Bio für jeden Experten
- tone: natürlich für die Zielgruppe — z.B. "einfühlsam und wissenschaftlich" oder "direkt und praxisorientiert"
PROMPT;

        try {
            $ai    = new AiService();
            $model = $ai->resolveModel($wid, 'coaching');
            $r     = $ai->chat($sys, [
                ['role' => 'user', 'content' => "Generiere das vollständige Nischen-Profil für: \"{$description}\""]
            ], $model, $wid, 0.3, 2000);

            $raw = trim($r['content'] ?? '');
            // JSON-Fences entfernen falls vorhanden
            $raw = preg_replace('/^```json?\s*/i', '', $raw);
            $raw = preg_replace('/\s*```$/', '', $raw);

            $profile = json_decode($raw, true);
            if (!$profile || !isset($profile['specialties'], $profile['tasks'], $profile['keywords'])) {
                error_log("[NicheGenerator] Invalid JSON: " . $raw);
                return null;
            }
            return $profile;
        } catch (\Throwable $e) {
            error_log("[NicheGenerator] AI error: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Fake-Expert-Agents aus Nischen-Profil erstellen
     */
    private function createExpertAgents(int $wid, array $profile, int $total): int
    {
        $adminId = $this->getAdminId($wid);
        if (!$adminId) return 0;

        $specialties = $profile['specialties'] ?? [];
        $agentBios   = $profile['agent_bios'] ?? [];
        $created     = 0;

        // Bestehende Experten-Agents löschen (sauberer Neustart)
        $this->db->execute(
            "UPDATE fake_community_members SET is_active = 0 WHERE webapp_id = ? AND specialty IS NOT NULL",
            [$wid]
        );

        // Agents gleichmäßig über Specialties verteilen
        for ($i = 0; $i < $total; $i++) {
            $spec      = $specialties[$i % count($specialties)];
            $bioData   = $agentBios[$spec] ?? null;
            $names     = $bioData['name_suggestions'] ?? ['Alex','Maria','Jonas','Lisa','Max','Sarah','Tom','Nina'];
            $name      = $names[$i % count($names)] . ' ' . $this->randomLastName();
            $bio       = $bioData['bio'] ?? "Experte für {$spec}.";
            $expPrompt = $bioData['expertise_prompt'] ?? "Du bist ein erfahrener Experte für {$spec}.";

            $this->db->insert(
                "INSERT INTO fake_community_members
                 (webapp_id, display_name, persona_type, specialty, expertise_prompt, bio,
                  agent_role, can_analyze, can_strategize, can_execute_tasks, is_ai_agent,
                  disclosure_icon, activity_level, country, language, is_active, created_at)
                 VALUES (?, ?, 'expert', ?, ?, ?, 'support_agent', 1, 1, 1, 1, '✨', 'medium', 'DE', 'de', 1, NOW())",
                [$wid, $name, $spec, $expPrompt, $bio]
            );
            $created++;
        }

        // can_execute_tasks für alle neuen Agents sicherstellen
        $this->db->execute(
            "UPDATE fake_community_members SET can_execute_tasks = 1 WHERE webapp_id = ? AND specialty IS NOT NULL AND is_active = 1",
            [$wid]
        );

        return $created;
    }

    /**
     * Profil in niche_profiles speichern
     */
    private function saveProfile(int $wid, string $nicheKey, string $description, array $profile): void
    {
        $this->db->execute(
            "INSERT INTO niche_profiles (webapp_id, niche_key, niche_label, description, specialties, tasks, keywords, tone, capabilities, agent_bios, generated_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'ai')
             ON DUPLICATE KEY UPDATE
               niche_label = VALUES(niche_label), description = VALUES(description),
               specialties = VALUES(specialties), tasks = VALUES(tasks),
               keywords = VALUES(keywords), tone = VALUES(tone),
               capabilities = VALUES(capabilities), agent_bios = VALUES(agent_bios),
               updated_at = NOW()",
            [
                $wid, $nicheKey,
                $profile['niche_label'] ?? $nicheKey,
                $description,
                json_encode($profile['specialties'] ?? [], JSON_UNESCAPED_UNICODE),
                json_encode($profile['tasks'] ?? [], JSON_UNESCAPED_UNICODE),
                json_encode($profile['keywords'] ?? [], JSON_UNESCAPED_UNICODE),
                $profile['tone'] ?? '',
                json_encode($profile['capabilities'] ?? [], JSON_UNESCAPED_UNICODE),
                json_encode($profile['agent_bios'] ?? [], JSON_UNESCAPED_UNICODE),
            ]
        );
    }

    /** Gespeichertes Profil aus DB-Objekt dekodieren */
    private function decodeProfile(object $row): array
    {
        return [
            'niche_label'  => $row->niche_label,
            'tone'         => $row->tone,
            'specialties'  => json_decode($row->specialties, true) ?? [],
            'tasks'        => json_decode($row->tasks, true) ?? [],
            'keywords'     => json_decode($row->keywords, true) ?? [],
            'capabilities' => json_decode($row->capabilities, true) ?? [],
            'agent_bios'   => json_decode($row->agent_bios ?? '{}', true) ?? [],
        ];
    }

    /**
     * Öffentlich: Nischen-Profil für WebApp laden (DB first, dann hardcoded)
     * Wird von NicheCapabilityMap genutzt.
     */
    public function loadForWebapp(int $wid, string $nicheKey): ?array
    {
        $row = $this->db->queryOne(
            "SELECT * FROM niche_profiles WHERE webapp_id = ? AND niche_key = ? LIMIT 1",
            [$wid, $nicheKey]
        );
        return $row ? $this->decodeProfile($row) : null;
    }

    private function slugify(string $text): string
    {
        $text = mb_strtolower(trim($text));
        $text = preg_replace('/[äöüß]/u', ['ae', 'oe', 'ue', 'ss'], $text) ?? $text;
        $text = preg_replace('/[^a-z0-9\s_]/u', '', $text) ?? $text;
        $text = preg_replace('/[\s]+/', '_', trim($text)) ?? $text;
        return mb_substr($text, 0, 80);
    }

    private function randomLastName(): string
    {
        $names = ['Müller','Schmidt','Fischer','Weber','Meyer','Wagner','Becker','Schulz','Hoffmann','Koch','Richter','Klein','Wolf','Schröder','Neumann'];
        return $names[array_rand($names)];
    }

    private function getAdminId(int $wid): ?int
    {
        $a = $this->db->queryOne("SELECT u.id FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id WHERE w.id = ? AND u.role IN ('admin','superadmin') LIMIT 1", [$wid]);
        if ($a) return (int)$a->id;
        $t = $this->db->queryOne("SELECT t.owner_user_id FROM tenants t JOIN webapps w ON w.tenant_id = t.id WHERE w.id = ?", [$wid]);
        return $t ? (int)$t->owner_user_id : null;
    }
}
