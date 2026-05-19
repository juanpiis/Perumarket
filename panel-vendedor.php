<?php
/**
 * ============================================================
 *  PERU-MARKET | panel-vendedor.php
 *  Panel del vendedor — productos, ventas, saldo y retiros
 * ============================================================
 */
declare(strict_types=1);
require_once __DIR__ . '/conexion.php';

if (!estaLogueado()) {
    flashMensaje('error', 'Debes iniciar sesión.');
    redirigir('login.php?redirect=panel-vendedor.php');
}

if (!tieneRol('vendedor', 'admin')) {
    flashMensaje('error', 'No tienes acceso al panel de vendedor.');
    redirigir('ser-vendedor.php');
}

$usuarioId = (int)$_SESSION['usuario_id'];
$seccion   = $_GET['s'] ?? 'dashboard';
$flash     = obtenerFlash();
$errores   = [];

// ── Datos del vendedor ────────────────────────────────────────
$vendedor = Database::fetchOne(
    'SELECT u.*, sv.nombre_tienda
     FROM usuarios u
     LEFT JOIN solicitudes_vendedor sv ON sv.usuario_id = u.id AND sv.estado = "aprobado"
     WHERE u.id = ? LIMIT 1',
    [$usuarioId]
);

$nombreTienda = $vendedor['nombre_tienda'] ?? ($_SESSION['usuario_nombres'] . ' ' . 'Tienda');

// ── Métricas ──────────────────────────────────────────────────
$totalVentas   = (float)(Database::fetchOne(
    "SELECT COALESCE(SUM(pi.subtotal),0) AS t FROM pedido_items pi
     JOIN productos p ON p.id = pi.producto_id
     JOIN pedidos pe ON pe.id = pi.pedido_id
     WHERE p.vendedor_id = ? AND pe.estado_pedido NOT IN ('cancelado')",
    [$usuarioId]
)['t'] ?? 0);

$totalPedidos  = (int)(Database::fetchOne(
    "SELECT COUNT(DISTINCT pe.id) AS t FROM pedidos pe
     JOIN pedido_items pi ON pi.pedido_id = pe.id
     JOIN productos p ON p.id = pi.producto_id
     WHERE p.vendedor_id = ?",
    [$usuarioId]
)['t'] ?? 0);

$totalProductos = (int)(Database::fetchOne(
    "SELECT COUNT(*) AS t FROM productos WHERE vendedor_id = ? AND estado = 'activo'",
    [$usuarioId]
)['t'] ?? 0);

// Saldo disponible (ventas - retiros procesados)
$totalRetirado = (float)(Database::fetchOne(
    "SELECT COALESCE(SUM(monto),0) AS t FROM retiros WHERE usuario_id = ? AND estado = 'procesado'",
    [$usuarioId]
)['t'] ?? 0);
$saldoDisponible = max(0, $totalVentas * 0.85 - $totalRetirado); // 85% para el vendedor

// ── Categorías para el formulario de producto ────────────────
$categorias = Database::fetchAll('SELECT id, nombre FROM categorias WHERE activo = 1 ORDER BY nombre');

