#!/bin/bash
# ============================================================
# Glulando Lite Cleanup Script
# Branch: glulando-lite
# Stand:  2026-04-30
# Zweck:  Loescht alle obsoleten Controllers, JS-Patches, Views
#         und alte Doku-Files fuer die schlanke Lite-Version.
# ============================================================

set -u

# === 1. SAFETY CHECKS ===
CURRENT_BRANCH=$(git branch --show-current 2>/dev/null || echo "")
if [ "$CURRENT_BRANCH" != "glulando-lite" ]; then
    echo "ABBRUCH: Du bist auf Branch '$CURRENT_BRANCH', nicht auf 'glulando-lite'."
    exit 1
fi

if [ ! -d "src/controllers" ] || [ ! -d "public/assets/js" ]; then
    echo "ABBRUCH: Repo-Struktur nicht erkannt. Bist du im Repo-Root?"
    exit 1
fi

echo "Glulando Lite Cleanup gestartet"
echo "   Branch: $CURRENT_BRANCH"
echo "   Datum:  $(date '+%Y-%m-%d %H:%M:%S')"
echo "==========================================="

# === 2. BACKUP-TAG ===
BACKUP_TAG="pre-lite-cleanup-$(date +%Y%m%d-%H%M%S)"
git tag "$BACKUP_TAG" 2>/dev/null && echo "Backup-Tag erstellt: $BACKUP_TAG"
echo ""

# === 3. CONTROLLERS ===
echo "[1/6] Controllers..."

rm -f src/controllers/Funnel*Controller.php
rm -f src/controllers/AdminFunnel*Controller.php
rm -f src/controllers/Webinar*Controller.php
rm -f src/controllers/AdminWebinar*Controller.php
rm -f src/controllers/Course*Controller.php
rm -f src/controllers/AdminCourse*Controller.php
rm -f src/controllers/CourseLaunch*.php
rm -f src/controllers/CourseRagSync*.php
rm -f src/controllers/PptxCourse*Controller.php
rm -f src/controllers/Coaching*Controller.php
rm -f src/controllers/GroupCoaching*Controller.php
rm -f src/controllers/Booking*Controller.php
rm -f src/controllers/SmartBooking*Controller.php
rm -f src/controllers/Vsl*Controller.php
rm -f src/controllers/VslSync*.php
rm -f src/controllers/Quiz*Controller.php
rm -f src/controllers/QuizRag*Controller.php
rm -f src/controllers/LandingPage*Controller.php
rm -f src/controllers/AdminLandingPage*Controller.php
rm -f src/controllers/ContentCalendar*Controller.php
rm -f src/controllers/ContentGenerator*Controller.php
rm -f src/controllers/ContentStrategy*Controller.php
rm -f src/controllers/ContentRepurpose*Controller.php
rm -f src/controllers/ContentToolkit*Controller.php
rm -f src/controllers/ContentInsights*Controller.php
rm -f src/controllers/ContentPerformance*Controller.php
rm -f src/controllers/ContentAutoPilot*.php
rm -f src/controllers/ContentVideoPipeline*.php
rm -f src/controllers/ContentFlow*Controller.php
rm -f src/controllers/ReelGenerator*Controller.php
rm -f src/controllers/StoryGenerator*Controller.php
rm -f src/controllers/Infographic*Controller.php
rm -f src/controllers/Buddy*Controller.php
rm -f src/controllers/Habit*Controller.php
rm -f src/controllers/Skill*Controller.php
rm -f src/controllers/LearningPath*Controller.php
rm -f src/controllers/Certificate*Controller.php
rm -f src/controllers/Telephony*Controller.php
rm -f src/controllers/Launch*Controller.php
rm -f src/controllers/FeatureLaunch*Controller.php
rm -f src/controllers/LaunchContent*Controller.php
rm -f src/controllers/LaunchCounter*Controller.php
rm -f src/controllers/ChallengeCountdown*Controller.php
rm -f src/controllers/Bubble*Controller.php
rm -f src/controllers/SuperAdminBubble*Controller.php
rm -f src/controllers/Autopilot*Controller.php
rm -f src/controllers/AutoPostAutopilot*Controller.php
rm -f src/controllers/GroupCoachingAutopilot*Controller.php
rm -f src/controllers/ProactiveAgent*Controller.php
rm -f src/controllers/Rag*Controller.php
rm -f src/controllers/AgentDocument*Controller.php
rm -f src/controllers/AdminBunnyUpload*Controller.php
rm -f src/controllers/VideoPlayer*Controller.php
rm -f src/controllers/SuperAdminCompliance*Controller.php
rm -f src/controllers/SuperAdminContractPdf*Controller.php
rm -f src/controllers/SuperAdminCreditCost*Controller.php
rm -f src/controllers/PlatformFeature*Controller.php
rm -f src/controllers/ProviderRouting*Controller.php
rm -f src/controllers/SuperadminApiIntelligence*Controller.php
rm -f src/controllers/Stripe*Controller.php

