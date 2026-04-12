    /** POST /admin/courses/{id}/generate-cover */
    public function generate(array $params): void
    {
        $user     = $this->auth();
        $wid      = $this->resolveWebappId($user);
        $courseId = (int)($params['id'] ?? 0);

        if (!$wid) { Response::error('Keine aktive WebApp gefunden.', 400); return; }

        $course = $this->db->queryOne(
            "SELECT title, description FROM courses WHERE id = ? AND webapp_id = ?",
            [$courseId, $wid]
        );
        if (!$course) { Response::error('Kurs nicht gefunden (ID ' . $courseId . ', webapp ' . $wid . ').', 404); return; }

        // GD-Check
        if (!function_exists('imagecreatetruecolor')) {
            Response::error('PHP GD-Extension nicht installiert. Bitte "sudo apt install php8.5-gd" ausfuehren.', 500);
            return;
        }

        try {
            $result = CourseBoxCoverService::generate(
                $course->title,
                mb_substr($course->description ?? '', 0, 120)
            );
        } catch (\Throwable $e) {
            error_log('CourseCoverController: ' . $e->getMessage());
            Response::error('Cover-Fehler: ' . $e->getMessage(), 500);
            return;
        }

        if (empty($result['url'])) {
            Response::error('Cover konnte nicht gespeichert werden (Verzeichnis pruefen: public/uploads/covers).', 500);
            return;
        }

        $this->db->execute(
            "UPDATE courses SET thumbnail_url = ? WHERE id = ?",
            [$result['url'], $courseId]
        );

        Response::success([
            'thumbnail_url' => $result['url'],
            'download_url'  => "/api/v1/admin/courses/{$courseId}/cover-download",
        ], '3D-Cover generiert!');
    }