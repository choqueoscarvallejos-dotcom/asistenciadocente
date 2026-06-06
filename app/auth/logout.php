<?php
declare(strict_types=1);

require_once __DIR__ . '/../core/auth.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Metodo no permitido.');
}

require_valid_post_csrf();
logout_current_session();
header('Location: login.php');
exit;
