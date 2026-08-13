<?php
// Linux-Dateisystem ist case-sensitiv: /Partnerprogramm laeuft sonst ins Leere.
// Beworbene Links koennen gross geschrieben sein -> dauerhafte Weiterleitung.
header('Location: /partnerprogramm/', true, 301);
exit;