// ── Procesar acciones POST ────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        $errores[] = 'Token de seguridad inválido.';
    } else {
        $accion = $_POST['accion'] ?? '';

        // ── AGREGAR PRODUCTO ──────────────────────────────────
        if ($accion === 'agregar_producto') {
            $nombre      = trim(strip_tags($_POST['nombre']      ?? ''));
            $descripcion = trim(strip_tags($_POST['descripcion'] ?? ''));
            $precio      = (float)str_replace(',', '.', $_POST['precio'] ?? '0');
            $precioOfer  = $_POST['precio_oferta'] !== '' ? (float)str_replace(',', '.', $_POST['precio_oferta'] ?? '0') : null;
            $stock       = max(0, (int)($_POST['stock'] ?? 0));
            $catId       = (int)($_POST['categoria_id'] ?? 0);
            $origen      = trim(strip_tags($_POST['origen'] ?? ''));

            if (strlen($nombre) < 3)      $errores[] = 'El nombre debe tener al menos 3 caracteres.';
            if (strlen($descripcion) < 10) $errores[] = 'La descripción debe tener al menos 10 caracteres.';
            if ($precio <= 0)              $errores[] = 'El precio debe ser mayor a 0.';
            if ($catId <= 0)               $errores[] = 'Selecciona una categoría.';

            if (empty($errores)) {
                $slug = generarSlug($nombre) . '-' . time();
                Database::beginTransaction();
                try {
                    Database::execute(
                        'INSERT INTO productos (vendedor_id, categoria_id, nombre, slug, descripcion_corta,
                                               precio, precio_oferta, stock, origen, estado)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, "activo")',
                        [$usuarioId, $catId, $nombre, $slug, $descripcion,
                         $precio, $precioOfer, $stock, $origen]
                    );
                    $productoId = (int)Database::lastInsertId();

                    // Subir imágenes
                    if (!empty($_FILES['imagenes']['name'][0])) {
                        $uploadDir = __DIR__ . '/uploads/productos/';
                        $orden = 1;
                        foreach ($_FILES['imagenes']['tmp_name'] as $i => $tmp) {
                            if ($_FILES['imagenes']['error'][$i] !== UPLOAD_ERR_OK) continue;
                            $ext  = strtolower(pathinfo($_FILES['imagenes']['name'][$i], PATHINFO_EXTENSION));
                            if (!in_array($ext, ['jpg','jpeg','png','webp'])) continue;
                            $size = $_FILES['imagenes']['size'][$i];
                            if ($size > 2 * 1024 * 1024) continue; // máx 2MB

                            $nombreArchivo = 'prod_' . $productoId . '_' . time() . '_' . $i . '.' . $ext;
                            $ruta = $uploadDir . $nombreArchivo;

                            if (move_uploaded_file($tmp, $ruta)) {
                                Database::execute(
                                    'INSERT INTO producto_imagenes (producto_id, url, es_principal, orden)
                                     VALUES (?, ?, ?, ?)',
                                    [$productoId, 'uploads/productos/' . $nombreArchivo, $orden === 1 ? 1 : 0, $orden]
                                );
                                $orden++;
                            }
                        }
                    }

                    Database::commit();
                    flashMensaje('exito', '¡Producto "' . $nombre . '" publicado exitosamente!');
                    redirigir('panel-vendedor.php?s=productos');

                } catch (Exception $e) {
                    Database::rollback();
                    $errores[] = 'Error al publicar el producto. Intenta de nuevo.';
                }
            }
        }

        // ── SOLICITAR RETIRO ──────────────────────────────────
        if ($accion === 'solicitar_retiro') {
            $montoRetiro = (float)str_replace(',', '.', $_POST['monto'] ?? '0');
            $metodo      = $_POST['metodo'] ?? 'yape';
            $cuenta      = trim(strip_tags($_POST['numero_cuenta'] ?? ''));

            if ($montoRetiro < 50)         $errores[] = 'El monto mínimo de retiro es S/ 50.';
            if ($montoRetiro > $saldoDisponible) $errores[] = 'El monto supera tu saldo disponible.';
            if (strlen($cuenta) < 6)       $errores[] = 'Ingresa tu número de cuenta o teléfono.';

            if (empty($errores)) {
                Database::execute(
                    'INSERT INTO retiros (usuario_id, monto, metodo, numero_cuenta, estado)
                     VALUES (?, ?, ?, ?, "pendiente")',
                    [$usuarioId, $montoRetiro, $metodo, $cuenta]
                );
                flashMensaje('exito', 'Solicitud de retiro de S/ ' . number_format($montoRetiro, 2) . ' enviada. Procesaremos en 24-48 horas.');
                redirigir('panel-vendedor.php?s=saldo');
            }
        }

        // ── ELIMINAR PRODUCTO ─────────────────────────────────
        if ($accion === 'eliminar_producto') {
            $prodId = (int)($_POST['producto_id'] ?? 0);
            // Solo puede eliminar sus propios productos
            $prod = Database::fetchOne('SELECT id FROM productos WHERE id = ? AND vendedor_id = ? LIMIT 1', [$prodId, $usuarioId]);
            if ($prod) {
                Database::execute("UPDATE productos SET estado = 'inactivo' WHERE id = ?", [$prodId]);
                flashMensaje('exito', 'Producto eliminado.');
            }
            redirigir('panel-vendedor.php?s=productos');
        }
    }
}

// ── Datos por sección ─────────────────────────────────────────
$misProductos = [];
$misVentas    = [];
$misRetiros   = [];

if ($seccion === 'productos' || $seccion === 'dashboard') {
    $misProductos = Database::fetchAll(
        "SELECT p.*, pi.url AS imagen, c.nombre AS categoria
         FROM productos p
         LEFT JOIN producto_imagenes pi ON pi.producto_id = p.id AND pi.es_principal = 1
         LEFT JOIN categorias c ON c.id = p.categoria_id
         WHERE p.vendedor_id = ? AND p.estado = 'activo'
         ORDER BY p.created_at DESC",
        [$usuarioId]
    );
}

