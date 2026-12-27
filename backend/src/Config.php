<?php

// Lee la configuración de la API y la revisa antes de que alguien la use.

declare(strict_types=1);

namespace App;

use RuntimeException;
use Throwable;

/**
 * Configuración ya validada.
 *
 * Se revisa completa al cargar para que un dato faltante se note de una vez,
 * con un mensaje claro, y no después como un fallo de conexión difícil de
 * entender.
 *
 * @phpstan-type DatabaseConfig array{host: string, port: int, name: string, user: string, password: string, charset: string}
 * @phpstan-type SessionConfig array{cookie_name?: string, cookie_secure?: bool, idle_minutes?: int}
 */
final class Config
{
    private const DATABASE_TYPES = [
        'host' => 'string',
        'port' => 'int',
        'name' => 'string',
        'user' => 'string',
        'password' => 'string',
        'charset' => 'string',
    ];

    private const SESSION_TYPES = [
        'cookie_name' => 'string',
        'cookie_secure' => 'bool',
        'idle_minutes' => 'int',
    ];

    /**
     * Es privado para que la única forma de tener una configuración sea
     * load(), que la valida. Las propiedades son readonly para que nada la
     * cambie a mitad de un pedido.
     *
     * @param DatabaseConfig $database
     * @param SessionConfig $session
     */
    private function __construct(
        private readonly array $database,
        private readonly array $session,
        private readonly bool $debug,
    ) {
    }

    /**
     * Recibe la ruta, en vez de tenerla fija, para poder cargar otro archivo
     * en las pruebas.
     *
     * @throws RuntimeException Si el archivo no existe o no es válido. El
     *     mensaje nombra las claves, nunca sus valores, porque termina en el
     *     registro del servidor.
     */
    public static function load(string $path): self
    {
        $values = self::read($path);
        $problems = self::findProblems($values);

        if ($problems !== []) {
            throw new RuntimeException('La configuración no es válida: ' . implode('; ', $problems) . '.');
        }

        // Solo pasan las claves conocidas: una de más no llega a la conexión.
        return new self(
            array_intersect_key($values['db'], self::DATABASE_TYPES),
            array_intersect_key($values['session'] ?? [], self::SESSION_TYPES),
            $values['debug'],
        );
    }

    /**
     * @return DatabaseConfig
     */
    public function database(): array
    {
        return $this->database;
    }

    /**
     * Trae solo las claves que el archivo indica. Los valores por defecto los
     * pone App\Auth\Session, para que estén en un solo lugar.
     *
     * @return SessionConfig
     */
    public function session(): array
    {
        return $this->session;
    }

    public function isDebug(): bool
    {
        return $this->debug;
    }

    /**
     * @return array<mixed>
     */
    private static function read(string $path): array
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new RuntimeException(
                "No se encontró o no se puede leer el archivo de configuración: {$path}. "
                . 'Se crea copiando backend/config.example.php.',
            );
        }

        // Se captura lo que el archivo imprima: si le falta <?php al inicio, PHP
        // no lo ejecuta, sino que lo escribe tal cual, y la contraseña saldría
        // en la respuesta de la API.
        $level = ob_get_level();
        ob_start();

        try {
            // require y no require_once: la segunda vez, require_once
            // devuelve true en lugar del array.
            $values = require $path;
        } catch (Throwable $error) {
            // No se copia el mensaje ni se encadena el error original: un
            // error de sintaxis puede citar el texto del archivo, y ahí está
            // la contraseña. La línea basta para encontrarlo.
            throw new RuntimeException(
                "El archivo de configuración tiene un error de PHP en la línea {$error->getLine()}.",
            );
        } finally {
            $hasOutput = self::discardOutput($level);
        }

        if ($hasOutput) {
            throw new RuntimeException(
                'El archivo de configuración no debe imprimir nada. Revise que empiece con "<?php", '
                . 'sin espacios ni líneas antes.',
            );
        }

        if (!is_array($values)) {
            throw new RuntimeException('El archivo de configuración debe devolver un array.');
        }

        return $values;
    }

    /**
     * Cierra los buffers abiertos por encima de $level, incluidos los que haya
     * abierto el propio archivo, y descarta su contenido.
     *
     * @return bool Si había algo escrito.
     */
    private static function discardOutput(int $level): bool
    {
        $hasOutput = false;

        while (ob_get_level() > $level) {
            $hasOutput = ob_get_clean() !== '' || $hasOutput;
        }

        return $hasOutput;
    }

    /**
     * Junta todos los problemas en vez de parar en el primero, para
     * corregirlos de una sola vez.
     *
     * @param array<mixed> $values
     * @return list<string>
     */
    private static function findProblems(array $values): array
    {
        $problems = [];
        $database = $values['db'] ?? null;

        if (!is_array($database)) {
            $problems[] = 'falta "db" o no es un array';
        } else {
            foreach (self::DATABASE_TYPES as $key => $type) {
                $problems[] = self::describeProblem($database, $key, $type, "db.{$key}");
            }

            // Quien copia la plantilla y olvida completarla debe enterarse
            // aquí. La contraseña sí puede ir vacía: es lo normal en una base
            // local.
            foreach (['host', 'name', 'user', 'charset'] as $key) {
                if (($database[$key] ?? null) === '') {
                    $problems[] = "\"db.{$key}\" está vacía";
                }
            }
        }

        $problems[] = self::describeProblem($values, 'debug', 'bool', 'debug');

        return [...array_values(array_filter($problems)), ...self::findSessionProblems($values)];
    }

    /**
     * La sección y sus claves son opcionales: solo se revisa lo que está.
     *
     * @param array<mixed> $values
     * @return list<string>
     */
    private static function findSessionProblems(array $values): array
    {
        if (!array_key_exists('session', $values)) {
            return [];
        }

        if (!is_array($values['session'])) {
            return ['"session" debe ser un array'];
        }

        $problems = [];

        foreach (array_intersect_key(self::SESSION_TYPES, $values['session']) as $key => $type) {
            $problems[] = self::describeProblem($values['session'], $key, $type, "session.{$key}");
        }

        return array_values(array_filter($problems));
    }

    /**
     * El tipo se exige exacto, sin convertir: el texto "false" en "debug"
     * contaría como verdadero y mostraría detalles internos.
     *
     * @param array<mixed> $values
     */
    private static function describeProblem(array $values, string $key, string $type, string $label): ?string
    {
        if (!array_key_exists($key, $values)) {
            return "falta \"{$label}\"";
        }

        return get_debug_type($values[$key]) === $type ? null : "\"{$label}\" debe ser de tipo {$type}";
    }
}
