<?php

// Comprueba cuándo se frena el ingreso y cuánto hay que esperar.
//
// Necesita la misma base de pruebas que MigratorTest, con las mismas variables
// de entorno. Sin TEST_DB_NAME, estas pruebas se saltan.

declare(strict_types=1);

namespace App\Tests\Integration\Auth;

use App\Auth\RateLimiter;
use App\Config;
use App\Database\Connection;
use App\Http\ApiError;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RateLimiterTest extends TestCase
{
    private const MIGRATION = __DIR__ . '/../../../migrations/0002_create_login_attempts.sql';
    private const EMAIL = 'ana@example.com';
    private const IP = '192.0.2.1';
    private const MINUTE = 60;
    private const HOUR = 60 * self::MINUTE;

    private static Connection $connection;

    private int $now = 1_800_000_000;

    public static function setUpBeforeClass(): void
    {
        $name = (string) getenv('TEST_DB_NAME');

        if ($name === '') {
            self::markTestSkipped('Falta TEST_DB_NAME: no hay una base de pruebas.');
        }

        // Estas pruebas borran login_attempts.
        if (!str_ends_with($name, '_test')) {
            self::fail('El nombre de la base de pruebas debe terminar en "_test".');
        }

        self::$connection = self::connect($name);
    }

    protected function setUp(): void
    {
        // También antes: una corrida interrumpida no llega a tearDown.
        self::dropTable();
        // Se usa la migración real para probar con sus columnas y largos.
        self::$connection->execute((string) file_get_contents(self::MIGRATION));
    }

    protected function tearDown(): void
    {
        self::dropTable();
    }

    public function testPairIsBlockedAtFifthFailure(): void
    {
        $this->fail4Times();
        self::assertNull($this->wait());

        $this->limiter()->recordFailure(self::EMAIL, self::IP);
        self::assertSame(15 * self::MINUTE, $this->wait());
    }

    public function testPairLimitDoesNotAffectOtherEmailOrIp(): void
    {
        $this->fail4Times();
        $this->limiter()->recordFailure(self::EMAIL, self::IP);

        self::assertNotNull($this->wait());
        self::assertNull($this->wait(email: 'luis@example.com'));
        self::assertNull($this->wait(ip: '192.0.2.2'));
    }

    public function testIpIsBlockedAtThirtiethFailureWithDifferentEmails(): void
    {
        for ($i = 1; $i <= 29; $i++) {
            $this->limiter()->recordFailure("persona{$i}@example.com", self::IP);
        }

        self::assertNull($this->wait());

        $this->limiter()->recordFailure('persona30@example.com', self::IP);

        self::assertSame(15 * self::MINUTE, $this->wait());
        self::assertNull($this->wait(ip: '192.0.2.2'));
    }

    public function testFailuresOutsideWindowDoNotCount(): void
    {
        $this->limiter()->recordFailure(self::EMAIL, self::IP);
        $this->now += 16 * self::MINUTE;
        $this->fail4Times();

        self::assertNull($this->wait());
    }

    public function testRetryAfterIsExactlyWhenLimitStopsApplying(): void
    {
        $this->fail4Times();
        $this->now += 5 * self::MINUTE;
        $this->limiter()->recordFailure(self::EMAIL, self::IP);

        // Hay que esperar a que salgan de la ventana los primeros.
        self::assertSame(10 * self::MINUTE, $this->wait());

        $this->now += 10 * self::MINUTE - 1;
        self::assertSame(1, $this->wait());

        $this->now += 1;
        self::assertNull($this->wait());
    }

    public function testRetryAfterDoesNotUseOldestWhenThereAreMoreFailures(): void
    {
        // Seis fallos, uno por minuto. Al salir el primero todavía quedan
        // cinco: hay que esperar a que salga el segundo.
        for ($i = 0; $i < 6; $i++) {
            $this->limiter()->recordFailure(self::EMAIL, self::IP);
            $this->now += self::MINUTE;
        }

        // El primero fue hace 6 minutos y el segundo, hace 5.
        self::assertSame(10 * self::MINUTE, $this->wait());
    }

    /**
     * @param array<string, int> $settings
     * @param list<string> $emails Un fallo cada 100 segundos.
     */
    #[DataProvider('bothLimits')]
    public function testLongestWaitWinsWhenBothLimitsApply(array $settings, array $emails): void
    {
        foreach ($emails as $email) {
            $this->limiter()->recordFailure($email, self::IP);
            $this->now += 100;
        }

        // Un límite pide esperar 600 segundos y el otro, 700.
        self::assertSame(700, $this->wait(settings: $settings));
    }

    /**
     * @return array<string, array{array<string, int>, list<string>}>
     */
    public static function bothLimits(): array
    {
        $other = 'luis@example.com';

        return [
            'pair is longer' => [
                ['pair_max_failures' => 2, 'ip_max_failures' => 3],
                [$other, self::EMAIL, self::EMAIL],
            ],
            'ip is longer' => [
                ['pair_max_failures' => 2, 'ip_max_failures' => 2],
                [self::EMAIL, self::EMAIL, $other],
            ],
        ];
    }

    public function testEmailIgnoresCaseAndOuterSpaces(): void
    {
        $this->fail4Times();
        $this->limiter()->recordFailure('  ANA@Example.com ', self::IP);

        self::assertNotNull($this->wait());
        self::assertNotNull($this->wait(email: ' Ana@EXAMPLE.com  '));
        self::assertSame([self::EMAIL], self::storedEmails());
    }

    public function testVeryLongEmailIsCut(): void
    {
        // Con ñ, para que cortar por bytes no dé el mismo resultado.
        $email = str_repeat('ñ', 500);

        for ($i = 0; $i < 5; $i++) {
            $this->limiter()->recordFailure($email, self::IP);
        }

        self::assertNotNull($this->wait(email: $email));
        self::assertSame([str_repeat('ñ', 150)], self::storedEmails());
    }

    public function testRecordFailureDeletesFailuresOlderThan24Hours(): void
    {
        $start = $this->now;
        $this->limiter()->recordFailure('vieja@example.com', self::IP);
        $this->now = $start + 1;
        $this->limiter()->recordFailure('limite@example.com', self::IP);

        // La primera tiene 24 horas y un segundo; la segunda, 24 horas justas.
        $this->now = $start + 24 * self::HOUR + 1;
        $this->limiter()->recordFailure('nueva@example.com', self::IP);

        self::assertSame(['limite@example.com', 'nueva@example.com'], self::storedEmails());
    }

    public function testDateIsStoredInUtc(): void
    {
        $this->limiter()->recordFailure(self::EMAIL, self::IP);

        self::assertSame(
            ['created_at' => '2027-01-15 08:00:00'],
            self::$connection->fetchOne('SELECT created_at FROM login_attempts'),
        );
    }

    public function testSettingsReplaceDefaults(): void
    {
        $this->limiter()->recordFailure(self::EMAIL, self::IP);

        self::assertNull($this->wait());
        self::assertSame(
            2 * self::MINUTE,
            $this->wait(settings: ['window_minutes' => 2, 'pair_max_failures' => 1]),
        );
    }

    private function fail4Times(): void
    {
        for ($i = 0; $i < 4; $i++) {
            $this->limiter()->recordFailure(self::EMAIL, self::IP);
        }
    }

    /**
     * @param array<string, int> $settings
     */
    private function limiter(array $settings = []): RateLimiter
    {
        return new RateLimiter(self::$connection, $settings, fn (): int => $this->now);
    }

    /**
     * Los segundos de Retry-After, o null si el intento se permite.
     *
     * @param array<string, int> $settings
     */
    private function wait(string $email = self::EMAIL, string $ip = self::IP, array $settings = []): ?int
    {
        try {
            $this->limiter($settings)->check($email, $ip);
        } catch (ApiError $error) {
            self::assertSame(429, $error->status());

            return (int) $error->headers()['Retry-After'];
        }

        return null;
    }

    /**
     * @return list<string> Sin repetir.
     */
    private static function storedEmails(): array
    {
        // BINARY distingue mayúsculas; sin él, la base juntaría las dos formas.
        $rows = self::$connection->fetchAll(
            'SELECT email FROM login_attempts GROUP BY BINARY email, email ORDER BY MIN(id)',
        );

        return array_column($rows, 'email');
    }

    private static function dropTable(): void
    {
        self::$connection->execute('DROP TABLE IF EXISTS login_attempts');
    }

    /**
     * Config solo se carga desde un archivo, así que se escribe uno temporal.
     */
    private static function connect(string $name): Connection
    {
        $values = [
            'db' => [
                'host' => getenv('TEST_DB_HOST') ?: '127.0.0.1',
                'port' => (int) (getenv('TEST_DB_PORT') ?: 3306),
                'name' => $name,
                'user' => getenv('TEST_DB_USER') ?: 'root',
                'password' => (string) getenv('TEST_DB_PASSWORD'),
                'charset' => 'utf8mb4',
            ],
            'debug' => false,
        ];
        $path = tempnam(sys_get_temp_dir(), 'config-test-');

        try {
            file_put_contents($path, '<?php return ' . var_export($values, true) . ';');

            return Connection::fromConfig(Config::load($path));
        } finally {
            unlink($path);
        }
    }
}
