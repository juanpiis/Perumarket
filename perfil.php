<?php
declare(strict_types=1);
require_once __DIR__ . '/conexion.php';

if (!estaLogueado()) {
    flashMensaje('error', 'Debes iniciar sesión para ver tu perfil.');
    redirigir('login.php?redirect=perfil.php');
}
?>
<!DOCTYPE html>
<html lang="es-PE">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mi cuenta | Perú Market</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-50">

<div class="max-w-3xl mx-auto p-4">
    <div class="flex items-center justify-between mb-6">
        <a href="index.php" class="font-extrabold text-red-600">Perú Market</a>
        <a href="logout.php" class="text-sm text-red-600 font-bold hover:underline">Salir</a>
    </div>

    <div class="bg-white rounded-xl shadow p-6">
        <h1 class="text-xl font-black text-gray-900 mb-2">Mi cuenta</h1>
        <p class="text-gray-600 text-sm mb-6">Información básica del usuario.</p>

        <div class="space-y-2 text-sm">
            <div><span class="font-bold text-gray-700">Nombre:</span> <?= e($_SESSION['usuario_nombres'] ?? '') ?></div>
            <div><span class="font-bold text-gray-700">Email:</span> <?= e($_SESSION['usuario_email'] ?? '') ?></div>
            <div><span class="font-bold text-gray-700">Rol:</span> <?= e($_SESSION['usuario_rol'] ?? '') ?></div>
        </div>

        <div class="border-t mt-6 pt-4">
            <a href="mis-pedidos.php" class="inline-flex items-center justify-center px-4 py-2 bg-red-600 text-white rounded-lg font-bold">Ver mis pedidos</a>
        </div>
    </div>
</div>

</body>
</html>

