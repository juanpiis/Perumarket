<?php
/**
 * ============================================================
 *  PERU-MARKET | pedido-confirmado.php
 *  Página de confirmación tras crear un pedido exitosamente
 * ============================================================
 */
declare(strict_types=1);
require_once __DIR__ . '/conexion.php';

if (!estaLogueado()) redirigir('index.php');

$pedidoId  = (int)($_GET['id'] ?? 0);
$usuarioId = (int)$_SESSION['usuario_id'];
$flash     = obtenerFlash();

if ($pedidoId <= 0) redirigir('index.php');

// Verificar que el pedido pertenece al usuario
$pedido = Database::fetchOne(
    'SELECT p.*, u.nombres, u.email FROM pedidos p JOIN usuarios u ON u.id = p.usuario_id
     WHERE p.id = ? AND p.usuario_id = ? LIMIT 1',
    [$pedidoId, $usuarioId]
);
if (!$pedido) redirigir('index.php');

$items = Database::fetchAll(
    'SELECT pi2.*, p.nombre, p.slug, pi.url AS imagen
     FROM pedido_items pi2
     JOIN productos p ON p.id = pi2.producto_id
     LEFT JOIN producto_imagenes pi ON pi.producto_id = p.id AND pi.es_principal = 1
     WHERE pi2.pedido_id = ?',
    [$pedidoId]
);

