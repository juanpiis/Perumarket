<?php
/**
 * ============================================================
 *  PERU-MARKET | ser-vendedor.php
 *  Solicitud para ser vendedor — formulario simplificado
 *  con subida de imágenes desde la computadora
 * ============================================================
 */
declare(strict_types=1);
require_once __DIR__ . '/conexion.php';

if (!estaLogueado()) {
    flashMensaje('error', 'Debes iniciar sesión para solicitar ser vendedor.');
    redirigir('login.php?redirect=ser-vendedor.php');
}

$usuarioId = (int)$_SESSION['usuario_id'];
$flash     = obtenerFlash();
$errores   = [];

if (tieneRol('vendedor', 'admin')) {
    redirigir('panel-vendedor.php');
}

$solicitudExistente = Database::fetchOne(
    'SELECT id, estado FROM solicitudes_vendedor WHERE usuario_id = ? ORDER BY created_at DESC LIMIT 1',
    [$usuarioId]
);

$planes = [
    'mensual'    => ['label' => 'Mensual',    'precio' => 29.90,  'dias' => 30,  'desc' => 'Ideal para empezar'],
    'trimestral' => ['label' => 'Trimestral', 'precio' => 79.90,  'dias' => 90,  'desc' => '🔥 Más popular'],
    'anual'      => ['label' => 'Anual',      'precio' => 279.90, 'dias' => 365, 'desc' => 'Mayor ahorro'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$solicitudExistente) {

    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        $errores[] = 'Token de seguridad inválido.';
    } else {
        $nombreTienda = trim(strip_tags($_POST['nombre_tienda'] ?? ''));
        $plan         = $_POST['plan'] ?? 'mensual';
        $metodoPago   = $_POST['metodo_pago'] ?? 'yape';
        $voucher      = trim(strip_tags($_POST['numero_voucher'] ?? ''));

        if (strlen($nombreTienda) < 3) $errores[] = 'El nombre de tu tienda debe tener al menos 3 caracteres.';
        if (!array_key_exists($plan, $planes)) $errores[] = 'Plan inválido.';
        if (!in_array($metodoPago, ['yape','plin','transferencia'], true)) $errores[] = 'Método de pago inválido.';
        if (strlen($voucher) < 4) $errores[] = 'Ingresa el número del voucher de pago.';

        if (empty($errores)) {
            Database::beginTransaction();
            try {
                Database::execute(
                    'INSERT INTO solicitudes_vendedor (usuario_id, nombre_tienda, estado) VALUES (?, ?, "pendiente")',
                    [$usuarioId, $nombreTienda]
                );
                Database::execute(
                    'INSERT INTO suscripciones (usuario_id, plan, monto, metodo_pago, numero_voucher, estado) VALUES (?, ?, ?, ?, ?, "pendiente")',
                    [$usuarioId, $plan, $planes[$plan]['precio'], $metodoPago, $voucher]
                );
                Database::commit();
                flashMensaje('exito', '¡Solicitud enviada! Verificaremos tu pago y activaremos tu cuenta en máximo 24 horas.');
                redirigir('ser-vendedor.php');
            } catch (Exception $e) {
                Database::rollback();
                $errores[] = 'Error al enviar la solicitud. Intenta de nuevo.';
            }
        }
    }
}

