<?php

// Comprueba quién puede ingresar, qué responde cada caso y qué queda guardado.
//
// Necesita una base de pruebas: ver tests/Support/TestDatabase.php. Lo que se
// rechaza antes de usar la base está en Unit/Auth/LoginValidationTest.php.

declare(strict_types=1);

namespace App\Tests\Integration\Auth;

use App\Auth\Account;
use App\Auth\AccountRepository;
use App\Auth\DatabaseAccountRepository;
use App\Auth\Login;
use App\Auth\RateLimiter;
use App\Auth\Role;
use App\Auth\Session;
use App\Auth\User;

use function App\Auth\verifiedHashes;

use App\Database\Connection;
use App\Http\ApiError;
use App\Http\Request;
use App\Tests\Support\ApiClient;
use App\Tests\Support\AuthTables;
use App\Tests\Support\MemorySessionStorage;
use App\Tests\Support\TestDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Cada prueba va en su propio proceso porque usa una sesión real de PHP; el
 * motivo está en Unit/Auth/SessionTest.php.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class LoginTest extends TestCase
{
    private const NOW = 1_800_000_000;
    private const NOW_IN_UTC = '2027-01-15 08:00:00';
    private const ONE_SECOND_AGO = '2027-01-15 07:59:59';
    private const WRONG_PASSWORD = 'equivocada2026';

    private static Connection $connection;
    private static AuthTables $tables;

    private MemorySessionStorage $storage;
    private Session $session;

    public static function setUpBeforeClass(): void
    {
        self::$connection = TestDatabase::connect();
        self::$tables = new AuthTables(self::$connection);
    }

    protected function setUp(): void
    {
        self::$tables->create();
        $this->storage = new MemorySessionStorage();
        $this->session = new Session([], static fn (): int => self::NOW, $this->storage);
    }

    protected function tearDown(): void
    {
        self::$tables->drop();
    }

    public function testBlockedAttemptIsRejectedBeforeReadingAccount(): void
    {
        self::$tables->insertUser();
        $this->failTimes(5);
        $accounts = $this->createMock(AccountRepository::class);
        $accounts->expects(self::never())->method('findByEmail');

        // Con la contraseña correcta: el límite vale igual.
        $error = $this->error(accounts: $accounts);

        self::assertSame(429, $error->status());
        self::assertSame('too_many_requests', $error->errorCode());
        self::assertSame(['Retry-After' => '900'], $error->headers());
        // Un intento frenado no suma otro fallo.
        self::assertCount(5, self::$tables->failures());
        $this->assertNoSession();
    }

    /**
     * @param array<string, bool|int|string|null>|null $account
     */
    #[DataProvider('invalidCredentials')]
    public function testInvalidCredentialsLookTheSameAndCount(?array $account, string $password): void
    {
        require __DIR__ . '/../../Support/password_verify_spy.php';

        if ($account !== null) {
            self::$tables->insertUser($account);
        }

        $error = $this->error($password);

        self::assertSame(401, $error->status());
        self::assertSame([], $error->headers());
        self::assertSame(
            ['error' => [
                'code' => 'invalid_credentials',
                'message' => 'El correo o la contraseña no son correctos.',
            ]],
            $error->toBody(),
        );
        self::assertSame([['email' => AuthTables::EMAIL, 'ip' => ApiClient::IP]], self::$tables->failures());
        $this->assertNoSession();

        // También sin cuenta se revisa una contraseña, y con el mismo costo: si
        // no, el tiempo de respuesta diría qué correos existen.
        self::assertCount(1, verifiedHashes());
        self::assertSame(
            password_get_info(AuthTables::PASSWORD_HASH),
            password_get_info(verifiedHashes()[0]),
        );
    }

    /**
     * @return array<string, array{array<string, bool|int|string|null>|null, string}>
     */
    public static function invalidCredentials(): array
    {
        $expired = ['must_change_password' => true, 'temporary_password_expires_at' => self::ONE_SECOND_AGO];

        return [
            'email without account' => [null, AuthTables::PASSWORD],
            'wrong password' => [[], self::WRONG_PASSWORD],
            'inactive account' => [['is_active' => false], AuthTables::PASSWORD],
            // El aviso de que venció es solo para quien conoce la contraseña y
            // tiene la cuenta activa.
            'expired temporary, wrong password' => [$expired, self::WRONG_PASSWORD],
            'expired temporary, inactive account' => [[...$expired, 'is_active' => false], AuthTables::PASSWORD],
        ];
    }

    public function testExpiredTemporaryPasswordDoesNotCountAsFailure(): void
    {
        $id = self::$tables->insertUser([
            'must_change_password' => true,
            'temporary_password_expires_at' => self::ONE_SECOND_AGO,
        ]);
        $before = self::$tables->user($id);

        $error = $this->error();

        self::assertSame(401, $error->status());
        self::assertSame('temporary_password_expired', $error->errorCode());
        self::assertSame(
            'Su contraseña temporal venció. Pida una nueva a un administrador.',
            $error->getMessage(),
        );
        self::assertSame([], self::$tables->failures());
        self::assertSame($before, self::$tables->user($id));
        $this->assertNoSession();
    }

    public function testSuccessOpensSessionAndRecordsLogin(): void
    {
        $id = self::$tables->insertUser();
        $before = self::$tables->user($id);

        // El correo se acepta con espacios alrededor.
        $user = $this->login()->attempt(
            ['email' => '  ' . AuthTables::EMAIL . ' ', 'password' => AuthTables::PASSWORD],
            ApiClient::IP,
        );

        self::assertEquals(new User($id, 'Ana Mora', AuthTables::EMAIL, Role::Professor, false), $user);
        self::assertSame($id, $this->session->userId());
        self::assertSame(3, $this->session->sessionVersion());
        self::assertMatchesRegularExpression('/\A[0-9a-f]{64}\z/', (string) $this->session->csrfToken());
        // Lo demás queda igual, también el hash, que ya tiene el costo actual.
        self::assertSame([...$before, 'last_login_at' => self::NOW_IN_UTC], self::$tables->user($id));
    }

    public function testValidTemporaryPasswordCanLogIn(): void
    {
        $id = self::$tables->insertUser([
            'must_change_password' => true,
            'temporary_password_expires_at' => '2027-01-15 08:00:01',
        ]);

        self::assertTrue($this->attempt()->mustChangePassword);
        self::assertSame($id, $this->session->userId());
    }

    public function testHashWithLowerCostIsUpdated(): void
    {
        $id = self::$tables->insertUser(['password_hash' => AuthTables::OLD_COST_HASH]);

        $this->attempt();

        $hash = self::$tables->user($id)['password_hash'];
        self::assertSame(password_get_info(AuthTables::PASSWORD_HASH), password_get_info($hash));
        self::assertTrue(password_verify(AuthTables::PASSWORD, $hash));
    }

    public function testSuccessKeepsPreviousFailures(): void
    {
        self::$tables->insertUser();
        $this->failTimes(4);

        $this->attempt();
        self::assertCount(4, self::$tables->failures());

        // El siguiente fallo es el quinto: el ingreso no reinició la cuenta.
        self::assertSame(401, $this->error(self::WRONG_PASSWORD)->status());
        self::assertSame(429, $this->error()->status());
    }

    public function testDatabaseFailureLeavesNoSession(): void
    {
        $user = new User(4, 'Ana Mora', AuthTables::EMAIL, Role::Professor, false);
        $accounts = $this->createMock(AccountRepository::class);
        $accounts->method('findByEmail')->willReturn(
            new Account($user, AuthTables::PASSWORD_HASH, true, 3, null),
        );
        $accounts->expects(self::once())->method('recordLogin')->willThrowException(
            new RuntimeException('Falla la base.'),
        );

        try {
            $this->attempt(accounts: $accounts);
            self::fail('Se esperaba el error de la base.');
        } catch (RuntimeException $error) {
            self::assertSame('Falla la base.', $error->getMessage());
        }

        $this->assertNoSession();
    }

    public function testRouteReturnsUserAndToken(): void
    {
        $id = self::$tables->insertUser();
        $client = $this->client();

        $response = $client->request('POST', '/api/session', [
            'email' => AuthTables::EMAIL,
            'password' => AuthTables::PASSWORD,
        ]);

        self::assertSame(200, $response->status());
        $data = ApiClient::json($response)['data'];
        self::assertSame(['user', 'csrf_token'], array_keys($data));
        self::assertSame(
            [
                'id' => $id,
                'full_name' => 'Ana Mora',
                'email' => AuthTables::EMAIL,
                'role' => 'professor',
                'must_change_password' => false,
            ],
            $data['user'],
        );
        self::assertMatchesRegularExpression('/\A[0-9a-f]{64}\z/', $data['csrf_token']);
        self::assertNotNull($client->sessionId);
    }

    public function testLoggingInAgainReplacesSessionWithoutToken(): void
    {
        self::$tables->insertUser();
        self::$tables->insertUser(['email' => 'luis@example.com', 'full_name' => 'Luis Rojas']);
        $client = $this->client();
        $oldToken = $client->logIn();
        $oldId = $client->sessionId;

        // logIn() no manda el token CSRF: esta ruta no lo exige.
        $newToken = $client->logIn('luis@example.com');

        self::assertNotSame($oldToken, $newToken);
        self::assertNotSame($oldId, $client->sessionId);
        // La anterior ya no existe en el servidor.
        self::assertSame([$client->sessionId], array_keys($this->storage->sessions));
        $user = ApiClient::json($client->request('GET', '/api/session'))['data']['user'];
        self::assertSame('Luis Rojas', $user['full_name']);
    }

    public function testRouteWithoutBodyIsInvalid(): void
    {
        $response = $this->client()->request('POST', '/api/session');

        self::assertSame(422, $response->status());
        self::assertSame(['email', 'password'], array_keys(ApiClient::json($response)['error']['fields']));
        self::assertSame([], self::$tables->failures());
    }

    public function testRouteOnlyAcceptsJsonContentType(): void
    {
        self::$tables->insertUser();
        $body = json_encode(['email' => AuthTables::EMAIL, 'password' => AuthTables::PASSWORD]);
        $client = $this->client();

        // Es el tipo que puede enviar un formulario de otro sitio.
        $response = $client->send(
            Request::create('POST', '/api/session', [], (string) $body, ['Content-Type' => 'text/plain']),
        );

        self::assertSame(400, $response->status());
        self::assertNull($client->sessionId);
    }

    private function login(?AccountRepository $accounts = null): Login
    {
        $clock = static fn (): int => self::NOW;

        return new Login(
            $accounts ?? new DatabaseAccountRepository(self::$connection),
            new RateLimiter(self::$connection, [], $clock),
            $this->session,
            $clock,
        );
    }

    private function attempt(string $password = AuthTables::PASSWORD, ?AccountRepository $accounts = null): User
    {
        return $this->login($accounts)->attempt(
            ['email' => AuthTables::EMAIL, 'password' => $password],
            ApiClient::IP,
        );
    }

    private function error(string $password = AuthTables::PASSWORD, ?AccountRepository $accounts = null): ApiError
    {
        try {
            $this->attempt($password, $accounts);
        } catch (ApiError $error) {
            return $error;
        }

        self::fail('Se esperaba un ApiError.');
    }

    private function failTimes(int $times): void
    {
        $limiter = new RateLimiter(self::$connection, [], static fn (): int => self::NOW);

        for ($i = 0; $i < $times; $i++) {
            $limiter->recordFailure(AuthTables::EMAIL, ApiClient::IP);
        }
    }

    private function client(): ApiClient
    {
        return new ApiClient(self::$connection, $this->storage);
    }

    private function assertNoSession(): void
    {
        self::assertFalse($this->session->isActive());
        self::assertSame(PHP_SESSION_NONE, session_status());
        self::assertSame([], $this->storage->sessions);
    }
}