echo "   OK Controllers"

# === 4. JAVASCRIPT ===
echo "[2/6] JavaScript-Files..."
JS=public/assets/js

rm -f $JS/admin-funnel-*.js
rm -f $JS/sidebar-funnel-patch.js
rm -f $JS/admin-course-*.js
rm -f $JS/admin-courses-*.js
rm -f $JS/admin-pptx-course-*.js
rm -f $JS/admin-video-kurs.js
rm -f $JS/member-course-*.js
rm -f $JS/admin-coaching-*.js
rm -f $JS/admin-coach-*.js
rm -f $JS/admin-gc-*.js
rm -f $JS/admin-group-coaching*.js
rm -f $JS/admin-booking*.js
rm -f $JS/coaching-*.js
rm -f $JS/gc-*.js
rm -f $JS/group-coaching-room.js
rm -f $JS/member-gc-*.js
rm -f $JS/admin-webinar-*.js
rm -f $JS/member-webinar-*.js
rm -f $JS/webinar-register-flow.js
rm -f $JS/admin-vsl-*.js
rm -f $JS/member-vsl-*.js
rm -f $JS/admin-quiz*.js
rm -f $JS/member-quiz.js
rm -f $JS/member-course-quiz-patch.js
rm -f $JS/admin-landing-*.js
rm -f $JS/admin-lp-builder-*.js
rm -f $JS/admin-pages.js
rm -f $JS/admin-content-*.js
rm -f $JS/admin-contentflow-*.js
rm -f $JS/member-contentflow.js
rm -f $JS/admin-reel-generator.js
rm -f $JS/admin-story-generator.js
rm -f $JS/admin-infographic-gemini.js
rm -f $JS/member-habits.js
rm -f $JS/member-learning-paths.js
rm -f $JS/admin-skills.js
rm -f $JS/admin-deep-dives.js
rm -f $JS/bubble-learning-path-card.js
rm -f $JS/admin-certificate.js
rm -f $JS/member-certificate.js
rm -f $JS/admin-telephony.js
rm -f $JS/member-telephony-*.js
rm -f $JS/admin-launch-*.js
rm -f $JS/admin-launches.js
rm -f $JS/launch-counter-widget.js
rm -f $JS/community-challenge-countdown.js
rm -f $JS/bubble-*.js
rm -f $JS/member-agent-bubble*.js
rm -f $JS/member-agent-*.js
rm -f $JS/agent-bubble-*.js
rm -f $JS/agent-*.js
rm -f $JS/admin-bubble-*.js
rm -f $JS/admin-no-bubble.js
rm -f $JS/sidebar-bubble-patch.js
rm -f $JS/member-wa-bubble-hide.js
rm -f $JS/member-bubble-actions.js
rm -f $JS/community-coach-format.js
rm -f $JS/admin-autopilot.js
rm -f $JS/admin-autopost-autopilot.js
rm -f $JS/admin-contentflow-autopilot.js
rm -f $JS/admin-gc-autopilot.js
rm -f $JS/admin-proactive-hooks.js
rm -f $JS/admin-rag.js
rm -f $JS/agent-document-download.js
rm -f $JS/admin-bunny-video-patch.js
rm -f $JS/admin-integrations-bunny-patch.js
rm -f $JS/member-pages-bunny-fix.js
rm -f $JS/admin-credits*.js
rm -f $JS/admin-credit-packages.js
rm -f $JS/credits-patch.js
rm -f $JS/sidebar-credits-hide.js
rm -f $JS/bubble-credit-patch.js
rm -f $JS/member-credit-estimator.js
rm -f $JS/member-no-credits-patch.js
rm -f $JS/admin-stripe-*.js
rm -f $JS/admin-lemonsqueezy-*.js
rm -f $JS/admin-razorpay-*.js
rm -f $JS/superadmin-bubble-*.js
rm -f $JS/superadmin-no-bubble.js
rm -f $JS/superadmin-compliance.js
rm -f $JS/superadmin-contracts*.js
rm -f $JS/superadmin-credit-costs.js
rm -f $JS/superadmin-features*.js
rm -f $JS/superadmin-telephony.js
rm -f $JS/superadmin-integrations-market.js
rm -f $JS/superadmin-provider-routing.js
rm -f $JS/superadmin-api-intelligence.js
rm -f $JS/superadmin-routing-sidebar-patch.js
rm -f $JS/admin-product-catalog*.js
rm -f $JS/admin-feature-gate*.js
rm -f $JS/admin-feature-pages.js
rm -f $JS/admin-feature-lock-api-handler.js
rm -f $JS/admin-onboarding-autoresponder.js
rm -f $JS/admin-tour.js
rm -f $JS/admin-help-center.js
rm -f $JS/admin-fake-member-routes.js
rm -f $JS/registration-affiliate-ref.js
rm -f $JS/community-register-gate*.js
rm -f $JS/registration-gate-router-patch.js
rm -f $JS/reg-gate-boot-patch.js
rm -f $JS/push-prelaunch-gate.js
rm -f $JS/chat-sales-cards.js
rm -f $JS/chat-v2.js
rm -f $JS/chat-v3*.js
rm -f $JS/chat-delete-intent.js