$carritoCount = cantidadCarrito();
?>
<!DOCTYPE html>
<html lang="es-PE">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Vende en Perú Market</title>
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;700;900&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
    *{box-sizing:border-box;margin:0;padding:0}
    body{font-family:'Inter',sans-serif;background:#F5F5F5}a{text-decoration:none}
    .topbar{background:linear-gradient(135deg,#B91C1C,#DC2626);padding:7px 20px;display:flex;justify-content:space-between;align-items:center}
    .btn-user{display:inline-flex;align-items:center;gap:6px;padding:7px 14px;border-radius:8px;font-size:.75rem;font-weight:700;border:2px solid rgba(255,255,255,.4);color:white;background:rgba(255,255,255,.12);font-family:'Montserrat',sans-serif;transition:all .2s}
    .btn-user:hover{background:rgba(255,255,255,.25)}
    .input{width:100%;border:1.5px solid #E5E7EB;border-radius:10px;padding:10px 14px;font-size:.88rem;font-family:'Inter',sans-serif;transition:all .2s;background:white}
    .input:focus{outline:none;border-color:#DC2626;box-shadow:0 0 0 3px rgba(220,38,38,.1)}
    .plan-card{border:2px solid #E5E7EB;border-radius:14px;padding:20px;cursor:pointer;transition:all .2s;position:relative;background:white;text-align:center}
    .plan-card.activo{border-color:#DC2626;background:#FFF5F5;box-shadow:0 0 0 3px rgba(220,38,38,.1)}
    .plan-card:hover{border-color:#DC2626}
    .metodo-card{border:2px solid #E5E7EB;border-radius:12px;padding:14px;cursor:pointer;transition:all .2s;display:flex;align-items:center;gap:10px;background:white}
    .metodo-card.activo{border-color:#DC2626;background:#FFF5F5}
    .metodo-card:hover{border-color:#DC2626}
    .btn-submit{width:100%;background:#DC2626;color:white;border:none;border-radius:14px;padding:15px;font-family:'Montserrat',sans-serif;font-weight:900;font-size:1rem;cursor:pointer;transition:all .2s}
    .btn-submit:hover{background:#B91C1C;box-shadow:0 6px 20px rgba(220,38,38,.35);transform:translateY(-1px)}
    .seccion{background:white;border-radius:16px;box-shadow:0 2px 10px rgba(0,0,0,.06);padding:24px;margin-bottom:16px}
    .seccion h2{font-family:'Montserrat',sans-serif;font-weight:800;font-size:1rem;color:#111;margin-bottom:16px;padding-bottom:12px;border-bottom:1px solid #F3F4F6}
    .benefit{display:flex;align-items:flex-start;gap:10px;padding:10px 0;border-bottom:.5px solid #F3F4F6}
    .benefit:last-child{border-bottom:none}
    .upload-zone{border:2px dashed #E5E7EB;border-radius:12px;padding:30px;text-align:center;cursor:pointer;transition:all .2s;background:#FAFAFA}
    .upload-zone:hover,.upload-zone.dragover{border-color:#DC2626;background:#FFF5F5}
    .preview-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(90px,1fr));gap:10px;margin-top:12px}
    .preview-item{position:relative;border-radius:10px;overflow:hidden;aspect-ratio:1/1}
    .preview-item img{width:100%;height:100%;object-fit:cover}
    .del-img{position:absolute;top:4px;right:4px;background:rgba(220,38,38,.9);color:white;border:none;border-radius:50%;width:22px;height:22px;font-size:.7rem;cursor:pointer;font-weight:700}
    @keyframes fadeUp{from{opacity:0;transform:translateY(10px)}to{opacity:1;transform:translateY(0)}}
    .fade-up{animation:fadeUp .4s ease forwards}
    </style>
</head>
<body>

<div class="topbar">
    <span style="font-size:.72rem;color:rgba(255,255,255,.9)">🇵🇪 Perú Market · Marketplace peruano</span>
    <div style="display:flex;gap:8px">
        <a href="index.php" class="btn-user">🏠 Inicio</a>
        <a href="carrito.php" class="btn-user">🛒 <?= $carritoCount > 0 ? "($carritoCount)" : "Carrito" ?></a>
        <a href="logout.php" class="btn-user" style="color:#FCA5A5">Salir</a>
    </div>
</div>

<div style="background:white;box-shadow:0 2px 12px rgba(0,0,0,.08);padding:12px 20px">
    <div style="max-width:1000px;margin:0 auto">
        <a href="index.php" style="display:inline-flex;align-items:center;gap:10px">
            <span style="background:#DC2626;color:white;font-family:'Montserrat',sans-serif;font-weight:900;font-size:.95rem;padding:7px 11px;border-radius:10px">PM</span>
            <span style="font-family:'Montserrat',sans-serif;font-weight:900;font-size:1.1rem"><span style="color:#DC2626">Perú</span>Market</span>
        </a>
    </div>
</div>

<div style="background:linear-gradient(135deg,#7F1D1D,#DC2626);padding:50px 20px;text-align:center;color:white;margin-bottom:32px">
    <div style="font-size:3rem;margin-bottom:12px">🏪</div>
    <h1 style="font-family:'Montserrat',sans-serif;font-weight:900;font-size:2rem;margin-bottom:10px">Vende en Perú Market</h1>
    <p style="font-size:1rem;opacity:.9;max-width:500px;margin:0 auto;line-height:1.6">Llega a miles de compradores en todo el Perú. Publica tus productos fácilmente.</p>
</div>

<main style="max-width:1000px;margin:0 auto;padding:0 16px 60px">

<?php if ($flash): ?>
<div class="fade-up" style="background:<?= $flash['tipo']==='exito'?'#F0FDF4':'#FEF2F2' ?>;border:1px solid <?= $flash['tipo']==='exito'?'#BBF7D0':'#FECACA' ?>;border-radius:12px;padding:16px 20px;margin-bottom:24px;font-size:.88rem;font-weight:600;color:<?= $flash['tipo']==='exito'?'#166534':'#991B1B' ?>">
    <?= $flash['tipo']==='exito'?'✅':'❌' ?> <?= e($flash['mensaje']) ?>
</div>
<?php endif; ?>

<?php if ($solicitudExistente): ?>
<div class="fade-up" style="background:white;border-radius:16px;box-shadow:0 2px 12px rgba(0,0,0,.07);padding:40px;text-align:center">
    <?php if ($solicitudExistente['estado'] === 'pendiente'): ?>
        <div style="font-size:4rem;margin-bottom:16px">⏳</div>
        <h2 style="font-family:'Montserrat',sans-serif;font-weight:900;font-size:1.4rem;color:#111;margin-bottom:8px">Tu solicitud está en revisión</h2>
        <p style="color:#6B7280;font-size:.9rem;max-width:400px;margin:0 auto">Verificaremos tu pago y activaremos tu cuenta en máximo <strong>24 horas hábiles</strong>.</p>
        <p style="font-size:.82rem;color:#9CA3AF;margin-top:12px">¿Dudas? <strong>soporte@perumarket.pe</strong></p>
    <?php elseif ($solicitudExistente['estado'] === 'aprobado'): ?>
        <div style="font-size:4rem;margin-bottom:16px">🎉</div>
        <h2 style="font-family:'Montserrat',sans-serif;font-weight:900;font-size:1.4rem;color:#059669;margin-bottom:8px">¡Ya eres vendedor!</h2>
        <p style="color:#6B7280;font-size:.9rem;margin-bottom:20px">Tu cuenta está activa. Ve a tu panel para publicar productos.</p>
        <a href="panel-vendedor.php" style="background:#DC2626;color:white;font-family:'Montserrat',sans-serif;font-weight:800;padding:13px 28px;border-radius:12px;display:inline-block">
            🏪 Ir a mi panel de vendedor
        </a>
    <?php else: ?>
        <div style="font-size:4rem;margin-bottom:16px">❌</div>
        <h2 style="font-family:'Montserrat',sans-serif;font-weight:900;font-size:1.4rem;color:#DC2626;margin-bottom:8px">Solicitud rechazada</h2>
        <p style="color:#6B7280;font-size:.9rem">Contáctanos: <strong>soporte@perumarket.pe</strong></p>
    <?php endif; ?>
</div>

<?php else: ?>
<div style="display:grid;grid-template-columns:1fr 320px;gap:24px;align-items:start">

    <div>
        <?php if (!empty($errores)): ?>
        <div style="background:#FEF2F2;border:1px solid #FECACA;border-radius:12px;padding:14px 18px;margin-bottom:20px">
            <?php foreach ($errores as $err): ?>
            <p style="font-size:.85rem;color:#991B1B;font-weight:600">⚠️ <?= e($err) ?></p>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <form method="POST" enctype="multipart/form-data" novalidate>
            <input type="hidden" name="csrf_token" value="<?= csrfToken() ?>">

            <!-- Nombre tienda -->
            <div class="seccion">
                <h2>🏪 Nombre de tu tienda</h2>
                <input type="text" name="nombre_tienda" class="input"
                       placeholder="Ej: Artesanías Quispe, TechPeru, Moda Andina..." required>
                <p style="font-size:.73rem;color:#9CA3AF;margin-top:6px">Así aparecerás ante los compradores.</p>
            </div>

            <!-- Imágenes de productos -->
            <div class="seccion">
                <h2>📸 Fotos de tus productos <span style="font-size:.78rem;font-weight:400;color:#9CA3AF">(opcional · máx. 5)</span></h2>
                <p style="font-size:.82rem;color:#6B7280;margin-bottom:12px">Sube fotos de lo que vas a vender. También puedes agregarlas después desde tu panel.</p>
                <div class="upload-zone" id="upload-zone" onclick="document.getElementById('input-imgs').click()">
                    <div style="font-size:2.5rem;margin-bottom:8px">📁</div>
                    <p style="font-size:.88rem;font-weight:700;color:#374151">Haz clic o arrastra imágenes aquí</p>
                    <p style="font-size:.75rem;color:#9CA3AF;margin-top:4px">JPG, PNG o WEBP · Máx. 2MB por imagen</p>
                </div>
                <input type="file" id="input-imgs" name="imagenes[]" multiple
                       accept="image/jpeg,image/png,image/webp" style="display:none"
                       onchange="previsualizarImagenes(this)">
                <div class="preview-grid" id="preview-grid"></div>
            </div>

            <!-- Planes -->
            <div class="seccion">
                <h2>💳 Elige tu plan</h2>
                <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:12px">
                    <?php foreach ($planes as $key => $plan): ?>
                    <div class="plan-card <?= $key==='mensual'?'activo':'' ?>" onclick="seleccionarPlan('<?= $key ?>',this)">
                        <?php if ($key==='trimestral'): ?>
                        <div style="position:absolute;top:-10px;left:50%;transform:translateX(-50%);background:#DC2626;color:white;font-size:.62rem;font-weight:700;padding:2px 10px;border-radius:10px;font-family:'Montserrat',sans-serif;white-space:nowrap">MÁS POPULAR</div>
                        <?php endif; ?>
                        <input type="radio" name="plan" value="<?= $key ?>" style="display:none" <?= $key==='mensual'?'checked':'' ?>>
                        <div style="font-family:'Montserrat',sans-serif;font-weight:800;font-size:.9rem;color:#111;margin-bottom:6px"><?= $plan['label'] ?></div>
                        <div style="font-family:'Montserrat',sans-serif;font-weight:900;font-size:1.5rem;color:#DC2626">S/ <?= number_format($plan['precio'],2) ?></div>
                        <div style="font-size:.72rem;color:#9CA3AF;margin-top:2px"><?= $plan['dias'] ?> días</div>
                        <div style="font-size:.75rem;color:#059669;font-weight:600;margin-top:6px"><?= $plan['desc'] ?></div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Método de pago -->
            <div class="seccion">
                <h2>📱 Método de pago</h2>
                <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:10px;margin-bottom:16px">
                    <?php foreach ([['yape','📱','Yape'],['plin','📱','Plin'],['transferencia','🏦','Transferencia']] as [$val,$ico,$nombre]): ?>
                    <div class="metodo-card <?= $val==='yape'?'activo':'' ?>" onclick="seleccionarMetodo('<?= $val ?>',this)">
                        <input type="radio" name="metodo_pago" value="<?= $val ?>" style="display:none" <?= $val==='yape'?'checked':'' ?>>
                        <span style="font-size:1.3rem"><?= $ico ?></span>
                        <span style="font-weight:700;font-size:.85rem;color:#111"><?= $nombre ?></span>
                    </div>
                    <?php endforeach; ?>
                </div>

                <div style="background:#F0FDF4;border:1px solid #BBF7D0;border-radius:10px;padding:14px;font-size:.82rem;color:#166534;line-height:1.9;margin-bottom:14px">
                    <p style="font-weight:700;margin-bottom:4px">💳 ¿Cómo pagar?</p>
                    <p>1. Abre Yape o Plin y envía el monto al: <strong>+51 900 000 000</strong></p>
                    <p>2. En el concepto escribe tu <strong>nombre completo o DNI</strong></p>
                    <p>3. Copia el código de operación y pégalo abajo</p>
                    <p style="font-size:.75rem;color:#9CA3AF;margin-top:6px">Transferencia BCP · Cta: 191-12345678-0-90</p>
                </div>

                <label style="display:block;font-size:.82rem;font-weight:700;color:#374151;margin-bottom:5px">Código del voucher *</label>
                <input type="text" name="numero_voucher" class="input" placeholder="Ej: 123456789" required>
                <p style="font-size:.73rem;color:#9CA3AF;margin-top:4px">Número de operación que aparece en tu comprobante.</p>
            </div>

            <button type="submit" class="btn-submit">
                🚀 Enviar solicitud para ser vendedor 🇵🇪
            </button>
        </form>
    </div>

    <!-- SIDEBAR -->
    <div style="position:sticky;top:16px">
        <div style="background:white;border-radius:16px;box-shadow:0 2px 10px rgba(0,0,0,.06);padding:24px;margin-bottom:14px">
            <h3 style="font-family:'Montserrat',sans-serif;font-weight:900;font-size:.95rem;color:#111;margin-bottom:14px">✨ ¿Qué incluye?</h3>
            <?php foreach ([
                ['🛒','Productos ilimitados','Sin límite de artículos'],
                ['📸','Sube tus fotos','Desde tu computadora o celular'],
                ['📊','Panel de ventas','Ve tus pedidos y ganancias'],
                ['💰','Retira tus ganancias','Yape, Plin o transferencia'],
                ['🇵🇪','Alcance nacional','Compradores en todo el Perú'],
                ['🔒','Soporte prioritario','Te ayudamos siempre'],
            ] as [$ico,$titulo,$desc]): ?>
            <div class="benefit">
                <span style="font-size:1.3rem;flex-shrink:0"><?= $ico ?></span>
                <div>
                    <div style="font-size:.85rem;font-weight:700;color:#111"><?= $titulo ?></div>
                    <div style="font-size:.75rem;color:#9CA3AF"><?= $desc ?></div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <div style="background:linear-gradient(135deg,#7F1D1D,#DC2626);border-radius:16px;padding:20px;color:white;text-align:center">
            <div style="font-size:2rem;margin-bottom:8px">🤝</div>
            <p style="font-family:'Montserrat',sans-serif;font-weight:800;font-size:.9rem;margin-bottom:6px">¿Tienes dudas?</p>
            <p style="font-size:.78rem;opacity:.9;margin-bottom:12px">Escríbenos antes de registrarte</p>
            <a href="mailto:soporte@perumarket.pe" style="background:white;color:#DC2626;font-family:'Montserrat',sans-serif;font-weight:800;font-size:.78rem;padding:8px 16px;border-radius:8px;display:inline-block">
                📧 soporte@perumarket.pe
            </a>
        </div>
    </div>
</div>
<?php endif; ?>
</main>

<script>
function seleccionarPlan(valor, el) {
    document.querySelectorAll('.plan-card').forEach(c => c.classList.remove('activo'));
    el.classList.add('activo');
    el.querySelector('input[type="radio"]').checked = true;
}
function seleccionarMetodo(valor, el) {
    document.querySelectorAll('.metodo-card').forEach(c => c.classList.remove('activo'));
    el.classList.add('activo');
    el.querySelector('input[type="radio"]').checked = true;
}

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
    document.getElementById('input-imgs').files = dt.files;
}

function eliminarImg(i) {
    archivos.splice(i, 1);
    renderPreviews();
}

const zone = document.getElementById('upload-zone');
zone.addEventListener('dragover', e => { e.preventDefault(); zone.classList.add('dragover'); });
zone.addEventListener('dragleave', () => zone.classList.remove('dragover'));
zone.addEventListener('drop', e => {
    e.preventDefault();
    zone.classList.remove('dragover');
    const files = Array.from(e.dataTransfer.files).filter(f => f.type.startsWith('image/'));
    const espacio = MAX_IMGS - archivos.length;
    archivos = [...archivos, ...files.slice(0, espacio)];
    renderPreviews();
});
</script>
</body>
</html>
