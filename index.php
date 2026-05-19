<?php
/**
 * ============================================================
 *  PERU-MARKET | admin/index.php
 *  Panel de administración — solo rol "admin"
 *  FIX: ruta de conexion.php corregida
 * ============================================================
 */
declare(strict_types=1);
require_once dirname(__DIR__) . '/conexion.php'; // ← FIX: sube un nivel desde admin/

if (!tieneRol('admin')) {
    flashMensaje('error', 'Acceso denegado. Solo administradores.');
    redirigir('../index.php');
}

$seccion = $_GET['s'] ?? 'dashboard';
$flash   = obtenerFlash();

// ── Métricas ─────────────────────────────────────────────────
$stats = [
    'ventas_hoy'     => (float)(Database::fetchOne("SELECT COALESCE(SUM(total),0) AS v FROM pedidos WHERE DATE(created_at)=CURDATE() AND estado_pedido!='cancelado'")['v'] ?? 0),
    'ventas_mes'     => (float)(Database::fetchOne("SELECT COALESCE(SUM(total),0) AS v FROM pedidos WHERE MONTH(created_at)=MONTH(NOW()) AND estado_pedido!='cancelado'")['v'] ?? 0),
    'pedidos_pend'   => (int)(Database::fetchOne("SELECT COUNT(*) AS c FROM pedidos WHERE estado_pedido='nuevo'")['c'] ?? 0),
    'usuarios'       => (int)(Database::fetchOne("SELECT COUNT(*) AS c FROM usuarios")['c'] ?? 0),
    'productos'      => (int)(Database::fetchOne("SELECT COUNT(*) AS c FROM productos WHERE estado='activo'")['c'] ?? 0),
    'vendedores_pend'=> (int)(Database::fetchOne("SELECT COUNT(*) AS c FROM solicitudes_vendedor WHERE estado='pendiente'")['c'] ?? 0),
    'suscripciones_pend' => (int)(Database::fetchOne("SELECT COUNT(*) AS c FROM suscripciones WHERE estado='pendiente'")['c'] ?? 0),
];

// ── Pedidos recientes ─────────────────────────────────────────
$pedidosRecientes = Database::fetchAll(
    "SELECT p.id, p.total, p.estado_pedido, p.metodo_pago, p.created_at,
            u.nombres, u.apellidos
     FROM pedidos p JOIN usuarios u ON u.id=p.usuario_id
     ORDER BY p.created_at DESC LIMIT 8"
);

// ── Solicitudes pendientes de vendedor ────────────────────────
$solicitudesPend = Database::fetchAll(
    "SELECT sv.*, u.nombres, u.apellidos, u.email
     FROM solicitudes_vendedor sv JOIN usuarios u ON u.id=sv.usuario_id
     WHERE sv.estado='pendiente' ORDER BY sv.created_at ASC LIMIT 10"
);

// ── Suscripciones pendientes ──────────────────────────────────
$suscripcionesPend = Database::fetchAll(
    "SELECT s.*, u.nombres, u.apellidos, u.email
     FROM suscripciones s JOIN usuarios u ON u.id=s.usuario_id
     WHERE s.estado='pendiente' ORDER BY s.created_at ASC LIMIT 10"
);

