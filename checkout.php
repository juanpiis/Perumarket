<?php
/**
 * ============================================================
 *  PERU-MARKET | checkout.php
 *  Proceso de compra: datos de envío → resumen → crear pedido
 *  Requiere sesión iniciada
 * ============================================================
 */
declare(strict_types=1);
require_once __DIR__ . '/conexion.php';

if (!estaLogueado()) {
    flashMensaje('error', 'Debes iniciar sesión para continuar con tu compra.');
    redirigir('login.php?redirect=checkout.php');
}

$usuarioId = (int)$_SESSION['usuario_id'];
$errores   = [];

// ── Obtener items del carrito ────────────────────────────────
$items = Database::fetchAll(
    'SELECT c.id, c.producto_id, c.cantidad, c.precio_unit,
            p.nombre, p.slug, p.stock, p.estado,
            pi.url AS imagen
     FROM carrito c
     JOIN productos p ON p.id = c.producto_id
     LEFT JOIN producto_imagenes pi ON pi.producto_id = p.id AND pi.es_principal = 1
     WHERE c.usuario_id = ?
     ORDER BY c.created_at DESC',
    [$usuarioId]
);

if (empty($items)) {
    flashMensaje('error', 'Tu carrito está vacío.');
    redirigir('carrito.php');
}

// Verificar stock de cada ítem
foreach ($items as $item) {
    if ($item['estado'] !== 'activo') {
      flashMensaje('error', 'El producto "' . $item['nombre'] . '" ya no está disponible.');
        redirigir('carrito.php');
    }
    if ((int)$item['cantidad'] > (int)$item['stock']) {
       flashMensaje('error', 'Stock insuficiente para "' . $item['nombre'] . '". Ajusta la cantidad.');
        redirigir('carrito.php');
    }
}

$subtotal  = array_sum(array_map(fn($i) => (float)$i['precio_unit'] * (int)$i['cantidad'], $items));
$igv       = round($subtotal * 0.18, 2);
$costoEnvio = $subtotal >= 300 ? 0.00 : 15.00;
$total     = round($subtotal + $igv + $costoEnvio, 2);

// ── Datos del usuario ────────────────────────────────────────
$usuario = Database::fetchOne(
    'SELECT nombres, apellidos, email, telefono, dni FROM usuarios WHERE id = ? LIMIT 1',
    [$usuarioId]
);

