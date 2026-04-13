<?php
/**
 * glulando.de — Community AutoPost Controller v5.5
 * v5.5: Removed credit checks — flat subscription model
 * v5.4: autopost_mode + comment settings fields
 * v5.3: webappId() respektiert $_GET['webapp_id'] + users.active_webapp_id + SuperAdmin
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;
use Glulando\Services\RagService;
use Glulando\Services\PushService;
use Glulando\Services\ChallengeEvaluatorService;

class CommunityAutoPostController
{
    private Database $db;
    private static array $CAMPAIGNS = [
        'mixed'        => 'Abwechslungsreicher Mix: Tips, Fragen, Motivation, Erfahrungen. Jeder Post anders.',
        'value_8020'   => 'VERKAUFSKAMPAGNE 80/20: 80% reiner Mehrwert (Tipps, Anleitungen, Erfahrungen) und nur 20% sanfte Produkt-Empfehlungen. Baue zuerst Vertrauen auf, dann empfehle dezent.',
        'launch'       => 'LAUNCH-KAMPAGNE: Poste in dieser Reihenfolge: 1) Teaser/Neugier wecken 2) Problem benennen 3) Loesung andeuten 4) Reveal/Launch 5) Social Proof 6) Last-Call. Jeder Post baut auf dem vorherigen auf.',
        'storytelling'  => 'STORYTELLING-SERIE