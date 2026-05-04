<?php
/**
 * ============================================================
 *  PERU-MARKET | api/carrito.php
 *  Endpoint REST para gestión del carrito (sesión PHP + BD)
 * ============================================================
 */

declare(strict_types=1);
require_once dirname(__DIR__) . '/conexion.php';

header('Content-Type: application/json; charset=UTF-8');
header('X-Content-Type-Options: nosniff');

// Solo aceptar POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['exito' => false, 'mensaje' => 'Método no permitido']);
    exit;
}

// Leer body JSON
$input = json_decode(file_get_contents('php://input'), true);
if (!$input) {
    http_response_code(400);
    echo json_encode(['exito' => false, 'mensaje' => 'JSON inválido']);
    exit;
}

// Verificar CSRF
if (!verifyCsrf($input['csrf_token'] ?? '')) {
    http_response_code(403);
    echo json_encode(['exito' => false, 'mensaje' => 'Token de seguridad inválido']);
    exit;
}

$accion    = $input['accion']     ?? '';
$prodId    = (int)($input['producto_id'] ?? 0);
$cantidad  = max(1, (int)($input['cantidad'] ?? 1));
$sesionId  = session_id();
$usuarioId = $_SESSION['usuario_id'] ?? null;

try {
    $resp = match($accion) {
        'agregar'    => agregarItem($prodId, $cantidad, $sesionId, $usuarioId),
        'actualizar' => actualizarItem($prodId, $cantidad, $sesionId, $usuarioId),
        'eliminar'   => eliminarItem($prodId, $sesionId, $usuarioId),
        'vaciar'     => vaciarCarrito($sesionId, $usuarioId),
        'obtener'    => obtenerCarrito($sesionId, $usuarioId),
        default      => ['exito' => false, 'mensaje' => 'Acción desconocida']
    };
} catch (Exception $e) {
    error_log('[CARRITO] Error: ' . $e->getMessage());
    $resp = ['exito' => false, 'mensaje' => 'Error interno del servidor'];
}

echo json_encode($resp, JSON_UNESCAPED_UNICODE);

// ── Funciones ─────────────────────────────────────────────────

function agregarItem(int $prodId, int $cantidad, string $sesionId, ?int $usuarioId): array
{
    if ($prodId <= 0) return ['exito' => false, 'mensaje' => 'Producto inválido'];

    // Verificar producto existe, está activo y tiene stock
    $prod = Database::fetchOne(
        'SELECT id, nombre, precio, precio_oferta, stock FROM productos WHERE id = ? AND estado = "activo"',
        [$prodId]
    );

    if (!$prod) return ['exito' => false, 'mensaje' => 'Producto no disponible'];
    if ((int)$prod['stock'] < $cantidad) {
        return ['exito' => false, 'mensaje' => "Stock insuficiente. Disponible: {$prod['stock']}"];
    }

    $precio = $prod['precio_oferta'] ?? $prod['precio'];

    // ¿Ya existe en el carrito?
    if ($usuarioId) {
        $existente = Database::fetchOne(
            'SELECT id, cantidad FROM carrito WHERE usuario_id = ? AND producto_id = ?',
            [$usuarioId, $prodId]
        );
    } else {
        $existente = Database::fetchOne(
            'SELECT id, cantidad FROM carrito WHERE sesion_id = ? AND producto_id = ?',
            [$sesionId, $prodId]
        );
    }

    if ($existente) {
        $nuevaCant = min((int)$existente['cantidad'] + $cantidad, (int)$prod['stock']);
        Database::execute(
            'UPDATE carrito SET cantidad = ?, updated_at = NOW() WHERE id = ?',
            [$nuevaCant, $existente['id']]
        );
    } else {
        if ($usuarioId) {
            Database::execute(
                'INSERT INTO carrito (usuario_id, producto_id, cantidad, precio_unit) VALUES (?, ?, ?, ?)',
                [$usuarioId, $prodId, $cantidad, $precio]
            );
        } else {
            Database::execute(
                'INSERT INTO carrito (sesion_id, producto_id, cantidad, precio_unit) VALUES (?, ?, ?, ?)',
                [$sesionId, $prodId, $cantidad, $precio]
            );
        }
    }

    actualizarContadorCarrito();

    return [
        'exito'        => true,
        'mensaje'      => 'Producto agregado al carrito',
        'carrito_count' => cantidadCarrito(),
    ];
}