if ($seccion === 'ventas' || $seccion === 'dashboard') {
    $misVentas = Database::fetchAll(
        "SELECT pe.id AS pedido_id, pe.created_at, pe.estado_pedido, pe.metodo_pago,
                pi2.cantidad, pi2.precio_unit, pi2.subtotal,
                p.nombre AS producto_nombre
         FROM pedido_items pi2
         JOIN productos p ON p.id = pi2.producto_id
         JOIN pedidos pe ON pe.id = pi2.pedido_id
         WHERE p.vendedor_id = ?
         ORDER BY pe.created_at DESC LIMIT 20",
        [$usuarioId]
    );
}

if ($seccion === 'saldo') {
    $misRetiros = Database::fetchAll(
        'SELECT * FROM retiros WHERE usuario_id = ? ORDER BY created_at DESC',
        [$usuarioId]
    );
}
?>
<!DOCTYPE html>
<html lang="es-PE">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Panel Vendedor | Perú Market</title>
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;700;900&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
    *{box-sizing:border-box;margin:0;padding:0}
    body{font-family:'Inter',sans-serif;background:#F1F5F9;display:flex;min-height:100vh}
    a{text-decoration:none}
    .sidebar{width:230px;background:#111827;min-height:100vh;padding:20px 0;flex-shrink:0;position:sticky;top:0;height:100vh;overflow-y:auto}
    .nav-item{display:flex;align-items:center;gap:10px;padding:10px 20px;font-size:.82rem;font-weight:600;color:#9CA3AF;transition:all .2s;border-left:3px solid transparent;font-family:'Montserrat',sans-serif}
    .nav-item:hover,.nav-item.activo{background:#1F2937;color:white;border-left-color:#DC2626}
    .nav-section{font-size:.65rem;color:#4B5563;font-weight:700;padding:14px 20px 4px;text-transform:uppercase;letter-spacing:.08em}
    .main{flex:1;padding:24px;overflow-x:hidden}
    .stat-card{background:white;border-radius:14px;padding:18px 20px;box-shadow:0 1px 6px rgba(0,0,0,.06)}
    .card-sec{background:white;border-radius:14px;box-shadow:0 1px 6px rgba(0,0,0,.06);overflow:hidden;margin-bottom:16px}
    .sec-title{font-family:'Montserrat',sans-serif;font-weight:800;font-size:.95rem;color:#111;padding:16px 20px;border-bottom:1px solid #F1F5F9;display:flex;align-items:center;justify-content:space-between}
    .tabla{width:100%;border-collapse:collapse;font-size:.83rem}
    .tabla th{background:#F8FAFC;padding:10px 14px;text-align:left;font-weight:700;color:#374151;font-size:.75rem;text-transform:uppercase;border-bottom:1.5px solid #E5E7EB}
    .tabla td{padding:12px 14px;border-bottom:1px solid #F1F5F9;vertical-align:middle}
    .tabla tr:hover td{background:#FAFAFA}
    .input{width:100%;border:1.5px solid #E5E7EB;border-radius:10px;padding:10px 14px;font-size:.88rem;font-family:'Inter',sans-serif;transition:all .2s;background:white}
    .input:focus{outline:none;border-color:#DC2626;box-shadow:0 0 0 3px rgba(220,38,38,.1)}
    .btn-red{background:#DC2626;color:white;border:none;border-radius:10px;padding:11px 20px;font-family:'Montserrat',sans-serif;font-weight:800;font-size:.85rem;cursor:pointer;transition:all .2s}
    .btn-red:hover{background:#B91C1C}
    .btn-sm-red{background:#DC2626;color:white;border:none;border-radius:7px;padding:5px 12px;font-size:.73rem;font-weight:700;cursor:pointer;font-family:'Montserrat',sans-serif}
    .btn-sm-gray{background:#F3F4F6;color:#374151;border:none;border-radius:7px;padding:5px 12px;font-size:.73rem;font-weight:700;cursor:pointer;font-family:'Montserrat',sans-serif}
    .upload-zone{border:2px dashed #E5E7EB;border-radius:12px;padding:24px;text-align:center;cursor:pointer;transition:all .2s;background:#FAFAFA}
    .upload-zone:hover{border-color:#DC2626;background:#FFF5F5}
    .preview-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(80px,1fr));gap:8px;margin-top:10px}
    .preview-item{position:relative;border-radius:8px;overflow:hidden;aspect-ratio:1/1}
    .preview-item img{width:100%;height:100%;object-fit:cover}
    .del-img{position:absolute;top:3px;right:3px;background:rgba(220,38,38,.9);color:white;border:none;border-radius:50%;width:20px;height:20px;font-size:.65rem;cursor:pointer;font-weight:700}
    @keyframes fadeUp{from{opacity:0;transform:translateY(8px)}to{opacity:1;transform:translateY(0)}}
    .fade-up{animation:fadeUp .3s ease forwards}
    </style>
</head>
<body>

<!-- SIDEBAR -->
<aside class="sidebar">
    <div style="padding:0 20px 20px;border-bottom:1px solid #1F2937;margin-bottom:12px">
        <div style="display:flex;align-items:center;gap:8px;margin-bottom:8px">
            <span style="background:#DC2626;color:white;font-family:'Montserrat',sans-serif;font-weight:900;padding:5px 9px;border-radius:8px;font-size:.85rem">PM</span>
            <div>
                <div style="font-family:'Montserrat',sans-serif;font-weight:900;color:white;font-size:.9rem"><span style="color:#EF4444">Perú</span>Market</div>
                <div style="font-size:.6rem;color:#9CA3AF">Panel Vendedor</div>
            </div>
        </div>
        <div style="background:#1F2937;border-radius:8px;padding:8px 10px">
            <div style="font-size:.72rem;color:#9CA3AF">Tu tienda</div>
            <div style="font-size:.85rem;font-weight:700;color:white;margin-top:2px"><?= e($nombreTienda) ?></div>
        </div>
    </div>

    <div class="nav-section">Mi tienda</div>
    <a href="?s=dashboard"  class="nav-item <?= $seccion==='dashboard'?'activo':'' ?>">📊 Dashboard</a>
    <a href="?s=productos"  class="nav-item <?= $seccion==='productos'?'activo':'' ?>">🛒 Mis productos</a>
    <a href="?s=nuevo"      class="nav-item <?= $seccion==='nuevo'?'activo':'' ?>">➕ Publicar producto</a>
    <a href="?s=ventas"     class="nav-item <?= $seccion==='ventas'?'activo':'' ?>">📦 Mis ventas</a>
    <a href="?s=saldo"      class="nav-item <?= $seccion==='saldo'?'activo':'' ?>">💰 Saldo y retiros</a>

    <div class="nav-section">Cuenta</div>
    <a href="index.php"    class="nav-item">🌐 Ver tienda</a>
    <a href="perfil.php"   class="nav-item">👤 Mi perfil</a>
    <a href="logout.php"   class="nav-item" style="color:#EF4444">🚪 Cerrar sesión</a>
</aside>

<!-- MAIN -->
<main class="main">
    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:20px">
        <div>
            <h1 style="font-family:'Montserrat',sans-serif;font-weight:900;font-size:1.3rem;color:#111">
                <?= ['dashboard'=>'Dashboard','productos'=>'Mis productos','nuevo'=>'Publicar producto','ventas'=>'Mis ventas','saldo'=>'Saldo y retiros'][$seccion] ?? 'Panel' ?>
            </h1>
            <p style="font-size:.78rem;color:#9CA3AF;margin-top:2px">Hola, <?= e($_SESSION['usuario_nombres']) ?> · <?= date('d/m/Y H:i') ?></p>
        </div>
        <?php if ($seccion !== 'nuevo'): ?>
        <a href="?s=nuevo" class="btn-red">➕ Publicar producto</a>
        <?php endif; ?>
    </div>

    <?php if ($flash): ?>
    <div class="fade-up" style="background:<?= $flash['tipo']==='exito'?'#F0FDF4':'#FEF2F2' ?>;border:1px solid <?= $flash['tipo']==='exito'?'#BBF7D0':'#FECACA' ?>;border-radius:10px;padding:12px 16px;margin-bottom:16px;font-size:.83rem;font-weight:600;color:<?= $flash['tipo']==='exito'?'#166534':'#991B1B' ?>">
        <?= $flash['tipo']==='exito'?'✅':'❌' ?> <?= e($flash['mensaje']) ?>
    </div>
    <?php endif; ?>

    <?php if (!empty($errores)): ?>
    <div style="background:#FEF2F2;border:1px solid #FECACA;border-radius:10px;padding:12px 16px;margin-bottom:16px">
        <?php foreach ($errores as $err): ?>
        <p style="font-size:.83rem;color:#991B1B;font-weight:600">⚠️ <?= e($err) ?></p>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

<?php if ($seccion === 'dashboard'): ?>
    <!-- STATS -->
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:14px;margin-bottom:20px">
        <?php foreach ([
            ['💰 Total ventas',   'S/ '.number_format($totalVentas,2),      '#DC2626'],
            ['📦 Pedidos',        $totalPedidos.' pedidos',                  '#2563EB'],
            ['🛒 Productos',      $totalProductos.' activos',                '#059669'],
            ['💵 Saldo dispon.',  'S/ '.number_format($saldoDisponible,2),   '#7C3AED'],
        ] as [$lab,$val,$col]): ?>
        <div class="stat-card">
            <div style="font-size:.72rem;color:#9CA3AF;font-weight:700;margin-bottom:4px"><?= $lab ?></div>
            <div style="font-family:'Montserrat',sans-serif;font-weight:900;font-size:1.2rem;color:<?= $col ?>"><?= $val ?></div>
        </div>
        <?php endforeach; ?>
    </div>

    <!-- Últimos productos -->
    <div class="card-sec">
        <div class="sec-title">🛒 Mis productos recientes <a href="?s=productos" style="font-size:.75rem;color:#DC2626;font-weight:700">Ver todos →</a></div>
        <?php if (empty($misProductos)): ?>
        <div style="padding:30px;text-align:center">
            <p style="color:#9CA3AF;font-size:.85rem;margin-bottom:12px">Aún no tienes productos publicados.</p>
            <a href="?s=nuevo" class="btn-red">➕ Publicar mi primer producto</a>
        </div>
        <?php else: ?>
        <table class="tabla">
            <thead><tr><th>Producto</th><th>Precio</th><th>Stock</th><th>Categoría</th></tr></thead>
            <tbody>
            <?php foreach (array_slice($misProductos,0,5) as $p): ?>
            <tr>
                <td>
                    <div style="display:flex;align-items:center;gap:10px">
                        <img src="<?= e($p['imagen'] ?? 'https://placehold.co/40x40/F3F4F6/9CA3AF?text=?') ?>"
                             style="width:40px;height:40px;border-radius:8px;object-fit:cover;background:#F3F4F6">
                        <span style="font-weight:600;font-size:.82rem"><?= e($p['nombre']) ?></span>
                    </div>
                </td>
                <td style="font-family:'Montserrat',sans-serif;font-weight:800;color:#DC2626">S/ <?= number_format((float)$p['precio'],2) ?></td>
                <td><span style="background:<?= (int)$p['stock']===0?'#FEF2F2':'#ECFDF5' ?>;color:<?= (int)$p['stock']===0?'#DC2626':'#059669' ?>;font-size:.72rem;font-weight:700;padding:2px 8px;border-radius:10px"><?= (int)$p['stock']===0?'Agotado':(int)$p['stock'].' und.' ?></span></td>
                <td style="font-size:.78rem;color:#6B7280"><?= e($p['categoria'] ?? '—') ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>

    <!-- Últimas ventas -->
    <div class="card-sec">
        <div class="sec-title">📦 Ventas recientes <a href="?s=ventas" style="font-size:.75rem;color:#DC2626;font-weight:700">Ver todas →</a></div>
        <?php if (empty($misVentas)): ?>
        <p style="padding:20px;font-size:.83rem;color:#9CA3AF;text-align:center">Aún no tienes ventas. ¡Sigue publicando productos!</p>
        <?php else: ?>
        <table class="tabla">
            <thead><tr><th>Pedido</th><th>Producto</th><th>Cant.</th><th>Subtotal</th><th>Estado</th></tr></thead>
            <tbody>
            <?php foreach (array_slice($misVentas,0,5) as $v): ?>
            <tr>
                <td style="font-weight:700;color:#DC2626">#<?= $v['pedido_id'] ?></td>
                <td style="font-size:.8rem;font-weight:600"><?= e($v['producto_nombre']) ?></td>
                <td style="text-align:center"><?= $v['cantidad'] ?></td>
                <td style="font-family:'Montserrat',sans-serif;font-weight:800">S/ <?= number_format((float)$v['subtotal'],2) ?></td>
                <td><span style="font-size:.68rem;font-weight:700;padding:2px 8px;border-radius:12px;background:#EFF6FF;color:#2563EB"><?= ucfirst($v['estado_pedido']) ?></span></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>

<?php elseif ($seccion === 'productos'): ?>
    <div class="card-sec">
        <?php if (empty($misProductos)): ?>
        <div style="padding:50px;text-align:center">
            <div style="font-size:4rem;margin-bottom:12px">📦</div>
            <p style="font-family:'Montserrat',sans-serif;font-weight:800;font-size:1.1rem;color:#374151;margin-bottom:8px">No tienes productos aún</p>
            <p style="color:#9CA3AF;font-size:.85rem;margin-bottom:20px">¡Publica tu primer producto y empieza a vender!</p>
            <a href="?s=nuevo" class="btn-red">➕ Publicar producto</a>
        </div>
        <?php else: ?>
        <table class="tabla">
            <thead><tr><th>Producto</th><th>Categoría</th><th>Precio</th><th>Stock</th><th>Acciones</th></tr></thead>
            <tbody>
            <?php foreach ($misProductos as $p): ?>
            <tr>
                <td>
                    <div style="display:flex;align-items:center;gap:10px">
                        <img src="<?= e($p['imagen'] ?? 'https://placehold.co/48x48/F3F4F6/9CA3AF?text=?') ?>"
                             style="width:48px;height:48px;border-radius:8px;object-fit:cover;background:#F3F4F6;flex-shrink:0">
                        <div>
                            <div style="font-weight:600;font-size:.82rem"><?= e($p['nombre']) ?></div>
                            <div style="font-size:.72rem;color:#9CA3AF"><?= e(mb_substr($p['descripcion_corta'] ?? '',0,50)) ?>...</div>
                        </div>
                    </div>
                </td>
                <td style="font-size:.78rem;color:#6B7280"><?= e($p['categoria'] ?? '—') ?></td>
                <td>
                    <div style="font-family:'Montserrat',sans-serif;font-weight:800;color:#DC2626">S/ <?= number_format((float)$p['precio'],2) ?></div>
                    <?php if ($p['precio_oferta']): ?>
                    <div style="font-size:.7rem;color:#059669">Oferta: S/ <?= number_format((float)$p['precio_oferta'],2) ?></div>
                    <?php endif; ?>
                </td>
                <td><span style="background:<?= (int)$p['stock']===0?'#FEF2F2':'#ECFDF5' ?>;color:<?= (int)$p['stock']===0?'#DC2626':'#059669' ?>;font-size:.72rem;font-weight:700;padding:2px 8px;border-radius:10px"><?= (int)$p['stock']===0?'Agotado':(int)$p['stock'].' und.' ?></span></td>
                <td style="display:flex;gap:6px">
                    <a href="producto.php?id=<?= $p['id'] ?>&slug=<?= e($p['slug']) ?>" class="btn-sm-gray" target="_blank">👁 Ver</a>
                    <form method="POST" onsubmit="return confirm('¿Eliminar este producto?')">
                        <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
                        <input type="hidden" name="accion" value="eliminar_producto">
                        <input type="hidden" name="producto_id" value="<?= $p['id'] ?>">
                        <button type="submit" class="btn-sm-red">🗑 Eliminar</button>
                    </form>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>

<?php elseif ($seccion === 'nuevo'): ?>
    <div class="card-sec">
        <div class="sec-title">➕ Publicar nuevo producto</div>
        <form method="POST" enctype="multipart/form-data" style="padding:20px">
            <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
            <input type="hidden" name="accion" value="agregar_producto">

            <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-bottom:16px">
                <div style="grid-column:1/-1">
                    <label style="display:block;font-size:.82rem;font-weight:700;color:#374151;margin-bottom:5px">Nombre del producto *</label>
                    <input type="text" name="nombre" class="input" placeholder="Ej: Camiseta de algodón pima peruano" required>
                </div>
                <div style="grid-column:1/-1">
                    <label style="display:block;font-size:.82rem;font-weight:700;color:#374151;margin-bottom:5px">Descripción *</label>
                    <textarea name="descripcion" class="input" rows="4" style="resize:vertical"
                              placeholder="Describe tu producto: materiales, tallas, colores, beneficios..." required></textarea>
                </div>
                <div>
                    <label style="display:block;font-size:.82rem;font-weight:700;color:#374151;margin-bottom:5px">Precio (S/) *</label>
                    <input type="number" name="precio" class="input" placeholder="0.00" step="0.01" min="0.01" required>
                </div>
                <div>
                    <label style="display:block;font-size:.82rem;font-weight:700;color:#374151;margin-bottom:5px">Precio de oferta <span style="font-weight:400;color:#9CA3AF">(opcional)</span></label>
                    <input type="number" name="precio_oferta" class="input" placeholder="0.00" step="0.01" min="0">
                </div>
                <div>
                    <label style="display:block;font-size:.82rem;font-weight:700;color:#374151;margin-bottom:5px">Stock disponible *</label>
                    <input type="number" name="stock" class="input" placeholder="0" min="0" required>
                </div>
                <div>
                    <label style="display:block;font-size:.82rem;font-weight:700;color:#374151;margin-bottom:5px">Categoría *</label>
                    <select name="categoria_id" class="input" required>
                        <option value="">— Seleccionar categoría —</option>
                        <?php foreach ($categorias as $cat): ?>
                        <option value="<?= $cat['id'] ?>"><?= e($cat['nombre']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div style="grid-column:1/-1">
                    <label style="display:block;font-size:.82rem;font-weight:700;color:#374151;margin-bottom:5px">Origen / Procedencia <span style="font-weight:400;color:#9CA3AF">(opcional)</span></label>
                    <input type="text" name="origen" class="input" placeholder="Ej: Cusco, Arequipa, Lima...">
                </div>
            </div>

            <!-- Subir imágenes -->
            <div style="margin-bottom:20px">
                <label style="display:block;font-size:.82rem;font-weight:700;color:#374151;margin-bottom:8px">
                    📸 Fotos del producto <span style="font-weight:400;color:#9CA3AF">(máx. 5 · JPG/PNG/WEBP · 2MB c/u)</span>
                </label>
                <div class="upload-zone" id="upload-zone" onclick="document.getElementById('input-imgs').click()">
                    <div style="font-size:2rem;margin-bottom:6px">📁</div>
                    <p style="font-size:.85rem;font-weight:700;color:#374151">Haz clic o arrastra tus fotos aquí</p>
                    <p style="font-size:.73rem;color:#9CA3AF;margin-top:4px">La primera foto será la imagen principal</p>
                </div>
                <input type="file" id="input-imgs" name="imagenes[]" multiple
                       accept="image/jpeg,image/png,image/webp" style="display:none"
                       onchange="previsualizarImagenes(this)">
                <div class="preview-grid" id="preview-grid"></div>
            </div>

            <button type="submit" class="btn-red" style="width:100%;padding:14px;font-size:.95rem">
                🚀 Publicar producto
            </button>
        </form>
    </div>

<?php elseif ($seccion === 'ventas'): ?>
    <div class="card-sec">
        <div class="sec-title">📦 Todas mis ventas</div>
        <?php if (empty($misVentas)): ?>
        <p style="padding:30px;text-align:center;font-size:.85rem;color:#9CA3AF">Aún no tienes ventas. ¡Sigue publicando!</p>
        <?php else: ?>
        <table class="tabla">
            <thead><tr><th>Pedido</th><th>Producto</th><th>Cant.</th><th>P. Unit.</th><th>Subtotal</th><th>Estado</th><th>Fecha</th></tr></thead>
            <tbody>
            <?php foreach ($misVentas as $v): ?>
            <tr>
                <td style="font-weight:700;color:#DC2626">#<?= $v['pedido_id'] ?></td>
                <td style="font-size:.8rem;font-weight:600;max-width:160px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= e($v['producto_nombre']) ?></td>
                <td style="text-align:center;font-weight:700"><?= $v['cantidad'] ?></td>
                <td>S/ <?= number_format((float)$v['precio_unit'],2) ?></td>
                <td style="font-family:'Montserrat',sans-serif;font-weight:800;color:#DC2626">S/ <?= number_format((float)$v['subtotal'],2) ?></td>
                <td><span style="font-size:.68rem;font-weight:700;padding:2px 8px;border-radius:12px;background:#EFF6FF;color:#2563EB"><?= ucfirst($v['estado_pedido']) ?></span></td>
                <td style="font-size:.73rem;color:#9CA3AF"><?= date('d/m/Y',strtotime($v['created_at'])) ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>

<?php elseif ($seccion === 'saldo'): ?>
    <!-- Resumen de saldo -->
    <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:14px;margin-bottom:20px">
        <?php foreach ([
            ['💰 Total ganado',   'S/ '.number_format($totalVentas * 0.85, 2), '#059669', 'Tu 85% de las ventas'],
            ['📤 Total retirado', 'S/ '.number_format($totalRetirado, 2),       '#2563EB', 'Retiros procesados'],
            ['💵 Disponible',     'S/ '.number_format($saldoDisponible, 2),     '#DC2626', 'Listo para retirar'],
        ] as [$lab,$val,$col,$sub]): ?>
        <div class="stat-card">
            <div style="font-size:.72rem;color:#9CA3AF;font-weight:700;margin-bottom:2px"><?= $lab ?></div>
            <div style="font-family:'Montserrat',sans-serif;font-weight:900;font-size:1.2rem;color:<?= $col ?>"><?= $val ?></div>
            <div style="font-size:.7rem;color:#9CA3AF;margin-top:2px"><?= $sub ?></div>
        </div>
        <?php endforeach; ?>
    </div>

    <!-- Formulario de retiro -->
    <div class="card-sec" style="margin-bottom:16px">
        <div class="sec-title">💸 Solicitar retiro</div>
        <form method="POST" style="padding:20px;display:grid;grid-template-columns:1fr 1fr;gap:14px">
            <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">
            <input type="hidden" name="accion" value="solicitar_retiro">
            <div>
                <label style="display:block;font-size:.82rem;font-weight:700;color:#374151;margin-bottom:5px">Monto a retirar (S/) *</label>
                <input type="number" name="monto" class="input" placeholder="Mínimo S/ 50"
                       min="50" max="<?= $saldoDisponible ?>" step="0.01" required>
                <p style="font-size:.72rem;color:#9CA3AF;margin-top:4px">Disponible: <strong>S/ <?= number_format($saldoDisponible,2) ?></strong></p>
            </div>
            <div>
                <label style="display:block;font-size:.82rem;font-weight:700;color:#374151;margin-bottom:5px">Método *</label>
                <select name="metodo" class="input">
                    <option value="yape">📱 Yape</option>
                    <option value="plin">📱 Plin</option>
                    <option value="transferencia">🏦 Transferencia bancaria</option>
                </select>
            </div>
            <div style="grid-column:1/-1">
                <label style="display:block;font-size:.82rem;font-weight:700;color:#374151;margin-bottom:5px">Número de teléfono o cuenta *</label>
                <input type="text" name="numero_cuenta" class="input"
                       placeholder="Ej: 999 999 999 o número de cuenta bancaria" required>
            </div>
            <div style="grid-column:1/-1">
                <button type="submit" class="btn-red">💸 Solicitar retiro</button>
            </div>
        </form>
    </div>

    <!-- Historial de retiros -->
    <div class="card-sec">
        <div class="sec-title">📋 Historial de retiros</div>
        <?php if (empty($misRetiros)): ?>
        <p style="padding:20px;font-size:.83rem;color:#9CA3AF;text-align:center">No has solicitado retiros aún.</p>
        <?php else: ?>
        <table class="tabla">
            <thead><tr><th>Fecha</th><th>Monto</th><th>Método</th><th>Cuenta</th><th>Estado</th></tr></thead>
            <tbody>
            <?php foreach ($misRetiros as $r):
                $estCol = match($r['estado']) { 'procesado'=>'#059669', 'rechazado'=>'#DC2626', default=>'#D97706' };
                $estBg  = match($r['estado']) { 'procesado'=>'#ECFDF5', 'rechazado'=>'#FEF2F2', default=>'#FEF3C7' };
            ?>
            <tr>
                <td style="font-size:.78rem;color:#6B7280"><?= date('d/m/Y H:i',strtotime($r['created_at'])) ?></td>
                <td style="font-family:'Montserrat',sans-serif;font-weight:800;color:#DC2626">S/ <?= number_format((float)$r['monto'],2) ?></td>
                <td style="font-size:.8rem"><?= ucfirst($r['metodo']) ?></td>
                <td style="font-size:.78rem;color:#6B7280"><?= e($r['numero_cuenta']) ?></td>
                <td><span style="background:<?= $estBg ?>;color:<?= $estCol ?>;font-size:.68rem;font-weight:700;padding:2px 8px;border-radius:12px"><?= ucfirst($r['estado']) ?></span></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>
<?php endif; ?>

</main>

<script>
const MAX_IMGS = 5;
let archivos = [];

function previsualizarImagenes(input) {
    const nuevos = Array.from(input.files);
    const espacio = MAX_IMGS - archivos.length;
    archivos = [...archivos, ...nuevos.slice(0, espacio)];
    renderPreviews();
    input.value = '';
}

function renderPreviews() {
    const grid = document.getElementById('preview-grid');
    if (!grid) return;
    grid.innerHTML = '';
    archivos.forEach((file, i) => {
        const reader = new FileReader();
        reader.onload = e => {
            const div = document.createElement('div');
            div.className = 'preview-item';
            div.innerHTML = `<img src="${e.target.result}" alt="preview">
                <button type="button" class="del-img" onclick="eliminarImg(${i})">✕</button>`;
            grid.appendChild(div);
        };
        reader.readAsDataURL(file);
    });
    const dt = new DataTransfer();
    archivos.forEach(f => dt.items.add(f));
    const inp = document.getElementById('input-imgs');
    if (inp) inp.files = dt.files;
}

function eliminarImg(i) {
    archivos.splice(i, 1);
    renderPreviews();
}

const zone = document.getElementById('upload-zone');
if (zone) {
    zone.addEventListener('dragover', e => { e.preventDefault(); zone.style.borderColor='#DC2626'; });
    zone.addEventListener('dragleave', () => zone.style.borderColor='#E5E7EB');
    zone.addEventListener('drop', e => {
        e.preventDefault();
        zone.style.borderColor = '#E5E7EB';
        const files = Array.from(e.dataTransfer.files).filter(f => f.type.startsWith('image/'));
        const espacio = MAX_IMGS - archivos.length;
        archivos = [...archivos, ...files.slice(0, espacio)];
        renderPreviews();
    });
}
</script>
</body>
</html>