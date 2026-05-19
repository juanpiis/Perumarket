<?php
/**
 * ============================================================
 *  PERU-MARKET | recuperar-password.php
 *  Flujo completo de recuperación de contraseña:
 *    Paso 1 → solicitar email
 *    Paso 2 → verificar token (desde link en email)
 *    Paso 3 → nueva contraseña
 *
 *  Tabla SQL requerida:
 *  CREATE TABLE IF NOT EXISTS password_resets (
 *      id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 *      email      VARCHAR(255) NOT NULL,
 *      token_hash VARCHAR(64) NOT NULL,
 *      expira_en  DATETIME NOT NULL,
 *      usado      TINYINT(1) NOT NULL DEFAULT 0,
 *      created_at DATETIME NOT NULL DEFAULT NOW(),
 *      INDEX idx_email (email),
 *      INDEX idx_token (token_hash)
 *  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
 * ============================================================
 */
declare(strict_types=1);
require_once __DIR__ . '/conexion.php';

if (estaLogueado()) redirigir('index.php');

$paso    = 1;         // 1 = formulario email | 2 = nueva contraseña
$errores = [];
$exito   = false;
$email   = '';

// ── Detectar si viene con token en URL ──────────────────────
$tokenUrl = trim($_GET['token'] ?? '');
if ($tokenUrl !== '') {
    $paso = 2;
}

// ════════════════════════════════════════════════════════════
//  PASO 1 — Procesar solicitud de recuperación (POST)
// ════════════════════════════════════════════════════════════
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $paso === 1) {

    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        $errores[] = 'Token de seguridad inválido.';
    } else {
        $email = trim(filter_input(INPUT_POST, 'email', FILTER_SANITIZE_EMAIL) ?? '');

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errores[] = 'Ingresa un correo electrónico válido.';
        }

        if (empty($errores)) {
            $usuario = Database::fetchOne(
                'SELECT id, nombres, estado FROM usuarios WHERE email = ? LIMIT 1',
                [$email]
            );

            // Siempre mostrar mensaje genérico (no revelar si el email existe)
            if ($usuario && $usuario['estado'] === 'activo') {
                // Invalidar tokens anteriores
                Database::execute(
                    'UPDATE password_resets SET usado = 1 WHERE email = ?',
                    [$email]
                );

                // Generar token seguro
                $token     = bin2hex(random_bytes(32));          // 64 chars hex
                $tokenHash = hash('sha256', $token);             // guardar hash, no el raw
                $expira    = date('Y-m-d H:i:s', time() + 3600); // 1 hora

                Database::execute(
                    'INSERT INTO password_resets (email, token_hash, expira_en) VALUES (?, ?, ?)',
                    [$email, $tokenHash, $expira]
                );

                $link = APP_URL . '/recuperar-password.php?token=' . urlencode($token);

                // ── Enviar email (función mail() nativa) ──
                // En producción: reemplazar por PHPMailer / AWS SES / SendGrid
                $asunto  = 'Recupera tu contraseña · Perú Market';
                $cuerpo  = "Hola {$usuario['nombres']},\n\n"
                    . "Recibimos una solicitud para recuperar la contraseña de tu cuenta.\n\n"
                    . "Haz clic en el siguiente enlace (válido por 1 hora):\n"
                    . "$link\n\n"
                    . "Si no solicitaste esto, ignora este mensaje.\n\n"
                    . "— Equipo Perú Market 🇵🇪";

                $cabeceras = implode("\r\n", [
                    'From: Perú Market <noreply@perumarket.pe>',
                    'Reply-To: soporte@perumarket.pe',
                    'Content-Type: text/plain; charset=UTF-8',
                    'X-Mailer: PHP/' . PHP_VERSION,
                ]);

                mail($email, $asunto, $cuerpo, $cabeceras);
            }

            $exito = true; // siempre true para no revelar existencia del email
        }
    }
}

