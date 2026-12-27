<?php

// Límite de intentos de ingreso: cuenta los fallos y frena a quien los supera.

declare(strict_types=1);

namespace App\Auth;

use App\Database\Connection;
use App\Http\ApiError;
use Closure;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Las reglas están en docs/api/sesion.md.
 *
 * Quien lo llame debe pasar como IP $_SERVER['REMOTE_ADDR'], la dirección que se
 * conectó de verdad. X-Forwarded-For no sirve: lo escribe el cliente, y con
 * cambiarlo en cada pedido se saltaría el límite.
 *
 * No hay forma de borrar los fallos al ingresar bien. Si la hubiera, alguien con
 * una cuenta propia podría ingresar cada tanto para reiniciar la cuenta.
 */
final class RateLimiter
{
    /** Lo que cabe en login_attempts.email. */
    private const EMAIL_LENGTH = 150;

    private const KEEP_SECONDS = 24 * 60 * 60;

    /** El de las columnas DATETIME. */
    private const DATE_FORMAT = 'Y-m-d H:i:s';

    private readonly int $windowSeconds;
    private readonly int $pairMaxFailures;
    private readonly int $ipMaxFailures;

    /** @var Closure(): int */
    private readonly Closure $clock;

    /**
     * @param array{window_minutes?: int, pair_max_failures?: int, ip_max_failures?: int} $settings
     *     Lo que devuelve Config::loginLimits(); lo que falte toma el valor por
     *     defecto.
     * @param (Closure(): int)|null $clock Hora actual en segundos. Se puede
     *     cambiar para que las pruebas no tengan que esperar.
     */
    public function __construct(
        private readonly Connection $connection,
        array $settings = [],
        ?Closure $clock = null,
    ) {
        $this->windowSeconds = ($settings['window_minutes'] ?? 15) * 60;
        $this->pairMaxFailures = $settings['pair_max_failures'] ?? 5;
        $this->ipMaxFailures = $settings['ip_max_failures'] ?? 30;
        $this->clock = $clock ?? time(...);
    }

    /**
     * Se llama antes de revisar la contraseña.
     *
     * @throws ApiError 429 si se alcanzó alguno de los dos límites, con la
     *     espera más larga.
     */
    public function check(string $email, string $ip): void
    {
        $wait = max(
            $this->secondsToWait('email = ? AND ip = ?', [self::normalize($email), $ip], $this->pairMaxFailures),
            $this->secondsToWait('ip = ?', [$ip], $this->ipMaxFailures),
        );

        if ($wait > 0) {
            throw ApiError::tooManyRequests($wait);
        }
    }

    /**
     * Se llama cuando la respuesta es invalid_credentials. De paso borra los
     * fallos de más de 24 horas, para no depender de una tarea programada en el
     * servidor.
     */
    public function recordFailure(string $email, string $ip): void
    {
        $now = ($this->clock)();

        $this->connection->execute(
            'INSERT INTO login_attempts (email, ip, created_at) VALUES (?, ?, ?)',
            [self::normalize($email), $ip, self::toDate($now)],
        );
        $this->connection->execute(
            'DELETE FROM login_attempts WHERE created_at < ?',
            [self::toDate($now - self::KEEP_SECONDS)],
        );
    }

    /**
     * Con un máximo de 5, busca el quinto fallo más reciente. Si no existe, no
     * se alcanzó el límite. Si existe, hay que esperar a que ese salga de la
     * ventana, porque entonces quedan 4. No sirve el más viejo: si hay más de 5
     * fallos, al salir ese todavía quedarían 5.
     *
     * @param string $condition Texto fijo de esta clase, nunca datos del pedido.
     * @param list<string> $params
     * @return int 0 si no hay que esperar. Si hay que esperar es 1 o más, porque
     *     solo se buscan fallos que siguen dentro de la ventana.
     */
    private function secondsToWait(string $condition, array $params, int $maxFailures): int
    {
        $windowStart = ($this->clock)() - $this->windowSeconds;

        $failure = $this->connection->fetchOne(
            "SELECT created_at FROM login_attempts
            WHERE {$condition} AND created_at > ?
            ORDER BY created_at DESC
            LIMIT 1 OFFSET ?",
            [...$params, self::toDate($windowStart), $maxFailures - 1],
        );

        return $failure === null ? 0 : self::toTimestamp($failure['created_at']) - $windowStart;
    }

    /**
     * Así "Ana@… " y "ana@…" cuentan como el mismo correo. Se corta porque la
     * base rechaza un texto que no cabe: un correo larguísimo daría un error 500
     * y su fallo no se contaría.
     */
    private static function normalize(string $email): string
    {
        return mb_substr(mb_strtolower(trim($email), 'UTF-8'), 0, self::EMAIL_LENGTH, 'UTF-8');
    }

    /**
     * La hora sale de PHP y no de NOW(), para que las pruebas puedan cambiarla.
     * Siempre en UTC.
     */
    private static function toDate(int $timestamp): string
    {
        return gmdate(self::DATE_FORMAT, $timestamp);
    }

    private static function toTimestamp(string $date): int
    {
        return (new DateTimeImmutable($date, new DateTimeZone('UTC')))->getTimestamp();
    }
}