// ── Acciones POST ─────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && verifyCsrf($_POST['csrf_token'] ?? '')) {
    $accion = $_POST['accion'] ?? '';

    // Cambiar estado de pedido
    if ($accion === 'cambiar_estado_pedido') {
        $pedidoId = (int)($_POST['pedido_id'] ?? 0);
        $nuevoEst = $_POST['estado'] ?? '';
        $validos  = ['nuevo','confirmado','preparando','enviado','entregado','cancelado'];
        if ($pedidoId > 0 && in_array($nuevoEst, $validos, true)) {
            Database::execute('UPDATE pedidos SET estado_pedido=? WHERE id=?', [$nuevoEst, $pedidoId]);
            flashMensaje('exito', 'Estado del pedido #'.$pedidoId.' actualizado.');
        }
        redirigir('index.php?s=pedidos');
    }

    // Aprobar solicitud de vendedor
    if ($accion === 'aprobar_vendedor') {
        $solicitudId = (int)($_POST['solicitud_id'] ?? 0);
        $sol = Database::fetchOne('SELECT * FROM solicitudes_vendedor WHERE id=? LIMIT 1', [$solicitudId]);
        if ($sol) {
            Database::beginTransaction();
            try {
                Database::execute('UPDATE solicitudes_vendedor SET estado="aprobado" WHERE id=?', [$solicitudId]);
                Database::execute('UPDATE usuarios SET rol_id=2 WHERE id=?', [$sol['usuario_id']]);
                Database::commit();
                flashMensaje('exito', 'Vendedor aprobado correctamente.');
            } catch (Exception $e) {
                Database::rollback();
                flashMensaje('error', 'Error al aprobar.');
            }
        }
        redirigir('index.php?s=vendedores');
    }

    // Rechazar solicitud de vendedor
    if ($accion === 'rechazar_vendedor') {
        $solicitudId = (int)($_POST['solicitud_id'] ?? 0);
        $motivo = trim(strip_tags($_POST['motivo'] ?? 'No cumple los requisitos.'));
        Database::execute(
            'UPDATE solicitudes_vendedor SET estado="rechazado", motivo_rechazo=? WHERE id=?',
            [$motivo, $solicitudId]
        );
        flashMensaje('exito', 'Solicitud rechazada.');
        redirigir('index.php?s=vendedores');
    }

    // Confirmar suscripción
    if ($accion === 'confirmar_suscripcion') {
        $suscId = (int)($_POST['suscripcion_id'] ?? 0);
        $sus = Database::fetchOne('SELECT * FROM suscripciones WHERE id=? LIMIT 1', [$suscId]);
        if ($sus) {
            $dias = match($sus['plan']) { 'trimestral' => 90, 'anual' => 365, default => 30 };
            $inicio = date('Y-m-d');
            $fin    = date('Y-m-d', strtotime("+{$dias} days"));
            Database::execute(
                'UPDATE suscripciones SET estado="activo", fecha_inicio=?, fecha_fin=? WHERE id=?',
                [$inicio, $fin, $suscId]
            );
            flashMensaje('exito', 'Suscripción confirmada. Activa hasta '.$fin.'.');
        }
        redirigir('index.php?s=suscripciones');
    }
}

