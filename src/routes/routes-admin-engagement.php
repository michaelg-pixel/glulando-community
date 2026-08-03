<?php
/**
 * glulando — Admin Engagement Routes v5.2
 * v5.2: TTS-Route POST /support/tickets/{id}/tts ENTFERNT. Wurde vom Frontend
 *       nie aufgerufen (admin-support.js nimmt echte Sprachnachrichten via
 *       MediaRecorder auf und laedt sie ueber /voice-url hoch). Synthetische
 *       Sprachausgabe waere nach EU-AI-Act Art. 50 Abs. 2 kennzeichnungs-
 *       pflichtig gewesen — tote Route = unnoetiges Compliance-Risiko.
 *       SupportController::adminTts bleibt bestehen (nicht mehr erreichbar).
 * v5.1: + GET /gamification/tools-list (aktive Tools fuer Reward-Dropdown 'tool')
 * v5.0: + Kampagnen-Generator: GET /community-autopost/campaign/courses,
 *       POST /community-autopost/campaign (CommunityCampaignController)
 * v4.9: + DELETE /support/tickets/{id} (adminDeleteTicket) — geschlossene Tickets loeschen
 * v4.8: + POST /gamification/seed-rewards (Standard-Rewards aus Master importieren)
 * v4.7: + GET /community-autopost/analytics (AutoPostAnalyticsController stub)
 * v4.6: + POST /support/tickets/{id}/ai-suggest (KI-Antwort-Vorschlag fuer Admin)
 * v4.5: FIX + /community-ai/config GET+POST (Route fehlte — Controller existiert seit v2.x)
 * v4.4: + agents/{id}/generate-portrait (fal.ai avatar upgrade)
 * v4.3: + bulk-generate-experts route
 * v4.2: + create-expert route
 * v4.1: + promote/demote routes for KI-Experten
 * v4.0: + AutoPost test-now, preview, generate + Autopilot analyze/toggle
 */

use Glulando\Controllers\CoachingController;
use Glulando\Controllers\CoachingAgentController;
use Glulando\Controllers\GroupCoachingController;
use Glulando\Controllers\GroupCoachingExtController;
use Glulando\Controllers\CoachingCheckoutController;
use Glulando\Controllers\SupportController;
use Glulando\Controllers\SupportAiSuggestController;
use Glulando\Controllers\BookingController;
use Glulando\Controllers\GamificationController;
use Glulando\Controllers\ProductCatalogController;
use Glulando\Controllers\TelephonyController;
use Glulando\Controllers\SpacesController;
use Glulando\Controllers\CommunityAiController;
use Glulando\Controllers\ReferralController;
use Glulando\Controllers\BehavioralController;
use Glulando\Controllers\FakeMemberController;
use Glulando\Controllers\FakeMemberAgentController;
use Glulando\Controllers\FakeMemberBulkExpertController;
use Glulando\Controllers\CommunityAutoPostController;
use Glulando\Controllers\CommunityCampaignController;
use Glulando\Controllers\AutoPostAutopilotController;
use Glulando\Controllers\AutoPostAnalyticsController;