// ════════════════════════════════════════════════════════════
//  PASO 2 — Verificar token y guardar nueva contraseña (POST)
// ════════════════════════════════════════════════════════════
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['token'])) {
    $paso = 2;

    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        $errores[] = 'Token de seguridad inválido.';
    } else {
        $tokenPost = trim($_POST['token'] ?? '');
        $password  = $_POST['password']         ?? '';
        $password2 = $_POST['password_confirm'] ?? '';

        if (strlen($password) < 8)                    $errores[] = 'La contraseña debe tener al menos 8 caracteres.';
        if (!preg_match('/[A-Z]/', $password))         $errores[] = 'Debe contener al menos una mayúscula.';
        if (!preg_match('/\d/', $password))            $errores[] = 'Debe contener al menos un número.';
        if ($password !== $password2)                  $errores[] = 'Las contraseñas no coinciden.';

        if (empty($errores)) {
            $tokenHash = hash('sha256', $tokenPost);
            $reset = Database::fetchOne(
                'SELECT email, expira_en, usado
                 FROM password_resets
                 WHERE token_hash = ? AND usado = 0 LIMIT 1',
                [$tokenHash]
            );

            if (!$reset) {
                $errores[] = 'El enlace es inválido o ya fue usado.';
            } elseif (strtotime($reset['expira_en']) < time()) {
                $errores[] = 'El enlace ha expirado. Solicita uno nuevo.';
                $paso = 1;
            } else {
                // Actualizar contraseña
                Database::execute(
                    'UPDATE usuarios SET password_hash = ? WHERE email = ?',
                    [hashPassword($password), $reset['email']]
                );
                // Invalidar token
                Database::execute(
                    'UPDATE password_resets SET usado = 1 WHERE token_hash = ?',
                    [$tokenHash]
                );

                flashMensaje('exito', '¡Contraseña actualizada! Ya puedes iniciar sesión con tu nueva contraseña.');
                redirigir('login.php');
            }
        }

        if (!empty($errores)) {
            $tokenUrl = $_POST['token'] ?? '';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es-PE">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Recuperar contraseña | Perú Market</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-50 min-h-screen flex flex-col items-center justify-center p-4">

<a href="index.php" class="flex items-center gap-2 mb-8">
    <div class="w-10 h-10 bg-red-600 rounded-xl flex items-center justify-center">
        <span class="text-white font-black text-xl">PM</span>
    </div>
    <span class="text-red-600 font-black text-2xl">Perú</span><span class="font-black text-gray-800 text-2xl">Market</span>
</a>

<div class="bg-white rounded-2xl shadow-lg w-full max-w-md p-8">

<?php if ($exito && $paso === 1): ?>
    <!-- ── Mensaje de éxito enviado ── -->
    <div class="text-center">
        <div class="text-6xl mb-4">📬</div>
        <h1 class="text-2xl font-black text-gray-900 mb-3">¡Revisa tu correo!</h1>
        <p class="text-gray-500 text-sm leading-relaxed">
            Si el correo está registrado, recibirás un enlace para recuperar tu contraseña en los próximos minutos.
        </p>
        <p class="text-gray-400 text-xs mt-3">¿No lo ves? Revisa tu carpeta de spam.</p>
        <a href="login.php" class="mt-6 inline-block bg-red-600 text-white font-bold px-6 py-2.5 rounded-xl text-sm hover:bg-red-700 transition-colors">
            Volver al login
        </a>
    </div>

<?php elseif ($paso === 2): ?>
    <!-- ── Paso 2: Nueva contraseña ── -->
    <h1 class="text-2xl font-black text-gray-900 mb-2">Nueva contraseña</h1>
    <p class="text-gray-500 text-sm mb-6">Elige una contraseña segura para tu cuenta.</p>

    <?php if (!empty($errores)): ?>
    <div class="bg-red-50 border border-red-200 rounded-lg p-4 mb-6">
        <?php foreach ($errores as $err): ?>
        <p class="text-sm text-red-700">⚠️ <?= e($err) ?></p>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <?php if ($paso === 2 && !isset($errores[0]) || (isset($errores[0]) && strpos($errores[0], 'contraseña') !== false)): ?>
    <form method="POST" novalidate>
        <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
        <input type="hidden" name="token" value="<?= e($tokenUrl) ?>">

        <div class="mb-4">
            <label class="block text-sm font-semibold text-gray-700 mb-1">Nueva contraseña</label>
            <input type="password" name="password" id="pw1"
                   class="w-full border border-gray-300 rounded-lg px-4 py-2.5 text-sm focus:outline-none focus:border-red-500 focus:ring-1 focus:ring-red-500"
                   placeholder="Mínimo 8 caracteres, 1 mayúscula, 1 número"
                   required autocomplete="new-password">
            <div class="mt-1 h-1 rounded-full bg-gray-200 overflow-hidden">
                <div id="pw-bar" class="h-full rounded-full transition-all w-0 bg-red-400"></div>
            </div>
        </div>

        <div class="mb-6">
            <label class="block text-sm font-semibold text-gray-700 mb-1">Confirmar contraseña</label>
            <input type="password" name="password_confirm" id="pw2"
                   class="w-full border border-gray-300 rounded-lg px-4 py-2.5 text-sm focus:outline-none focus:border-red-500 focus:ring-1 focus:ring-red-500"
                   placeholder="Repite la contraseña"
                   required autocomplete="new-password">
        </div>

        <button type="submit" class="w-full bg-red-600 hover:bg-red-700 text-white font-bold py-3 rounded-xl transition-colors text-sm">
            Guardar nueva contraseña
        </button>
    </form>
    <?php else: ?>
    <div class="text-center">
        <p class="text-gray-500 text-sm mb-4">El enlace es inválido o ya expiró.</p>
        <a href="recuperar-password.php" class="inline-block bg-red-600 text-white font-bold px-6 py-2.5 rounded-xl text-sm hover:bg-red-700 transition-colors">
            Solicitar nuevo enlace
        </a>
    </div>
    <?php endif; ?>

<?php else: ?>
    <!-- ── Paso 1: Pedir email ── -->
    <h1 class="text-2xl font-black text-gray-900 mb-2">¿Olvidaste tu contraseña?</h1>
    <p class="text-gray-500 text-sm mb-6">Ingresa tu correo y te enviaremos un enlace para recuperarla.</p>

    <?php if (!empty($errores)): ?>
    <div class="bg-red-50 border border-red-200 rounded-lg p-4 mb-6">
        <?php foreach ($errores as $err): ?>
        <p class="text-sm text-red-700">⚠️ <?= e($err) ?></p>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <form method="POST" novalidate>
        <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">

        <div class="mb-6">
            <label for="email" class="block text-sm font-semibold text-gray-700 mb-1">Correo electrónico</label>
            <input type="email" id="email" name="email" value="<?= e($email) ?>"
                   class="w-full border border-gray-300 rounded-lg px-4 py-2.5 text-sm focus:outline-none focus:border-red-500 focus:ring-1 focus:ring-red-500"
                   placeholder="tu@correo.com" required autocomplete="email">
        </div>

        <button type="submit" class="w-full bg-red-600 hover:bg-red-700 text-white font-bold py-3 rounded-xl transition-colors text-sm">
            Enviar enlace de recuperación
        </button>
    </form>
<?php endif; ?>

    <div class="mt-6 pt-6 border-t border-gray-100 text-center">
        <a href="login.php" class="text-sm text-gray-500 hover:text-red-600 transition-colors">← Volver al inicio de sesión</a>
    </div>
</div>

<script>
document.getElementById('pw1')?.addEventListener('input', function() {
    const v = this.value, bar = document.getElementById('pw-bar');
    if (!bar) return;
    let pts = 0;
    if (v.length >= 8) pts++;
    if (/[A-Z]/.test(v)) pts++;
    if (/\d/.test(v)) pts++;
    if (/[^A-Za-z0-9]/.test(v)) pts++;
    const cls = ['w-0 bg-red-400','w-1/4 bg-red-500','w-2/4 bg-orange-400','w-3/4 bg-yellow-400','w-full bg-green-500'];
    bar.className = 'h-full rounded-full transition-all ' + cls[pts];
});
</script>
</body>
</html>