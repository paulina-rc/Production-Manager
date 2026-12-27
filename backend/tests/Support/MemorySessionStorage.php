<?php

// Guarda en memoria las sesiones que PHP guardaría en archivos.

declare(strict_types=1);

namespace App\Tests\Support;

use SessionHandlerInterface;

final class MemorySessionStorage implements SessionHandlerInterface
{
    /** @var array<string, string> Los datos de cada sesión, por id. */
    public array $sessions = [];

    public function open(string $path, string $name): bool
    {
        return true;
    }

    public function close(): bool
    {
        return true;
    }

    public function read(string $id): string
    {
        return $this->sessions[$id] ?? '';
    }

    public function write(string $id, string $data): bool
    {
        $this->sessions[$id] = $data;

        return true;
    }

    public function destroy(string $id): bool
    {
        unset($this->sessions[$id]);

        return true;
    }

    public function gc(int $max_lifetime): int
    {
        return 0;
    }
}
