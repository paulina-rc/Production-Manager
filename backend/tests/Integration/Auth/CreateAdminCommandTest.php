<?php

// Comprueba qué guarda create-admin.php, qué escribe y que la cuenta sirva para
// ingresar.
//
// Necesita una base de pruebas: ver tests/Support/TestDatabase.php. Lo que se
// rechaza antes de usar la base está en Unit/Auth/CreateAdminCommandTest.php.

declare(strict_types=1);

namespace App\Tests\Integration\Auth;

use App\Auth\CreateAdminCommand;
use App\Auth\PasswordRules;
use App\Database\Connection;
use App\Tests\Support\ApiClient;
use App\Tests\Support\AuthTables;
use App\Tests\Support\MemorySessionStorage;
use App\Tests\Support\TestDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

/**
 * Las pruebas que ingresan van en su propio proceso porque usan una sesión real
 * de PHP; el motivo está en Unit/Auth/SessionTest.php.
 */
final class CreateAdminCommandTest extends TestCase
{
    private const BACKEND = __DIR__ . '/../../..';
    private const NOW = 1_800_000_000;
    private const NOW_IN_UTC = '2027-01-15 08:00:00';
    private const EXPIRY_IN_UTC = '2027-01-18 08:00:00';
    private const EMAIL = '--email=' . AuthTables::EMAIL;

    private static Connection $connection;
    private static AuthTables $tables;

    private string $directory;
    private string $output = '';
    private string $errorOutput = '';

    public static function setUpBeforeClass(): void
    {
        self::$connection = TestDatabase::connect();
        self::$tables = new AuthTables(self::$connection);
    }

