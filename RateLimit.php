<?php
/**
 * ============================================================
 *  PERU-MARKET | Lib/RateLimit.php
 *  Clase para gestión de límites de tasa (rate limiting)
 * ============================================================
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/conexion.php';

final class RateLimit
{
    private const WINDOW_SECONDS = 900; // 15 min
    private const MAX_ATTEMPTS   = 5;

    public static function verificar(string $accion, string $ip): array
    {
        $id = sha1($accion . '|' . $ip);

        $row = Database::fetchOne(
            'SELECT intentos, primer_intento_at, bloqueado_hasta
             FROM rate_limits
             WHERE id = ?
             LIMIT 1',
            [$id]
        );

        $now = time();

        if (!$row) {
            return ['bloqueado' => false, 'restantes' => self::MAX_ATTEMPTS, 'segundos' => 0];
        }

        if (!empty($row['bloqueado_hasta'])) {
            $bloqueadoHasta = (int)$row['bloqueado_hasta'];
            if ($now < $bloqueadoHasta) {
                return [
                    'bloqueado' => true,
                    'restantes' => 0,
                    'segundos' => max(0, $bloqueadoHasta - $now),
                ];
            }
        }

        $primer = !empty($row['primer_intento_at']) ? (int)$row['primer_intento_at'] : $now;
        if ($now - $primer >= self::WINDOW_SECONDS) {
            return ['bloqueado' => false, 'restantes' => self::MAX_ATTEMPTS, 'segundos' => 0];
        }

        $intentos = (int)($row['intentos'] ?? 0);
        $restantes = max(0, self::MAX_ATTEMPTS - $intentos);

        return ['bloqueado' => false, 'restantes' => $restantes, 'segundos' => 0];
    }

    public static function falloRegistrar(string $accion, string $ip): array
    {
        $id = sha1($accion . '|' . $ip);
        $now = time();

        $row = Database::fetchOne(
            'SELECT intentos, primer_intento_at, bloqueado_hasta
             FROM rate_limits
             WHERE id = ?
             LIMIT 1',
            [$id]
        );

        if (!$row) {
            $primerAt = $now;
            $intentos = 1;
            $bloqueadoHasta = null;
        } else {
            $primerAt = (int)($row['primer_intento_at'] ?? $now);
            $intentos = (int)($row['intentos'] ?? 0);

            // si ya pasó la ventana, reiniciar
            if ($now - $primerAt >= self::WINDOW_SECONDS) {
                $primerAt = $now;
                $intentos = 1;
                $bloqueadoHasta = null;
            } else {
                $intentos++;
                $bloqueadoHasta = null;
            }

            if ($intentos >= self::MAX_ATTEMPTS) {
                // bloquear por 15 min
                $bloqueadoHasta = $now + self::WINDOW_SECONDS;
            } else {
                $bloqueadoHasta = null;
            }
        }

        // upsert
        Database::execute(
            'INSERT INTO rate_limits (id, accion, ip, intentos, primer_intento_at, bloqueado_hasta)
             VALUES (?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
                intentos = VALUES(intentos),
                primer_intento_at = VALUES(primer_intento_at),
                bloqueado_hasta = VALUES(bloqueado_hasta)',
            [$id, $accion, $ip, $intentos, $primerAt, $bloqueadoHasta]
        );

        $segundos = 0;
        $bloqueado = false;
        if (!empty($bloqueadoHasta) && $now < (int)$bloqueadoHasta) {
            $bloqueado = true;
            $segundos = max(0, (int)$bloqueadoHasta - $now);
        }

        $restantes = max(0, self::MAX_ATTEMPTS - $intentos);

        return ['bloqueado' => $bloqueado, 'restantes' => $restantes, 'segundos' => $segundos];
    }

    public static function limpiar(string $accion, string $ip): void
    {
        $id = sha1($accion . '|' . $ip);
        Database::execute('DELETE FROM rate_limits WHERE id = ?', [$id]);
    }

    public static function formatearEspera(int $segundos): string
    {
        $m = intdiv($segundos, 60);
        $s = $segundos % 60;
        if ($m > 0) {
            return $m . ' min ' . $s . ' seg';
        }
        return $s . ' seg';
    }
}

