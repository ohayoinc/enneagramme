<?php
declare(strict_types=1);
const COURS = true;
require __DIR__ . '/inc/lib.php';
demarrer();
exiger_post();
requete('DELETE FROM sessions WHERE empreinte = ?', [hash('sha256', cookie('cours_session'))]);
poser_cookie('cours_session', '', 0);
aller('/cours/');
