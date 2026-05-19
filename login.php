<?php
declare(strict_types=1);
ini_set('display_errors', 1);
error_reporting(E_ALL);
require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/Lib/RateLimit.php';

if (estaLogueado()) redirigir('index.php');

$errores = [];
$email   = '';
$ip      = $_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'];
$ip      = explode(',', $ip)[0];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

   // $rl = RateLimit::verificar('login', $ip);
  //  if ($rl['bloqueado']) {
    //    $errores[] = 'Demasiados intentos fallidos. Espera '
      //      . RateLimit::formatearEspera($rl['segundos'])
       //     . ' antes de intentarlo de nuevo.';
 //   }

    if (empty($errores)) {
        if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
            $errores[] = 'Token de seguridad inválido. Recarga la página.';
        } else {
            $email    = trim($_POST['email'] ?? '');
            $password = $_POST['password'] ?? '';

            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errores[] = 'El correo electrónico no es válido.';
            }
            if (strlen($password) < 6) {
                $errores[] = 'La contraseña debe tener al menos 6 caracteres.';
            }

            if (empty($errores)) {
                $usuario = Database::fetchOne(
                    'SELECT u.id, u.nombres, u.apellidos, u.email, u.password_hash,
                            r.nombre AS rol_nombre, u.estado
                     FROM usuarios u JOIN roles r ON r.id = u.rol_id
                     WHERE u.email = ? LIMIT 1',
                    [$email]
                );

                if (!$usuario || !verifyPassword($password, $usuario['password_hash'])) {
                //    $rl2 = RateLimit::falloRegistrar('login', $ip);
                    $msg = 'Correo o contraseña incorrectos.';
                    if (!$rl2['bloqueado'] && $rl2['restantes'] <= 2) {
                        $msg .= ' Te quedan ' . $rl2['restantes'] . ' intento(s).';
                    } elseif ($rl2['bloqueado']) {
                        $msg = 'Bloqueado por múltiples intentos fallidos. Espera '
                            . RateLimit::formatearEspera($rl2['segundos']) . '.';
                    }
                    $errores[] = $msg;
                    usleep(random_int(200000, 500000));

                } elseif ($usuario['estado'] !== 'activo') {
                    $errores[] = 'Tu cuenta está ' . e($usuario['estado'])
                        . '. Contáctanos para más información.';

                } else {
                    RateLimit::limpiar('login', $ip);
                    session_regenerate_id(true);

                    $_SESSION['usuario_id']      = (int)$usuario['id'];
                    $_SESSION['usuario_nombres'] = $usuario['nombres'];
                    $_SESSION['usuario_email']   = $usuario['email'];
                    $_SESSION['usuario_rol']     = $usuario['rol_nombre'];

                    Database::execute('UPDATE usuarios SET ultimo_login = NOW() WHERE id = ?', [$usuario['id']]);
                    actualizarContadorCarrito();
                    flashMensaje('exito', '¡Bienvenido/a de vuelta, ' . $usuario['nombres'] . '!');

                    $redirect = $_GET['redirect'] ?? 'index.php';
                    if (!preg_match('/^[a-zA-Z0-9\/_\-.?=&%]+$/', $redirect)) {
                        $redirect = 'index.php';
                    }
                    redirigir($redirect);
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es-PE">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Iniciar sesión | Perú Market</title>
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;700;900&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
    *{box-sizing:border-box}
    body{font-family:'Inter',sans-serif;background:#F5F5F5}
    .input{width:100%;border:1.5px solid #E5E7EB;border-radius:10px;padding:10px 14px;font-size:.9rem;transition:all .2s;font-family:'Inter',sans-serif}
    .input:focus{outline:none;border-color:#DC2626;box-shadow:0 0 0 3px rgba(220,38,38,.1)}
    </style>
</head>
<body class="min-h-screen flex flex-col items-center justify-center p-4">

<a href="index.php" class="flex items-center gap-2 mb-8">
    <div style="background:#DC2626;width:44px;height:44px;border-radius:12px;display:flex;align-items:center;justify-content:center">
        <span style="color:white;font-family:'Montserrat',sans-serif;font-weight:900;font-size:1.1rem">PM</span>
    </div>
    <span style="font-family:'Montserrat',sans-serif;font-weight:900;font-size:1.5rem">
        <span style="color:#DC2626">Perú</span><span style="color:#111827">Market</span>
    </span>
</a>

<div style="background:white;border-radius:20px;box-shadow:0 4px 24px rgba(0,0,0,.09);width:100%;max-width:420px;padding:36px 32px">
    <h1 style="font-family:'Montserrat',sans-serif;font-weight:900;font-size:1.5rem;color:#111;margin-bottom:6px">Iniciar sesión</h1>
    <p style="color:#9CA3AF;font-size:.88rem;margin-bottom:24px">¡Hola de vuelta! Ingresa tus datos.</p>

    <?php if (!empty($errores)): ?>
    <div style="background:#FEF2F2;border:1px solid #FECACA;border-radius:10px;padding:12px 16px;margin-bottom:20px">
        <?php foreach ($errores as $err): ?>
        <p style="font-size:.85rem;color:#991B1B;font-weight:600">⚠️ <?= e($err) ?></p>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <form method="POST" action="login.php<?= isset($_GET['redirect']) ? '?redirect=' . urlencode($_GET['redirect']) : '' ?>" novalidate>
        <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">

        <div style="margin-bottom:16px">
            <label style="display:block;font-size:.82rem;font-weight:700;color:#374151;margin-bottom:5px">Correo electrónico</label>
            <input type="email" name="email" value="<?= e($email) ?>"
                   class="input" placeholder="tu@correo.com" required autocomplete="email">
        </div>

        <div style="margin-bottom:8px">
            <label style="display:block;font-size:.82rem;font-weight:700;color:#374151;margin-bottom:5px">Contraseña</label>
            <div style="position:relative">
                <input type="password" id="password" name="password"
                       class="input" style="padding-right:44px"
                       placeholder="••••••••" required autocomplete="current-password">
                <button type="button" onclick="togglePass()"
                        style="position:absolute;right:12px;top:50%;transform:translateY(-50%);background:none;border:none;cursor:pointer;color:#9CA3AF">👁</button>
            </div>
        </div>

        <div style="text-align:right;margin-bottom:22px">
            <a href="recuperar-password.php" style="font-size:.78rem;color:#DC2626;text-decoration:none;font-weight:600">¿Olvidaste tu contraseña?</a>
        </div>

        <button type="submit"
                style="width:100%;background:#DC2626;color:white;border:none;border-radius:12px;padding:14px;font-family:'Montserrat',sans-serif;font-weight:800;font-size:.95rem;cursor:pointer;transition:background .2s"
                onmouseover="this.style.background='#B91C1C'"
                onmouseout="this.style.background='#DC2626'">
            Iniciar sesión
        </button>
    </form>

    <div style="margin-top:24px;padding-top:20px;border-top:1px solid #F3F4F6;text-align:center">
        <p style="font-size:.85rem;color:#9CA3AF">¿No tienes cuenta?
            <a href="registro.php" style="color:#DC2626;font-weight:700;text-decoration:none">Regístrate gratis</a>
        </p>
    </div>
</div>

<script>
function togglePass() {
    const inp = document.getElementById('password');
    inp.type = inp.type === 'password' ? 'text' : 'password';
}
</script>
</body>
</html>