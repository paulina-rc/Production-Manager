<?php

// Conexión con la base de datos: consultas preparadas y transacciones.

declare(strict_types=1);

namespace App\Database;

use App\Config;
use PDO;
use PDOException;
use PDOStatement;
use RuntimeException;
use Throwable;

/**
 * Envuelve PDO para que toda la API use la misma configuración y no haya otra
 * forma de consultar que con parámetros preparados.
 */
final class Connection
{
    /**
     * Se fija en cada conexión para no depender de cómo esté configurado el
     * servidor, que puede ser MySQL o MariaDB:
     * - time_zone: las horas se guardan en UTC. Va como desfase porque los
     *   nombres de zona necesitan tablas que no siempre están instaladas.
     * - sql_mode estricto: un dato que no cabe falla en vez de guardarse
     *   cortado.
     */
    private const INIT_COMMAND = "SET time_zone = '+00:00', "
        . "sql_mode = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'";

    private ?PDO $pdo = null;

    private function __construct(private readonly Config $config)
    {
    }

    /**
     * No conecta todavía: la conexión se abre en la primera consulta. Así, lo
     * que no usa datos, como el enrutador y sus pruebas, no necesita una base.
     */
    public static function fromConfig(Config $config): self
    {
        return new self($config);
    }

    /**
     * @param array<int|string, bool|int|float|string|null> $params
     * @return list<array<string, mixed>>
     */
    public function fetchAll(string $sql, array $params = []): array
    {
        return $this->run($sql, $params)->fetchAll();
    }

    /**
     * Devuelve la primera fila, o null si no hay ninguna.
     *
     * @param array<int|string, bool|int|float|string|null> $params
     * @return array<string, mixed>|null
     */
    public function fetchOne(string $sql, array $params = []): ?array
    {
        $row = $this->run($sql, $params)->fetch();

        return $row === false ? null : $row;
    }

    /**
     * Devuelve las filas afectadas. Un UPDATE que deja los mismos valores
     * cuenta 0, así que un 0 no prueba que el registro no exista.
     *
     * @param array<int|string, bool|int|float|string|null> $params
     */
    public function execute(string $sql, array $params = []): int
    {
        return $this->run($sql, $params)->rowCount();
    }

    public function lastInsertId(): int
    {
        return (int) $this->pdo()->lastInsertId();
    }

    /**
     * Guarda todo lo que hace el callback, o nada.
     *
     * Si ya hay una transacción abierta, el callback se une a ella y decide la
     * más externa. Así un servicio puede llamar a otro sin que el de adentro
     * confirme antes de que termine el de afuera.
     *
     * No sirve para deshacer migraciones: CREATE TABLE, ALTER TABLE y otros
     * comandos que cambian la estructura confirman solos en MySQL y MariaDB,
     * junto con lo que estaba pendiente. Ver docs/decisiones/0006-migraciones.md.
     *
     * @template T
     * @param callable(self): T $callback
     * @return T
     */
    public function transaction(callable $callback): mixed
    {
        $pdo = $this->pdo();

        if ($pdo->inTransaction()) {
            return $callback($this);
        }

        $pdo->beginTransaction();

        try {
            $result = $callback($this);
            $pdo->commit();

            return $result;
        } catch (Throwable $error) {
            $this->rollBack($pdo);

            throw $error;
        }
    }

    private function rollBack(PDO $pdo): void
    {
        // Puede que ya no haya transacción, si un cambio de estructura la
        // confirmó.
        if (!$pdo->inTransaction()) {
            return;
        }

        try {
            $pdo->rollBack();
        } catch (PDOException) {
            // Si se perdió la conexión, el servidor deshace solo. Este fallo se
            // calla para no tapar el error original, que explica qué pasó.
        }
    }

    /**
     * @param array<int|string, bool|int|float|string|null> $params
     */
    private function run(string $sql, array $params): PDOStatement
    {
        $statement = $this->pdo()->prepare($sql);

        foreach ($params as $key => $value) {
            // Los parámetros con ? se numeran desde 1, pero el array desde 0.
            $name = is_int($key) ? $key + 1 : $key;

            // Se indica el tipo porque PDO manda todo como texto si no se le
            // dice, y false llegaría como '', que una columna numérica rechaza.
            match (true) {
                is_bool($value) => $statement->bindValue($name, (int) $value, PDO::PARAM_INT),
                is_int($value) => $statement->bindValue($name, $value, PDO::PARAM_INT),
                $value === null => $statement->bindValue($name, null, PDO::PARAM_NULL),
                default => $statement->bindValue($name, $value),
            };
        }

        $statement->execute();

        return $statement;
    }

    private function pdo(): PDO
    {
        return $this->pdo ??= $this->connect();
    }

    private function connect(): PDO
    {
        $database = $this->config->database();
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            $database['host'],
            $database['port'],
            $database['name'],
            $database['charset'],
        );

        try {
            return new PDO($dsn, $database['user'], $database['password'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                // Con consultas preparadas por el servidor, los enteros llegan
                // como int y los DECIMAL como texto, sin redondeos.
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::MYSQL_ATTR_INIT_COMMAND => self::INIT_COMMAND,
            ]);
        } catch (PDOException $error) {
            // No se copia el mensaje ni se encadena el error original: trae el
            // usuario y el servidor, y su traza puede traer la contraseña. El
            // código basta para saber qué falló.
            $code = $error->getCode();
            $detail = $code === 0 ? '' : " (código {$code})";

            throw new RuntimeException("No se pudo conectar con la base de datos{$detail}.");
        }
    }
}