$estadoBadge = [
    'nuevo'  => ['#D97706','#FEF3C7','🟡 Nuevo'],
    'confirmado' => ['#059669','#ECFDF5','🟢 Confirmado'],
    'preparando' => ['#2563EB','#EFF6FF','🔵 Preparando'],
    'enviado'    => ['#7C3AED','#EDE9FE','🚚 Enviado'],
    'entregado'  => ['#059669','#ECFDF5','✅ Entregado'],
    'cancelado'  => ['#DC2626','#FEF2F2','❌ Cancelado'],
];
?>
<!DOCTYPE html>
<html lang="es-PE">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin | Perú Market</title>
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;700;900&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
    *{box-sizing:border-box}body{font-family:'Inter',sans-serif;background:#F1F5F9;color:#1F2937;display:flex;min-height:100vh}a{text-decoration:none}
    .sidebar{width:230px;background:#111827;min-height:100vh;padding:20px 0;flex-shrink:0;position:sticky;top:0;height:100vh;overflow-y:auto}
    .nav-item{display:flex;align-items:center;gap:10px;padding:10px 20px;font-size:.82rem;font-weight:600;color:#9CA3AF;transition:all .2s;border-left:3px solid transparent;font-family:'Montserrat',sans-serif}
    .nav-item:hover,.nav-item.activo{background:#1F2937;color:white;border-left-color:#DC2626}
    .nav-section{font-size:.65rem;color:#4B5563;font-weight:700;padding:14px 20px 4px;text-transform:uppercase;letter-spacing:.08em}
    .main{flex:1;padding:24px;overflow-x:hidden}
    .stat-card{background:white;border-radius:14px;padding:18px 20px;box-shadow:0 1px 6px rgba(0,0,0,.06)}
    .tabla{width:100%;border-collapse:collapse;font-size:.83rem}
    .tabla th{background:#F8FAFC;padding:10px 14px;text-align:left;font-weight:700;color:#374151;font-size:.75rem;text-transform:uppercase;border-bottom:1.5px solid #E5E7EB}
    .tabla td{padding:12px 14px;border-bottom:1px solid #F1F5F9;vertical-align:middle}
    .tabla tr:hover td{background:#FAFAFA}
    .card-sec{background:white;border-radius:14px;box-shadow:0 1px 6px rgba(0,0,0,.06);overflow:hidden;margin-bottom:16px}
    .sec-title{font-family:'Montserrat',sans-serif;font-weight:800;font-size:.95rem;color:#111;padding:16px 20px;border-bottom:1px solid #F1F5F9;display:flex;align-items:center;justify-content:space-between}
    .btn-sm{font-size:.73rem;font-weight:700;padding:5px 12px;border-radius:7px;cursor:pointer;font-family:'Montserrat',sans-serif;border:none;transition:all .2s}
    .btn-green{background:#059669;color:white}.btn-green:hover{background:#047857}
    .btn-red{background:#DC2626;color:white}.btn-red:hover{background:#B91C1C}
    .btn-gray{background:#F3F4F6;color:#374151}.btn-gray:hover{background:#E5E7EB}
    .badge-pend{background:#FEF3C7;color:#D97706;font-size:.68rem;font-weight:700;padding:2px 8px;border-radius:12px;font-family:'Montserrat',sans-serif}
    </style>
</head>
<body>

<!-- SIDEBAR -->
<aside class="sidebar">
    <div style="padding:0 20px 20px;border-bottom:1px solid #1F2937;margin-bottom:12px">
        <div style="display:flex;align-items:center;gap:8px">
            <span style="background:#DC2626;color:white;font-family:'Montserrat',sans-serif;font-weight:900;padding:5px 9px;border-radius:8px;font-size:.85rem">PM</span>
            <div>
                <div style="font-family:'Montserrat',sans-serif;font-weight:900;color:white;font-size:.9rem"><span style="color:#EF4444">Perú</span>Market</div>
                <div style="font-size:.6rem;color:#9CA3AF">Panel Admin</div>
            </div>
        </div>
    </div>

    <div class="nav-section">General</div>
    <a href="?s=dashboard"     class="nav-item <?= $seccion==='dashboard'?'activo':'' ?>">📊 Dashboard</a>
    <a href="?s=pedidos"       class="nav-item <?= $seccion==='pedidos'?'activo':'' ?>">
        📦 Pedidos
        <?php if($stats['pedidos_pend']>0): ?><span style="background:#DC2626;color:white;font-size:.6rem;padding:1px 6px;border-radius:10px;margin-left:auto"><?= $stats['pedidos_pend'] ?></span><?php endif; ?>
    </a>
    <a href="?s=productos"     class="nav-item <?= $seccion==='productos'?'activo':'' ?>">🛒 Productos</a>
    <a href="?s=usuarios"      class="nav-item <?= $seccion==='usuarios'?'activo':'' ?>">👥 Usuarios</a>

    <div class="nav-section">Marketplace</div>
    <a href="?s=vendedores"    class="nav-item <?= $seccion==='vendedores'?'activo':'' ?>">
        🏪 Vendedores
        <?php if($stats['vendedores_pend']>0): ?><span style="background:#D97706;color:white;font-size:.6rem;padding:1px 6px;border-radius:10px;margin-left:auto"><?= $stats['vendedores_pend'] ?></span><?php endif; ?>
    </a>
    <a href="?s=suscripciones" class="nav-item <?= $seccion==='suscripciones'?'activo':'' ?>">
        💳 Suscripciones
        <?php if($stats['suscripciones_pend']>0): ?><span style="background:#D97706;color:white;font-size:.6rem;padding:1px 6px;border-radius:10px;margin-left:auto"><?= $stats['suscripciones_pend'] ?></span><?php endif; ?>
    </a>
    <a href="?s=retiros"       class="nav-item <?= $seccion==='retiros'?'activo':'' ?>">💰 Retiros</a>

    <div class="nav-section">Sistema</div>
    <a href="../index.php"     class="nav-item">🌐 Ver tienda</a>
    <a href="../logout.php"    class="nav-item" style="color:#EF4444">🚪 Cerrar sesión</a>
</aside>

<!-- MAIN -->
<main class="main">
    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:20px">
        <div>
            <h1 style="font-family:'Montserrat',sans-serif;font-weight:900;font-size:1.3rem;color:#111">
                <?= ['dashboard'=>'Dashboard','pedidos'=>'Pedidos','productos'=>'Productos','usuarios'=>'Usuarios','vendedores'=>'Solicitudes de vendedor','suscripciones'=>'Suscripciones','retiros'=>'Retiros de saldo'][$seccion] ?? 'Admin' ?>
            </h1>
            <p style="font-size:.78rem;color:#9CA3AF;margin-top:2px">Hola, <?= e($_SESSION['usuario_nombres']) ?> · <?= date('d/m/Y H:i') ?></p>
        </div>
    </div>

    <?php if ($flash): ?>
    <div style="background:<?= $flash['tipo']==='exito'?'#F0FDF4':'#FEF2F2' ?>;border:1px solid <?= $flash['tipo']==='exito'?'#BBF7D0':'#FECACA' ?>;border-radius:10px;padding:12px 16px;margin-bottom:16px;font-size:.83rem;font-weight:600;color:<?= $flash['tipo']==='exito'?'#166534':'#991B1B' ?>">
        <?= $flash['tipo']==='exito'?'✅':'❌' ?> <?= e($flash['mensaje']) ?>
    </div>
    <?php endif; ?>

<?php if ($seccion === 'dashboard'): ?>
    <!-- STATS -->
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:14px;margin-bottom:20px">
        <?php foreach ([
            ['💰 Ventas hoy',    'S/ '.number_format($stats['ventas_hoy'],2),    '#DC2626'],
            ['📅 Ventas mes',    'S/ '.number_format($stats['ventas_mes'],2),    '#2563EB'],
            ['🕐 Pedidos pend.', $stats['pedidos_pend'].' pedidos',              '#D97706'],
            ['🏪 Vend. pend.',   $stats['vendedores_pend'].' solicitudes',       '#7C3AED'],
            ['💳 Susc. pend.',   $stats['suscripciones_pend'].' pagos',          '#059669'],
            ['👥 Usuarios',      number_format($stats['usuarios']).' cuentas',   '#374151'],
        ] as [$lab,$val,$col]): ?>
        <div class="stat-card">
            <div style="font-size:.72rem;color:#9CA3AF;font-weight:700;margin-bottom:4px"><?= $lab ?></div>
            <div style="font-family:'Montserrat',sans-serif;font-weight:900;font-size:1.15rem;color:<?= $col ?>"><?= $val ?></div>
        </div>
        <?php endforeach; ?>
    </div>

    <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px">
        <!-- Pedidos recientes -->
        <div class="card-sec">
            <div class="sec-title">📦 Pedidos recientes <a href="?s=pedidos" class="btn-sm btn-gray">Ver todos</a></div>
            <table class="tabla">
                <thead><tr><th>#</th><th>Cliente</th><th>Total</th><th>Estado</th></tr></thead>
                <tbody>
                    <?php foreach (array_slice($pedidosRecientes,0,5) as $pr):
                        [$col,$bg,$lbl] = $estadoBadge[$pr['estado_pedido']] ?? ['#6B7280','#F3F4F6','?']; ?>
                    <tr>
                        <td style="font-weight:700;color:#DC2626">#<?= $pr['id'] ?></td>
                        <td style="font-size:.8rem;font-weight:600"><?= e($pr['nombres'].' '.$pr['apellidos']) ?></td>
                        <td style="font-family:'Montserrat',sans-serif;font-weight:800">S/ <?= number_format((float)$pr['total'],2) ?></td>
                        <td><span style="background:<?= $bg ?>;color:<?= $col ?>;font-size:.68rem;font-weight:700;padding:2px 8px;border-radius:12px"><?= $lbl ?></span></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <!-- Solicitudes vendedor pendientes -->
        <div class="card-sec">
            <div class="sec-title">🏪 Solicitudes vendedor <a href="?s=vendedores" class="btn-sm btn-gray">Ver todas</a></div>
            <?php if (empty($solicitudesPend)): ?>
            <p style="padding:20px;font-size:.83rem;color:#9CA3AF;text-align:center">No hay solicitudes pendientes ✅</p>
            <?php else: ?>
            <table class="tabla">
                <thead><tr><th>Usuario</th><th>Tienda</th><th>Acción</th></tr></thead>
                <tbody>
                    <?php foreach (array_slice($solicitudesPend,0,4) as $sol): ?>
                    <tr>
                        <td>
                            <div style="font-weight:600;font-size:.8rem"><?= e($sol['nombres'].' '.$sol['apellidos']) ?></div>
                            <div style="font-size:.7rem;color:#9CA3AF"><?= e($sol['email']) ?></div>
                        </td>
                        <td style="font-size:.8rem;font-weight:600"><?= e($sol['nombre_tienda']) ?></td>
                        <td>
                            <form method="POST" style="display:inline">
                                <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
                                <input type="hidden" name="accion" value="aprobar_vendedor">
                                <input type="hidden" name="solicitud_id" value="<?= $sol['id'] ?>">
                                <button type="submit" class="btn-sm btn-green">✓ Aprobar</button>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
        </div>
    </div>

<?php elseif ($seccion === 'vendedores'): ?>
    <div class="card-sec">
        <div class="sec-title">🏪 Solicitudes para ser vendedor</div>
        <?php
        $todasSolicitudes = Database::fetchAll(
            "SELECT sv.*, u.nombres, u.apellidos, u.email
             FROM solicitudes_vendedor sv JOIN usuarios u ON u.id=sv.usuario_id
             ORDER BY sv.created_at DESC LIMIT 50"
        );
        ?>
        <table class="tabla">
            <thead><tr><th>Usuario</th><th>Tienda</th><th>RUC</th><th>Estado</th><th>Fecha</th><th>Acción</th></tr></thead>
            <tbody>
            <?php foreach ($todasSolicitudes as $sol):
                $estCol = match($sol['estado']) { 'aprobado'=>'#059669', 'rechazado'=>'#DC2626', default=>'#D97706' };
                $estBg  = match($sol['estado']) { 'aprobado'=>'#ECFDF5', 'rechazado'=>'#FEF2F2', default=>'#FEF3C7' };
            ?>
            <tr>
                <td>
                    <div style="font-weight:600;font-size:.8rem"><?= e($sol['nombres'].' '.$sol['apellidos']) ?></div>
                    <div style="font-size:.7rem;color:#9CA3AF"><?= e($sol['email']) ?></div>
                </td>
                <td style="font-size:.82rem;font-weight:600"><?= e($sol['nombre_tienda']) ?></td>
                <td style="font-size:.8rem"><?= e($sol['ruc'] ?? '—') ?></td>
                <td><span style="background:<?= $estBg ?>;color:<?= $estCol ?>;font-size:.68rem;font-weight:700;padding:2px 8px;border-radius:12px"><?= ucfirst($sol['estado']) ?></span></td>
                <td style="font-size:.73rem;color:#9CA3AF"><?= date('d/m/Y',strtotime($sol['created_at'])) ?></td>
                <td style="display:flex;gap:6px">
                    <?php if ($sol['estado'] === 'pendiente'): ?>
                    <form method="POST" style="display:inline">
                        <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
                        <input type="hidden" name="accion" value="aprobar_vendedor">
                        <input type="hidden" name="solicitud_id" value="<?= $sol['id'] ?>">
                        <button type="submit" class="btn-sm btn-green">✓ Aprobar</button>
                    </form>
                    <form method="POST" style="display:inline">
                        <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
                        <input type="hidden" name="accion" value="rechazar_vendedor">
                        <input type="hidden" name="solicitud_id" value="<?= $sol['id'] ?>">
                        <input type="hidden" name="motivo" value="No cumple los requisitos.">
                        <button type="submit" class="btn-sm btn-red">✗ Rechazar</button>
                    </form>
                    <?php else: ?>
                    <span style="font-size:.75rem;color:#9CA3AF">—</span>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

<?php elseif ($seccion === 'suscripciones'): ?>
    <div class="card-sec">
        <div class="sec-title">💳 Suscripciones de vendedores</div>
        <?php
        $todasSusc = Database::fetchAll(
            "SELECT s.*, u.nombres, u.apellidos, u.email
             FROM suscripciones s JOIN usuarios u ON u.id=s.usuario_id
             ORDER BY s.created_at DESC LIMIT 50"
        );
        ?>
        <table class="tabla">
            <thead><tr><th>Vendedor</th><th>Plan</th><th>Monto</th><th>Método</th><th>Voucher</th><th>Estado</th><th>Vence</th><th>Acción</th></tr></thead>
            <tbody>
            <?php foreach ($todasSusc as $s):
                $estCol = match($s['estado']) { 'activo'=>'#059669', 'vencido'=>'#DC2626', 'cancelado'=>'#6B7280', default=>'#D97706' };
                $estBg  = match($s['estado']) { 'activo'=>'#ECFDF5', 'vencido'=>'#FEF2F2', 'cancelado'=>'#F3F4F6', default=>'#FEF3C7' };
            ?>
            <tr>
                <td>
                    <div style="font-weight:600;font-size:.8rem"><?= e($s['nombres'].' '.$s['apellidos']) ?></div>
                    <div style="font-size:.7rem;color:#9CA3AF"><?= e($s['email']) ?></div>
                </td>
                <td style="font-size:.8rem;font-weight:600"><?= ucfirst($s['plan']) ?></td>
                <td style="font-family:'Montserrat',sans-serif;font-weight:800;font-size:.85rem">S/ <?= number_format((float)$s['monto'],2) ?></td>
                <td style="font-size:.78rem"><?= ucfirst($s['metodo_pago']) ?></td>
                <td style="font-size:.75rem;color:#6B7280"><?= e($s['numero_voucher'] ?? '—') ?></td>
                <td><span style="background:<?= $estBg ?>;color:<?= $estCol ?>;font-size:.68rem;font-weight:700;padding:2px 8px;border-radius:12px"><?= ucfirst($s['estado']) ?></span></td>
                <td style="font-size:.73rem;color:#9CA3AF"><?= $s['fecha_fin'] ? date('d/m/Y',strtotime($s['fecha_fin'])) : '—' ?></td>
                <td>
                    <?php if ($s['estado'] === 'pendiente'): ?>
                    <form method="POST">
                        <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
                        <input type="hidden" name="accion" value="confirmar_suscripcion">
                        <input type="hidden" name="suscripcion_id" value="<?= $s['id'] ?>">
                        <button type="submit" class="btn-sm btn-green">✓ Confirmar pago</button>
                    </form>
                    <?php else: ?>
                    <span style="font-size:.75rem;color:#9CA3AF">—</span>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

<?php elseif ($seccion === 'retiros'): ?>
    <div class="card-sec">
        <div class="sec-title">💰 Solicitudes de retiro</div>
        <?php
        $retiros = Database::fetchAll(
            "SELECT r.*, u.nombres, u.apellidos, u.email
             FROM retiros r JOIN usuarios u ON u.id=r.usuario_id
             ORDER BY r.created_at DESC LIMIT 50"
        );
        ?>
        <?php if (empty($retiros)): ?>
        <p style="padding:24px;text-align:center;font-size:.85rem;color:#9CA3AF">No hay solicitudes de retiro aún.</p>
        <?php else: ?>
        <table class="tabla">
            <thead><tr><th>Vendedor</th><th>Monto</th><th>Método</th><th>Cuenta</th><th>Estado</th><th>Fecha</th></tr></thead>
            <tbody>
            <?php foreach ($retiros as $r):
                $estCol = match($r['estado']) { 'procesado'=>'#059669', 'rechazado'=>'#DC2626', default=>'#D97706' };
                $estBg  = match($r['estado']) { 'procesado'=>'#ECFDF5', 'rechazado'=>'#FEF2F2', default=>'#FEF3C7' };
            ?>
            <tr>
                <td>
                    <div style="font-weight:600;font-size:.8rem"><?= e($r['nombres'].' '.$r['apellidos']) ?></div>
                    <div style="font-size:.7rem;color:#9CA3AF"><?= e($r['email']) ?></div>
                </td>
                <td style="font-family:'Montserrat',sans-serif;font-weight:800;color:#DC2626">S/ <?= number_format((float)$r['monto'],2) ?></td>
                <td style="font-size:.8rem"><?= ucfirst($r['metodo']) ?></td>
                <td style="font-size:.75rem;color:#6B7280"><?= e($r['numero_cuenta'] ?? '—') ?></td>
                <td><span style="background:<?= $estBg ?>;color:<?= $estCol ?>;font-size:.68rem;font-weight:700;padding:2px 8px;border-radius:12px"><?= ucfirst($r['estado']) ?></span></td>
                <td style="font-size:.73rem;color:#9CA3AF"><?= date('d/m/Y',strtotime($r['created_at'])) ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>

<?php elseif ($seccion === 'pedidos'): ?>
    <?php
    $todosPedidos = Database::fetchAll(
        "SELECT p.id, p.total, p.estado_pedido, p.metodo_pago, p.created_at,
                u.nombres, u.apellidos, u.email
         FROM pedidos p JOIN usuarios u ON u.id=p.usuario_id
         ORDER BY p.created_at DESC LIMIT 50"
    );
    ?>
    <div class="card-sec">
        <table class="tabla">
            <thead><tr><th>#</th><th>Cliente</th><th>Total</th><th>Pago</th><th>Estado</th><th>Fecha</th><th>Acción</th></tr></thead>
            <tbody>
            <?php foreach ($todosPedidos as $pr):
                [$col,$bg,$lbl] = $estadoBadge[$pr['estado_pedido']] ?? ['#6B7280','#F3F4F6','?']; ?>
            <tr>
                <td style="font-weight:700;color:#DC2626">#<?= $pr['id'] ?></td>
                <td>
                    <div style="font-weight:600;font-size:.8rem"><?= e($pr['nombres'].' '.$pr['apellidos']) ?></div>
                    <div style="font-size:.7rem;color:#9CA3AF"><?= e($pr['email']) ?></div>
                </td>
                <td style="font-family:'Montserrat',sans-serif;font-weight:800">S/ <?= number_format((float)$pr['total'],2) ?></td>
                <td style="font-size:.75rem"><?= ucfirst($pr['metodo_pago']) ?></td>
                <td><span style="background:<?= $bg ?>;color:<?= $col ?>;font-size:.68rem;font-weight:700;padding:2px 8px;border-radius:12px"><?= $lbl ?></span></td>
                <td style="font-size:.75rem;color:#9CA3AF"><?= date('d/m/Y H:i',strtotime($pr['created_at'])) ?></td>
                <td>
                    <form method="POST" style="display:flex;gap:6px;align-items:center">
                        <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
                        <input type="hidden" name="accion" value="cambiar_estado_pedido">
                        <input type="hidden" name="pedido_id" value="<?= $pr['id'] ?>">
                        <select name="estado" style="font-size:.73rem;border:1px solid #E5E7EB;border-radius:6px;padding:4px 8px">
                            <?php foreach (['nuevo','confirmado','preparando','enviado','entregado','cancelado'] as $opt): ?>
                            <option value="<?= $opt ?>" <?= $opt===$pr['estado_pedido']?'selected':'' ?>><?= ucfirst($opt) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button type="submit" class="btn-sm btn-red">✓</button>
                    </form>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

<?php elseif ($seccion === 'usuarios'): ?>
    <?php
    $todosUsers = Database::fetchAll(
        "SELECT u.id, u.nombres, u.apellidos, u.email, u.estado, u.created_at,
                r.nombre AS rol, COUNT(p.id) AS total_pedidos
         FROM usuarios u
         JOIN roles r ON r.id=u.rol_id
         LEFT JOIN pedidos p ON p.usuario_id=u.id
         GROUP BY u.id ORDER BY u.created_at DESC LIMIT 50"
    );
    ?>
    <div class="card-sec">
        <table class="tabla">
            <thead><tr><th>Usuario</th><th>Rol</th><th>Pedidos</th><th>Estado</th><th>Registro</th></tr></thead>
            <tbody>
            <?php foreach ($todosUsers as $u): ?>
            <tr>
                <td>
                    <div style="font-weight:600;font-size:.82rem"><?= e($u['nombres'].' '.$u['apellidos']) ?></div>
                    <div style="font-size:.72rem;color:#9CA3AF"><?= e($u['email']) ?></div>
                </td>
                <td><span style="background:<?= $u['rol']==='admin'?'#FEF2F2':($u['rol']==='vendedor'?'#EDE9FE':'#EFF6FF') ?>;color:<?= $u['rol']==='admin'?'#DC2626':($u['rol']==='vendedor'?'#7C3AED':'#2563EB') ?>;font-size:.68rem;font-weight:700;padding:2px 8px;border-radius:10px"><?= ucfirst($u['rol']) ?></span></td>
                <td style="text-align:center;font-weight:700"><?= (int)$u['total_pedidos'] ?></td>
                <td><span style="background:<?= $u['estado']==='activo'?'#ECFDF5':'#FEF2F2' ?>;color:<?= $u['estado']==='activo'?'#059669':'#DC2626' ?>;font-size:.68rem;font-weight:700;padding:2px 8px;border-radius:10px"><?= ucfirst($u['estado']) ?></span></td>
                <td style="font-size:.73rem;color:#9CA3AF"><?= date('d/m/Y',strtotime($u['created_at'])) ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

<?php elseif ($seccion === 'productos'): ?>
    <?php
    $todosProd = Database::fetchAll(
        "SELECT p.id, p.nombre, p.precio, p.precio_oferta, p.stock, p.estado,
                c.nombre AS categoria
         FROM productos p JOIN categorias c ON c.id=p.categoria_id
         ORDER BY p.created_at DESC LIMIT 50"
    );
    ?>
    <div class="card-sec">
        <table class="tabla">
            <thead><tr><th>ID</th><th>Nombre</th><th>Categoría</th><th>Precio</th><th>Stock</th><th>Estado</th></tr></thead>
            <tbody>
            <?php foreach ($todosProd as $pr): ?>
            <tr>
                <td style="color:#9CA3AF;font-size:.75rem">#<?= $pr['id'] ?></td>
                <td style="font-weight:600;font-size:.82rem;max-width:200px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= e($pr['nombre']) ?></td>
                <td style="font-size:.75rem;color:#6B7280"><?= e($pr['categoria']) ?></td>
                <td style="font-family:'Montserrat',sans-serif;font-weight:700;font-size:.82rem">S/ <?= number_format((float)($pr['precio_oferta']??$pr['precio']),2) ?></td>
                <td><span style="background:<?= (int)$pr['stock']===0?'#FEF2F2':((int)$pr['stock']<=5?'#FEF3C7':'#ECFDF5') ?>;color:<?= (int)$pr['stock']===0?'#DC2626':((int)$pr['stock']<=5?'#D97706':'#059669') ?>;font-size:.72rem;font-weight:700;padding:2px 8px;border-radius:10px">
                    <?= (int)$pr['stock']===0?'Agotado':(int)$pr['stock'].' und.' ?>
                </span></td>
                <td><span style="background:<?= $pr['estado']==='activo'?'#ECFDF5':'#F3F4F6' ?>;color:<?= $pr['estado']==='activo'?'#059669':'#6B7280' ?>;font-size:.68rem;font-weight:700;padding:2px 8px;border-radius:10px"><?= ucfirst($pr['estado']) ?></span></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>

</main>
</body>
</html>
