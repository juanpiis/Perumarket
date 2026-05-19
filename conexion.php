<?php
/**
 * ============================================================
 *  PERU-MARKET | conexion.php
 *  Clase Database con PDO + helpers de seguridad
 * ============================================================
 */

declare(strict_types=1);

// ── Configuración de errores (cambiar en producción) ─────────
ini_set('display_errors', '0');
ini_set('log_errors',     '1');
error_reporting(E_ALL);

// ── Zona horaria peruana ──────────────────────────────────────
date_default_timezone_set('America/Lima');

// ── Constantes de conexión ────────────────────────────────────
// En producción usa variables de entorno: getenv('DB_HOST')
define('DB_HOST',    getenv('DB_HOST')    ?: 'localhost');
define('DB_PORT',    getenv('DB_PORT')    ?: '3306');
define('DB_NAME',    getenv('DB_NAME')    ?: 'perumarket');
define('DB_USER',    getenv('DB_USER')    ?: 'root');
define('DB_PASS',    getenv('DB_PASS')    ?: '');
define('DB_CHARSET', 'utf8mb4');

define('APP_NAME',    'Perú Market');
define('APP_URL',     getenv('APP_URL') ?: 'http://localhost/perumarket');
define('APP_VERSION', '1.0.0');

// ── Gestión de sesión segura ──────────────────────────────────
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 86400,          // 24 horas
        'path'     => '/',
        'secure'   => isset($_SERVER['HTTPS']),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_name('PERUMARKET_SES');
    session_start();
    // Regenerar ID en cada inicio para evitar session fixation
    if (empty($_SESSION['_iniciada'])) {
        session_regenerate_id(true);
        $_SESSION['_iniciada'] = true;
    }
}

/**
 * Clase singleton para gestionar la conexión PDO.
 */
final class Database
{
    private static ?PDO $instance = null;

    private function __construct() {}
    private function __clone()    {}

    public static function getInstance(): PDO
    {
        if (self::$instance === null) {
            $dsn = sprintf(
                'mysql:host=%s;port=%s;dbname=%s;charset=%s',
                DB_HOST, DB_PORT, DB_NAME, DB_CHARSET
            );

            $opciones = [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
                PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci",
                PDO::ATTR_PERSISTENT         => false,
            ];

            try {
                self::$instance = new PDO($dsn, DB_USER, DB_PASS, $opciones);
            } catch (PDOException $e) {
                // Nunca exponer detalles de conexión al usuario final
                error_log('[PERUMARKET] Error de BD: ' . $e->getMessage());
                http_response_code(503);
                die(json_encode([
                    'error' => true,
                    'mensaje' => 'Servicio temporalmente no disponible. Intenta más tarde.'
                ]));
            }
        }

        return self::$instance;
    }

