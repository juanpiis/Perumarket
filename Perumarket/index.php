<?php
/**
 * ============================================================
 *  PERU-MARKET | index.php
 *  Página principal con buscador, banners y catálogo
 * ============================================================
 */

declare(strict_types=1);
require_once __DIR__ . '/conexion.php';

// ── Parámetros GET (ya saneados) ──────────────────────────────
$busqueda   = trim(strip_tags($_GET['q']   ?? ''));
$categoriaSlug = trim(strip_tags($_GET['cat'] ?? ''));
$orden      = in_array($_GET['orden'] ?? '', ['precio_asc','precio_desc','nuevos','populares'])
              ? $_GET['orden'] : 'populares';
$pagina     = max(1, (int)($_GET['p'] ?? 1));
$porPagina  = 12;
$offset     = ($pagina - 1) * $porPagina;

// ── Mensaje flash ─────────────────────────────────────────────
$flash = obtenerFlash();

// ── Categorías para menú ──────────────────────────────────────
$categorias = Database::fetchAll(
    'SELECT id, nombre, slug, icono FROM categorias WHERE padre_id IS NULL AND activo = 1 ORDER BY orden'
);

// ── Banners ───────────────────────────────────────────────────
$banners = Database::fetchAll(
    'SELECT * FROM banners WHERE activo = 1 ORDER BY orden LIMIT 3'
);

// ── Consulta de productos ─────────────────────────────────────
$condiciones = ['p.estado = "activo"'];
$params      = [];

if ($busqueda !== '') {
    $condiciones[] = 'MATCH(p.nombre, p.descripcion, p.descripcion_corta, p.origen)
                      AGAINST (:busqueda IN BOOLEAN MODE)';
    $params[':busqueda'] = $busqueda . '*';
}

if ($categoriaSlug !== '') {
    $condiciones[] = '(c.slug = :cat_slug OR c_padre.slug = :cat_slug2)';
    $params[':cat_slug']  = $categoriaSlug;
    $params[':cat_slug2'] = $categoriaSlug;
}

$where = 'WHERE ' . implode(' AND ', $condiciones);

$ordenSQL = match($orden) {
    'precio_asc'  => 'COALESCE(p.precio_oferta, p.precio) ASC',
    'precio_desc' => 'COALESCE(p.precio_oferta, p.precio) DESC',
    'nuevos'      => 'p.created_at DESC',
    default       => 'p.destacado DESC, p.total_vendidos DESC',
};

// Conteo total
$sqlCount = "
    SELECT COUNT(*) AS total
    FROM productos p
    JOIN categorias c ON c.id = p.categoria_id
    LEFT JOIN categorias c_padre ON c_padre.id = c.padre_id
    $where
";
$stmtCount = db()->prepare($sqlCount);
$stmtCount->execute($params);
$totalProductos = (int)($stmtCount->fetch()['total'] ?? 0);
$totalPaginas   = (int)ceil($totalProductos / $porPagina);

// Productos de la página actual
$sqlProductos = "
    SELECT
        p.id, p.nombre, p.slug, p.descripcion_corta,
        p.precio, p.precio_oferta, p.stock,
        p.calificacion, p.total_resenas, p.total_vendidos,
        p.destacado, p.origen,
        ROUND(((p.precio - COALESCE(p.precio_oferta, p.precio)) / p.precio) * 100) AS descuento_pct,
        c.nombre  AS categoria_nombre,
        c.slug    AS categoria_slug,
        pi.url    AS imagen_url,
        pi.alt_text
    FROM productos p
    JOIN categorias c  ON c.id  = p.categoria_id
    LEFT JOIN categorias c_padre ON c_padre.id = c.padre_id
    LEFT JOIN producto_imagenes pi ON pi.producto_id = p.id AND pi.es_principal = 1
    $where
    ORDER BY $ordenSQL
    LIMIT :limit OFFSET :offset
";

$stmtProd = db()->prepare($sqlProductos);
foreach ($params as $k => $v) { $stmtProd->bindValue($k, $v); }
$stmtProd->bindValue(':limit',  $porPagina, PDO::PARAM_INT);
$stmtProd->bindValue(':offset', $offset,    PDO::PARAM_INT);
$stmtProd->execute();
$productos = $stmtProd->fetchAll();

// Categoría activa (para título)
$categoriaActiva = null;
if ($categoriaSlug) {
    $categoriaActiva = Database::fetchOne(
        'SELECT nombre FROM categorias WHERE slug = ? LIMIT 1',
        [$categoriaSlug]
    );
}

$tituloSeccion = $busqueda
    ? 'Resultados para: "' . e($busqueda) . '"'
    : ($categoriaActiva ? e($categoriaActiva['nombre']) : 'Lo más popular');
