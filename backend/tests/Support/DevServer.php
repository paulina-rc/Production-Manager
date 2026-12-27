<?php

// Levanta la API con php -S, para revisar lo que solo se ve por HTTP.

declare(strict_types=1);

namespace App\Tests\Support;

use PHPUnit\Framework\Assert;
use RuntimeException;

/**
 * Corre el index.php real desde una carpeta temporal con su propio config.php:
 * nunca lee ni cambia backend/config.php.
 */
final class DevServer
{
    private const BACKEND = __DIR__ . '/../..';
    private const START_SECONDS = 10;

    /** @var resource|null */
    private $process = null;

    private readonly string $directory;
    private readonly string $address;

    /**
     * Salta la prueba si no se puede abrir un puerto.
     *
     * @param array<string, mixed> $settings Lo que devolvería config.php.
     */
    public function __construct(array $settings)
    {
        $this->address = self::freeAddress();
        $this->directory = sys_get_temp_dir() . '/pm-server-' . bin2hex(random_bytes(8));
        // Por si la corrida se corta antes de tearDown.
        register_shutdown_function($this->stop(...));

        $this->writeFiles($settings);
        $this->start();
    }

    /**
     * @param array<string, string> $headers
     * @return array{status: int, cookies: list<string>, body: string} En cookies,
     *     el valor de cada Set-Cookie.
     */
    public function request(string $method, string $path, array $headers = [], string $body = ''): array
    {
        $lines = [];

        foreach ($headers as $name => $value) {
            $lines[] = "{$name}: {$value}";
        }

        $context = stream_context_create(['http' => [
            'method' => $method,
            'header' => $lines,
            'content' => $body,
            // Un 401 también es una respuesta que se quiere leer.
            'ignore_errors' => true,
            'timeout' => 10,
        ]]);
        $response = file_get_contents("http://{$this->address}{$path}", false, $context);

        if ($response === false) {
            throw new RuntimeException('El servidor de prueba no respondió.');
        }

        $cookies = [];

        foreach ($http_response_header as $line) {
            if (stripos($line, 'Set-Cookie:') === 0) {
                $cookies[] = trim(substr($line, strlen('Set-Cookie:')));
            }
        }

        return [
            'status' => (int) explode(' ', $http_response_header[0])[1],
            'cookies' => $cookies,
            'body' => $response,
        ];
    }

    /**
     * Detiene el servidor y borra su carpeta. Se puede llamar más de una vez.
     */
    public function stop(): void
    {
        if ($this->process !== null) {
            proc_terminate($this->process);
            // Espera a que termine: en Windows no se puede borrar un archivo que
            // todavía está abierto.
            proc_close($this->process);
            $this->process = null;
        }

        self::delete($this->directory);
    }

    /**
     * El sistema elige un puerto libre. Se suelta enseguida para que lo use el
     * servidor.
     */
    private static function freeAddress(): string
    {
        $socket = @stream_socket_server('tcp://127.0.0.1:0');

        if ($socket === false) {
            Assert::markTestSkipped('No se pudo abrir un puerto para el servidor de prueba.');
        }

        $address = (string) stream_socket_get_name($socket, false);
        fclose($socket);

        return $address;
    }

    /**
     * index.php busca lo demás en la carpeta de arriba. Se copia solo ese, y los
     * otros dos cargan los reales.
     *
     * @param array<string, mixed> $settings
     */
    private function writeFiles(array $settings): void
    {
        $backend = var_export((string) realpath(self::BACKEND), true);

        // Solo para este usuario: config.php lleva la clave de la base.
        mkdir($this->directory, 0700);
        mkdir("{$this->directory}/public");
        mkdir("{$this->directory}/sessions");
        copy(self::BACKEND . '/public/index.php', "{$this->directory}/public/index.php");
        file_put_contents("{$this->directory}/bootstrap.php", "<?php require {$backend} . '/bootstrap.php';");
        file_put_contents("{$this->directory}/routes.php", "<?php return require {$backend} . '/routes.php';");
        file_put_contents(
            "{$this->directory}/config.php",
            '<?php return ' . var_export($settings, true) . ';',
        );
    }

    private function start(): void
    {
        $log = "{$this->directory}/server.log";
        // Como lista, sin pasar por la consola: así proc_terminate detiene a PHP
        // y no a una consola que lo dejaría corriendo.
        $process = proc_open(
            [
                PHP_BINARY,
                // Entre comillas: sin ellas, PHP no lee bien una ruta con ~, como las
                // cortas de Windows.
                '-d', "session.save_path=\"{$this->directory}/sessions\"",
                '-S', $this->address,
                '-t', "{$this->directory}/public",
                "{$this->directory}/public/index.php",
            ],
            [['pipe', 'r'], ['file', $log, 'a'], ['file', $log, 'a']],
            $pipes,
        );

        if ($process === false) {
            Assert::markTestSkipped('No se pudo iniciar el servidor de prueba.');
        }

        fclose($pipes[0]);
        $this->process = $process;
        $limit = microtime(true) + self::START_SECONDS;

        while (microtime(true) < $limit && proc_get_status($process)['running']) {
            $socket = @stream_socket_client("tcp://{$this->address}", timeout: 1);

            if ($socket !== false) {
                fclose($socket);

                return;
            }

            usleep(50_000);
        }

        $detail = (string) file_get_contents($log);
        $this->stop();
        Assert::markTestSkipped("El servidor de prueba no abrió el puerto. {$detail}");
    }

    private static function delete(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }

        foreach (array_diff((array) scandir($directory), ['.', '..']) as $name) {
            $path = "{$directory}/{$name}";
            is_dir($path) ? self::delete($path) : unlink($path);
        }

        rmdir($directory);
    }
}
