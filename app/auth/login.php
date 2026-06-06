<?php
declare(strict_types=1);

require_once __DIR__ . '/../core/auth.php';
$settings = school_settings();

if (current_user()) {
    header('Location: dashboard.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_valid_post_csrf();
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $user = null;
    $attempts = $_SESSION['login_attempts'] ?? ['count' => 0, 'last' => 0];
    $locked = (int) ($attempts['count'] ?? 0) >= 5 && (time() - (int) ($attempts['last'] ?? 0)) < 300;

    if ($locked) {
        $error = 'Demasiados intentos. Espere 5 minutos e intente nuevamente.';
    } elseif ($username !== '' && strlen($username) <= 80 && strlen($password) <= 255) {
        $stmt = db()->prepare('SELECT * FROM users WHERE username = ? AND active = 1');
        $stmt->execute([$username]);
        $user = $stmt->fetch();
    }

    if (!$error && $user && password_verify($password, $user['password_hash'])) {
        session_regenerate_id(true);
        unset($_SESSION['login_attempts']);
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        header('Location: dashboard.php');
        exit;
    }

    if (!$error) {
        $_SESSION['login_attempts'] = [
            'count' => (int) ($attempts['count'] ?? 0) + 1,
            'last' => time(),
        ];
        $error = 'Usuario o contraseña incorrectos.';
    }
}
?>
<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <?php render_pwa_head('Iniciar sesión'); ?>
  <link rel="stylesheet" href="styles.css?v=49">
</head>
<body>
  <main class="login-shell">
    <form class="login-card" method="post">
      <?= csrf_field() ?>
      <div class="login-logo">
        <?php if (!empty($settings['logo_path'])): ?>
          <img src="<?= e($settings['logo_path']) ?>" alt="Escudo">
        <?php else: ?>
          <span>UE</span>
        <?php endif; ?>
      </div>
      <div class="login-heading">
        <p class="eyebrow">Control de asistencia</p>
        <h1>Ingreso al sistema</h1>
        <p><?= e($settings['school_name']) ?></p>
      </div>
      <?php if ($error): ?>
        <p class="alert"><?= e($error) ?></p>
      <?php endif; ?>
      <label>
        Usuario
        <input name="username" autocomplete="username" required>
      </label>
      <label>
        Contraseña
        <input name="password" type="password" autocomplete="current-password" required>
      </label>
      <button class="primary" type="submit">Ingresar</button>
      <p class="small-note">Acceso autorizado para personal registrado.</p>
    </form>
  </main>
  <script src="pwa.js?v=1"></script>
</body>
</html>
