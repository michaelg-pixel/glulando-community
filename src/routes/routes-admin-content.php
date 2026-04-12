    $r->post('/courses/{id}/generate-cover',    [CourseCoverController::class, 'generate']);
    $r->post('/courses/{id}/regenerate-cover',  [CourseCoverController::class, 'generate']);
    $r->get('/courses/{id}/cover-download',     [CourseCoverController::class, 'download']);