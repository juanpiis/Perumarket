 <?php
/**
 * ============================================================
 *  PERU-MARKET | api/busqueda.php
 *  Autocomplete de búsqueda - devuelve JSON
 * ============================================================
 */
declare(strict_types=1);
require_once dirname(__DIR__) . '/conexion.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: public, max-age=60');

$q     = trim(strip_tags($_GET['q'] ?? ''));
$limit = min(10, max(1, (int)($_GET['limit'] ?? 6)));

if (strlen($q) < 2) { echo '[]'; exit; }

$resultados = Database::fetchAll(
    "SELECT p.id, p.nombre, p.slug,
            COALESCE(p.precio_oferta, p.precio) AS precio,
            pi.url AS imagen
     FROM productos p
     LEFT JOIN producto_imagenes pi ON pi.producto_id = p.id AND pi.es_principal = 1
     WHERE p.estado = 'activo'
       AND (p.nombre LIKE :q OR p.descripcion_corta LIKE :q2 OR p.origen LIKE :q3)
     ORDER BY p.destacado DESC, p.total_vendidos DESC
     LIMIT :lim",
    [':q' => "%$q%", ':q2' => "%$q%", ':q3' => "%$q%", ':lim' => $limit]
);

// Nota: LIKE con PDO y LIMIT requiere bindValue para tipos
// Esta versión simplificada funciona; para producción usa la versión con bindValue tipado.

echo json_encode($resultados, JSON_UNESCAPED_UNICODE);
