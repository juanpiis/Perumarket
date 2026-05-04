<?php
/**
 * ============================================================
 *  PERU-MARKET | registro.php
 *  Registro seguro con validaciones y hash bcrypt
 * ============================================================
 */
declare(strict_types=1);
require_once __DIR__ . '/conexion.php';

if (estaLogueado()) redirigir('index.php');

$errores = [];
$datos   = ['nombres' => '', 'apellidos' => '', 'email' => '', 'dni' => '', 'telefono' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        $errores[] = 'Token de seguridad inválido.';
    } else {
        // Sanitizar entradas
        $datos = [
            'nombres'   => trim(strip_tags($_POST['nombres']   ?? '')),
            'apellidos' => trim(strip_tags($_POST['apellidos'] ?? '')),
            'email'     => trim(filter_input(INPUT_POST, 'email', FILTER_SANITIZE_EMAIL) ?? ''),
            'dni'       => trim(preg_replace('/\D/', '', $_POST['dni'] ?? '')),
            'telefono'  => trim(preg_replace('/[^\d+]/', '', $_POST['telefono'] ?? '')),
        ];
        $password  = $_POST['password']         ?? '';
        $password2 = $_POST['password_confirm'] ?? '';

        // Validaciones
        if (strlen($datos['nombres'])   < 2)  $errores[] = 'El nombre debe tener al menos 2 caracteres.';
        if (strlen($datos['apellidos']) < 2)  $errores[] = 'Los apellidos deben tener al menos 2 caracteres.';
        if (!filter_var($datos['email'], FILTER_VALIDATE_EMAIL)) $errores[] = 'Correo electrónico inválido.';
        if (!preg_match('/^\d{8}$/', $datos['dni'])) $errores[] = 'El DNI debe tener exactamente 8 dígitos.';
        if (strlen($password) < 8) $errores[] = 'La contraseña debe tener al menos 8 caracteres.';
        if (!preg_match('/[A-Z]/', $password)) $errores[] = 'La contraseña debe contener al menos una mayúscula.';
        if (!preg_match('/\d/', $password)) $errores[] = 'La contraseña debe contener al menos un número.';
        if ($password !== $password2) $errores[] = 'Las contraseñas no coinciden.';

        // Verificar email duplicado
        if (empty($errores)) {
            $existe = Database::fetchOne('SELECT id FROM usuarios WHERE email = ? OR dni = ? LIMIT 1',
                                        [$datos['email'], $datos['dni']]);
            if ($existe) $errores[] = 'El correo o DNI ya está registrado.';
        }

        // Crear usuario
        if (empty($errores)) {
            Database::execute(
                'INSERT INTO usuarios (rol_id, nombres, apellidos, dni, email, telefono, password_hash, estado)
                 VALUES (3, ?, ?, ?, ?, ?, ?, "activo")',
                [
                    $datos['nombres'],
                    $datos['apellidos'],
                    $datos['dni'],
                    $datos['email'],
                    $datos['telefono'] ?: null,
                    hashPassword($password),
                ]
            );

            flashMensaje('exito', '¡Cuenta creada exitosamente! Ya puedes iniciar sesión.');
            redirigir('login.php');
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es-PE">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Crear cuenta | Perú Market</title>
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

    <div class="bg-white rounded-2xl shadow-lg w-full max-w-lg p-8">
        <h1 class="text-2xl font-black text-gray-900 mb-2">Crear cuenta gratis</h1>
        <p class="text-gray-500 text-sm mb-6">Compra, vende y descubre lo mejor del Perú.</p>

        <?php if (!empty($errores)): ?>
        <div class="bg-red-50 border border-red-200 rounded-lg p-4 mb-6 space-y-1">
            <?php foreach ($errores as $err): ?>
            <p class="text-sm text-red-700">⚠️ <?= e($err) ?></p>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <form method="POST" novalidate>
            <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">

            <div class="grid grid-cols-2 gap-4 mb-4">
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1">Nombres *</label>
                    <input type="text" name="nombres" value="<?= e($datos['nombres']) ?>"
                           class="w-full border border-gray-300 rounded-lg px-3 py-2.5 text-sm focus:outline-none focus:border-red-500"
                           placeholder="Juan" required>
                </div>
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1">Apellidos *</label>
                    <input type="text" name="apellidos" value="<?= e($datos['apellidos']) ?>"
                           class="w-full border border-gray-300 rounded-lg px-3 py-2.5 text-sm focus:outline-none focus:border-red-500"
                           placeholder="Pérez" required>
                </div>
            </div>

            <div class="mb-4">
                <label class="block text-sm font-semibold text-gray-700 mb-1">Correo electrónico *</label>
                <input type="email" name="email" value="<?= e($datos['email']) ?>"
                       class="w-full border border-gray-300 rounded-lg px-3 py-2.5 text-sm focus:outline-none focus:border-red-500"
                       placeholder="tu@correo.com" required autocomplete="email">
            </div>

            <div class="grid grid-cols-2 gap-4 mb-4">
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1">DNI *</label>
                    <input type="text" name="dni" value="<?= e($datos['dni']) ?>"
                           class="w-full border border-gray-300 rounded-lg px-3 py-2.5 text-sm focus:outline-none focus:border-red-500"
                           placeholder="12345678" maxlength="8" pattern="\d{8}" required>
                </div>
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-1">Teléfono</label>
                    <input type="tel" name="telefono" value="<?= e($datos['telefono']) ?>"
                           class="w-full border border-gray-300 rounded-lg px-3 py-2.5 text-sm focus:outline-none focus:border-red-500"
                           placeholder="+51 999 999 999">
                </div>
            </div>

            <div class="mb-4">
                <label class="block text-sm font-semibold text-gray-700 mb-1">Contraseña *</label>
                <input type="password" name="password" id="pw1"
                       class="w-full border border-gray-300 rounded-lg px-3 py-2.5 text-sm focus:outline-none focus:border-red-500"
                       placeholder="Mínimo 8 caracteres, 1 mayúscula, 1 número"
                       required autocomplete="new-password">
                <!-- Barra de fortaleza -->
                <div class="mt-1 h-1 rounded-full bg-gray-200 overflow-hidden">
                    <div id="pw-bar" class="h-full rounded-full transition-all w-0 bg-red-400"></div>
                </div>
                <p id="pw-texto" class="text-xs text-gray-400 mt-0.5">Ingresa una contraseña</p>
            </div>

            <div class="mb-6">
                <label class="block text-sm font-semibold text-gray-700 mb-1">Confirmar contraseña *</label>
                <input type="password" name="password_confirm" id="pw2"
                       class="w-full border border-gray-300 rounded-lg px-3 py-2.5 text-sm focus:outline-none focus:border-red-500"
                       placeholder="Repite la contraseña"
                       required autocomplete="new-password">
            </div>

            <p class="text-xs text-gray-400 mb-4">
                Al registrarte, aceptas nuestros
                <a href="terminos.php" class="text-red-600 hover:underline">Términos y condiciones</a>
                y la <a href="privacidad.php" class="text-red-600 hover:underline">Política de privacidad</a>.
            </p>

            <button type="submit"
                class="w-full bg-red-600 hover:bg-red-700 text-white font-bold py-3 rounded-xl transition-colors text-sm">
                Crear mi cuenta gratis 🇵🇪
            </button>
        </form>

        <div class="mt-6 pt-6 border-t border-gray-100 text-center">
            <p class="text-sm text-gray-500">¿Ya tienes cuenta?
                <a href="login.php" class="text-red-600 font-bold hover:underline">Iniciar sesión</a>
            </p>
        </div>
    </div>

<script>
// Indicador de fortaleza de contraseña
document.getElementById('pw1').addEventListener('input', function() {
    const v   = this.value;
    const bar = document.getElementById('pw-bar');
    const txt = document.getElementById('pw-texto');
    let pts = 0;
    if (v.length >= 8)          pts++;
    if (/[A-Z]/.test(v))        pts++;
    if (/\d/.test(v))           pts++;
    if (/[^A-Za-z0-9]/.test(v)) pts++;

    const map = [
        { w: 'w-0',    c: 'bg-red-400',    t: 'Ingresa una contraseña' },
        { w: 'w-1/4',  c: 'bg-red-500',    t: '🔴 Débil' },
        { w: 'w-2/4',  c: 'bg-orange-400', t: '🟠 Regular' },
        { w: 'w-3/4',  c: 'bg-yellow-400', t: '🟡 Buena' },
        { w: 'w-full', c: 'bg-green-500',  t: '🟢 Fuerte' },
    ];
    const s = map[pts];
    bar.className = `h-full rounded-full transition-all ${s.w} ${s.c}`;
    txt.textContent = s.t;
});
</script>
</body>
</html>
