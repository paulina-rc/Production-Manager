<?php

// Comando del primer administrador: crea la cuenta o le devuelve el acceso.

declare(strict_types=1);

namespace App\Auth;

use App\Config;
use App\Database\Connection;
use Closure;
use DateTimeImmutable;
use DateTimeZone;
use PDOException;
use RuntimeException;
use Throwable;

/**
 * Lo usa backend/create-admin.php. Existe porque la primera cuenta no la puede
 * crear nadie desde las páginas, y porque si ningún administrador puede entrar,
 * tampoco hay quien le genere una contraseña temporal a otro.
 *
 * Lo que escribe nunca lleva hashes ni valores de config.php.
 */
final class CreateAdminCommand
{
    private const SUCCESS = 0;
    private const FAILURE = 1;

    /** Lo que cabe en users.email y users.full_name. */
    private const EMAIL_LENGTH = 150;
    private const NAME_LENGTH = 100;

    private const USAGE = <<<'TEXT'
        Uso:
          php backend/create-admin.php --email=CORREO --name="NOMBRE"
          php backend/create-admin.php --email=CORREO --recover
        TEXT;

    /** @var Closure(): int */
    private readonly Closure $clock;

    /**
     * Recibe dónde escribir para que las pruebas puedan revisarlo.
     *
     * @param Closure(string): mixed $output
     * @param Closure(string): mixed $errorOutput
     * @param (Closure(): int)|null $clock Hora actual en segundos.
     */
    public function __construct(
        private readonly string $configPath,
        private readonly Closure $output,
        private readonly Closure $errorOutput,
        ?Closure $clock = null,
    ) {
        $this->clock = $clock ?? time(...);
    }

    /**
     * @param string $sapi PHP_SAPI: desde dónde se cargó PHP.
     * @param list<string> $arguments Los del comando, sin el nombre del script.
     * @return int El código de salida: 0 si todo salió bien.
     */
    public function run(string $sapi, array $arguments): int
    {
        // Va antes que todo: desde la web no debe leer ni la configuración.
        if ($sapi !== 'cli') {
            return $this->fail('Este comando solo se puede usar desde la línea de comandos.');
        }

        try {
            $options = self::parse($arguments);
            $email = self::validEmail($options['email']);
            // Se valida antes de usar la base; con --recover no hay nombre.
            $name = $options['recover'] ? null : self::validName($options['name']);
            $accounts = new DatabaseAccountRepository(Connection::fromConfig(Config::load($this->configPath)));

            $name === null ? $this->recover($accounts, $email) : $this->create($accounts, $email, $name);
        } catch (Throwable $error) {
            return $this->fail(self::describe($error));
        }

        return self::SUCCESS;
    }

    private function create(AccountRepository $accounts, string $email, string $name): void
    {
        if ($accounts->findByEmail($email) !== null) {
            throw new RuntimeException(
                'Ya hay una cuenta con ese correo y no se cambió. Si es de un administrador que perdió el '
                . 'acceso, use --recover.',
            );
        }

        $password = TemporaryPassword::generate();
        $now = ($this->clock)();
        $expiresAt = TemporaryPassword::expiresAt($now);
        $accounts->createWithTemporaryPassword(
            $name,
            $email,
            Role::Admin,
            PasswordHasher::hash($password),
            $expiresAt,
            $now,
        );

        $this->show("Cuenta de administrador creada: {$email}", $password, $expiresAt);
    }

    private function recover(AccountRepository $accounts, string $email): void
    {
        $user = $accounts->findByEmail($email)?->user;

        if ($user === null) {
            throw new RuntimeException('No hay una cuenta con ese correo.');
        }

        // Reactivar o cambiar otras cuentas le toca a un administrador, desde el
        // sistema.
        if ($user->role !== Role::Admin) {
            throw new RuntimeException('Esa cuenta no es de un administrador y no se cambió.');
        }

        $password = TemporaryPassword::generate();
        $now = ($this->clock)();
        $expiresAt = TemporaryPassword::expiresAt($now);
        $accounts->recoverAccess($user->id, PasswordHasher::hash($password), $expiresAt, $now);

        $this->show("Acceso recuperado: {$user->email}", $password, $expiresAt);
    }