    /** Ejecuta una consulta preparada y devuelve todos los resultados */
    public static function fetchAll(string $sql, array $params = []): array
    {
        $stmt = self::getInstance()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /** Ejecuta una consulta preparada y devuelve el primer resultado */
    public static function fetchOne(string $sql, array $params = []): ?array
    {
        $stmt = self::getInstance()->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /** Ejecuta INSERT/UPDATE/DELETE y devuelve el número de filas afectadas */
    public static function execute(string $sql, array $params = []): int
    {
        $stmt = self::getInstance()->prepare($sql);
        $stmt->execute($params);
        return $stmt->rowCount();
    }

    /** Último ID insertado */
    public static function lastInsertId(): string
    {
        return self::getInstance()->lastInsertId();
    }

    /** Iniciar transacción */
    public static function beginTransaction(): void
    {
        self::getInstance()->beginTransaction();
    }

    /** Confirmar transacción */
    public static function commit(): void
    {
        self::getInstance()->commit();
    }

    /** Revertir transacción */
    public static function rollback(): void
    {
        self::getInstance()->rollBack();
    }
}

// ── Alias corto global ────────────────────────────────────────
function db(): PDO { return Database::getInstance(); }

// ============================================================
//  HELPERS DE SEGURIDAD Y UTILIDAD
// ============================================================

/**
 * Sanitiza una cadena para output HTML.
 * NUNCA uses htmlspecialchars directamente en el código; usa esta función.
 */
function e(string $valor): string
{
    return htmlspecialchars($valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Hashea una contraseña usando bcrypt (costo 12).
 */
function hashPassword(string $password): string
{
    return password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
}

/**
 * Verifica una contraseña contra su hash.
 */
function verifyPassword(string $password, string $hash): bool
{
    return password_verify($password, $hash);
}

/**
 * Valida un token CSRF.
 */
function csrfToken(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verifyCsrf(string $token): bool
{
    return isset($_SESSION['csrf_token']) &&
           hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Formatea un precio en soles peruanos.
 */
function formatoPEN(float $monto): string
{
    return 'S/ ' . number_format($monto, 2, '.', ',');
}

/**
 * Genera un slug URL-amigable.
 */
function generarSlug(string $texto): string
{
    $texto = mb_strtolower($texto, 'UTF-8');
    $mapa  = [
        'á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u',
        'ä'=>'a','ë'=>'e','ï'=>'i','ö'=>'o','ü'=>'u',
        'ñ'=>'n','ç'=>'c','à'=>'a','è'=>'e','ù'=>'u',
    ];
    $texto = strtr($texto, $mapa);
    $texto = preg_replace('/[^a-z0-9\s-]/', '', $texto);
    $texto = preg_replace('/[\s-]+/', '-', trim($texto));
    return $texto;
}

/**
 * Redirige y termina la ejecución.
 */
function redirigir(string $url): never
{
    header('Location: ' . $url);
    exit;
}

/**
 * Verifica si el usuario está logueado.
 */
function estaLogueado(): bool
{
    return !empty($_SESSION['usuario_id']);
}

/**
 * Verifica si el usuario tiene un rol.
 */
function tieneRol(string ...$roles): bool
{
    return estaLogueado() && in_array($_SESSION['usuario_rol'] ?? '', $roles, true);
}

/**
 * Devuelve la cantidad de ítems en el carrito (sesión).
 */
function cantidadCarrito(): int
{
    return (int)($_SESSION['carrito_count'] ?? 0);
}

/**
 * Actualiza el contador del carrito en sesión.
 */
function actualizarContadorCarrito(): void
{
    $sesionId = session_id();
    $usuarioId = $_SESSION['usuario_id'] ?? null;

    if ($usuarioId) {
        $row = Database::fetchOne(
            'SELECT SUM(cantidad) AS total FROM carrito WHERE usuario_id = ?',
            [$usuarioId]
        );
    } else {
        $row = Database::fetchOne(
            'SELECT SUM(cantidad) AS total FROM carrito WHERE sesion_id = ?',
            [$sesionId]
        );
    }

    $_SESSION['carrito_count'] = (int)($row['total'] ?? 0);
}

/**
 * Establece un mensaje flash para mostrar en la siguiente request.
 */
function flashMensaje(string $tipo, string $mensaje): void
{
    $_SESSION['flash'] = ['tipo' => $tipo, 'mensaje' => $mensaje];
}

/**
 * Obtiene y elimina el mensaje flash.
 */
function obtenerFlash(): ?array
{
    if (isset($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

/**
 * Genera estrellas HTML según calificación.
 */
function generarEstrellas(float $calificacion, int $total = 5): string
{
    $html  = '<span class="estrellas" aria-label="' . $calificacion . ' de 5 estrellas">';
    for ($i = 1; $i <= $total; $i++) {
        if ($calificacion >= $i) {
            $html .= '<span class="estrella llena">★</span>';
        } elseif ($calificacion >= $i - 0.5) {
            $html .= '<span class="estrella media">★</span>';
        } else {
            $html .= '<span class="estrella vacia">☆</span>';
        }
    }
    $html .= '</span>';
    return $html;
}
