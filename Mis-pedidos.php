<?php
/**
 * ============================================================
 *  PERU-MARKET | mis-pedidos.php
 *  Historial de pedidos del usuario logueado
 * ============================================================
 */
declare(strict_types=1);
require_once __DIR__ . '/conexion.php';

if (!estaLogueado()) {
    flashMensaje('error', 'Debes iniciar sesión para ver tus pedidos.');
    redirigir('login.php?redirect=mis-pedidos.php');
}

$usuarioId = (int)$_SESSION['usuario_id'];
$pagina    = max(1, (int)($_GET['p'] ?? 1));
$porPagina = 8;
$offset    = ($pagina - 1) * $porPagina;
$flash     = obtenerFlash();

$total = (int)(Database::fetchOne(
    'SELECT COUNT(*) AS t FROM pedidos WHERE usuario_id = ?',
    [$usuarioId]
)['t'] ?? 0);
$totalPaginas = (int)ceil($total / $porPagina);

$pedidos = Database::fetchAll(
    'SELECT p.*, COUNT(pi.id) AS total_items
     FROM pedidos p
     LEFT JOIN pedido_items pi ON pi.pedido_id = p.id
     WHERE p.usuario_id = ?
     GROUP BY p.id
     ORDER BY p.created_at DESC
     LIMIT ? OFFSET ?',
    [$usuarioId, $porPagina, $offset]
);