    protected function setUp(): void
    {
        self::$tables->create();
        $this->directory = sys_get_temp_dir() . '/create-admin-test-' . bin2hex(random_bytes(8));
        // Solo para este usuario: config.php lleva la clave de la base.
        mkdir($this->directory, 0700);
        $this->writeConfig(TestDatabase::settings());
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob($this->directory . '/*'));
        rmdir($this->directory);
        self::$tables->drop();
    }

    public function testCreatesAdminWithTemporaryPassword(): void
    {
        $code = $this->runCommand(['--email=  ANA@Example.com ', '--name= Ana Mora Peña ']);

        self::assertSame(0, $code, $this->errorOutput);
        $password = $this->shownPassword('Cuenta de administrador creada: ana@example.com');
        $user = $this->onlyUser();
        self::assertSame(
            [
                'id' => $user['id'],
                'full_name' => 'Ana Mora Peña',
                'email' => 'ana@example.com',
                'password_hash' => $user['password_hash'],
                'role' => 'admin',
                'is_active' => 1,
                'must_change_password' => 1,
                'temporary_password_expires_at' => self::EXPIRY_IN_UTC,
                'session_version' => 1,
                'last_login_at' => null,
                'created_at' => self::NOW_IN_UTC,
                'updated_at' => self::NOW_IN_UTC,
            ],
            $user,
        );
        self::assertTrue(password_verify($password, $user['password_hash']));
    }

    public function testExistingEmailIsNotChanged(): void
    {
        $id = self::$tables->insertUser(['role' => 'admin']);
        $before = self::$tables->user($id);

        // La base no distingue mayúsculas en el correo.
        self::assertSame(1, $this->runCommand(['--email=ANA@example.com', '--name=Otra Persona']));

        self::assertSame('', $this->output);
        self::assertStringContainsString('use --recover', $this->errorOutput);
        self::assertSame($before, $this->onlyUser());
    }

    #[DataProvider('activeStates')]
    public function testRecoverReplacesPasswordAndActivates(bool $isActive): void
    {
        $id = self::$tables->insertUser([
            'role' => 'admin',
            'is_active' => $isActive,
            'last_login_at' => '2026-12-20 00:00:00',
        ]);
        $otherId = self::$tables->insertUser(['role' => 'admin', 'email' => 'luis@example.com']);
        $before = self::$tables->user($id);
        $otherBefore = self::$tables->user($otherId);

        self::assertSame(0, $this->runCommand([self::EMAIL, '--recover']), $this->errorOutput);

        $password = $this->shownPassword('Acceso recuperado: ana@example.com');
        $after = self::$tables->user($id);
        self::assertSame(
            [
                ...$before,
                'password_hash' => $after['password_hash'],
                'is_active' => 1,
                'must_change_password' => 1,
                'temporary_password_expires_at' => self::EXPIRY_IN_UTC,
                'session_version' => 4,
                'updated_at' => self::NOW_IN_UTC,
            ],
            $after,
        );
        self::assertTrue(password_verify($password, $after['password_hash']));
        self::assertFalse(password_verify(AuthTables::PASSWORD, $after['password_hash']));
        self::assertSame($otherBefore, self::$tables->user($otherId));
    }

    /**
     * @return array<string, array{bool}>
     */
    public static function activeStates(): array
    {
        return ['active' => [true], 'inactive' => [false]];
    }

    #[DataProvider('otherRoles')]
    public function testRecoverRejectsOtherRoles(string $role): void
    {
        $id = self::$tables->insertUser(['role' => $role, 'is_active' => false]);
        $before = self::$tables->user($id);

        self::assertSame(1, $this->runCommand([self::EMAIL, '--recover']));

        self::assertSame('', $this->output);
        self::assertSame("Error: Esa cuenta no es de un administrador y no se cambió.\n", $this->errorOutput);
        self::assertSame($before, self::$tables->user($id));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function otherRoles(): array
    {
        return ['professor' => ['professor'], 'administration' => ['administration']];
    }

    public function testRecoverRejectsMissingAccount(): void
    {
        self::assertSame(1, $this->runCommand([self::EMAIL, '--recover']));

        self::assertSame("Error: No hay una cuenta con ese correo.\n", $this->errorOutput);
        self::assertSame([], self::$connection->fetchAll('SELECT id FROM users'));
    }

    public function testDatabaseErrorShowsOnlyItsCode(): void
    {
        self::$tables->drop();

        self::assertSame(1, $this->runCommand([self::EMAIL, '--name=Ana Mora']));

        self::assertSame('', $this->output);
        // El mensaje original incluye el nombre de la base.
        self::assertSame("Error: La base respondió con el error 1146 (SQLSTATE 42S02).\n", $this->errorOutput);
    }

    public function testConnectionErrorDoesNotShowConfigValues(): void
    {
        $settings = TestDatabase::settings();
        $settings['db'] = [...$settings['db'], 'user' => 'secret-user', 'password' => 'secret-password'];
        $this->writeConfig($settings);

        self::assertSame(1, $this->runCommand([self::EMAIL, '--name=Ana Mora']));

        self::assertStringContainsString('No se pudo conectar con la base de datos', $this->errorOutput);
        self::assertStringNotContainsString('secret', $this->errorOutput);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testCreatedAdminCanLogInAndMustChangePassword(): void
    {
        self::assertSame(0, $this->runCommand([self::EMAIL, '--name=Ana Mora'], time()), $this->errorOutput);

        $this->assertMustChangePassword(new ApiClient(self::$connection, new MemorySessionStorage()));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testRecoverClosesPreviousSession(): void
    {
        self::$tables->insertUser(['role' => 'admin']);
        $storage = new MemorySessionStorage();
        $client = new ApiClient(self::$connection, $storage);
        $client->logIn();
        self::assertSame(200, $client->request('GET', '/api/session')->status());

        self::assertSame(0, $this->runCommand([self::EMAIL, '--recover'], time()), $this->errorOutput);

        self::assertSame(401, $client->request('GET', '/api/session')->status());
        $this->assertMustChangePassword(new ApiClient(self::$connection, $storage));
    }

    /**
     * Corre una copia del script, con su propio config.php: nunca lee
     * backend/config.php.
     */
    public function testScriptPassesArgumentsAndExitCode(): void
    {
        $backend = var_export((string) realpath(self::BACKEND), true);
        copy(self::BACKEND . '/create-admin.php', "{$this->directory}/create-admin.php");
        file_put_contents("{$this->directory}/bootstrap.php", "<?php require {$backend} . '/bootstrap.php';");

        [$code, $this->output, $errorOutput] = $this->runScript([self::EMAIL, '--name=Ana Mora Peña']);
        self::assertSame([0, ''], [$code, $errorOutput]);
        $user = $this->onlyUser();
        self::assertSame('Ana Mora Peña', $user['full_name']);
        self::assertStringContainsString('Contraseña temporal: ', $this->output);

        [$code, $output, $errorOutput] = $this->runScript([self::EMAIL, '--name=Ana Mora Peña']);
        self::assertSame([1, ''], [$code, $output]);
        self::assertStringContainsString('use --recover', $errorOutput);
        self::assertSame($user, $this->onlyUser());
    }

    /**
     * @param list<string> $arguments
     */
    private function runCommand(array $arguments, int $now = self::NOW): int
    {
        $command = new CreateAdminCommand(
            "{$this->directory}/config.php",
            fn (string $text) => $this->output .= $text,
            fn (string $text) => $this->errorOutput .= $text,
            static fn (): int => $now,
        );

        return $command->run('cli', $arguments);
    }

    /**
     * @param list<string> $arguments
     * @return array{int, string, string} El código de salida, la salida y la
     *     salida de error.
     */
    private function runScript(array $arguments): array
    {
        $process = proc_open(
            [PHP_BINARY, "{$this->directory}/create-admin.php", ...$arguments],
            [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']],
            $pipes,
        );
        self::assertIsResource($process);
        fclose($pipes[0]);
        // Son textos cortos: no llenan la tubería mientras se lee la otra.
        $output = (string) stream_get_contents($pipes[1]);
        $errorOutput = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return [proc_close($process), $output, $errorOutput];
    }

    /**
     * Compara la salida completa: si llevara el hash, algo de la configuración o
     * la contraseña dos veces, no coincidiría.
     */
    private function shownPassword(string $title): string
    {
        self::assertSame('', $this->errorOutput);
        $password = $this->readPassword();
        self::assertNull(PasswordRules::check($password));
        self::assertSame(
            "{$title}\n"
            . "Contraseña temporal: {$password}\n"
            // Las 08:00 en UTC son las 02:00 en Costa Rica.
            . "Vence: 2027-01-18 02:00, hora de Costa Rica\n\n"
            . "Anótela ahora: no se vuelve a mostrar. Hay que cambiarla al entrar.\n",
            $this->output,
        );

        return $password;
    }

    private function readPassword(): string
    {
        self::assertSame(1, preg_match('/^Contraseña temporal: (\w{16})$/m', $this->output, $matches));

        return $matches[1];
    }

    private function assertMustChangePassword(ApiClient $client): void
    {
        // Pasa por la ruta real, que usa Login.
        $response = $client->request('POST', '/api/session', [
            'email' => AuthTables::EMAIL,
            'password' => $this->readPassword(),
        ]);

        self::assertSame(200, $response->status(), $response->body());
        $user = ApiClient::json($response)['data']['user'];
        self::assertSame('admin', $user['role']);
        self::assertTrue($user['must_change_password']);
    }

    /**
     * @return array<string, mixed>
     */
    private function onlyUser(): array
    {
        $users = self::$connection->fetchAll('SELECT * FROM users');
        self::assertCount(1, $users);

        return $users[0];
    }

    /**
     * @param array<string, mixed> $settings
     */
    private function writeConfig(array $settings): void
    {
        file_put_contents(
            "{$this->directory}/config.php",
            '<?php return ' . var_export($settings, true) . ';',
        );
    }
}
