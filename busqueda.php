<?php
/**
 * ============================================================
 *  PERU-MARKET | api/busqueda.php
 *  Autocomplete de búsqueda - devuelve JSON
 *  FIX: usa ? posicionales en lugar de :q repetidos (bug PDO)
 * ============================================================
 */
declare(strict_types=1);
require_once dirname(__DIR__) . '/conexion.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: public, max-age=60');

$q     = trim(strip_tags($_GET['q'] ?? ''));
$limit = min(10, max(1, (int)($_GET['limit'] ?? 6)));

if (strlen($q) < 2) { echo '[]'; exit; }

$like = "%$q%";

// FIX CRÍTICO: usar ? posicionales - PDO no permite repetir el mismo
// placeholder nombrado (:q, :q2, :q3 con igual valor no funciona).
$stmt = db()->prepare(
    "SELECT p.id, p.nombre, p.slug,
            COALESCE(p.precio_oferta, p.precio) AS precio,
            pi.url AS imagen
     FROM productos p
     LEFT JOIN producto_imagenes pi ON pi.producto_id = p.id AND pi.es_principal = 1
     WHERE p.estado = 'activo'
       AND (p.nombre LIKE ? OR p.descripcion_corta LIKE ? OR p.origen LIKE ?)
     ORDER BY p.destacado DESC, p.total_vendidos DESC
     LIMIT ?"
);
$stmt->bindValue(1, $like,  PDO::PARAM_STR);
$stmt->bindValue(2, $like,  PDO::PARAM_STR);
$stmt->bindValue(3, $like,  PDO::PARAM_STR);
$stmt->bindValue(4, $limit, PDO::PARAM_INT);
$stmt->execute();
$resultados = $stmt->fetchAll();

echo json_encode($resultados, JSON_UNESCAPED_UNICODE);