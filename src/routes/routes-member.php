        $r->post('/credits/estimate', [CreditController::class, 'estimate']);
        $r->get('/credits/costs', [CreditController::class, 'costs']);