$metodoLabel = [
    'yape'          => '📱 Yape',
    'plin'          => '📱 Plin',
    'tarjeta'       => '💳 Tarjeta',
    'transferencia' => '🏦 Transferencia bancaria',
][$pedido['metodo_pago']] ?? $pedido['metodo_pago'];
?>
<!DOCTYPE html>
<html lang="es-PE">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pedido confirmado #<?= $pedidoId ?> | Perú Market</title>
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;700;900&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
    *{box-sizing:border-box}body{font-family:'Inter',sans-serif;background:#F5F5F5}a{text-decoration:none}
    .card{background:white;border-radius:16px;box-shadow:0 2px 10px rgba(0,0,0,.06);padding:24px;margin-bottom:16px}
    @keyframes bounce{0%,100%{transform:scale(1)}50%{transform:scale(1.15)}}
    .check-anim{animation:bounce .6s ease 0.3s both}
    </style>
</head>
<body>
<div style="background:linear-gradient(135deg,#B91C1C,#DC2626);padding:7px 20px">
    <span style="font-size:.72rem;color:rgba(255,255,255,.9)">🇵🇪 Perú Market · Gracias por tu compra</span>
</div>

<div style="background:white;box-shadow:0 2px 12px rgba(0,0,0,.08);padding:12px 20px;margin-bottom:24px">
    <div style="max-width:800px;margin:0 auto;display:flex;align-items:center;justify-content:space-between">
        <a href="index.php" style="display:flex;align-items:center;gap:10px">
            <span style="background:#DC2626;color:white;font-family:'Montserrat',sans-serif;font-weight:900;font-size:.95rem;padding:7px 11px;border-radius:10px">PM</span>
            <span style="font-family:'Montserrat',sans-serif;font-weight:900;font-size:1.1rem"><span style="color:#DC2626">Perú</span>Market</span>
        </a>
        <a href="mis-pedidos.php" style="font-size:.8rem;color:#DC2626;font-weight:700;font-family:'Montserrat',sans-serif">Ver mis pedidos →</a>
    </div>
</div>

<main style="max-width:800px;margin:0 auto;padding:0 16px 60px">

    <!-- Éxito -->
    <div class="card" style="text-align:center;padding:40px 24px">
        <div class="check-anim" style="font-size:5rem;margin-bottom:12px">🎉</div>
        <h1 style="font-family:'Montserrat',sans-serif;font-weight:900;font-size:1.6rem;color:#111;margin-bottom:8px">
            ¡Pedido confirmado!
        </h1>
        <p style="color:#6B7280;font-size:.92rem">
            Gracias <strong><?= e($pedido['nombres']) ?></strong>. Tu pedido <strong>#<?= $pedidoId ?></strong> fue registrado exitosamente.
        </p>
        <p style="font-size:.82rem;color:#9CA3AF;margin-top:8px">
            Recibirás los detalles en <strong><?= e($pedido['email']) ?></strong>
        </p>
    </div>

    <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px">

        <!-- Detalle del pedido -->
        <div class="card">
            <h2 style="font-family:'Montserrat',sans-serif;font-weight:800;font-size:.95rem;color:#111;margin-bottom:14px">📋 Detalle del pedido</h2>
            <div style="display:flex;flex-direction:column;gap:8px;font-size:.83rem">
                <?php foreach ([
                    ['Pedido #', '#' . $pedidoId],
                    ['Fecha', date('d/m/Y H:i', strtotime($pedido['created_at']))],
                    ['Estado', '🟡 Pendiente de pago'],
                    ['Pago con', $metodoLabel],
                ] as [$lbl, $val]): ?>
                <div style="display:flex;justify-content:space-between;padding:6px 0;border-bottom:1px solid #F9FAFB">
                    <span style="color:#9CA3AF"><?= $lbl ?></span>
                    <span style="font-weight:600;color:#111"><?= e($val) ?></span>
                </div>
                <?php endforeach; ?>
                <div style="display:flex;justify-content:space-between;padding-top:8px">
                    <span style="font-family:'Montserrat',sans-serif;font-weight:900">Total</span>
                    <span style="font-family:'Montserrat',sans-serif;font-weight:900;color:#DC2626;font-size:1.1rem">
                        S/ <?= number_format((float)$pedido['total'], 2) ?>
                    </span>
                </div>
            </div>
        </div>

        <!-- Dirección de envío -->
        <div class="card">
            <h2 style="font-family:'Montserrat',sans-serif;font-weight:800;font-size:.95rem;color:#111;margin-bottom:14px">📦 Dirección de envío</h2>
            <div style="font-size:.83rem;color:#4B5563;line-height:1.8">
                <p style="font-weight:700;color:#111"><?= e($pedido['env_nombres'] . ' ' . $pedido['env_apellidos']) ?></p>
                <p><?= e($pedido['env_direccion']) ?></p>
                <p><?= e($pedido['env_distrito'] . ', ' . $pedido['env_provincia']) ?></p>
                <p><?= e($pedido['env_departamento']) ?> · DNI: <?= e($pedido['env_dni']) ?></p>
                <p>📞 <?= e($pedido['env_telefono']) ?></p>
            </div>
        </div>
    </div>

    <!-- Instrucciones de pago -->
    <?php if ($pedido['metodo_pago'] === 'yape' || $pedido['metodo_pago'] === 'plin'): ?>
    <div class="card" style="background:#F0FDF4;border:1px solid #BBF7D0">
        <h2 style="font-family:'Montserrat',sans-serif;font-weight:800;font-size:.95rem;color:#166534;margin-bottom:10px">
            📱 Instrucciones de pago con <?= ucfirst($pedido['metodo_pago']) ?>
        </h2>
        <div style="font-size:.85rem;color:#166534;line-height:1.9">
            <p>1. Abre tu app <?= ucfirst($pedido['metodo_pago']) ?></p>
            <p>2. Envía <strong>S/ <?= number_format((float)$pedido['total'], 2) ?></strong> al número <strong>+51 900 000 000</strong></p>
            <p>3. En el concepto escribe: <strong>PM-<?= $pedidoId ?>-<?= e($pedido['env_dni']) ?></strong></p>
            <p>4. Toma captura del voucher y envíala a <strong>pagos@perumarket.pe</strong></p>
            <p style="margin-top:8px;font-weight:700">Procesaremos tu pedido en máximo 2 horas hábiles. ✅</p>
        </div>
    </div>
    <?php elseif ($pedido['metodo_pago'] === 'transferencia'): ?>
    <div class="card" style="background:#FFF7ED;border:1px solid #FED7AA">
        <h2 style="font-family:'Montserrat',sans-serif;font-weight:800;font-size:.95rem;color:#92400E;margin-bottom:10px">
            🏦 Instrucciones de transferencia bancaria
        </h2>
        <div style="font-size:.85rem;color:#92400E;line-height:1.9">
            <p>Banco: <strong>BCP</strong> · Cuenta: <strong>191-12345678-0-90</strong></p>
            <p>CCI: <strong>002-191-001234567890-94</strong></p>
            <p>Titular: <strong>Perú Market S.A.C.</strong> · RUC: 20123456789</p>
            <p>Monto: <strong>S/ <?= number_format((float)$pedido['total'], 2) ?></strong></p>
            <p>Concepto: <strong>PM-<?= $pedidoId ?>-<?= e($pedido['env_dni']) ?></strong></p>
            <p>Envía el voucher a: <strong>pagos@perumarket.pe</strong></p>
        </div>
    </div>
    <?php endif; ?>

    <!-- Productos -->
    <div class="card">
        <h2 style="font-family:'Montserrat',sans-serif;font-weight:800;font-size:.95rem;color:#111;margin-bottom:14px">🛍️ Productos</h2>
        <div style="display:flex;flex-direction:column;gap:12px">
            <?php foreach ($items as $item): ?>
            <div style="display:flex;gap:12px;align-items:center;padding-bottom:12px;border-bottom:1px solid #F9FAFB">
                <img src="<?= e($item['imagen'] ?? 'https://placehold.co/60x60/F3F4F6/9CA3AF?text=?') ?>"
                     style="width:56px;height:56px;object-fit:cover;border-radius:8px;background:#F3F4F6">
                <div style="flex:1">
                    <p style="font-size:.85rem;font-weight:600;color:#111"><?= e($item['nombre']) ?></p>
                    <p style="font-size:.75rem;color:#9CA3AF">x<?= $item['cantidad'] ?> · S/ <?= number_format((float)$item['precio_unit'],2) ?> c/u</p>
                </div>
                <span style="font-family:'Montserrat',sans-serif;font-weight:800;color:#111">
                    S/ <?= number_format((float)$item['subtotal'],2) ?>
                </span>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- CTA -->
    <div style="display:flex;gap:12px;justify-content:center;margin-top:8px">
        <a href="mis-pedidos.php"
           style="background:#DC2626;color:white;font-family:'Montserrat',sans-serif;font-weight:800;font-size:.88rem;padding:12px 28px;border-radius:12px;transition:all .2s"
           onmouseover="this.style.background='#B91C1C'" onmouseout="this.style.background='#DC2626'">
            📦 Mis pedidos
        </a>
        <a href="index.php"
           style="background:white;color:#DC2626;border:2px solid #DC2626;font-family:'Montserrat',sans-serif;font-weight:800;font-size:.88rem;padding:12px 28px;border-radius:12px;transition:all .2s"
           onmouseover="this.style.background='#FEF2F2'" onmouseout="this.style.background='white'">
            🛍️ Seguir comprando
        </a>
    </div>
</main>
</body>
</html>