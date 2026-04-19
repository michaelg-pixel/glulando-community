<?php
/**
 * glulando.de — Sales Agent Activation Service v1.0
 *
 * Kapselt die Aktivierung des KI-Verkaufsagenten fuer eine Webapp:
 *  - Seeded die 7 Sales-Tools in agent_tools (idempotent)
 *  - Aktiviert die tools_enabled-Liste am sales-Agent
 *  - Stellt sicher, dass ai_agents einen Sales-Entry fuer die Webapp hat
 *
 * Wird aufgerufen:
 *  - Nach Digistore-Kauf via FeatureService::registerPurchase()
 *  - Bei manueller Freischaltung durch SuperAdmin
 *  - Bei Lifetime-Rollout fuer bestehende Lifetime-Tenants
 *
 * Idempotent: kann mehrfach aufgerufen werden ohne Duplikate zu erzeugen.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class SalesAgentActivationService
{
    public const PROVIDER_NAME = 'glulando_sales';
    public const AGENT_KEY     = 'sales';

    /** Die 7 Sales-Tools die beim Freischalten geseedet werden. */
    public const SALES_TOOLS = [
        'sales_present_offer',
        'sales_create_checkout',
        'sales_handle_objection',
        'sales_schedule_call',
        'sales_followup_sequence',
        'sales_trigger_upsell',
        'sales_track_funnel',
    ];

    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Aktiviert den Sales-Agent fuer eine Webapp.
     * @return array {status, webapp_id, tools_seeded, agent_updated}
     */
    public function activateFor(int $webappId): array
    {
        $seeded  = $this->seedSalesTools($webappId);
        $updated = $this->ensureAgentEntry($webappId);

        return [
            'status'        => 'activated',
            'webapp_id'     => $webappId,
            'tools_seeded'  => $seeded,
            'agent_updated' => $updated,
        ];
    }

    /**
     * Deaktiviert den Sales-Agent (z.B. bei Refund).
     * Loescht NICHT die Tools, setzt sie nur auf active=0.
     */
    public function deactivateFor(int $webappId): array
    {
        $placeholders = implode(',', array_fill(0, count(self::SALES_TOOLS), '?'));
        $params = array_merge([$webappId], self::SALES_TOOLS);
        $affected = $this->db->execute(
            "UPDATE agent_tools SET active = 0, updated_at = NOW()
             WHERE webapp_id = ? AND tool_name IN ({$placeholders})",
            $params
        );
        return ['status' => 'deactivated', 'webapp_id' => $webappId, 'tools_paused' => $affected];
    }

    /**
     * Seeded die 7 Sales-Tools idempotent.
     * - Existiert Tool schon: nur active=1 setzen
     * - Neues Tool: INSERT mit voller Definition
     */
    private function seedSalesTools(int $webappId): int
    {
        $definitions = $this->getToolDefinitions();
        $seeded = 0;

        foreach ($definitions as $def) {
            $existing = $this->db->queryOne(
                "SELECT id FROM agent_tools
                 WHERE webapp_id = ? AND tool_name = ? LIMIT 1",
                [$webappId, $def['tool_name']]
            );

            if ($existing) {
                $this->db->execute(
                    "UPDATE agent_tools SET active = 1, updated_at = NOW()
                     WHERE id = ?",
                    [$existing->id]
                );
                continue;
            }

            $this->db->insert(
                "INSERT INTO agent_tools
                    (webapp_id, integration_id, provider_name, tool_name,
                     tool_description, trigger_condition, tool_definition,
                     prompt_extension, agent_types, credits_per_use, active)
                 VALUES (?, NULL, ?, ?, ?, ?, ?, ?, 'sales', 0, 1)",
                [
                    $webappId,
                    self::PROVIDER_NAME,
                    $def['tool_name'],
                    $def['description'],
                    $def['trigger'],
                    json_encode($def['schema']),
                    $def['prompt_hint'] ?? null,
                ]
            );
            $seeded++;
        }
        return $seeded;
    }

    /**
     * Stellt sicher dass ai_agents fuer sales-Agent existiert und
     * tools_enabled die neuen 7 Tools enthaelt. Ueberschreibt NICHT
     * manuelle persona/system_prompt Anpassungen.
     */
    private function ensureAgentEntry(int $webappId): bool
    {
        $agent = $this->db->queryOne(
            "SELECT id, tools_enabled FROM ai_agents
             WHERE webapp_id = ? AND agent_key = ? LIMIT 1",
            [$webappId, self::AGENT_KEY]
        );

        $current = [];
        if ($agent && $agent->tools_enabled) {
            $decoded = json_decode($agent->tools_enabled, true);
            if (is_array($decoded)) $current = $decoded;
        }

        // Merge: bestehende Tools + Sales-Tools, deduplicate
        $merged = array_values(array_unique(array_merge($current, self::SALES_TOOLS)));

        if ($agent) {
            $this->db->execute(
                "UPDATE ai_agents SET tools_enabled = ?, active = 1
                 WHERE id = ?",
                [json_encode($merged), $agent->id]
            );
            return true;
        }

        // Erstelle neuen Sales-Agent-Entry falls noch nicht vorhanden
        $this->db->insert(
            "INSERT INTO ai_agents
                (webapp_id, agent_key, name, persona, system_prompt,
                 model, tools_enabled, active)
             VALUES (?, ?, ?, ?, ?, 'gemini-2.0-flash', ?, 1)",
            [
                $webappId,
                self::AGENT_KEY,
                'KI-Verkaufsagent',
                'Empathischer Closer — erkennt Kaufsignale im Chat, pitcht passende Produkte, '
                    . 'behandelt Einwaende und erstellt Checkout-Links. Kein Druck, '
                    . 'nur ehrliche Beratung mit konkretem Next-Step.',
                '', // system_prompt wird dynamisch von AgentSystemPromptBuilder gebaut
                json_encode(self::SALES_TOOLS),
            ]
        );
        return true;
    }

    /**
     * OpenAI-kompatible Tool-Definitionen fuer die 7 Sales-Tools.
     * Werden in agent_tools.tool_definition als JSON gespeichert und
     * vom AgentSystemPromptBuilder an die LLM weitergegeben.
     */
    private function getToolDefinitions(): array
    {
        return [
            [
                'tool_name'   => 'sales_present_offer',
                'description' => 'Praesentiert ein passendes Produkt / Kurs / Coaching im Chat',
                'trigger'     => 'Wenn Member Interesse signalisiert oder nach Loesung fragt',
                'prompt_hint' => 'Nutze ai_pitch_hint aus product_catalog als Vorlage. '
                               . 'Personalisiere mit Member-Kontext.',
                'schema' => [
                    'name' => 'sales_present_offer',
                    'description' => 'Produkt aus product_catalog im Chat pitchen',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'product_id' => ['type' => 'integer', 'description' => 'ID aus product_catalog'],
                            'angle'      => ['type' => 'string', 'description' => 'Pitch-Winkel: pain|benefit|urgency|social_proof'],
                            'user_id'    => ['type' => 'integer', 'description' => 'Member ID fuer Personalisierung'],
                        ],
                        'required' => ['product_id', 'user_id'],
                    ],
                ],
            ],
            [
                'tool_name'   => 'sales_create_checkout',
                'description' => 'Erstellt Stripe- oder Digistore-Checkout-Link (mit Coupon optional)',
                'trigger'     => 'Wenn Member Kaufbereitschaft signalisiert',
                'prompt_hint' => 'Pruefe erst ob Member bereits gekauft hat. Nutze sales_coupons bei Einwand.',
                'schema' => [
                    'name' => 'sales_create_checkout',
                    'description' => 'Checkout-Link generieren fuer sofortigen Kauf',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'product_id' => ['type' => 'integer'],
                            'user_id'    => ['type' => 'integer'],
                            'coupon'     => ['type' => 'string', 'description' => 'Optionaler Coupon-Code'],
                        ],
                        'required' => ['product_id', 'user_id'],
                    ],
                ],
            ],
            [
                'tool_name'   => 'sales_handle_objection',
                'description' => 'Strukturierte Einwandbehandlung (Preis, Zeit, Zweifel)',
                'trigger'     => 'Wenn Member "zu teuer", "keine Zeit", "ueberlege es mir" sagt',
                'prompt_hint' => 'Feel-Felt-Found Framework. Keine Manipulation.',
                'schema' => [
                    'name' => 'sales_handle_objection',
                    'description' => 'Einwand klassifizieren und passende Antwort-Strategie liefern',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'objection_type' => ['type' => 'string', 'enum' => ['price', 'time', 'trust', 'fit', 'other']],
                            'member_text'    => ['type' => 'string'],
                            'product_id'     => ['type' => 'integer'],
                        ],
                        'required' => ['objection_type', 'member_text'],
                    ],
                ],
            ],
            [
                'tool_name'   => 'sales_schedule_call',
                'description' => 'Bucht Discovery-Call ueber SmartBooking (bei High-Ticket)',
                'trigger'     => 'Bei Produktpreis > 500 EUR oder wenn Member Gespraech will',
                'prompt_hint' => 'Nutze bestehende SmartBooking-Slots, nicht externe Tools.',
                'schema' => [
                    'name' => 'sales_schedule_call',
                    'description' => 'Discovery-Call-Slot buchen',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'user_id'    => ['type' => 'integer'],
                            'booking_id' => ['type' => 'integer', 'description' => 'SmartBooking Setup ID'],
                            'topic'      => ['type' => 'string'],
                        ],
                        'required' => ['user_id', 'booking_id'],
                    ],
                ],
            ],
            [
                'tool_name'   => 'sales_followup_sequence',
                'description' => 'Startet Follow-up-Mail-Sequenz bei Nichtkauf',
                'trigger'     => 'Member hat interessiert reagiert aber nicht gekauft',
                'prompt_hint' => 'Max 3 Mails ueber 7 Tage. Wird via Mailjet gesendet.',
                'schema' => [
                    'name' => 'sales_followup_sequence',
                    'description' => 'Email-Sequenz triggern',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'user_id'     => ['type' => 'integer'],
                            'product_id'  => ['type' => 'integer'],
                            'sequence'    => ['type' => 'string', 'enum' => ['warm', 'cold', 'reminder']],
                        ],
                        'required' => ['user_id', 'product_id'],
                    ],
                ],
            ],
            [
                'tool_name'   => 'sales_trigger_upsell',
                'description' => 'Bietet Upsell-Produkt nach Kauf an',
                'trigger'     => 'Direkt nach erfolgreichem Kauf (Post-Purchase)',
                'prompt_hint' => 'Nutze upsell_product_id aus product_catalog. Begrenze auf 1 Upsell / Kauf.',
                'schema' => [
                    'name' => 'sales_trigger_upsell',
                    'description' => 'Upsell-Angebot im Chat zeigen',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'user_id'              => ['type' => 'integer'],
                            'purchased_product_id' => ['type' => 'integer'],
                        ],
                        'required' => ['user_id', 'purchased_product_id'],
                    ],
                ],
            ],
            [
                'tool_name'   => 'sales_track_funnel',
                'description' => 'Trackt Sales-Funnel-Events in SmartCRM (Lead, Qualified, Won, Lost)',
                'trigger'     => 'Automatisch bei jeder Sales-Interaktion (nicht vom LLM direkt)',
                'prompt_hint' => 'Wird intern aufgerufen, nicht vom Agent direkt.',
                'schema' => [
                    'name' => 'sales_track_funnel',
                    'description' => 'CRM-Event speichern',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'user_id' => ['type' => 'integer'],
                            'stage'   => ['type' => 'string', 'enum' => ['signal', 'pitched', 'objection', 'checkout', 'won', 'lost']],
                            'product_id' => ['type' => 'integer'],
                            'notes' => ['type' => 'string'],
                        ],
                        'required' => ['user_id', 'stage'],
                    ],
                ],
            ],
        ];
    }
}