    /**
     * Va después de guardar: una contraseña que no quedó en la base no sirve.
     */
    private function show(string $title, string $password, DateTimeImmutable $expiresAt): void
    {
        $localExpiry = $expiresAt->setTimezone(new DateTimeZone('America/Costa_Rica'))->format('Y-m-d H:i');

        ($this->output)(
            "{$title}\n"
            . "Contraseña temporal: {$password}\n"
            . "Vence: {$localExpiry}, hora de Costa Rica\n\n"
            . "Anótela ahora: no se vuelve a mostrar. Hay que cambiarla al entrar.\n",
        );
    }

    /**
     * No usa getopt porque se salta en silencio lo que no conoce: quien pruebe
     * con --password creería que sirvió. El error no repite lo recibido, porque
     * podría ser una contraseña.
     *
     * @param list<string> $arguments
     * @return array{email: string, name: string, recover: bool}
     */
    private static function parse(array $arguments): array
    {
        $options = ['email' => '', 'name' => '', 'recover' => false];

        while ($arguments !== []) {
            $argument = array_shift($arguments);

            if ($argument === '--recover') {
                $options['recover'] = true;
                continue;
            }

            // Se acepta --email=CORREO y --email CORREO.
            $parts = explode('=', $argument, 2);
            $name = match ($parts[0]) {
                '--email' => 'email',
                '--name' => 'name',
                default => throw new RuntimeException(
                    "Hay una opción que no existe. La contraseña no se indica: la genera el comando.\n" . self::USAGE,
                ),
            };
            $options[$name] = $parts[1] ?? array_shift($arguments) ?? '';
        }

        if ($options['recover'] && $options['name'] !== '') {
            throw new RuntimeException("--name no se usa con --recover: el nombre no cambia.\n" . self::USAGE);
        }

        return $options;
    }

    /**
     * Queda sin espacios alrededor y en minúsculas, como en login_attempts.
     */
    private static function validEmail(string $value): string
    {
        $email = mb_strtolower(trim($value), 'UTF-8');

        return match (true) {
            $email === '' => throw new RuntimeException("Falta el correo.\n" . self::USAGE),
            mb_strlen($email, 'UTF-8') > self::EMAIL_LENGTH
                => throw new RuntimeException('El correo es muy largo. Use hasta 150 caracteres.'),
            filter_var($email, FILTER_VALIDATE_EMAIL) === false
                => throw new RuntimeException('El correo no es válido.'),
            default => $email,
        };
    }

    private static function validName(string $value): string
    {
        $name = trim($value);

        return match (true) {
            $name === '' => throw new RuntimeException("Falta el nombre.\n" . self::USAGE),
            // Según la terminal, una tilde puede llegar en otra codificación y
            // se guardaría dañada.
            !mb_check_encoding($name, 'UTF-8')
                => throw new RuntimeException('El nombre no se pudo leer. Use una terminal en UTF-8.'),
            mb_strlen($name, 'UTF-8') > self::NAME_LENGTH
                => throw new RuntimeException('El nombre es muy largo. Use hasta 100 caracteres.'),
            default => $name,
        };
    }

    private function fail(string $message): int
    {
        ($this->errorOutput)("Error: {$message}\n");

        return self::FAILURE;
    }

    /**
     * Igual que en MigrateCommand: los errores de la base pueden traer su nombre
     * o el usuario, así que de esos va solo el código.
     */
    private static function describe(Throwable $error): string
    {
        // PDOException también es una RuntimeException: por eso va primero.
        if ($error instanceof PDOException) {
            $number = $error->errorInfo[1] ?? 'desconocido';

            return "La base respondió con el error {$number} (SQLSTATE {$error->getCode()}).";
        }

        if ($error instanceof RuntimeException) {
            return $error->getMessage();
        }

        return sprintf('Fallo inesperado: %s en %s:%d.', $error::class, basename($error->getFile()), $error->getLine());
    }
}