echo "   OK JavaScript-Files"

# === 5. VIEWS ===
echo "[3/6] Views..."
rm -f public/views/webinar-funnel.php
rm -f public/views/webinar-landing.php
echo "   OK Views"

# === 6. ALTE DOKU ===
echo "[4/6] Alte Doku-Files..."
rm -f ADMIN_SYSTEM_STATUS.md CODE_RULES.md CREDITS.md GLULANDO_TODO.md
rm -f IMPLEMENTATION_STATUS.md LAUNCH_AUDIT.md PRODUCTS_AFFILIATES.md TENANT_0_PLAN.md
rm -rf glulando-docs/
echo "   OK Alte Doku"

# === 7. SERVICES ===
echo "[5/6] Services..."
rm -f src/services/QdrantService.php
rm -f src/services/RagService.php
rm -f src/services/EmbeddingService.php
rm -f src/services/CohereReranker*.php
rm -f src/services/ElevenLabs*.php
rm -f src/services/Cartesia*.php
rm -f src/services/GoogleTts*.php
rm -f src/services/Bunny*.php
rm -f src/services/Stripe*.php
rm -f src/services/Telephony*.php
echo "   OK Services"

# === 8. CRON-JOBS ===
echo "[6/6] Cron-Jobs..."
rm -f src/cron/jobs/RagSyncJob.php
rm -f src/cron/jobs/ContentAutoPilotJob.php
rm -f src/cron/jobs/LaunchSequenceJob.php
rm -f src/cron/jobs/CourseGeneration*.php
rm -f src/cron/jobs/WebinarVideoPipelineJob.php
rm -f src/cron/jobs/BunnySyncJob.php
echo "   OK Cron-Jobs"

# === 9. AUTOLOADER ===
echo ""
echo "Composer Autoloader..."
composer dump-autoload -o 2>/dev/null || echo "   manuell ausfuehren!"

# === 10. SUMMARY ===
echo ""
echo "==========================================="
echo "CLEANUP FERTIG"
echo ""
echo "Status (erste 50 Zeilen):"
git status --short | head -50
echo ""
echo "Naechste Schritte:"
echo "  1. git status"
echo "  2. git add -A"
echo "  3. git commit -m 'Lite-Cleanup: Controllers + JS-Files entfernt'"
echo "  4. git push origin glulando-lite"
echo ""
echo "Backup-Tag: $BACKUP_TAG"
echo "Rollback: git reset --hard $BACKUP_TAG"
echo "==========================================="
