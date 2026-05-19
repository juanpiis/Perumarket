<?php
/**
 * ============================================================
 *  PERU-MARKET | api/carrito.php
 *  Endpoint JSON para gestión del carrito (agregar/actualizar/
 *  eliminar/contar) — usado por fetch() desde el frontend.
 * ============================================================
 */
declare(strict_types=1);
require_once dirname(__DIR__) . '/conexion.php';

header('Content-Type: application/json; charset=UTF-8');

// Solo POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['exito' => false, 'mensaje' => 'Método no permitido.']);
    exit;
}

// Leer body JSON
$body      = json_decode(file_get_contents('php://input'), true) ?? [];
$accion    = $body['accion']      ?? ($_POST['accion']      ?? '');
$productoId = (int)($body['producto_id'] ?? ($_POST['producto_id'] ?? 0));
$cantidad   = max(1, (int)($body['cantidad'] ?? ($_POST['cantidad'] ?? 1)));
$csrfToken  = $body['csrf_token'] ?? ($_POST['csrf_token'] ?? '');

// Verificar CSRF
if (!verifyCsrf($csrfToken)) {
    http_response_code(403);
    echo json_encode(['exito' => false, 'mensaje' => 'Token de seguridad inválido.']);
    exit;
}

$sesionId  = session_id();
$usuarioId = $_SESSION['usuario_id'] ?? null;

function respuesta(bool $exito, string $mensaje = '', array $extra = []): never
{
    actualizarContadorCarrito();
    echo json_encode(array_merge(
        ['exito' => $exito, 'mensaje' => $mensaje, 'carrito_count' => cantidadCarrito()],
        $extra
    ));
    exit;
}

switch ($accion) {

    // ── AGREGAR ────────────────────────────────────────────
    case 'agregar':
        if ($productoId <= 0) respuesta(false, 'Producto inválido.');

        $prod = Database::fetchOne(
            'SELECT id, nombre, precio, precio_oferta, stock FROM productos WHERE id = ? AND estado = "activo" LIMIT 1',
            [$productoId]
        );
        if (!$prod) respuesta(false, 'Producto no encontrado o no disponible.');
        if ((int)$prod['stock'] < $cantidad) respuesta(false, 'Stock insuficiente.');

        $precioUnit = (float)($prod['precio_oferta'] ?? $prod['precio']);

        // Verificar si ya está en el carrito
        if ($usuarioId) {
            $existente = Database::fetchOne(
                'SELECT id, cantidad FROM carrito WHERE usuario_id = ? AND producto_id = ? LIMIT 1',
                [$usuarioId, $productoId]
            );
        } else {
            $existente = Database::fetchOne(
                'SELECT id, cantidad FROM carrito WHERE sesion_id = ? AND producto_id = ? LIMIT 1',
                [$sesionId, $productoId]
            );
        }

        if ($existente) {
            $nuevaCant = min((int)$prod['stock'], (int)$existente['cantidad'] + $cantidad);
            if ($usuarioId) {
                Database::execute(
                    'UPDATE carrito SET cantidad = ?, precio_unit = ? WHERE usuario_id = ? AND producto_id = ?',
                    [$nuevaCant, $precioUnit, $usuarioId, $productoId]
                );
            } else {
                Database::execute(
                    'UPDATE carrito SET cantidad = ?, precio_unit = ? WHERE sesion_id = ? AND producto_id = ?',
                    [$nuevaCant, $precioUnit, $sesionId, $productoId]
                );
            }
        } else {
            Database::execute(
                'INSERT INTO carrito (usuario_id, sesion_id, producto_id, cantidad, precio_unit)
                 VALUES (?, ?, ?, ?, ?)',
                [$usuarioId, $sesionId, $productoId, $cantidad, $precioUnit]
            );
        }
        respuesta(true, 'Agregado al carrito.');

    // ── ACTUALIZAR CANTIDAD ─────────────────────────────────
    case 'actualizar':
        if ($productoId <= 0) respuesta(false, 'Producto inválido.');

        $prod = Database::fetchOne('SELECT stock FROM productos WHERE id = ? LIMIT 1', [$productoId]);
        if (!$prod || $cantidad > (int)$prod['stock']) respuesta(false, 'Stock insuficiente.');

        if ($usuarioId) {
            Database::execute(
                'UPDATE carrito SET cantidad = ? WHERE usuario_id = ? AND producto_id = ?',
                [$cantidad, $usuarioId, $productoId]
            );
        } else {
            Database::execute(
                'UPDATE carrito SET cantidad = ? WHERE sesion_id = ? AND producto_id = ?',
                [$cantidad, $sesionId, $productoId]
            );
        }
        respuesta(true, 'Cantidad actualizada.');

    // ── ELIMINAR ────────────────────────────────────────────
    case 'eliminar':
        if ($productoId <= 0) respuesta(false, 'Producto inválido.');

        if ($usuarioId) {
            Database::execute('DELETE FROM carrito WHERE usuario_id = ? AND producto_id = ?', [$usuarioId, $productoId]);
        } else {
            Database::execute('DELETE FROM carrito WHERE sesion_id = ? AND producto_id = ?', [$sesionId, $productoId]);
        }
        respuesta(true, 'Producto eliminado.');

    // ── CONTAR ──────────────────────────────────────────────
    case 'contar':
        respuesta(true);

    default:
        http_response_code(400);
        echo json_encode(['exito' => false, 'mensaje' => 'Acción no válida.']);
        exit;
}