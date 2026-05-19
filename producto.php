<?php
declare(strict_types=1);
require_once __DIR__ . '/conexion.php';

$id   = (int)($_GET['id'] ?? 0);
$slug = trim(strip_tags($_GET['slug'] ?? ''));

if ($id <= 0) redirigir('index.php');

$prod = Database::fetchOne(
    'SELECT p.*,
            c.nombre AS cat_nombre, c.slug AS cat_slug,
            u.nombres AS vendedor_nombre, u.apellidos AS vendedor_apellidos,
            ROUND(((p.precio - COALESCE(p.precio_oferta,p.precio))/p.precio)*100) AS descuento_pct
     FROM productos p
     JOIN categorias c ON c.id=p.categoria_id
     JOIN usuarios u   ON u.id=p.vendedor_id
     WHERE p.id=? AND p.estado="activo" LIMIT 1',
    [$id]
);
if (!$prod) { flashMensaje('error','Producto no encontrado.'); redirigir('index.php'); }

// Imágenes
$imagenes = Database::fetchAll('SELECT url,alt_text,es_principal FROM producto_imagenes WHERE producto_id=? ORDER BY orden', [$id]);if (empty($imagenes)) {
    $imagenes = [['url'=>'https://placehold.co/600x600/F3F4F6/9CA3AF?text=Sin+imagen','alt_text'=>$prod['nombre'],'es_principal'=>1]];
}

// Reseñas aprobadas
$resenas = Database::fetchAll(
    'SELECT r.*,u.nombres,u.apellidos FROM resenas r JOIN usuarios u ON u.id=r.usuario_id
     WHERE r.producto_id=? AND r.estado="aprobada" ORDER BY r.created_at DESC LIMIT 10',
    [$id]
);

// Productos relacionados
$relacionados = Database::fetchAll(
    'SELECT p.id,p.nombre,p.slug,COALESCE(p.precio_oferta,p.precio) AS precio,pi.url AS imagen
     FROM productos p
     LEFT JOIN producto_imagenes pi ON pi.producto_id=p.id AND pi.es_principal=1
     WHERE p.categoria_id=? AND p.id!=? AND p.estado="activo"
     ORDER BY p.destacado DESC LIMIT 4',
    [$prod['categoria_id'], $id]
);