// ── Procesar orden ───────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        $errores[] = 'Token de seguridad inválido.';
    } else {
        // Datos de envío
        $envio = [
            'nombres'     => trim(strip_tags($_POST['env_nombres']     ?? '')),
            'apellidos'   => trim(strip_tags($_POST['env_apellidos']   ?? '')),
            'telefono'    => trim(preg_replace('/[^\d+]/', '', $_POST['env_telefono'] ?? '')),
            'dni'         => trim(preg_replace('/\D/', '', $_POST['env_dni'] ?? '')),
            'departamento'=> trim(strip_tags($_POST['env_depto']       ?? '')),
            'provincia'   => trim(strip_tags($_POST['env_provincia']   ?? '')),
            'distrito'    => trim(strip_tags($_POST['env_distrito']    ?? '')),
            'direccion'   => trim(strip_tags($_POST['env_direccion']   ?? '')),
            'referencia'  => trim(strip_tags($_POST['env_referencia']  ?? '')),
        ];
        $metodoPago = $_POST['metodo_pago'] ?? '';

        // Validar
        if (strlen($envio['nombres'])    < 2)  $errores[] = 'Ingresa tu nombre.';
        if (strlen($envio['apellidos'])  < 2)  $errores[] = 'Ingresa tus apellidos.';
        if (!preg_match('/^\d{8}$/', $envio['dni'])) $errores[] = 'DNI debe tener 8 dígitos.';
        if (strlen($envio['telefono'])   < 9)  $errores[] = 'Teléfono inválido.';
        if (strlen($envio['departamento']) < 2) $errores[] = 'Selecciona el departamento.';
        if (strlen($envio['provincia'])  < 2)  $errores[] = 'Ingresa la provincia.';
        if (strlen($envio['distrito'])   < 2)  $errores[] = 'Ingresa el distrito.';
        if (strlen($envio['direccion'])  < 5)  $errores[] = 'Ingresa tu dirección completa.';
        if (!in_array($metodoPago, ['yape', 'plin', 'tarjeta', 'transferencia'], true)) {
            $errores[] = 'Selecciona un método de pago.';
        }

        if (empty($errores)) {
            Database::beginTransaction();
            try {
                // Crear pedido
                Database::execute(
                    'INSERT INTO pedidos
                        (usuario_id, subtotal, igv, costo_envio, total, metodo_pago, estado,
                         env_nombres, env_apellidos, env_dni, env_telefono,
                         env_departamento, env_provincia, env_distrito,
                         env_direccion, env_referencia)
                     VALUES (?, ?, ?, ?, ?, ?, "pendiente", ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [
                        $usuarioId, $subtotal, $igv, $costoEnvio, $total, $metodoPago,
                        $envio['nombres'], $envio['apellidos'], $envio['dni'], $envio['telefono'],
                        $envio['departamento'], $envio['provincia'], $envio['distrito'],
                        $envio['direccion'], $envio['referencia'],
                    ]
                );
                $pedidoId = (int)Database::lastInsertId();

                // Insertar ítems y descontar stock
                foreach ($items as $item) {
                    Database::execute(
                        'INSERT INTO pedido_items (pedido_id, producto_id, cantidad, precio_unit, subtotal)
                         VALUES (?, ?, ?, ?, ?)',
                        [$pedidoId, $item['producto_id'], $item['cantidad'],
                         $item['precio_unit'], (float)$item['precio_unit'] * (int)$item['cantidad']]
                    );
                    Database::execute(
                        'UPDATE productos SET stock = stock - ?, total_vendidos = total_vendidos + ? WHERE id = ?',
                        [$item['cantidad'], $item['cantidad'], $item['producto_id']]
                    );
                }

                // Vaciar carrito
                Database::execute('DELETE FROM carrito WHERE usuario_id = ?', [$usuarioId]);
                $_SESSION['carrito_count'] = 0;

                Database::commit();
                flashMensaje('exito', '¡Pedido #' . $pedidoId . ' creado exitosamente! 🎉');
                redirigir('pedido-confirmado.php?id=' . $pedidoId);

            } catch (Exception $ex) {
                Database::rollback();
                error_log('[CHECKOUT] ' . $ex->getMessage());
                $errores[] = 'Ocurrió un error al procesar tu pedido. Intenta de nuevo.';
            }
        }
    }
}

$departamentos = ['Amazonas','Áncash','Apurímac','Arequipa','Ayacucho','Cajamarca','Callao','Cusco',
    'Huancavelica','Huánuco','Ica','Junín','La Libertad','Lambayeque','Lima','Loreto',
    'Madre de Dios','Moquegua','Pasco','Piura','Puno','San Martín','Tacna','Tumbes','Ucayali'];
