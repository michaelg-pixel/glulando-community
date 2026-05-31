<?php
/**
 * Leadtabo — Logout
 * Path: public/leadtabo/logout.php
 *
 * Beendet die Session und leitet zur Login-Seite.
 *
 * Version: 1.0
 */

require_once __DIR__ . '/lib/config.php';
require_once __DIR__ . '/lib/db.php';
require_once __DIR__ . '/lib/auth.php';

use Leadtabo\Auth;

Auth::logout();

header('Location: /leadtabo/login.php', true, 302);
exit;
