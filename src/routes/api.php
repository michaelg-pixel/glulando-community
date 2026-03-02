        $r->get('/settings/email', [CustomerAdminController::class, 'getEmailSettings']);
        $r->patch('/settings/email', [CustomerAdminController::class, 'updateEmailSettings']);
        $r->post('/settings/email/test', [CustomerAdminController::class, 'testEmailSettings']);
        $r->patch('/settings/email/templates/{type}', [CustomerAdminController::class, 'updateEmailTemplate']);
        $r->get('/settings/autoresponder', [CustomerAdminController::class, 'getAutoresponderSettings']);
        $r->patch('/settings/autoresponder', [CustomerAdminController::class, 'updateAutoresponderSettings']);
        $r->post('/settings/autoresponder/test', [CustomerAdminController::class, 'testAutoresponder']);