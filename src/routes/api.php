        // Mail
        $r->post('/mail/welcome', [NotificationController::class, 'sendWelcome']);
        $r->post('/mail/nurture', [NotificationController::class, 'triggerNurture']);
        $r->post('/mail/credit-warning', [NotificationController::class, 'triggerCreditWarning']);
        $r->post('/mail/re-engage', [NotificationController::class, 'triggerReEngage']);
        $r->post('/mail/ki-notification', [CustomerAdminController::class, 'sendKiNotification']);