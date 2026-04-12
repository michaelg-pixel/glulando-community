    public function create(array $params): void
    {
        $user = $this->getAuthUser(); $webapp = $this->getWebApp($user); $input = $this->getJsonInput();
        $title = trim($input['title'] ?? '');
        if (empty($title)) Response::error('Titel ist erforderlich.', 422);
        $videoIds = $input['video_ids'] ?? []; if (!is_array($videoIds)) $videoIds = [];
        $points = (int) ($input['gamification_points'] ?? 0);
        $courseId = $this->db->insert(
            "INSERT INTO courses (webapp_id, title, description, thumbnail_url, video_ids, access_level, category, sort_order, status, gamification_points, price, payment_provider, stripe_price_id, digistore_product_id, lemonsqueezy_variant_id, razorpay_plan_id, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())",
            [$webapp->id, $title, $input['description'] ?? '', $input['thumbnail_url'] ?? null, json_encode($videoIds), $input['access_level'] ?? 'member', $input['category'] ?? null, $input['sort_order'] ?? 0, $input['status'] ?? 'draft', $points, !empty($input['price']) ? (float) $input['price'] : null, $input['payment_provider'] ?? 'none', $input['stripe_price_id'] ?? null, $input['digistore_product_id'] ?? null, $input['lemonsqueezy_variant_id'] ?? null, $input['razorpay_plan_id'] ?? null, $user->sub]
        );
        $this->saveModulesRelational((int) $courseId, $input['modules'] ?? []);
        CourseRewardSync::sync($webapp->id, (int) $courseId, $points, $title, $input['thumbnail_url'] ?? null);

        // Auto-Cover: generiere 3D-Produktbox wenn kein Thumbnail gesetzt
        $thumbnail = $input['thumbnail_url'] ?? '';
        if (empty(trim($thumbnail))) {
            try {
                \Glulando\Services\CourseBoxCoverService::generateForCourse((int) $courseId);
            } catch (\Exception $e) {
                error_log("Auto-cover create: " . $e->getMessage());
            }
        }

        Response::success(['id' => $courseId, 'title' => $title], 'Kurs erstellt.', 201);
        $this->triggerBackgroundTranscribe((int) $courseId);
    }