$estadoBadge = [
    'pendiente'  => ['🟡', '#D97706', '#FEF3C7', 'Pendiente de pago'],
    'pagado'     => ['🟢', '#059669', '#ECFDF5', 'Pago confirmado'],
    'preparando' => ['🔵', '#2563EB', '#EFF6FF', 'En preparación'],
    'enviado'    => ['🚚', '#7C3AED', '#EDE9FE', 'Enviado'],
    'entregado'  => ['✅', '#059669', '#ECFDF5', 'Entregado'],
    'cancelado'  => ['❌', '#DC2626', '#FEF2F2', 'Cancelado'],
];
$carritoCount = cantidadCarrito();
?>
<!DOCTYPE html>
<html lang="es-PE">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mis pedidos | Perú Market</title>
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;700;900&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
    *{box-sizing:border-box}body{font-family:'Inter',sans-serif;background:#F5F5F5}a{text-decoration:none}
    .topbar{background:linear-gradient(135deg,#B91C1C,#DC2626);padding:7px 20px;display:flex;justify-content:space-between;align-items:center}
    .btn-user{display:inline-flex;align-items:center;gap:6px;padding:7px 14px;border-radius:8px;font-size:.75rem;font-weight:700;border:2px solid rgba(255,255,255,.4);color:white;background:rgba(255,255,255,.12);font-family:'Montserrat',sans-serif;transition:all .2s}
    .btn-user:hover{background:rgba(255,255,255,.25)}
    .btn-login{display:inline-flex;align-items:center;gap:6px;padding:7px 16px;border-radius:8px;font-size:.75rem;font-weight:700;border:2px solid rgba(255,255,255,.55);color:white;background:transparent;font-family:'Montserrat',sans-serif;transition:all .2s}
    .pedido-card{background:white;border-radius:14px;box-shadow:0 2px 8px rgba(0,0,0,.06);overflow:hidden;transition:all .25s;margin-bottom:12px}
    .pedido-card:hover{box-shadow:0 6px 20px rgba(0,0,0,.1);transform:translateY(-1px)}
    .pag-btn{min-width:36px;height:36px;display:inline-flex;align-items:center;justify-content:center;border-radius:8px;font-size:.82rem;font-weight:700;transition:all .15s;font-family:'Montserrat',sans-serif;border:1.5px solid #E5E7EB}
    .pag-active{background:#DC2626;color:white;border-color:#DC2626}
    .pag-normal{background:white;color:#4B5563}
    .pag-normal:hover{background:#FEE2E2;color:#DC2626;border-color:#DC2626}
    @keyframes fadeUp{from{opacity:0;transform:translateY(8px)}to{opacity:1;transform:translateY(0)}}
    .fade-up{animation:fadeUp .3s ease forwards}
    </style>
</head>
<body>

<div class="topbar">
    <span style="font-size:.72rem;color:rgba(255,255,255,.9)">🇵🇪 Perú Market</span>
    <div style="display:flex;gap:8px">
        <a href="index.php" class="btn-user">🏠 Inicio</a>
        <a href="carrito.php" class="btn-user">🛒 <?= $carritoCount > 0 ? "($carritoCount)" : "Carrito" ?></a>
        <a href="logout.php" class="btn-login">Salir</a>
    </div>
</div>

<!-- NAVBAR -->
<div style="background:white;box-shadow:0 2px 12px rgba(0,0,0,.08);padding:12px 20px;margin-bottom:24px">
    <div style="max-width:900px;margin:0 auto;display:flex;align-items:center;gap:12px">
        <a href="index.php" style="display:flex;align-items:center;gap:10px">
            <span style="background:#DC2626;color:white;font-family:'Montserrat',sans-serif;font-weight:900;font-size:.95rem;padding:7px 11px;border-radius:10px">PM</span>
            <span style="font-family:'Montserrat',sans-serif;font-weight:900;font-size:1.1rem"><span style="color:#DC2626">Perú</span>Market</span>
        </a>
        <span style="color:#E5E7EB">›</span>
        <span style="font-size:.88rem;color:#6B7280;font-weight:600">Mis pedidos</span>
    </div>
</div>

<main style="max-width:900px;margin:0 auto;padding:0 16px 60px">

    <?php if ($flash): ?>
    <div class="fade-up" style="background:<?= $flash['tipo']==='exito'?'#F0FDF4':'#FEF2F2' ?>;border:1px solid <?= $flash['tipo']==='exito'?'#BBF7D0':'#FECACA' ?>;border-radius:10px;padding:12px 16px;margin-bottom:16px;font-size:.85rem;font-weight:600;color:<?= $flash['tipo']==='exito'?'#166534':'#991B1B' ?>">
        <?= $flash['tipo']==='exito'?'✅':'❌' ?> <?= e($flash['mensaje']) ?>
    </div>
    <?php endif; ?>

    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:20px">
        <div>
            <h1 style="font-family:'Montserrat',sans-serif;font-weight:900;font-size:1.3rem;color:#111">📦 Mis pedidos</h1>
            <p style="font-size:.8rem;color:#9CA3AF;margin-top:2px"><?= $total ?> pedido(s) en total</p>
        </div>
        <a href="index.php" style="background:#DC2626;color:white;font-family:'Montserrat',sans-serif;font-weight:800;font-size:.8rem;padding:10px 18px;border-radius:10px;transition:all .2s"
           onmouseover="this.style.background='#B91C1C'" onmouseout="this.style.background='#DC2626'">
            🛍️ Seguir comprando
        </a>
    </div>

    <?php if (empty($pedidos)): ?>
    <div style="text-align:center;padding:80px 20px" class="fade-up">
        <div style="font-size:5rem;margin-bottom:16px">📭</div>
        <h2 style="font-family:'Montserrat',sans-serif;font-weight:900;font-size:1.3rem;color:#374151">Aún no tienes pedidos</h2>
        <p style="color:#9CA3AF;margin-top:8px">¡Descubre los mejores productos peruanos!</p>
        <a href="index.php" style="display:inline-block;margin-top:20px;background:#DC2626;color:white;padding:12px 28px;border-radius:12px;font-family:'Montserrat',sans-serif;font-weight:800;font-size:.85rem">
            🛍️ Ir a comprar
        </a>
    </div>
    <?php else: ?>

    <div class="fade-up">
        <?php foreach ($pedidos as $p):
            $estado = $p['estado'];
            [$ico, $col, $bg, $label] = $estadoBadge[$estado] ?? ['❓','#6B7280','#F3F4F6','Desconocido'];
        ?>
        <div class="pedido-card">
            <!-- Cabecera -->
            <div style="padding:16px 20px;display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px;border-bottom:1px solid #F9FAFB">
                <div style="display:flex;align-items:center;gap:14px">
                    <div>
                        <span style="font-family:'Montserrat',sans-serif;font-weight:900;font-size:.9rem;color:#111">Pedido #<?= $p['id'] ?></span>
                        <p style="font-size:.72rem;color:#9CA3AF;margin-top:2px"><?= date('d/m/Y · H:i', strtotime($p['created_at'])) ?></p>
                    </div>
                    <span style="background:<?= $bg ?>;color:<?= $col ?>;font-size:.72rem;font-weight:700;padding:3px 10px;border-radius:20px;font-family:'Montserrat',sans-serif">
                        <?= $ico ?> <?= $label ?>
                    </span>
                </div>
                <div style="display:flex;align-items:center;gap:16px">
                    <div style="text-align:right">
                        <div style="font-family:'Montserrat',sans-serif;font-weight:900;font-size:1rem;color:#DC2626">
                            S/ <?= number_format((float)$p['total'],2) ?>
                        </div>
                        <div style="font-size:.72rem;color:#9CA3AF"><?= (int)$p['total_items'] ?> producto(s)</div>
                    </div>
                    <button onclick="toggleDetalle(<?= $p['id'] ?>)"
                            id="btn-<?= $p['id'] ?>"
                            style="font-size:.78rem;color:#DC2626;font-weight:700;background:none;border:1px solid #DC2626;border-radius:8px;padding:6px 12px;cursor:pointer;font-family:'Montserrat',sans-serif;transition:all .2s"
                            onmouseover="this.style.background='#FEF2F2'" onmouseout="this.style.background='transparent'">
                        Ver detalle ▾
                    </button>
                </div>
            </div>
            <!-- Detalle colapsable -->
            <div id="det-<?= $p['id'] ?>" style="display:none;padding:16px 20px;background:#FAFAFA">
                <?php
                $detItems = Database::fetchAll(
                    'SELECT pi2.*, p.nombre, p.slug, pi.url AS imagen
                     FROM pedido_items pi2
                     JOIN productos p ON p.id = pi2.producto_id
                     LEFT JOIN producto_imagenes pi ON pi.producto_id = p.id AND pi.es_principal = 1
                     WHERE pi2.pedido_id = ?',
                    [$p['id']]
                );
                ?>
                <div style="display:flex;flex-direction:column;gap:10px;margin-bottom:14px">
                    <?php foreach ($detItems as $di): ?>
                    <div style="display:flex;gap:10px;align-items:center">
                        <img src="<?= e($di['imagen'] ?? 'https://placehold.co/48x48/F3F4F6/9CA3AF?text=?') ?>"
                             style="width:48px;height:48px;border-radius:8px;object-fit:cover;background:#F3F4F6">
                        <div style="flex:1">
                            <a href="producto.php?id=<?= $di['producto_id'] ?>&slug=<?= e($di['slug']) ?>"
                               style="font-size:.83rem;font-weight:600;color:#1F2937;transition:color .2s"
                               onmouseover="this.style.color='#DC2626'" onmouseout="this.style.color='#1F2937'">
                                <?= e($di['nombre']) ?>
                            </a>
                            <p style="font-size:.73rem;color:#9CA3AF">x<?= $di['cantidad'] ?> · S/ <?= number_format((float)$di['precio_unit'],2) ?> c/u</p>
                        </div>
                        <span style="font-family:'Montserrat',sans-serif;font-weight:800;font-size:.88rem;color:#111">
                            S/ <?= number_format((float)$di['subtotal'],2) ?>
                        </span>
                    </div>
                    <?php endforeach; ?>
                </div>
                <div style="display:flex;flex-wrap:wrap;gap:8px;font-size:.78rem">
                    <span style="background:#F3F4F6;padding:5px 12px;border-radius:20px;color:#4B5563">
                        📍 <?= e($p['env_distrito'].', '.$p['env_departamento']) ?>
                    </span>
                    <span style="background:#F3F4F6;padding:5px 12px;border-radius:20px;color:#4B5563">
                        💳 <?= e(['yape'=>'Yape','plin'=>'Plin','tarjeta'=>'Tarjeta','transferencia'=>'Transferencia'][$p['metodo_pago']] ?? $p['metodo_pago']) ?>
                    </span>
                    <?php if ($p['estado'] === 'enviado'): ?>
                    <span style="background:#EDE9FE;padding:5px 12px;border-radius:20px;color:#7C3AED">
                        🚚 Seguimiento: PM<?= str_pad($p['id'],6,'0',STR_PAD_LEFT) ?>
                    </span>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <!-- Paginación -->
    <?php if ($totalPaginas > 1): ?>
    <nav style="display:flex;justify-content:center;gap:6px;margin-top:24px">
        <?php if ($pagina > 1): ?><a href="?p=<?= $pagina-1 ?>" class="pag-btn pag-normal">‹</a><?php endif; ?>
        <?php for ($i = max(1,$pagina-2); $i <= min($totalPaginas,$pagina+2); $i++): ?>
        <a href="?p=<?= $i ?>" class="pag-btn <?= $i===$pagina?'pag-active':'pag-normal' ?>"><?= $i ?></a>
        <?php endfor; ?>
        <?php if ($pagina < $totalPaginas): ?><a href="?p=<?= $pagina+1 ?>" class="pag-btn pag-normal">›</a><?php endif; ?>
    </nav>
    <?php endif; ?>

    <?php endif; ?>
</main>

<script>
function toggleDetalle(id) {
    const det = document.getElementById('det-' + id);
    const btn = document.getElementById('btn-' + id);
    const vis = det.style.display !== 'none';
    det.style.display = vis ? 'none' : 'block';
    btn.textContent = vis ? 'Ver detalle ▾' : 'Ocultar ▴';
}
</script>
</body>
</html>