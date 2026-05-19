<?php
declare(strict_types=1);
require_once __DIR__ . '/conexion.php';

// Vista mínima para que la URL exista.
// Si necesitas el flujo real de recuperación (email/token), se implementa luego.
$flash = obtenerFlash();
?>
<!DOCTYPE html>
<html lang="es-PE">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Recuperar contraseña | Perú Market</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-50">

<div class="max-w-md mx-auto p-4 flex flex-col min-h-screen justify-center">
    <div class="mb-6">
        <a href="index.php" class="font-extrabold text-red-600">Perú Market</a>
    </div>

    <?php if ($flash): ?>
        <div class="mb-4 p-3 rounded border <?= $flash['tipo']==='exito' ? 'bg-green-50 border-green-200' : 'bg-red-50 border-red-200' ?>">
            <div class="text-sm font-semibold">
                <?= $flash['tipo']==='exito' ? '✅' : '⚠️' ?> <?= e($flash['mensaje']) ?>
            </div>
        </div>
    <?php endif; ?>

    <div class="bg-white rounded-xl shadow p-6">
        <h1 class="text-xl font-black text-gray-900 mb-2">Recuperar contraseña</h1>
        <p class="text-gray-600 text-sm mb-4">Ingresa tu correo para recibir instrucciones.</p>

        <form method="POST" action="#">
            <label class="block text-sm font-semibold text-gray-700 mb-1">Correo</label>
            <input type="email" required name="email" class="w-full border border-gray-300 rounded-lg px-3 py-2.5 text-sm" placeholder="tu@correo.com">
            <button type="submit" class="w-full mt-4 bg-red-600 hover:bg-red-700 text-white font-bold py-3 rounded-lg">Enviar</button>
        </form>

        <div class="mt-4 text-center text-sm">
            <a href="login.php" class="text-red-600 font-bold hover:underline">Volver a iniciar sesión</a>
        </div>
    </div>
</div>

</body>
</html>