$precioFinal = (float)($prod['precio_oferta'] ?? $prod['precio']);
$tieneOferta = $prod['precio_oferta'] !== null;
$descuento   = (int)($prod['descuento_pct'] ?? 0);
$agotado     = (int)$prod['stock'] === 0;
$imgPrincipal = $imagenes[0]['url'];
$carritoCount = cantidadCarrito();
?>
<!DOCTYPE html>
<html lang="es-PE">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= e($prod['nombre']) ?> | Perú Market</title>
<meta name="description" content="<?= e($prod['descripcion_corta'] ?? '') ?>">
<link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;600;700;900&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
<script src="https://cdn.tailwindcss.com"></script>
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:'Inter',sans-serif;background:#F5F5F5;color:#1F2937}
a{text-decoration:none}
.topbar{background:linear-gradient(135deg,#B91C1C,#DC2626,#B91C1C);padding:7px 20px;display:flex;justify-content:space-between;align-items:center}
.btn-login{display:inline-flex;align-items:center;gap:6px;padding:7px 16px;border-radius:8px;font-size:.75rem;font-weight:700;border:2px solid rgba(255,255,255,.55);color:white;background:transparent;font-family:'Montserrat',sans-serif;transition:all .2s}
.btn-login:hover{border-color:white;background:rgba(255,255,255,.15)}
.btn-register{display:inline-flex;align-items:center;gap:6px;padding:7px 16px;border-radius:8px;font-size:.75rem;font-weight:700;border:2px solid white;color:#DC2626;background:white;font-family:'Montserrat',sans-serif;transition:all .2s}
.btn-register:hover{background:#FFF5F5;box-shadow:0 4px 14px rgba(0,0,0,.18);transform:translateY(-1px)}
.btn-user{display:inline-flex;align-items:center;gap:6px;padding:7px 14px;border-radius:8px;font-size:.75rem;font-weight:700;border:2px solid rgba(255,255,255,.4);color:white;background:rgba(255,255,255,.12);font-family:'Montserrat',sans-serif;transition:all .2s}
.btn-user:hover{background:rgba(255,255,255,.25)}
.main-nav{background:white;box-shadow:0 2px 16px rgba(0,0,0,.09);position:sticky;top:0;z-index:50;padding:12px 20px}
.logo-box{background:#DC2626;color:white;font-family:'Montserrat',sans-serif;font-weight:900;font-size:.95rem;padding:7px 11px;border-radius:10px;box-shadow:0 3px 10px rgba(220,38,38,.4)}
.cart-link{display:flex;align-items:center;gap:10px;background:white;border:2px solid #E5E7EB;border-radius:12px;padding:9px 16px;transition:all .2s;position:relative}
.cart-link:hover{border-color:#DC2626;box-shadow:0 4px 14px rgba(220,38,38,.15);transform:translateY(-1px)}
.cart-badge{position:absolute;top:-8px;right:-8px;background:#DC2626;color:white;font-size:.6rem;font-weight:900;min-width:20px;height:20px;border-radius:50%;display:flex;align-items:center;justify-content:center;border:2px solid white;font-family:'Montserrat',sans-serif}
/* Galería */
.thumb{width:68px;height:68px;border-radius:8px;object-fit:cover;border:2px solid transparent;cursor:pointer;transition:all .2s;background:#F3F4F6}
.thumb.activo,.thumb:hover{border-color:#DC2626;box-shadow:0 2px 8px rgba(220,38,38,.25)}
/* Botones acción */
.add-btn{display:flex;align-items:center;justify-content:center;gap:8px;width:100%;
         background:#DC2626;color:white;border:none;border-radius:12px;padding:14px;
         font-size:.92rem;font-weight:800;cursor:pointer;transition:all .2s;font-family:'Montserrat',sans-serif}
.add-btn:hover:not(:disabled){background:#B91C1C;box-shadow:0 6px 20px rgba(220,38,38,.35);transform:translateY(-1px)}
.add-btn:disabled{background:#E5E7EB;color:#9CA3AF;cursor:not-allowed;transform:none}
.wish-btn{display:flex;align-items:center;justify-content:center;gap:8px;width:100%;
          background:white;color:#DC2626;border:2px solid #DC2626;border-radius:12px;padding:13px;
          font-size:.88rem;font-weight:700;cursor:pointer;transition:all .2s;font-family:'Montserrat',sans-serif}
.wish-btn:hover{background:#FEF2F2}
/* Reseñas */
.stars-full{color:#F59E0B;font-size:1rem;letter-spacing:2px}
.resena-card{background:white;border-radius:12px;padding:16px;box-shadow:0 1px 4px rgba(0,0,0,.06)}
/* Relacionados */
.rel-card{background:white;border-radius:12px;overflow:hidden;box-shadow:0 2px 8px rgba(0,0,0,.06);transition:all .25s}
.rel-card:hover{box-shadow:0 8px 24px rgba(0,0,0,.12);transform:translateY(-3px)}
/* Tabs */
.tab-btn{padding:10px 20px;border-bottom:2px solid transparent;font-size:.85rem;font-weight:700;color:#6B7280;cursor:pointer;transition:all .2s;font-family:'Montserrat',sans-serif;background:none;border-top:none;border-left:none;border-right:none}
.tab-btn.activo{color:#DC2626;border-bottom-color:#DC2626}
.tab-pane{display:none}.tab-pane.activo{display:block}
#toast{position:fixed;bottom:24px;right:24px;z-index:9999;background:#111827;color:white;padding:13px 20px;border-radius:14px;box-shadow:0 8px 30px rgba(0,0,0,.25);display:flex;align-items:center;gap:10px;font-size:.85rem;transition:all .3s;transform:translateY(80px);opacity:0;pointer-events:none}
#toast.show{transform:translateY(0);opacity:1}
@keyframes fadeUp{from{opacity:0;transform:translateY(12px)}to{opacity:1;transform:translateY(0)}}
.fade-up{animation:fadeUp .35s ease forwards}
</style>
</head>
<body>

<!-- TOP BAR -->
<div class="topbar">
    <span style="font-size:.72rem;color:rgba(255,255,255,.9)">🇵🇪 Perú Market · Envíos a todo el Perú · 🔒 Pagos seguros</span>
    <div style="display:flex;gap:8px">
        <?php if (estaLogueado()): ?>
            <a href="mis-pedidos.php" class="btn-user">📦 Mis pedidos</a>
            <a href="perfil.php" class="btn-user">👤 <?= e(explode(' ',$_SESSION['usuario_nombres']??'')[0]) ?></a>
            <a href="logout.php" class="btn-login">Salir</a>
        <?php else: ?>
            <a href="login.php" class="btn-login">👤 Iniciar sesión</a>
            <a href="registro.php" class="btn-register">✨ Crear cuenta</a>
        <?php endif; ?>
    </div>
</div>

<!-- NAVBAR -->
<div class="main-nav">
    <div style="max-width:1280px;margin:0 auto;display:flex;align-items:center;justify-content:space-between;gap:16px">
        <a href="index.php" style="display:flex;align-items:center;gap:10px;flex-shrink:0">
            <span class="logo-box">PM</span>
            <div class="hidden sm:block">
                <div style="font-family:'Montserrat',sans-serif;font-weight:900;font-size:1.1rem;line-height:1">
                    <span style="color:#DC2626">Perú</span><span style="color:#111827">Market</span>
                </div>
                <div style="font-size:.62rem;color:#9CA3AF">El mercado del Perú 🇵🇪</div>
            </div>
        </a>
        <!-- Mini buscador -->
        <form action="index.php" method="GET" style="flex:1;max-width:500px;position:relative">
            <input type="search" name="q" placeholder="Buscar productos..."
                   style="width:100%;border:2px solid #E5E7EB;border-radius:10px;padding:10px 100px 10px 16px;font-size:.85rem;transition:all .2s"
                   onfocus="this.style.borderColor='#DC2626'" onblur="this.style.borderColor='#E5E7EB'">
            <button type="submit" style="position:absolute;right:4px;top:50%;transform:translateY(-50%);background:#DC2626;color:white;border:none;border-radius:7px;padding:7px 14px;font-size:.78rem;font-weight:700;cursor:pointer;font-family:'Montserrat',sans-serif">🔍 Buscar</button>
        </form>
        <a href="carrito.php" class="cart-link" style="flex-shrink:0">
            <span style="font-size:1.3rem">🛒</span>
            <div class="hidden sm:block">
                <div style="font-size:.62rem;color:#9CA3AF;font-family:'Montserrat',sans-serif">Mi carrito</div>
                <div style="font-size:.8rem;font-weight:700;color:#111827;font-family:'Montserrat',sans-serif">Ver productos</div>
            </div>
            <?php if ($carritoCount>0): ?><span class="cart-badge"><?= $carritoCount>9?'9+':$carritoCount ?></span><?php endif; ?>
        </a>
    </div>
</div>

<!-- Breadcrumb -->
<div style="max-width:1280px;margin:12px auto;padding:0 20px">
    <nav style="font-size:.78rem;color:#9CA3AF;display:flex;align-items:center;gap:6px;flex-wrap:wrap">
        <a href="index.php" style="color:#9CA3AF;transition:color .2s" onmouseover="this.style.color='#DC2626'" onmouseout="this.style.color='#9CA3AF'">Inicio</a>
        <span>›</span>
        <a href="index.php?cat=<?= e($prod['cat_slug']) ?>" style="color:#9CA3AF;transition:color .2s" onmouseover="this.style.color='#DC2626'" onmouseout="this.style.color='#9CA3AF'"><?= e($prod['cat_nombre']) ?></a>
        <span>›</span>
        <span style="color:#4B5563;font-weight:600"><?= e(mb_strimwidth($prod['nombre'],0,50,'…')) ?></span>
    </nav>
</div>

<main style="max-width:1280px;margin:0 auto;padding:0 20px 60px">

<!-- ══════ PRODUCTO PRINCIPAL ══════ -->
<div style="display:grid;grid-template-columns:1fr 1fr;gap:28px;align-items:start" class="fade-up">

    <!-- Galería -->
    <div>
        <!-- Imagen principal -->
        <div style="background:white;border-radius:16px;overflow:hidden;box-shadow:0 2px 12px rgba(0,0,0,.08);
                    position:relative;aspect-ratio:1;margin-bottom:10px">
            <img id="img-principal" src="<?= e($imgPrincipal) ?>" alt="<?= e($prod['nombre']) ?>"
                 style="width:100%;height:100%;object-fit:cover;transition:opacity .3s">
            <?php if ($tieneOferta && $descuento>0): ?>
            <div style="position:absolute;top:12px;left:12px;background:#DC2626;color:white;
                        font-family:'Montserrat',sans-serif;font-weight:900;font-size:.75rem;
                        padding:4px 10px;border-radius:6px">-<?= $descuento ?>% OFF</div>
            <?php endif; ?>
            <?php if ($agotado): ?>
            <div style="position:absolute;inset:0;background:rgba(0,0,0,.5);display:flex;align-items:center;justify-content:center">
                <span style="color:white;font-family:'Montserrat',sans-serif;font-weight:900;font-size:1.2rem">AGOTADO</span>
            </div>
            <?php endif; ?>
        </div>
        <!-- Thumbnails -->
        <?php if (count($imagenes)>1): ?>
        <div style="display:flex;gap:8px;overflow-x:auto;padding-bottom:4px">
            <?php foreach ($imagenes as $i=>$img): ?>
            <img src="<?= e($img['url']) ?>" alt="<?= e($img['alt_text']??'') ?>"
                 class="thumb <?= $i===0?'activo':'' ?>"
                 onclick="cambiarImg(this,'<?= e($img['url']) ?>')">
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>

    <!-- Info producto -->
    <div style="position:sticky;top:80px">
        <a href="index.php?cat=<?= e($prod['cat_slug']) ?>"
           style="font-size:.72rem;font-weight:700;color:#DC2626;text-transform:uppercase;letter-spacing:.06em">
            <?= e($prod['cat_nombre']) ?>
        </a>
        <h1 style="font-family:'Montserrat',sans-serif;font-weight:900;font-size:1.5rem;color:#111;
                   margin-top:6px;line-height:1.3">
            <?= e($prod['nombre']) ?>
        </h1>

        <!-- Estrellas y reseñas -->
        <div style="display:flex;align-items:center;gap:10px;margin:10px 0">
            <span class="stars-full">
                <?php $c=(float)$prod['calificacion']; for($i=1;$i<=5;$i++) echo $c>=$i?'★':($c>=$i-.5?'✩':'☆'); ?>
            </span>
            <span style="font-size:.82rem;color:#9CA3AF"><?= number_format((float)$prod['calificacion'],1) ?>/5</span>
            <span style="color:#E5E7EB">|</span>
            <a href="#resenas" style="font-size:.82rem;color:#DC2626"><?= (int)$prod['total_resenas'] ?> reseñas</a>
            <span style="color:#E5E7EB">|</span>
            <span style="font-size:.82rem;color:#9CA3AF"><?= number_format((int)$prod['total_vendidos']) ?> vendidos</span>
        </div>

        <!-- Precio -->
        <div style="background:#FFF5F5;border-radius:12px;padding:14px 16px;margin:14px 0">
            <div style="display:flex;align-items:baseline;gap:12px">
                <span style="font-family:'Montserrat',sans-serif;font-weight:900;font-size:2rem;color:#DC2626">
                    S/ <?= number_format($precioFinal,2) ?>
                </span>
                <?php if ($tieneOferta): ?>
                <span style="font-size:1rem;color:#9CA3AF;text-decoration:line-through">S/ <?= number_format((float)$prod['precio'],2) ?></span>
                <span style="background:#DC2626;color:white;font-size:.72rem;font-weight:800;padding:2px 8px;border-radius:5px">-<?= $descuento ?>%</span>
                <?php endif; ?>
            </div>
            <?php if ($tieneOferta): ?>
            <p style="font-size:.78rem;color:#059669;font-weight:600;margin-top:4px">
                ✅ Ahorras S/ <?= number_format((float)$prod['precio']-$precioFinal,2) ?>
            </p>
            <?php endif; ?>
        </div>

        <!-- Descripción corta -->
        <?php if ($prod['descripcion_corta']): ?>
        <p style="font-size:.88rem;color:#4B5563;line-height:1.6;margin-bottom:14px"><?= e($prod['descripcion_corta']) ?></p>
        <?php endif; ?>

        <!-- Detalles rápidos -->
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-bottom:16px">
            <?php $detalles = [
                ['📍','Origen',$prod['origen']??'Perú'],
                ['📦','Stock',$agotado?'Agotado':(int)$prod['stock'].' disponibles'],
                ['🏷️','SKU',$prod['sku']??'N/A'],
                ['👤','Vendedor',e($prod['vendedor_nombre'].' '.$prod['vendedor_apellidos'])],
            ]; foreach($detalles as [$ico,$lab,$val]): ?>
            <div style="background:#F9FAFB;border-radius:8px;padding:8px 12px;display:flex;gap:6px;align-items:center">
                <span style="font-size:1rem"><?= $ico ?></span>
                <div>
                    <div style="font-size:.68rem;color:#9CA3AF;font-weight:600"><?= $lab ?></div>
                    <div style="font-size:.8rem;color:#1F2937;font-weight:600"><?= $val ?></div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <!-- Cantidad -->
        <div style="display:flex;align-items:center;gap:12px;margin-bottom:14px">
            <span style="font-size:.85rem;font-weight:600;color:#374151">Cantidad:</span>
            <div style="display:flex;align-items:center;gap:6px;border:1.5px solid #E5E7EB;border-radius:10px;padding:4px">
                <button onclick="qtyDelta(-1)" style="width:32px;height:32px;border:none;background:none;cursor:pointer;font-size:1.1rem;font-weight:700;border-radius:7px;transition:all .15s"
                        onmouseover="this.style.background='#DC2626';this.style.color='white'"
                        onmouseout="this.style.background='none';this.style.color='inherit'">−</button>
                <span id="qty" style="min-width:32px;text-align:center;font-weight:800;font-size:.95rem;font-family:'Montserrat',sans-serif">1</span>
                <button onclick="qtyDelta(1)" style="width:32px;height:32px;border:none;background:none;cursor:pointer;font-size:1.1rem;font-weight:700;border-radius:7px;transition:all .15s"
                        onmouseover="this.style.background='#DC2626';this.style.color='white'"
                        onmouseout="this.style.background='none';this.style.color='inherit'">+</button>
            </div>
            <span style="font-size:.78rem;color:#9CA3AF"><?= $agotado?'Sin stock':((int)$prod['stock'].' disponibles') ?></span>
        </div>

        <!-- Botones -->
        <div style="display:flex;flex-direction:column;gap:10px">
            <button class="add-btn" id="add-btn" onclick="agregarCarrito(<?= $prod['id'] ?>)" <?= $agotado?'disabled':'' ?>>
                🛒 Agregar al carrito
            </button>
            <button class="wish-btn" id="wish-btn" onclick="toggleFav(<?= $prod['id'] ?>)">
                ♡ Agregar a favoritos
            </button>
        </div>

        <!-- Garantías -->
        <div style="margin-top:16px;padding:14px;background:#F0FDF4;border-radius:10px;
                    display:flex;flex-direction:column;gap:6px">
            <?php foreach(['🔒 Pago 100% seguro','🔄 Devolución en 7 días','📦 Envío a todo el Perú','📱 Yape y Plin aceptados'] as $g): ?>
            <span style="font-size:.78rem;color:#166534;display:flex;align-items:center;gap:6px"><?= $g ?></span>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<!-- ══════ TABS: Descripción / Reseñas ══════ -->
<div style="margin-top:36px;background:white;border-radius:16px;box-shadow:0 2px 10px rgba(0,0,0,.07)" class="fade-up" id="resenas">
    <div style="display:flex;border-bottom:1px solid #F3F4F6;padding:0 20px">
        <button class="tab-btn activo" onclick="cambiarTab('desc',this)">📋 Descripción</button>
        <button class="tab-btn" onclick="cambiarTab('resenas',this)">⭐ Reseñas (<?= count($resenas) ?>)</button>
        <button class="tab-btn" onclick="cambiarTab('envio',this)">📦 Envío & Devoluciones</button>
    </div>
    <div style="padding:24px 20px">
        <!-- Descripción -->
        <div id="tab-desc" class="tab-pane activo">
            <div style="font-size:.9rem;color:#374151;line-height:1.8;max-width:700px">
                <?= nl2br(e($prod['descripcion'])) ?>
            </div>
        </div>
        <!-- Reseñas -->
        <div id="tab-resenas" class="tab-pane">
            <?php if (empty($resenas)): ?>
            <p style="color:#9CA3AF;font-size:.88rem;text-align:center;padding:20px">Aún no hay reseñas para este producto.</p>
            <?php else: ?>
            <div style="display:grid;gap:12px;max-width:700px">
                <?php foreach ($resenas as $r): ?>
                <div class="resena-card">
                    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px">
                        <div>
                            <span style="font-weight:700;font-size:.85rem"><?= e($r['nombres'].' '.$r['apellidos']) ?></span>
                            <span style="color:#F59E0B;margin-left:8px"><?php for($i=1;$i<=5;$i++) echo $i<=(int)$r['calificacion']?'★':'☆'; ?></span>
                        </div>
                        <span style="font-size:.72rem;color:#9CA3AF"><?= date('d/m/Y',strtotime($r['created_at'])) ?></span>
                    </div>
                    <?php if ($r['titulo']): ?><p style="font-weight:600;font-size:.85rem;margin-bottom:4px"><?= e($r['titulo']) ?></p><?php endif; ?>
                    <?php if ($r['comentario']): ?><p style="font-size:.83rem;color:#4B5563;line-height:1.6"><?= e($r['comentario']) ?></p><?php endif; ?>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>
        <!-- Envío -->
        <div id="tab-envio" class="tab-pane">
            <div style="max-width:700px;font-size:.88rem;color:#374151;line-height:1.8">
                <h3 style="font-family:'Montserrat',sans-serif;font-weight:800;margin-bottom:10px">📦 Información de envío</h3>
                <p>• Envíos a todo el Perú vía Olva Courier, Shalom o GHL Logística.</p>
                <p>• Lima Metropolitana: 1-2 días hábiles (S/ 8.00 - S/ 15.00)</p>
                <p>• Provincias: 3-7 días hábiles (S/ 15.00 - S/ 30.00)</p>
                <p>• Envío gratuito en pedidos mayores a S/ 300</p>
                <h3 style="font-family:'Montserrat',sans-serif;font-weight:800;margin:16px 0 10px">🔄 Política de devoluciones</h3>
                <p>• Tienes 7 días calendario desde la recepción para solicitar devolución.</p>
                <p>• El producto debe estar en su estado original, sin uso.</p>
                <p>• Escríbenos a devoluciones@perumarket.pe o WhatsApp: +51 900 000 000</p>
            </div>
        </div>
    </div>
</div>

<!-- ══════ PRODUCTOS RELACIONADOS ══════ -->
<?php if (!empty($relacionados)): ?>
<div style="margin-top:36px" class="fade-up">
    <h2 style="font-family:'Montserrat',sans-serif;font-weight:900;font-size:1.1rem;color:#111;margin-bottom:16px">
        También te puede interesar 🛍️
    </h2>
    <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(180px,1fr));gap:14px">
        <?php foreach ($relacionados as $rel): ?>
        <a href="producto.php?id=<?= $rel['id'] ?>&slug=<?= e($rel['slug']) ?>" class="rel-card">
            <img src="<?= e($rel['imagen']??'https://placehold.co/200x200/F3F4F6/9CA3AF?text=?') ?>"
                 style="width:100%;aspect-ratio:1;object-fit:cover" alt="<?= e($rel['nombre']) ?>">
            <div style="padding:10px 12px">
                <p style="font-size:.8rem;font-weight:600;color:#1F2937;overflow:hidden;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical"><?= e($rel['nombre']) ?></p>
                <p style="font-family:'Montserrat',sans-serif;font-weight:900;color:#DC2626;font-size:.9rem;margin-top:5px">S/ <?= number_format((float)$rel['precio'],2) ?></p>
            </div>
        </a>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>
</main>

<footer style="background:#111827;color:#9CA3AF;text-align:center;padding:16px;font-size:.75rem;margin-top:60px">
    © <?= date('Y') ?> Perú Market S.A.C. · RUC: 20123456789 · Lima, Perú 🇵🇪
</footer>

<div id="toast"><span id="t-ico">✅</span><span id="t-msg"></span></div>

<script>
const CSRF='<?= csrfToken() ?>';
const MAX_STOCK=<?= (int)$prod['stock'] ?>;
let qty=1;

function showToast(msg,ico='✅'){
    document.getElementById('t-msg').textContent=msg;
    document.getElementById('t-ico').textContent=ico;
    const t=document.getElementById('toast');
    t.classList.add('show');
    clearTimeout(window._tt);
    window._tt=setTimeout(()=>t.classList.remove('show'),3000);
}

function qtyDelta(d){
    qty=Math.min(MAX_STOCK,Math.max(1,qty+d));
    document.getElementById('qty').textContent=qty;
}

async function agregarCarrito(id){
    const btn=document.getElementById('add-btn');
    const orig=btn.innerHTML;
    btn.disabled=true; btn.innerHTML='⏳ Agregando...';
    try{
        const r=await fetch('api/carrito.php',{method:'POST',headers:{'Content-Type':'application/json'},
            body:JSON.stringify({accion:'agregar',producto_id:id,cantidad:qty,csrf_token:CSRF})});
        const d=await r.json();
        if(d.exito){
            btn.innerHTML='✅ ¡Agregado!';
            btn.style.background='#059669';
            showToast(`${qty} producto(s) agregado(s) al carrito 🛒`);
            let badge=document.querySelector('.cart-badge');
            const cnt=d.carrito_count;
            if(badge){badge.textContent=cnt>9?'9+':cnt;}
            setTimeout(()=>{btn.innerHTML=orig;btn.style.background='';btn.disabled=false;},2500);
        } else { showToast(d.mensaje||'Error','❌'); btn.innerHTML=orig; btn.disabled=false; }
    } catch(e){ showToast('Error de conexión','❌'); btn.innerHTML=orig; btn.disabled=false; }
}

function toggleFav(id){
    const btn=document.getElementById('wish-btn');
    const favs=JSON.parse(localStorage.getItem('pm_favs')||'[]');
    const idx=favs.indexOf(String(id));
    if(idx===-1){favs.push(String(id));btn.innerHTML='♥ En favoritos';btn.style.background='#FEF2F2';showToast('Agregado a favoritos ♥');}
    else{favs.splice(idx,1);btn.innerHTML='♡ Agregar a favoritos';btn.style.background='';showToast('Eliminado de favoritos');}
    localStorage.setItem('pm_favs',JSON.stringify(favs));
}

function cambiarImg(el,url){
    document.getElementById('img-principal').style.opacity='.3';
    setTimeout(()=>{document.getElementById('img-principal').src=url;document.getElementById('img-principal').style.opacity='1';},200);
    document.querySelectorAll('.thumb').forEach(t=>t.classList.remove('activo'));
    el.classList.add('activo');
}

function cambiarTab(tab,btn){
    document.querySelectorAll('.tab-pane').forEach(p=>p.classList.remove('activo'));
    document.querySelectorAll('.tab-btn').forEach(b=>b.classList.remove('activo'));
    document.getElementById('tab-'+tab).classList.add('activo');
    btn.classList.add('activo');
}

// Inicializar favorito
(()=>{
    const favs=JSON.parse(localStorage.getItem('pm_favs')||'[]');
    const btn=document.getElementById('wish-btn');
    if(btn&&favs.includes('<?= $prod['id'] ?>')){
        btn.innerHTML='♥ En favoritos'; btn.style.background='#FEF2F2';
    }
})();
</script>
</body>
</html>