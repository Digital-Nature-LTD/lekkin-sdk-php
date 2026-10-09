<?php

declare(strict_types=1);

namespace Lekkin\Sdk\Tests;

use RuntimeException;

/** Starts tests/stub/router.php under PHP's built-in server on a free port. */
final class StubServer
{
    /** @var resource */
    private $process;
    public readonly string $url;
    private readonly string $dir;

    public function __construct()
    {
        $this->dir = sys_get_temp_dir() . '/lekkin-stub-' . bin2hex(random_bytes(4));
        mkdir($this->dir);

        $socket = stream_socket_server('tcp://127.0.0.1:0');
        if ($socket === false) {
            throw new RuntimeException('no free port');
        }
        $name = (string) stream_socket_get_name($socket, false);
        fclose($socket);
        $port = (int) substr($name, strrpos($name, ':') + 1);

        $cmd = [PHP_BINARY, '-S', "127.0.0.1:$port", __DIR__ . '/stub/router.php'];
        $env = ['LEKKIN_STUB_DIR' => $this->dir] + getenv();
        $process = proc_open($cmd, [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes, null, $env);
        if (!is_resource($process)) {
            throw new RuntimeException('could not start the stub server');
        }
        $this->process = $process;
        $this->url = "http://127.0.0.1:$port";

        for ($i = 0; $i < 100; $i++) {
            $conn = @fsockopen('127.0.0.1', $port);
            if ($conn !== false) {
                fclose($conn);
                return;
            }
            usleep(50_000);
        }
        throw new RuntimeException('the stub server did not start');
    }

    /** @param array{status: int, body?: mixed, raw?: string} $reply */
    public function reply(array $reply): void
    {
        file_put_contents("$this->dir/reply.json", json_encode($reply));
        @unlink("$this->dir/request.json");
    }

    /** @return array{method: string, uri: string, headers: array<string, string>, body: string} */
    public function lastRequest(): array
    {
        $file = "$this->dir/request.json";
        if (!is_file($file)) {
            throw new RuntimeException('no request reached the stub');
        }
        return json_decode((string) file_get_contents($file), true);
    }

    public function hasRequest(): bool
    {
        return is_file("$this->dir/request.json");
    }

    public function stop(): void
    {
        proc_terminate($this->process);
        proc_close($this->process);
        array_map('unlink', glob("$this->dir/*") ?: []);
        @rmdir($this->dir);
    }
}