function actualizarItem(int $prodId, int $cantidad, string $sesionId, ?int $usuarioId): array
{
    if ($cantidad <= 0) return eliminarItem($prodId, $sesionId, $usuarioId);

    $prod = Database::fetchOne('SELECT stock FROM productos WHERE id = ? AND estado = "activo"', [$prodId]);
    if (!$prod) return ['exito' => false, 'mensaje' => 'Producto no disponible'];
    if ((int)$prod['stock'] < $cantidad) {
        return ['exito' => false, 'mensaje' => "Stock insuficiente. Máximo: {$prod['stock']}"];
    }

    if ($usuarioId) {
        Database::execute(
            'UPDATE carrito SET cantidad = ? WHERE usuario_id = ? AND producto_id = ?',
            [$cantidad, $usuarioId, $prodId]
        );
    } else {
        Database::execute(
            'UPDATE carrito SET cantidad = ? WHERE sesion_id = ? AND producto_id = ?',
            [$cantidad, $sesionId, $prodId]
        );
    }

    actualizarContadorCarrito();
    return ['exito' => true, 'carrito_count' => cantidadCarrito()];
}

function eliminarItem(int $prodId, string $sesionId, ?int $usuarioId): array
{
    if ($usuarioId) {
        Database::execute('DELETE FROM carrito WHERE usuario_id = ? AND producto_id = ?', [$usuarioId, $prodId]);
    } else {
        Database::execute('DELETE FROM carrito WHERE sesion_id = ? AND producto_id = ?', [$sesionId, $prodId]);
    }
    actualizarContadorCarrito();
    return ['exito' => true, 'carrito_count' => cantidadCarrito()];
}

function vaciarCarrito(string $sesionId, ?int $usuarioId): array
{
    if ($usuarioId) {
        Database::execute('DELETE FROM carrito WHERE usuario_id = ?', [$usuarioId]);
    } else {
        Database::execute('DELETE FROM carrito WHERE sesion_id = ?', [$sesionId]);
    }
    $_SESSION['carrito_count'] = 0;
    return ['exito' => true, 'carrito_count' => 0];
}

function obtenerCarrito(string $sesionId, ?int $usuarioId): array
{
    if ($usuarioId) {
        $items = Database::fetchAll(
            'SELECT c.id, c.producto_id, c.cantidad, c.precio_unit,
                    p.nombre, p.stock, pi.url AS imagen
             FROM carrito c
             JOIN productos p ON p.id = c.producto_id
             LEFT JOIN producto_imagenes pi ON pi.producto_id = p.id AND pi.es_principal = 1
             WHERE c.usuario_id = ?',
            [$usuarioId]
        );
    } else {
        $items = Database::fetchAll(
            'SELECT c.id, c.producto_id, c.cantidad, c.precio_unit,
                    p.nombre, p.stock, pi.url AS imagen
             FROM carrito c
             JOIN productos p ON p.id = c.producto_id
             LEFT JOIN producto_imagenes pi ON pi.producto_id = p.id AND pi.es_principal = 1
             WHERE c.sesion_id = ?',
            [$sesionId]
        );
    }

    $subtotal = array_sum(array_map(fn($i) => $i['precio_unit'] * $i['cantidad'], $items));

    return [
        'exito'    => true,
        'items'    => $items,
        'subtotal' => round($subtotal, 2),
        'igv'      => round($subtotal * 0.18, 2),
        'total'    => round($subtotal * 1.18 + 10, 2), // + S/ 10 envío
        'count'    => array_sum(array_column($items, 'cantidad')),
    ];
}