?>
<!DOCTYPE html>
<html lang="es-PE">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Checkout | Perú Market</title>
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;700;900&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
    *{box-sizing:border-box}
    body{font-family:'Inter',sans-serif;background:#F5F5F5}
    a{text-decoration:none}
    .input{width:100%;border:1.5px solid #E5E7EB;border-radius:10px;padding:10px 14px;font-size:.88rem;transition:all .2s;font-family:'Inter',sans-serif}
    .input:focus{outline:none;border-color:#DC2626;box-shadow:0 0 0 3px rgba(220,38,38,.1)}
    .label{display:block;font-size:.8rem;font-weight:600;color:#374151;margin-bottom:5px}
    .seccion{background:white;border-radius:16px;box-shadow:0 2px 10px rgba(0,0,0,.06);padding:24px;margin-bottom:16px}
    .seccion h2{font-family:'Montserrat',sans-serif;font-weight:800;font-size:1rem;color:#111;margin-bottom:16px;padding-bottom:12px;border-bottom:1px solid #F3F4F6}
    .metodo-card{border:2px solid #E5E7EB;border-radius:12px;padding:14px 16px;cursor:pointer;transition:all .2s;display:flex;align-items:center;gap:12px}
    .metodo-card:has(input:checked){border-color:#DC2626;background:#FFF5F5}
    .metodo-card:hover{border-color:#DC2626}
    .btn-pagar{width:100%;background:#DC2626;color:white;border:none;border-radius:14px;padding:16px;font-size:1rem;font-weight:800;cursor:pointer;transition:all .2s;font-family:'Montserrat',sans-serif;letter-spacing:.02em}
    .btn-pagar:hover{background:#B91C1C;box-shadow:0 6px 20px rgba(220,38,38,.35);transform:translateY(-1px)}
    .topbar{background:linear-gradient(135deg,#B91C1C,#DC2626,#B91C1C);padding:7px 20px;display:flex;justify-content:space-between;align-items:center}
    .logo-box{background:#DC2626;color:white;font-family:'Montserrat',sans-serif;font-weight:900;font-size:.95rem;padding:7px 11px;border-radius:10px;box-shadow:0 3px 10px rgba(220,38,38,.4)}
    .paso{display:flex;align-items:center;gap:6px;font-size:.75rem;font-family:'Montserrat',sans-serif;font-weight:700}
    .paso-num{width:24px;height:24px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:.7rem;font-weight:800}
    </style>
</head>
<body>

<!-- TOP BAR -->
<div class="topbar">
    <span style="font-size:.72rem;color:rgba(255,255,255,.9)">🔒 Pago 100% seguro · Perú Market</span>
    <a href="carrito.php" style="font-size:.75rem;color:rgba(255,255,255,.85);display:flex;align-items:center;gap:4px">
        ← Volver al carrito
    </a>
</div>

<!-- NAVBAR -->
<div style="background:white;box-shadow:0 2px 12px rgba(0,0,0,.08);padding:12px 20px">
    <div style="max-width:1100px;margin:0 auto;display:flex;align-items:center;justify-content:space-between;gap:16px">
        <a href="index.php" style="display:flex;align-items:center;gap:10px">
            <span class="logo-box">PM</span>
            <div>
                <div style="font-family:'Montserrat',sans-serif;font-weight:900;font-size:1.1rem;line-height:1">
                    <span style="color:#DC2626">Perú</span><span style="color:#111827">Market</span>
                </div>
                <div style="font-size:.62rem;color:#9CA3AF">El mercado del Perú 🇵🇪</div>
            </div>
        </a>

        <!-- Pasos -->
        <div style="display:flex;align-items:center;gap:4px">
            <?php foreach ([
                [1,'🛒 Carrito'], [2,'📋 Datos'], [3,'✅ Confirmado']
            ] as [$n, $lbl]):
                $activo = $n === 2;
                $hecho  = $n < 2;
            ?>
            <div class="paso">
                <div class="paso-num" style="background:<?= $activo?'#DC2626':($hecho?'#059669':'#E5E7EB') ?>;color:<?= $activo||$hecho?'white':'#9CA3AF' ?>">
                    <?= $hecho ? '✓' : $n ?>
                </div>
                <span style="color:<?= $activo?'#DC2626':($hecho?'#059669':'#9CA3AF') ?>"><?= $lbl ?></span>
            </div>
            <?php if ($n < 3): ?><div style="width:24px;height:2px;background:#E5E7EB;margin:0 2px"></div><?php endif; ?>
            <?php endforeach; ?>
        </div>

        <div style="font-size:.8rem;color:#6B7280;font-family:'Montserrat',sans-serif;font-weight:700">
            🔒 Pago seguro
        </div>
    </div>
</div>

<main style="max-width:1100px;margin:24px auto;padding:0 16px 60px">

<?php if (!empty($errores)): ?>
<div style="background:#FEF2F2;border:1px solid #FECACA;border-radius:12px;padding:14px 18px;margin-bottom:16px">
    <?php foreach ($errores as $err): ?>
    <p style="font-size:.85rem;color:#991B1B;font-weight:600">⚠️ <?= e($err) ?></p>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<form method="POST" novalidate>
<input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">

<div style="display:grid;grid-template-columns:1fr 360px;gap:16px;align-items:start">

    <!-- ═══ COLUMNA IZQUIERDA ═══ -->
    <div>

        <!-- Datos de envío -->
        <div class="seccion">
            <h2>📦 Datos de envío</h2>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px">
                <div>
                    <label class="label">Nombres *</label>
                    <input type="text" name="env_nombres" class="input"
                           value="<?= e($usuario['nombres'] ?? '') ?>" placeholder="Juan" required>
                </div>
                <div>
                    <label class="label">Apellidos *</label>
                    <input type="text" name="env_apellidos" class="input"
                           value="<?= e($usuario['apellidos'] ?? '') ?>" placeholder="Pérez" required>
                </div>
                <div>
                    <label class="label">DNI *</label>
                    <input type="text" name="env_dni" class="input"
                           value="<?= e($usuario['dni'] ?? '') ?>" placeholder="12345678" maxlength="8" pattern="\d{8}" required>
                </div>
                <div>
                    <label class="label">Teléfono *</label>
                    <input type="tel" name="env_telefono" class="input"
                           value="<?= e($usuario['telefono'] ?? '') ?>" placeholder="+51 999 999 999" required>
                </div>
                <div>
                    <label class="label">Departamento *</label>
                    <select name="env_depto" class="input" required>
                        <option value="">— Seleccionar —</option>
                        <?php foreach ($departamentos as $dep): ?>
                        <option value="<?= e($dep) ?>"><?= e($dep) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="label">Provincia *</label>
                    <input type="text" name="env_provincia" class="input" placeholder="Lima" required>
                </div>
                <div>
                    <label class="label">Distrito *</label>
                    <input type="text" name="env_distrito" class="input" placeholder="Miraflores" required>
                </div>
                <div style="grid-column:1/-1">
                    <label class="label">Dirección completa *</label>
                    <input type="text" name="env_direccion" class="input" placeholder="Av. Principal 123, Piso 2" required>
                </div>
                <div style="grid-column:1/-1">
                    <label class="label">Referencia <span style="font-weight:400;color:#9CA3AF">(opcional)</span></label>
                    <input type="text" name="env_referencia" class="input" placeholder="Frente al parque, portón azul...">
                </div>
            </div>
        </div>

        <!-- Método de pago -->
        <div class="seccion">
            <h2>💳 Método de pago</h2>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
                <?php foreach ([
                    ['yape',         '📱', 'Yape',         'Transfiere desde la app Yape'],
                    ['plin',         '📱', 'Plin',         'Paga con Plin al instante'],
                    ['tarjeta',      '💳', 'Tarjeta',      'Visa o Mastercard (Culqi)'],
                    ['transferencia','🏦', 'Transferencia','BCP, Interbank, BN, BBVA'],
                ] as [$val, $ico, $nombre, $desc]): ?>
                <label class="metodo-card">
                    <input type="radio" name="metodo_pago" value="<?= $val ?>" style="display:none">
                    <span style="font-size:1.5rem"><?= $ico ?></span>
                    <div>
                        <div style="font-weight:700;font-size:.88rem;color:#111"><?= $nombre ?></div>
                        <div style="font-size:.74rem;color:#9CA3AF"><?= $desc ?></div>
                    </div>
                </label>
                <?php endforeach; ?>
            </div>

            <!-- Instrucciones Yape/Plin (se muestran con JS) -->
            <div id="inst-yape" style="display:none;margin-top:16px;background:#F0FDF4;border-radius:10px;padding:14px;font-size:.82rem;color:#166534">
                📱 Número Yape: <strong>+51 900 000 000</strong> · Concepto: tu DNI + número de pedido.<br>
                Envía el voucher a <strong>pagos@perumarket.pe</strong>
            </div>
            <div id="inst-plin" style="display:none;margin-top:16px;background:#EFF6FF;border-radius:10px;padding:14px;font-size:.82rem;color:#1D4ED8">
                📱 Número Plin: <strong>+51 900 000 001</strong> · Concepto: tu DNI + número de pedido.<br>
                Envía el voucher a <strong>pagos@perumarket.pe</strong>
            </div>
            <div id="inst-transferencia" style="display:none;margin-top:16px;background:#FFF7ED;border-radius:10px;padding:14px;font-size:.82rem;color:#92400E">
                🏦 <strong>BCP:</strong> 191-12345678-0-90 · CCI: 002-191-001234567890-94<br>
                Titular: <strong>Perú Market S.A.C.</strong> · RUC: 20123456789<br>
                Envía el voucher a <strong>pagos@perumarket.pe</strong>
            </div>
        </div>
    </div>

    <!-- ═══ RESUMEN ═══ -->
    <div style="position:sticky;top:16px">
        <div style="background:white;border-radius:16px;box-shadow:0 2px 12px rgba(0,0,0,.08);padding:20px">
            <h2 style="font-family:'Montserrat',sans-serif;font-weight:900;font-size:1rem;color:#111;margin-bottom:14px;padding-bottom:12px;border-bottom:1px solid #F3F4F6">
                Resumen del pedido
            </h2>

            <!-- Items -->
            <div style="display:flex;flex-direction:column;gap:10px;margin-bottom:16px">
                <?php foreach ($items as $item): ?>
                <div style="display:flex;gap:10px;align-items:center">
                    <img src="<?= e($item['imagen'] ?? 'https://placehold.co/50x50/F3F4F6/9CA3AF?text=?') ?>"
                         style="width:48px;height:48px;object-fit:cover;border-radius:8px;background:#F3F4F6;flex-shrink:0"
                         alt="<?= e($item['nombre']) ?>">
                    <div style="flex:1;min-width:0">
                        <p style="font-size:.8rem;font-weight:600;overflow:hidden;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;color:#1F2937"><?= e($item['nombre']) ?></p>
                        <p style="font-size:.72rem;color:#9CA3AF">x<?= $item['cantidad'] ?></p>
                    </div>
                    <span style="font-family:'Montserrat',sans-serif;font-weight:800;font-size:.88rem;color:#111;flex-shrink:0">
                        S/ <?= number_format((float)$item['precio_unit'] * (int)$item['cantidad'], 2) ?>
                    </span>
                </div>
                <?php endforeach; ?>
            </div>

            <!-- Totales -->
            <div style="border-top:1px solid #F3F4F6;padding-top:14px;display:flex;flex-direction:column;gap:8px;font-size:.83rem;margin-bottom:14px">
                <div style="display:flex;justify-content:space-between;color:#4B5563">
                    <span>Subtotal</span><span style="font-weight:600">S/ <?= number_format($subtotal, 2) ?></span>
                </div>
                <div style="display:flex;justify-content:space-between;color:#4B5563">
                    <span>IGV (18%)</span><span style="font-weight:600">S/ <?= number_format($igv, 2) ?></span>
                </div>
                <div style="display:flex;justify-content:space-between;color:#4B5563">
                    <span>Envío</span>
                    <span style="font-weight:600;color:<?= $costoEnvio === 0.0 ? '#059669' : 'inherit' ?>">
                        <?= $costoEnvio === 0.0 ? '🎉 GRATIS' : 'S/ ' . number_format($costoEnvio, 2) ?>
                    </span>
                </div>
                <?php if ($costoEnvio > 0): ?>
                <p style="font-size:.7rem;color:#9CA3AF">Envío gratis en pedidos ≥ S/ 300</p>
                <?php endif; ?>
            </div>

            <div style="border-top:2px solid #F3F4F6;padding-top:14px;display:flex;justify-content:space-between;align-items:center;margin-bottom:18px">
                <span style="font-family:'Montserrat',sans-serif;font-weight:900;font-size:1rem">Total</span>
                <span style="font-family:'Montserrat',sans-serif;font-weight:900;font-size:1.35rem;color:#DC2626">
                    S/ <?= number_format($total, 2) ?>
                </span>
            </div>

            <button type="submit" class="btn-pagar">
                🔒 Confirmar pedido · S/ <?= number_format($total, 2) ?>
            </button>

            <p style="font-size:.7rem;color:#9CA3AF;text-align:center;margin-top:10px">
                Al confirmar aceptas nuestros <a href="terminos.php" style="color:#DC2626">Términos</a>
            </p>

            <div style="margin-top:14px;padding-top:14px;border-top:1px solid #F3F4F6;display:flex;flex-direction:column;gap:6px">
                <?php foreach (['🔒 Pago 100% seguro','📦 Envío a todo el Perú','🔄 Devolución en 7 días'] as $g): ?>
                <span style="font-size:.74rem;color:#6B7280"><?= $g ?></span>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>
</form>
</main>

<script>
document.querySelectorAll('input[name="metodo_pago"]').forEach(r => {
    r.addEventListener('change', function() {
        ['yape','plin','transferencia'].forEach(m => {
            document.getElementById('inst-'+m).style.display = 'none';
        });
        const id = 'inst-' + this.value;
        if (document.getElementById(id)) document.getElementById(id).style.display = 'block';
    });
    // Activar label visual
    r.closest('label').addEventListener('click', () => {
        document.querySelectorAll('.metodo-card').forEach(c => {
            c.style.borderColor = '#E5E7EB';
            c.style.background  = 'white';
        });
        r.closest('label').style.borderColor = '#DC2626';
        r.closest('label').style.background  = '#FFF5F5';
    });
});
</script>
</body>
</html>