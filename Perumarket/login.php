<?php
/**
 * ============================================================
 *  PERU-MARKET | login.php
 *  Autenticación segura con protección CSRF y bcrypt
 * ============================================================
 */
declare(strict_types=1);
require_once __DIR__ . '/conexion.php';

if (estaLogueado()) redirigir('index.php');

$errores = [];
$email   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // 1. Verificar CSRF
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        $errores[] = 'Token de seguridad inválido. Recarga la página.';
    } else {
        $email    = trim(filter_input(INPUT_POST, 'email',    FILTER_SANITIZE_EMAIL) ?? '');
        $password = $_POST['password'] ?? '';

        // 2. Validaciones básicas
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errores[] = 'El correo electrónico no es válido.';
        }
        if (strlen($password) < 6) {
            $errores[] = 'La contraseña debe tener al menos 6 caracteres.';
        }

        // 3. Verificar en BD (usando prepared statement)
        if (empty($errores)) {
            $usuario = Database::fetchOne(
                'SELECT id, nombres, apellidos, email, password_hash, rol_id,
                        r.nombre AS rol_nombre, estado
                 FROM usuarios u
                 JOIN roles r ON r.id = u.rol_id
                 WHERE u.email = ? LIMIT 1',
                [$email]
            );

            if (!$usuario || !verifyPassword($password, $usuario['password_hash'])) {
                // Mensaje genérico para no revelar si el email existe
                $errores[] = 'Correo o contraseña incorrectos.';
                // Pequeño delay para dificultar ataques de fuerza bruta
                usleep(random_int(200000, 500000));
            } elseif ($usuario['estado'] !== 'activo') {
                $errores[] = 'Tu cuenta está ' . $usuario['estado'] . '. Contáctanos para más información.';
            } else {
                // 4. Login exitoso - Regenerar sesión (session fixation prevention)
                session_regenerate_id(true);

                $_SESSION['usuario_id']      = (int)$usuario['id'];
                $_SESSION['usuario_nombres'] = $usuario['nombres'];
                $_SESSION['usuario_email']   = $usuario['email'];
                $_SESSION['usuario_rol']     = $usuario['rol_nombre'];

                // Actualizar último login
                Database::execute(
                    'UPDATE usuarios SET ultimo_login = NOW() WHERE id = ?',
                    [$usuario['id']]
                );

                actualizarContadorCarrito();

                flashMensaje('exito', '¡Bienvenido/a de vuelta, ' . $usuario['nombres'] . '!');

                $redirect = filter_input(INPUT_GET, 'redirect', FILTER_SANITIZE_URL) ?? 'index.php';
                // Solo redirigir a URLs relativas (seguridad)
                if (!preg_match('/^[a-zA-Z0-9\/_\-.?=&%]+$/', $redirect)) {
                    $redirect = 'index.php';
                }
                redirigir($redirect);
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
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: { extend: { colors: { rojo: { DEFAULT: '#DC2626', hover: '#B91C1C' } } } }
        }
    </script>
</head>
<body class="bg-gray-50 min-h-screen flex flex-col items-center justify-center p-4">

    <a href="index.php" class="flex items-center gap-2 mb-8">
        <div class="w-10 h-10 bg-red-600 rounded-xl flex items-center justify-center">
            <span class="text-white font-black text-xl">PM</span>
        </div>
        <span class="text-red-600 font-black text-2xl">Perú</span><span class="font-black text-gray-800 text-2xl">Market</span>
    </a>

    <div class="bg-white rounded-2xl shadow-lg w-full max-w-md p-8">
        <h1 class="text-2xl font-black text-gray-900 mb-2">Iniciar sesión</h1>
        <p class="text-gray-500 text-sm mb-6">¡Hola de vuelta! Ingresa tus datos.</p>

        <?php if (!empty($errores)): ?>
        <div class="bg-red-50 border border-red-200 rounded-lg p-4 mb-6">
            <?php foreach ($errores as $err): ?>
            <p class="text-sm text-red-700">⚠️ <?= e($err) ?></p>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <form method="POST" action="login.php<?= isset($_GET['redirect']) ? '?redirect=' . urlencode($_GET['redirect']) : '' ?>" novalidate>
            <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">

            <div class="mb-4">
                <label for="email" class="block text-sm font-semibold text-gray-700 mb-1">Correo electrónico</label>
                <input type="email" id="email" name="email"
                       value="<?= e($email) ?>"
                       class="w-full border border-gray-300 rounded-lg px-4 py-2.5 text-sm focus:outline-none focus:border-red-500 focus:ring-1 focus:ring-red-500"
                       placeholder="tu@correo.com"
                       required autocomplete="email">
            </div>

            <div class="mb-2">
                <label for="password" class="block text-sm font-semibold text-gray-700 mb-1">Contraseña</label>
                <div class="relative">
                    <input type="password" id="password" name="password"
                           class="w-full border border-gray-300 rounded-lg px-4 py-2.5 text-sm focus:outline-none focus:border-red-500 focus:ring-1 focus:ring-red-500 pr-10"
                           placeholder="••••••••"
                           required autocomplete="current-password">
                    <button type="button" onclick="togglePass()" class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600 text-sm">
                        👁
                    </button>
                </div>
            </div>

            <div class="flex justify-end mb-6">
                <a href="recuperar-password.php" class="text-xs text-red-600 hover:underline">¿Olvidaste tu contraseña?</a>
            </div>

            <button type="submit"
                class="w-full bg-red-600 hover:bg-red-700 text-white font-bold py-3 rounded-xl transition-colors text-sm">
                Iniciar sesión
            </button>
        </form>

        <div class="mt-6 pt-6 border-t border-gray-100 text-center">
            <p class="text-sm text-gray-500">¿No tienes cuenta?
                <a href="registro.php" class="text-red-600 font-bold hover:underline">Regístrate gratis</a>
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

<?php /* =====================================================
    PERU-MARKET | registro.php (incluido en el mismo archivo como referencia)
    Para usar: crear un archivo registro.php separado con este código
===================================================== */ ?>