return function ($r) {
    $r->get('/behavioral/rules', [BehavioralController::class, 'list']);
    $r->post('/behavioral/seed', [BehavioralController::class, 'seed']);
    $r->patch('/behavioral/rules/{id}', [BehavioralController::class, 'update']);
    $r->delete('/behavioral/rules/{id}', [BehavioralController::class, 'delete']);
    $r->get('/behavioral/stats', [BehavioralController::class, 'stats']);

    // Fake Members — static routes BEFORE wildcard {id}!
    $r->get('/fake-members/communities', [FakeMemberController::class, 'communities']);
    $r->get('/fake-members/config', [FakeMemberController::class, 'getConfig']);
    $r->post('/fake-members/config', [FakeMemberController::class, 'saveConfig']);
    $r->post('/fake-members/generate', [FakeMemberController::class, 'generate']);
    $r->post('/fake-members/refresh-avatars', [FakeMemberController::class, 'refreshAvatars']);
    $r->post('/fake-members/create-expert', [FakeMemberAgentController::class, 'createExpert']);
    $r->post('/fake-members/bulk-generate-experts', [FakeMemberBulkExpertController::class, 'bulkGenerate']);
    $r->delete('/fake-members/all', [FakeMemberController::class, 'deleteAll']);
    $r->get('/fake-members/activities', [FakeMemberController::class, 'activities']);
    $r->get('/fake-members/agents', [FakeMemberAgentController::class, 'index']);
    $r->post('/fake-members/agents/{id}/promote', [FakeMemberAgentController::class, 'promote']);
    $r->post('/fake-members/agents/{id}/demote', [FakeMemberAgentController::class, 'demote']);
    $r->post('/fake-members/agents/{id}/generate-portrait', [FakeMemberBulkExpertController::class, 'generatePortrait']);
    $r->put('/fake-members/agents/{id}', [FakeMemberAgentController::class, 'update']);
    $r->get('/fake-members', [FakeMemberController::class, 'index']);
    $r->patch('/fake-members/{id}', [FakeMemberController::class, 'update']);
    $r->patch('/fake-members/{id}/toggle', [FakeMemberController::class, 'toggle']);
    $r->delete('/fake-members/{id}', [FakeMemberController::class, 'destroy']);

    // Community AI — Global Config
    $r->get('/community-ai/config', [CommunityAiController::class, 'getConfig']);
    $r->post('/community-ai/config', [CommunityAiController::class, 'saveConfig']);

    // Community AutoPost — static routes BEFORE wildcards!
    $r->get('/community-autopost/analytics', [AutoPostAnalyticsController::class, 'analytics']); // v4.7
    $r->get('/community-autopost/config', [CommunityAutoPostController::class, 'getConfig']);
    $r->post('/community-autopost/config', [CommunityAutoPostController::class, 'saveConfig']);
    $r->post('/community-autopost/test-now', [CommunityAutoPostController::class, 'testNow']);
    $r->post('/community-autopost/preview', [CommunityAutoPostController::class, 'preview']);
    $r->post('/community-autopost/generate', [CommunityAutoPostController::class, 'generate']);
    $r->post('/community-autopost/autopilot/analyze', [AutoPostAutopilotController::class, 'analyze']);
    $r->post('/community-autopost/autopilot/toggle', [AutoPostAutopilotController::class, 'toggle']);
    // Kampagnen-Generator (Story-Arc Verkaufsserie aus Videokurs) — static BEFORE wildcards!
    $r->get('/community-autopost/campaign/courses', [CommunityCampaignController::class, 'courses']);
    $r->post('/community-autopost/campaign', [CommunityCampaignController::class, 'generate']);

    // Community Spaces
    $r->get('/spaces', [SpacesController::class, 'adminList']);
    $r->post('/spaces', [SpacesController::class, 'adminCreate']);
    $r->patch('/spaces/{id}', [SpacesController::class, 'adminUpdate']);
    $r->delete('/spaces/{id}', [SpacesController::class, 'adminDelete']);
    $r->get('/spaces/{id}/members', [SpacesController::class, 'adminMembers']);
    $r->post('/spaces/{id}/members', [SpacesController::class, 'adminAddMember']);
    $r->delete('/spaces/{id}/members/{userId}', [SpacesController::class, 'adminRemoveMember']);
    $r->post('/spaces/{id}/regen-invite', [SpacesController::class, 'adminRegenInvite']);
    $r->post('/spaces/{id}/moderate/{postId}', [SpacesController::class, 'adminModeratePost']);
    $r->get('/spaces/{id}/ai-config', [CommunityAiController::class, 'getSpaceAiConfig']);
    $r->post('/spaces/{id}/ai-config', [CommunityAiController::class, 'saveSpaceAiConfig']);

    $r->get('/referral/settings', [ReferralController::class, 'adminGetSettings']);
    $r->patch('/referral/settings', [ReferralController::class, 'adminUpdateSettings']);
    $r->get('/referral/members', [ReferralController::class, 'adminMembers']);
    $r->get('/referral/leaderboard', [ReferralController::class, 'adminLeaderboard']);

    $r->get('/coaching/agent-config', [CoachingAgentController::class, 'getConfig']);
    $r->post('/coaching/agent-config', [CoachingAgentController::class, 'saveConfig']);
    $r->post('/coaching/clone-voice', [CoachingAgentController::class, 'cloneVoice']);

    $r->get('/coaching/sessions', [CoachingController::class, 'adminSessions']);
    $r->post('/coaching/sessions', [CoachingController::class, 'adminCreateSession']);
    $r->get('/coaching/sessions/{id}', [CoachingController::class, 'adminShowSession']);
    $r->patch('/coaching/sessions/{id}', [CoachingController::class, 'adminUpdateSession']);
    $r->post('/coaching/sessions/{id}/messages', [CoachingController::class, 'adminSendMessage']);
    $r->post('/coaching/sessions/{id}/end', [CoachingController::class, 'adminEndSession']);

    $r->get('/group-coaching', [GroupCoachingController::class, 'adminListRooms']);
    $r->post('/group-coaching', [GroupCoachingController::class, 'adminCreateRoom']);
    $r->get('/group-coaching/credit-preview', [GroupCoachingController::class, 'adminCreditPreview']);
    $r->patch('/group-coaching/{id}', [GroupCoachingController::class, 'adminUpdateRoom']);
    $r->patch('/group-coaching/{id}/status', [GroupCoachingController::class, 'adminUpdateRoomStatus']);
    $r->get('/group-coaching/{id}/participants', [GroupCoachingController::class, 'adminParticipants']);
    $r->patch('/group-coaching/{id}/participants/{userId}/status', [GroupCoachingController::class, 'adminUpdateParticipant']);
    $r->patch('/group-coaching/{id}/hand-raises/{raiseId}', [GroupCoachingController::class, 'adminHandleHandRaise']);
    $r->patch('/group-coaching/{id}/moderation/{messageId}', [GroupCoachingController::class, 'adminModerateMessage']);
    $r->get('/group-coaching/{id}/pre-questions', [GroupCoachingController::class, 'adminPreQuestions']);
    $r->post('/group-coaching/{id}/generate-agenda', [GroupCoachingController::class, 'adminGenerateAgenda']);
    $r->get('/group-coaching/{id}/bookings', [CoachingCheckoutController::class, 'adminListBookings']);
    $r->post('/group-coaching/{id}/coach-message', [GroupCoachingExtController::class, 'adminSendMessage']);
    $r->post('/group-coaching/{id}/auto-welcome', [GroupCoachingExtController::class, 'adminAutoWelcome']);
    $r->post('/group-coaching/{id}/auto-progress', [GroupCoachingExtController::class, 'adminAutoProgress']);
    $r->post('/group-coaching/{id}/auto-wrapup', [GroupCoachingExtController::class, 'adminAutoWrapUp']);

    // Support — static routes BEFORE wildcard {id}!
    $r->get('/support/tickets', [SupportController::class, 'adminTickets']);
    $r->get('/support/stats', [SupportController::class, 'adminStats']);
    $r->get('/support/escalation-rules', [SupportController::class, 'getEscalationRules']);
    $r->patch('/support/escalation-rules', [SupportController::class, 'updateEscalationRules']);
    $r->get('/support/canned-responses', [SupportController::class, 'getCannedResponses']);
    $r->post('/support/canned-responses', [SupportController::class, 'createCannedResponse']);
    $r->delete('/support/canned-responses/{id}', [SupportController::class, 'deleteCannedResponse']);
    $r->get('/support/tickets/{id}', [SupportController::class, 'adminShowTicket']);
    $r->patch('/support/tickets/{id}', [SupportController::class, 'adminUpdateTicket']);
    $r->delete('/support/tickets/{id}', [SupportController::class, 'adminDeleteTicket']); // v4.9
    $r->post('/support/tickets/{id}/messages', [SupportController::class, 'adminSendMessage']);
    $r->post('/support/tickets/{id}/escalate', [SupportController::class, 'adminEscalate']);
    $r->post('/support/tickets/{id}/voice-url', [SupportController::class, 'adminVoiceUrl']);
    // v5.2: /support/tickets/{id}/tts entfernt — ungenutzt + Art. 50 Abs. 2 Risiko
    $r->post('/support/tickets/{id}/ai-suggest', [SupportAiSuggestController::class, 'suggest']);

    $r->get('/booking/slots', [BookingController::class, 'bookingSlots']);
    $r->post('/booking/slots', [BookingController::class, 'bookingCreateSlot']);
    $r->patch('/booking/slots/{id}', [BookingController::class, 'bookingUpdateSlot']);
    $r->delete('/booking/slots/{id}', [BookingController::class, 'bookingDeleteSlot']);
    $r->get('/booking/appointments', [BookingController::class, 'bookingAppointments']);
    $r->patch('/booking/appointments/{id}', [BookingController::class, 'bookingUpdateAppointment']);
    $r->get('/booking/stats', [BookingController::class, 'bookingStats']);

    // Gamification — static seed-rewards + tools-list BEFORE wildcard {id}!
    $r->post('/gamification/seed-rewards', [GamificationController::class, 'adminSeedRewards']); // v4.8
    $r->get('/gamification/tools-list', [GamificationController::class, 'adminToolsList']); // v5.1
    $r->get('/gamification/rewards', [GamificationController::class, 'adminRewards']);
    $r->post('/gamification/rewards', [GamificationController::class, 'adminCreateReward']);
    $r->patch('/gamification/rewards/{id}', [GamificationController::class, 'adminUpdateReward']);
    $r->delete('/gamification/rewards/{id}', [GamificationController::class, 'adminDeleteReward']);
    $r->post('/gamification/award-points', [GamificationController::class, 'adminAwardPoints']);
    $r->get('/gamification/leaderboard', [GamificationController::class, 'adminLeaderboard']);
    $r->get('/gamification/stats', [GamificationController::class, 'adminStats']);

    $r->get('/product-catalog', [ProductCatalogController::class, 'index']);
    $r->get('/product-catalog/conversions', [ProductCatalogController::class, 'conversionReport']);
    $r->get('/product-catalog/chart-data', [ProductCatalogController::class, 'chartData']);
    $r->post('/product-catalog/import', [ProductCatalogController::class, 'importExisting']);
    $r->get('/product-catalog/{id}', [ProductCatalogController::class, 'show']);
    $r->post('/product-catalog', [ProductCatalogController::class, 'store']);
    $r->patch('/product-catalog/{id}', [ProductCatalogController::class, 'update']);
    $r->delete('/product-catalog/{id}', [ProductCatalogController::class, 'destroy']);
    $r->post('/product-catalog/track/{id}/click', [ProductCatalogController::class, 'trackClick']);
    $r->post('/product-catalog/track/{id}/purchase', [ProductCatalogController::class, 'trackPurchase']);

    $r->get('/telephony/providers', [TelephonyController::class, 'providers']);
    $r->get('/telephony/agents', [TelephonyController::class, 'agents']);
    $r->get('/telephony/config', [TelephonyController::class, 'getConfig']);
    $r->post('/telephony/config', [TelephonyController::class, 'saveConfig']);
    $r->post('/telephony/test', [TelephonyController::class, 'test']);
    $r->post('/telephony/call', [TelephonyController::class, 'call']);
    $r->get('/telephony/calls', [TelephonyController::class, 'calls']);
    $r->post('/telephony/batch', [TelephonyController::class, 'batch']);
    $r->get('/telephony/costs', [TelephonyController::class, 'costs']);
    $r->get('/telephony/stats', [TelephonyController::class, 'stats']);
    $r->post('/telephony/schedule', [TelephonyController::class, 'schedule']);
    $r->get('/telephony/scheduled', [TelephonyController::class, 'scheduledCalls']);
    $r->delete('/telephony/scheduled/{id}', [TelephonyController::class, 'cancelScheduled']);
    $r->get('/telephony/consents', [TelephonyController::class, 'consentOverview']);
};