?>
<!DOCTYPE html>
<html lang="es-PE">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($tituloSeccion) ?> | Perú Market</title>
    <meta name="description" content="Marketplace peruano: artesanías, gastronomía y tecnología con envío a todo el Perú.">

    <!-- Tailwind CSS CDN -->
    <script src="https://cdn.tailwindcss.com"></script>
    <!-- Heroicons -->
    <script src="https://unpkg.com/heroicons@2.1.3/dist/heroicons.min.js" defer></script>

    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        rojo:     { DEFAULT: '#DC2626', hover: '#B91C1C', light: '#FEE2E2', dark: '#991B1B' },
                        dorado:   { DEFAULT: '#D97706', light: '#FEF3C7' },
                        gris:     { nav: '#1F2937', fondo: '#F3F4F6', borde: '#E5E7EB' },
                    },
                    fontFamily: {
                        sans: ['system-ui', '-apple-system', 'BlinkMacSystemFont', 'Segoe UI', 'sans-serif'],
                    },
                    boxShadow: {
                        'card': '0 1px 3px rgba(0,0,0,.08), 0 1px 2px rgba(0,0,0,.06)',
                        'card-hover': '0 10px 25px rgba(0,0,0,.12)',
                    }
                }
            }
        }
    </script>

    <style>
        /* ── Estilos personalizados ── */
        .estrella { color: #F59E0B; font-size: 0.85rem; }
        .btn-carrito { transition: all .2s ease; }
        .btn-carrito:hover { transform: scale(1.03); }

        /* Skeleton loader */
        @keyframes shimmer {
            0%   { background-position: -200% 0; }
            100% { background-position:  200% 0; }
        }
        .skeleton {
            background: linear-gradient(90deg, #f0f0f0 25%, #e0e0e0 50%, #f0f0f0 75%);
            background-size: 200% 100%;
            animation: shimmer 1.5s infinite;
            border-radius: 4px;
        }

        /* Banner slider */
        #banner-slider .slide { display: none; }
        #banner-slider .slide.activo { display: block; }

        /* Navbar mega-menu */
        .mega-menu { display: none; }
        .nav-item:hover .mega-menu { display: block; }

        /* Badge oferta */
        .badge-oferta {
            background: #DC2626;
            color: white;
            font-size: .6rem;
            font-weight: 700;
            padding: 2px 5px;
            border-radius: 3px;
            letter-spacing: .04em;
        }

        /* Paginación */
        .pag-btn { min-width: 2rem; height: 2rem; display: inline-flex;
                   align-items: center; justify-content: center; border-radius: 4px; }
        .pag-btn.activo { background:#DC2626; color:white; font-weight:600; }
        .pag-btn:not(.activo):hover { background:#F3F4F6; }

        /* Toast */
        #toast { transform: translateY(100px); opacity: 0;
                 transition: all .3s ease; pointer-events:none; }
        #toast.show { transform: translateY(0); opacity: 1; pointer-events:all; }

        /* Sticky header */
        header { position: sticky; top: 0; z-index: 50; }
    </style>
</head>
<body class="bg-gris-fondo font-sans text-gray-800">

<!-- ══════════════════════════════════════════════════════
     HEADER / NAVBAR
══════════════════════════════════════════════════════ -->
<header class="bg-white shadow-sm">

    <!-- Franja superior roja -->
    <div class="bg-rojo text-white text-xs py-1 px-4 flex justify-between items-center">
        <span>🇵🇪 Envíos a todo el Perú &nbsp;·&nbsp; Pagos seguros &nbsp;·&nbsp; Artesanos verificados</span>
        <span>
            <?php if (estaLogueado()): ?>
                Hola, <?= e($_SESSION['usuario_nombres'] ?? 'Usuario') ?> &nbsp;|&nbsp;
                <a href="logout.php" class="hover:underline">Salir</a>
            <?php else: ?>
                <a href="login.php" class="hover:underline">Iniciar sesión</a>
                &nbsp;|&nbsp;
                <a href="registro.php" class="hover:underline">Crear cuenta</a>
            <?php endif; ?>
        </span>
    </div>

    <!-- Barra principal -->
    <div class="max-w-7xl mx-auto px-4 py-3 flex items-center gap-4">

        <!-- Logo -->
        <a href="index.php" class="flex items-center gap-2 shrink-0">
            <div class="w-9 h-9 bg-rojo rounded-lg flex items-center justify-center">
                <span class="text-white font-black text-lg leading-none">PM</span>
            </div>
            <div class="leading-tight hidden sm:block">
                <span class="text-rojo font-black text-lg tracking-tight">Perú</span><span class="font-black text-gray-800 text-lg">Market</span>
                <p class="text-gray-400 text-[10px] leading-none">El mercado del Perú 🇵🇪</p>
            </div>
        </a>

        <!-- Buscador -->
        <form action="index.php" method="GET" class="flex-1 max-w-2xl mx-auto" role="search">
            <div class="flex">
                <select name="cat" class="border border-r-0 border-gray-300 rounded-l-lg px-3 py-2 text-sm bg-gray-50 text-gray-600 focus:outline-none hidden md:block">
                    <option value="">Todas las categorías</option>
                    <?php foreach ($categorias as $cat): ?>
                        <option value="<?= e($cat['slug']) ?>" <?= $categoriaSlug === $cat['slug'] ? 'selected' : '' ?>>
                            <?= e($cat['icono'] . ' ' . $cat['nombre']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <input
                    type="search"
                    name="q"
                    value="<?= e($busqueda) ?>"
                    placeholder="Busca artesanías, café, ropa andina..."
                    class="flex-1 border border-gray-300 px-4 py-2 text-sm focus:outline-none focus:border-rojo"
                    autocomplete="off"
                    id="buscador-input"
                >
                <button type="submit"
                    class="bg-rojo hover:bg-rojo-hover text-white px-5 py-2 rounded-r-lg text-sm font-semibold transition-colors">
                    🔍
                </button>
            </div>
            <!-- Sugerencias de búsqueda (autocomplete) -->
            <div id="sugerencias" class="hidden absolute z-50 bg-white border border-gray-200 rounded-b-lg shadow-lg w-full max-w-2xl"></div>
        </form>

        <!-- Carrito -->
        <a href="carrito.php" class="relative flex items-center gap-1 text-gray-700 hover:text-rojo transition-colors">
            <span class="text-2xl">🛒</span>
            <?php $cnt = cantidadCarrito(); ?>
            <?php if ($cnt > 0): ?>
                <span class="absolute -top-1.5 -right-1.5 bg-rojo text-white text-xs font-bold w-5 h-5 rounded-full flex items-center justify-center">
                    <?= $cnt > 9 ? '9+' : $cnt ?>
                </span>
            <?php endif; ?>
            <span class="text-sm font-medium hidden lg:block">Carrito</span>
        </a>

        <?php if (tieneRol('admin')): ?>
        <a href="admin/" class="hidden sm:flex items-center gap-1 text-sm text-gray-600 hover:text-rojo">
            ⚙️ Admin
        </a>
        <?php endif; ?>
    </div>

    <!-- Menú de categorías -->
    <nav class="border-t border-gray-100 bg-white" aria-label="Categorías">
        <div class="max-w-7xl mx-auto px-4">
            <ul class="flex items-center gap-1 overflow-x-auto scrollbar-hide py-1" role="list">
                <li>
                    <a href="index.php"
                       class="flex items-center gap-1 px-3 py-1.5 text-xs font-semibold rounded-full <?= $categoriaSlug === '' && $busqueda === '' ? 'bg-rojo text-white' : 'text-gray-600 hover:bg-rojo-light hover:text-rojo' ?> whitespace-nowrap transition-colors">
                        🏠 Inicio
                    </a>
                </li>
                <?php foreach ($categorias as $cat): ?>
                <li>
                    <a href="index.php?cat=<?= e($cat['slug']) ?>"
                       class="flex items-center gap-1 px-3 py-1.5 text-xs font-medium rounded-full <?= $categoriaSlug === $cat['slug'] ? 'bg-rojo text-white' : 'text-gray-600 hover:bg-rojo-light hover:text-rojo' ?> whitespace-nowrap transition-colors">
                        <?= e($cat['icono'] . ' ' . $cat['nombre']) ?>
                    </a>
                </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </nav>
</header>

<!-- ══════════════════════════════════════════════════════
     FLASH MENSAJES
══════════════════════════════════════════════════════ -->
<?php if ($flash): ?>
<div class="max-w-7xl mx-auto px-4 mt-4">
    <div class="flex items-center gap-3 px-4 py-3 rounded-lg text-sm
        <?= $flash['tipo'] === 'exito' ? 'bg-green-100 text-green-800 border border-green-200' : 'bg-red-100 text-red-800 border border-red-200' ?>">
        <span><?= $flash['tipo'] === 'exito' ? '✅' : '❌' ?></span>
        <span><?= e($flash['mensaje']) ?></span>
    </div>
</div>
<?php endif; ?>

<main class="max-w-7xl mx-auto px-4 pb-16">

<!-- ══════════════════════════════════════════════════════
     BANNER SLIDER (solo en home sin filtros)
══════════════════════════════════════════════════════ -->
<?php if (!$busqueda && !$categoriaSlug && $pagina === 1 && !empty($banners)): ?>
<section class="mt-4 mb-6 rounded-xl overflow-hidden shadow-card relative" id="banner-slider" aria-label="Banners promocionales">
    <?php foreach ($banners as $i => $banner): ?>
    <div class="slide <?= $i === 0 ? 'activo' : '' ?> relative" role="img" aria-label="<?= e($banner['titulo']) ?>">
        <img
            src="<?= e($banner['imagen_url']) ?>"
            alt="<?= e($banner['titulo']) ?>"
            class="w-full h-48 sm:h-64 md:h-80 object-cover"
            loading="<?= $i === 0 ? 'eager' : 'lazy' ?>"
        >
        <div class="absolute inset-0 bg-gradient-to-r from-black/60 to-transparent flex flex-col justify-center px-8 md:px-12">
            <h2 class="text-white text-lg sm:text-2xl md:text-3xl font-black max-w-md leading-tight">
                <?= e($banner['titulo']) ?>
            </h2>
            <?php if ($banner['subtitulo']): ?>
            <p class="text-white/90 text-sm md:text-base mt-2 max-w-sm"><?= e($banner['subtitulo']) ?></p>
            <?php endif; ?>
            <?php if ($banner['url_destino']): ?>
            <a href="<?= e($banner['url_destino']) ?>"
               class="mt-4 inline-block bg-white text-rojo font-bold text-sm px-6 py-2 rounded-full hover:bg-rojo hover:text-white transition-colors w-max">
                Ver productos →
            </a>
            <?php endif; ?>
        </div>
    </div>
    <?php endforeach; ?>

    <!-- Controles slider -->
    <?php if (count($banners) > 1): ?>
    <div class="absolute bottom-3 left-1/2 -translate-x-1/2 flex gap-2">
        <?php foreach ($banners as $i => $_): ?>
        <button class="dot w-2 h-2 rounded-full bg-white/60 <?= $i === 0 ? '!bg-white !w-4' : '' ?> transition-all"
                data-idx="<?= $i ?>" aria-label="Ir a banner <?= $i + 1 ?>"></button>
        <?php endforeach; ?>
    </div>
    <button id="banner-prev" class="absolute left-3 top-1/2 -translate-y-1/2 bg-black/30 hover:bg-black/50 text-white rounded-full w-8 h-8 flex items-center justify-center text-sm transition-colors" aria-label="Anterior">‹</button>
    <button id="banner-next" class="absolute right-3 top-1/2 -translate-y-1/2 bg-black/30 hover:bg-black/50 text-white rounded-full w-8 h-8 flex items-center justify-center text-sm transition-colors" aria-label="Siguiente">›</button>
    <?php endif; ?>
</section>

<!-- Banners secundarios rápidos -->
<section class="grid grid-cols-1 sm:grid-cols-3 gap-3 mb-6">
    <?php
    $promos = [
        ['🎨', 'Artesanías auténticas', 'Directo de los maestros', 'artesanias', 'bg-orange-50 border-orange-200'],
        ['🍽️', 'Sabores del Perú',      'Los mejores superfoods',  'gastronomia', 'bg-amber-50 border-amber-200'],
        ['💻', 'Tecnología',            'Al mejor precio',          'tecnologia',  'bg-blue-50 border-blue-200'],
    ];
    foreach ($promos as $promo): ?>
    <a href="index.php?cat=<?= $promo[3] ?>"
       class="<?= $promo[4] ?> border rounded-xl p-4 flex items-center gap-3 hover:shadow-card-hover transition-shadow">
        <span class="text-3xl"><?= $promo[0] ?></span>
        <div>
            <p class="font-bold text-sm text-gray-800"><?= $promo[1] ?></p>
            <p class="text-xs text-gray-500"><?= $promo[2] ?></p>
        </div>
    </a>
    <?php endforeach; ?>
</section>
<?php endif; ?>

<!-- ══════════════════════════════════════════════════════
     ENCABEZADO SECCIÓN + FILTROS
══════════════════════════════════════════════════════ -->
<div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 mb-4">
    <div>
        <h1 class="text-xl font-black text-gray-900"><?= $tituloSeccion ?></h1>
        <p class="text-sm text-gray-500">
            <?= number_format($totalProductos) ?> producto<?= $totalProductos !== 1 ? 's' : '' ?> encontrado<?= $totalProductos !== 1 ? 's' : '' ?>
        </p>
    </div>

    <!-- Ordenar -->
    <form method="GET" class="flex items-center gap-2" id="form-orden">
        <?php if ($busqueda):     ?><input type="hidden" name="q"   value="<?= e($busqueda) ?>"><?php endif; ?>
        <?php if ($categoriaSlug): ?><input type="hidden" name="cat" value="<?= e($categoriaSlug) ?>"><?php endif; ?>
        <label for="orden" class="text-sm text-gray-500 whitespace-nowrap">Ordenar por:</label>
        <select id="orden" name="orden" onchange="this.form.submit()"
            class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm focus:outline-none focus:border-rojo bg-white">
            <option value="populares"   <?= $orden === 'populares'   ? 'selected' : '' ?>>Más populares</option>
            <option value="nuevos"      <?= $orden === 'nuevos'      ? 'selected' : '' ?>>Más nuevos</option>
            <option value="precio_asc"  <?= $orden === 'precio_asc'  ? 'selected' : '' ?>>Menor precio</option>
            <option value="precio_desc" <?= $orden === 'precio_desc' ? 'selected' : '' ?>>Mayor precio</option>
        </select>
    </form>
</div>

<!-- ══════════════════════════════════════════════════════
     GRID DE PRODUCTOS
══════════════════════════════════════════════════════ -->
<?php if (empty($productos)): ?>
<div class="text-center py-24">
    <p class="text-6xl mb-4">🔍</p>
    <h2 class="text-xl font-bold text-gray-700">No encontramos productos</h2>
    <p class="text-gray-500 mt-2">Intenta con otras palabras o explora nuestras categorías.</p>
    <a href="index.php" class="mt-6 inline-block bg-rojo text-white px-6 py-2 rounded-full font-semibold hover:bg-rojo-hover transition-colors">
        Ver todos los productos
    </a>
</div>

<?php else: ?>
<div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-4 xl:grid-cols-4 gap-3 sm:gap-4" id="grid-productos">
    <?php foreach ($productos as $prod):
        $precioFinal = $prod['precio_oferta'] ?? $prod['precio'];
        $tieneOferta = $prod['precio_oferta'] !== null;
        $descuento   = (int)($prod['descuento_pct'] ?? 0);
        $agotado     = (int)$prod['stock'] === 0;
        $imagenUrl   = $prod['imagen_url'] ?? 'https://placehold.co/400x400/E5E7EB/9CA3AF?text=Sin+imagen';
    ?>
    <article class="bg-white rounded-xl shadow-card hover:shadow-card-hover transition-all duration-200 flex flex-col group"
             itemscope itemtype="https://schema.org/Product">

        <!-- Imagen -->
        <div class="relative overflow-hidden rounded-t-xl bg-gray-50 aspect-square">
            <a href="producto.php?id=<?= $prod['id'] ?>&slug=<?= e($prod['slug']) ?>">
                <img
                    src="<?= e($imagenUrl) ?>"
                    alt="<?= e($prod['alt_text'] ?? $prod['nombre']) ?>"
                    class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300"
                    loading="lazy"
                    itemprop="image"
                >
            </a>

            <!-- Badges -->
            <div class="absolute top-2 left-2 flex flex-col gap-1">
                <?php if ($tieneOferta && $descuento > 0): ?>
                <span class="badge-oferta">-<?= $descuento ?>%</span>
                <?php endif; ?>
                <?php if ($prod['destacado']): ?>
                <span class="badge-oferta bg-dorado text-xs">⭐ Destacado</span>
                <?php endif; ?>
                <?php if ($agotado): ?>
                <span class="badge-oferta bg-gray-500">Agotado</span>
                <?php endif; ?>
            </div>

            <!-- Botón favorito -->
            <button class="absolute top-2 right-2 w-7 h-7 bg-white/90 hover:bg-white rounded-full flex items-center justify-center text-gray-400 hover:text-red-500 shadow-sm transition-colors btn-favorito"
                    data-id="<?= $prod['id'] ?>" aria-label="Agregar a favoritos">
                ♡
            </button>
        </div>

        <!-- Cuerpo -->
        <div class="p-3 flex flex-col flex-1">

            <!-- Categoría -->
            <a href="index.php?cat=<?= e($prod['categoria_slug']) ?>"
               class="text-xs text-rojo hover:underline mb-1 block">
                <?= e($prod['categoria_nombre']) ?>
            </a>

            <!-- Nombre -->
            <a href="producto.php?id=<?= $prod['id'] ?>&slug=<?= e($prod['slug']) ?>"
               class="text-sm font-semibold text-gray-800 hover:text-rojo line-clamp-2 mb-2 leading-snug flex-1"
               itemprop="name">
                <?= e($prod['nombre']) ?>
            </a>

            <!-- Estrellas y reseñas -->
            <div class="flex items-center gap-1 mb-2">
                <span class="text-yellow-400 text-xs leading-none">
                    <?php
                    $cal = (float)$prod['calificacion'];
                    for ($i = 1; $i <= 5; $i++) {
                        echo $cal >= $i ? '★' : ($cal >= $i - 0.5 ? '½' : '☆');
                    }
                    ?>
                </span>
                <span class="text-xs text-gray-400">(<?= number_format((int)$prod['total_resenas']) ?>)</span>
                <?php if ((int)$prod['total_vendidos'] > 50): ?>
                <span class="text-xs text-gray-400">· <?= number_format((int)$prod['total_vendidos']) ?> vendidos</span>
                <?php endif; ?>
            </div>

            <!-- Precio -->
            <div class="flex items-baseline gap-2 mb-1" itemprop="offers" itemscope itemtype="https://schema.org/Offer">
                <meta itemprop="priceCurrency" content="PEN">
                <span class="text-lg font-black text-gray-900" itemprop="price" content="<?= $precioFinal ?>">
                    <?= formatoPEN((float)$precioFinal) ?>
                </span>
                <?php if ($tieneOferta): ?>
                <span class="text-xs text-gray-400 line-through"><?= formatoPEN((float)$prod['precio']) ?></span>
                <?php endif; ?>
            </div>

            <!-- Origen -->
            <?php if ($prod['origen']): ?>
            <p class="text-xs text-gray-400 mb-3">📍 <?= e($prod['origen']) ?></p>
            <?php else: ?><div class="mb-3"></div><?php endif; ?>

            <!-- Botón agregar al carrito -->
            <?php if (!$agotado): ?>
            <button
                class="btn-carrito bg-rojo hover:bg-rojo-hover text-white text-xs font-bold py-2 px-3 rounded-lg w-full transition-colors"
                data-id="<?= $prod['id'] ?>"
                data-nombre="<?= e($prod['nombre']) ?>"
                onclick="agregarAlCarrito(<?= $prod['id'] ?>, this)"
                aria-label="Agregar <?= e($prod['nombre']) ?> al carrito">
                🛒 Agregar al carrito
            </button>
            <?php else: ?>
            <button disabled
                class="bg-gray-200 text-gray-400 text-xs font-bold py-2 px-3 rounded-lg w-full cursor-not-allowed">
                Sin stock
            </button>
            <?php endif; ?>
        </div>
    </article>
    <?php endforeach; ?>
</div>

<!-- ══════════════════════════════════════════════════════
     PAGINACIÓN
══════════════════════════════════════════════════════ -->
<?php if ($totalPaginas > 1): ?>
<nav class="flex items-center justify-center gap-1 mt-10" aria-label="Paginación">
    <?php
    $params_pag = http_build_query(array_filter([
        'q'     => $busqueda,
        'cat'   => $categoriaSlug,
        'orden' => $orden !== 'populares' ? $orden : null,
    ]));

    // Anterior
    if ($pagina > 1): ?>
    <a href="?<?= $params_pag ?>&p=<?= $pagina - 1 ?>" class="pag-btn text-gray-600 hover:bg-gray-100 border border-gray-200" aria-label="Página anterior">‹</a>
    <?php endif;

    // Páginas
    $inicio = max(1, $pagina - 2);
    $fin    = min($totalPaginas, $pagina + 2);
    if ($inicio > 1): ?>
        <a href="?<?= $params_pag ?>&p=1" class="pag-btn text-gray-600 border border-gray-200">1</a>
        <?php if ($inicio > 2): ?><span class="text-gray-400 px-1">…</span><?php endif;
    endif;

    for ($i = $inicio; $i <= $fin; $i++): ?>
    <a href="?<?= $params_pag ?>&p=<?= $i ?>"
       class="pag-btn border <?= $i === $pagina ? 'activo border-rojo' : 'border-gray-200 text-gray-600' ?>"
       <?= $i === $pagina ? 'aria-current="page"' : '' ?>>
        <?= $i ?>
    </a>
    <?php endfor;

    if ($fin < $totalPaginas):
        if ($fin < $totalPaginas - 1): ?><span class="text-gray-400 px-1">…</span><?php endif; ?>
        <a href="?<?= $params_pag ?>&p=<?= $totalPaginas ?>" class="pag-btn text-gray-600 border border-gray-200"><?= $totalPaginas ?></a>
    <?php endif;

    // Siguiente
    if ($pagina < $totalPaginas): ?>
    <a href="?<?= $params_pag ?>&p=<?= $pagina + 1 ?>" class="pag-btn text-gray-600 hover:bg-gray-100 border border-gray-200" aria-label="Página siguiente">›</a>
    <?php endif; ?>
</nav>
<?php endif; ?>
<?php endif; // fin empty productos ?>

</main>

<!-- ══════════════════════════════════════════════════════
     FOOTER
══════════════════════════════════════════════════════ -->
<footer class="bg-gray-800 text-gray-300 mt-12">
    <div class="max-w-7xl mx-auto px-4 py-10 grid grid-cols-2 md:grid-cols-4 gap-8">
        <div>
            <div class="flex items-center gap-2 mb-4">
                <div class="w-8 h-8 bg-rojo rounded-lg flex items-center justify-center">
                    <span class="text-white font-black text-sm">PM</span>
                </div>
                <span class="text-white font-black text-base">Perú Market</span>
            </div>
            <p class="text-sm text-gray-400">El marketplace peruano donde conectamos artesanos, productores y compradores de todo el Perú.</p>
            <div class="flex gap-3 mt-4 text-lg">
                <a href="#" aria-label="Facebook" class="hover:text-white">📘</a>
                <a href="#" aria-label="Instagram" class="hover:text-white">📸</a>
                <a href="#" aria-label="TikTok" class="hover:text-white">🎵</a>
                <a href="#" aria-label="WhatsApp" class="hover:text-white">💬</a>
            </div>
        </div>

        <div>
            <h3 class="text-white font-bold mb-4 text-sm">Comprar</h3>
            <ul class="space-y-2 text-sm">
                <li><a href="index.php?cat=artesanias" class="hover:text-white transition-colors">🎨 Artesanías</a></li>
                <li><a href="index.php?cat=gastronomia" class="hover:text-white transition-colors">🍽️ Gastronomía</a></li>
                <li><a href="index.php?cat=tecnologia" class="hover:text-white transition-colors">💻 Tecnología</a></li>
                <li><a href="index.php?cat=moda-textiles" class="hover:text-white transition-colors">👗 Moda & Textiles</a></li>
                <li><a href="index.php?cat=joyeria-orfebreria" class="hover:text-white transition-colors">💍 Joyería</a></li>
            </ul>
        </div>

        <div>
            <h3 class="text-white font-bold mb-4 text-sm">Mi cuenta</h3>
            <ul class="space-y-2 text-sm">
                <li><a href="login.php" class="hover:text-white transition-colors">Iniciar sesión</a></li>
                <li><a href="registro.php" class="hover:text-white transition-colors">Crear cuenta</a></li>
                <li><a href="mis-pedidos.php" class="hover:text-white transition-colors">Mis pedidos</a></li>
                <li><a href="carrito.php" class="hover:text-white transition-colors">Mi carrito</a></li>
                <li><a href="perfil.php" class="hover:text-white transition-colors">Mi perfil</a></li>
            </ul>
        </div>

        <div>
            <h3 class="text-white font-bold mb-4 text-sm">Ayuda & Legal</h3>
            <ul class="space-y-2 text-sm">
                <li><a href="ayuda.php" class="hover:text-white transition-colors">Centro de ayuda</a></li>
                <li><a href="devoluciones.php" class="hover:text-white transition-colors">Devoluciones</a></li>
                <li><a href="terminos.php" class="hover:text-white transition-colors">Términos y condiciones</a></li>
                <li><a href="privacidad.php" class="hover:text-white transition-colors">Política de privacidad</a></li>
                <li><a href="libro-reclamaciones.php" class="hover:text-white transition-colors">📋 Libro de reclamaciones</a></li>
            </ul>
        </div>
    </div>

    <div class="border-t border-gray-700">
        <div class="max-w-7xl mx-auto px-4 py-4 flex flex-col sm:flex-row items-center justify-between gap-2 text-xs text-gray-500">
            <p>© <?= date('Y') ?> Perú Market S.A.C. | RUC: 20123456789 | Lima, Perú 🇵🇪</p>
            <div class="flex items-center gap-3">
                <span>Pagos seguros:</span>
                <span class="bg-gray-700 rounded px-2 py-1">💳 Visa</span>
                <span class="bg-gray-700 rounded px-2 py-1">💳 MC</span>
                <span class="bg-gray-700 rounded px-2 py-1">📱 Yape</span>
                <span class="bg-gray-700 rounded px-2 py-1">📱 Plin</span>
            </div>
        </div>
    </div>
</footer>

<!-- ══════════════════════════════════════════════════════
     TOAST NOTIFICATION
══════════════════════════════════════════════════════ -->
<div id="toast" class="fixed bottom-6 right-6 bg-gray-900 text-white px-5 py-3 rounded-xl shadow-2xl flex items-center gap-3 text-sm z-50">
    <span id="toast-icon">✅</span>
    <span id="toast-msg">Producto agregado al carrito</span>
</div>

<!-- ══════════════════════════════════════════════════════
     JAVASCRIPT
══════════════════════════════════════════════════════ -->
<script>
// ── Toast helper ─────────────────────────────────────────────
function mostrarToast(mensaje, icono = '✅') {
    const toast = document.getElementById('toast');
    document.getElementById('toast-msg').textContent  = mensaje;
    document.getElementById('toast-icon').textContent = icono;
    toast.classList.add('show');
    clearTimeout(window._toastTimer);
    window._toastTimer = setTimeout(() => toast.classList.remove('show'), 3000);
}

// ── Agregar al carrito (AJAX) ─────────────────────────────────
async function agregarAlCarrito(productoId, btn) {
    const original = btn.textContent;
    btn.disabled = true;
    btn.textContent = '⏳ Agregando…';

    try {
        const resp = await fetch('api/carrito.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                accion:      'agregar',
                producto_id: productoId,
                cantidad:    1,
                csrf_token:  '<?= csrfToken() ?>'
            })
        });

        const data = await resp.json();

        if (data.exito) {
            mostrarToast('¡Producto agregado al carrito! 🛒');
            // Actualizar badge del carrito
            const badge = document.querySelector('header a[href="carrito.php"] span.bg-rojo');
            const nuevaCant = data.carrito_count;
            if (badge) {
                badge.textContent = nuevaCant > 9 ? '9+' : nuevaCant;
            } else if (nuevaCant > 0) {
                const carritoLink = document.querySelector('header a[href="carrito.php"]');
                if (carritoLink) {
                    const b = document.createElement('span');
                    b.className = 'absolute -top-1.5 -right-1.5 bg-rojo text-white text-xs font-bold w-5 h-5 rounded-full flex items-center justify-center';
                    b.textContent = nuevaCant > 9 ? '9+' : nuevaCant;
                    carritoLink.style.position = 'relative';
                    carritoLink.appendChild(b);
                }
            }
            btn.textContent = '✓ Agregado';
            btn.classList.replace('bg-rojo', 'bg-green-600');
            setTimeout(() => {
                btn.textContent = original;
                btn.classList.replace('bg-green-600', 'bg-rojo');
                btn.disabled = false;
            }, 2000);
        } else {
            mostrarToast(data.mensaje || 'Error al agregar', '❌');
            btn.textContent = original;
            btn.disabled = false;
        }
    } catch (err) {
        mostrarToast('Error de conexión', '❌');
        btn.textContent = original;
        btn.disabled = false;
    }
}

// ── Banner Slider ─────────────────────────────────────────────
(function() {
    const slider = document.getElementById('banner-slider');
    if (!slider) return;

    const slides = slider.querySelectorAll('.slide');
    const dots   = slider.querySelectorAll('.dot');
    let current  = 0;
    let timer;

    function goTo(idx) {
        slides[current].classList.remove('activo');
        dots[current]?.classList.remove('!bg-white', '!w-4');
        current = (idx + slides.length) % slides.length;
        slides[current].classList.add('activo');
        dots[current]?.classList.add('!bg-white', '!w-4');
    }

    function next() { goTo(current + 1); }
    function prev() { goTo(current - 1); }
    function startAuto() { timer = setInterval(next, 5000); }
    function stopAuto()  { clearInterval(timer); }

    document.getElementById('banner-next')?.addEventListener('click', () => { stopAuto(); next(); startAuto(); });
    document.getElementById('banner-prev')?.addEventListener('click', () => { stopAuto(); prev(); startAuto(); });
    dots.forEach((d, i) => d.addEventListener('click', () => { stopAuto(); goTo(i); startAuto(); }));

    slider.addEventListener('mouseenter', stopAuto);
    slider.addEventListener('mouseleave', startAuto);

    if (slides.length > 1) startAuto();
})();

// ── Autocomplete buscador ─────────────────────────────────────
(function() {
    const input = document.getElementById('buscador-input');
    const box   = document.getElementById('sugerencias');
    if (!input || !box) return;

    let debounce;
    input.addEventListener('input', function() {
        clearTimeout(debounce);
        const q = this.value.trim();
        if (q.length < 2) { box.classList.add('hidden'); return; }
        debounce = setTimeout(async () => {
            try {
                const resp = await fetch(`api/busqueda.php?q=${encodeURIComponent(q)}&limit=6`);
                const data = await resp.json();
                if (!data.length) { box.classList.add('hidden'); return; }
                box.innerHTML = data.map(item => `
                    <a href="producto.php?id=${item.id}&slug=${item.slug}"
                       class="flex items-center gap-3 px-4 py-2.5 hover:bg-gray-50 text-sm text-gray-700 border-b last:border-0">
                        <img src="${item.imagen || ''}" alt="" class="w-10 h-10 object-cover rounded bg-gray-100">
                        <div>
                            <p class="font-medium line-clamp-1">${item.nombre}</p>
                            <p class="text-rojo text-xs font-bold">S/ ${parseFloat(item.precio).toFixed(2)}</p>
                        </div>
                    </a>`).join('');
                box.classList.remove('hidden');
            } catch (_) {}
        }, 300);
    });

    document.addEventListener('click', e => {
        if (!input.contains(e.target) && !box.contains(e.target)) {
            box.classList.add('hidden');
        }
    });

    input.addEventListener('keydown', e => {
        if (e.key === 'Escape') box.classList.add('hidden');
    });
})();

// ── Favoritos (localStorage) ──────────────────────────────────
document.querySelectorAll('.btn-favorito').forEach(btn => {
    const id = btn.dataset.id;
    const favs = JSON.parse(localStorage.getItem('perumarket_favs') || '[]');
    if (favs.includes(id)) { btn.textContent = '♥'; btn.classList.add('text-red-500'); }

    btn.addEventListener('click', function() {
        const favs = JSON.parse(localStorage.getItem('perumarket_favs') || '[]');
        const idx  = favs.indexOf(id);
        if (idx === -1) {
            favs.push(id);
            this.textContent = '♥';
            this.classList.add('text-red-500');
            mostrarToast('Agregado a favoritos ♥');
        } else {
            favs.splice(idx, 1);
            this.textContent = '♡';
            this.classList.remove('text-red-500');
            mostrarToast('Eliminado de favoritos');
        }
        localStorage.setItem('perumarket_favs', JSON.stringify(favs));
    });
});
</script>

</body>
</html>

