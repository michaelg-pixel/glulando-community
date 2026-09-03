<?php
/**
 * glulando — SES/SNS Webhook Routes v1.0
 *
 * Endpunkt fuer Amazon-SES-Ereignisse via SNS.
 * In der SNS-Konsole als HTTPS-Abonnement eintragen:
 *   https://glulando.de/api/webhooks/ses
 *
 * Kein Auth-Middleware: die Absicherung laeuft ueber SNS-Signaturpruefung
 * und den Abgleich des TopicArn mit platform_settings.ses_sns_topic_arn.
 */

use Glulando\Controllers\SesWebhookController;

return function ($router) {
    $router->post('/api/webhooks/ses', [SesWebhookController::class, 'handle']);
    $router->post('/api/v1/webhooks/ses', [SesWebhookController::class, 'handle']);
};
