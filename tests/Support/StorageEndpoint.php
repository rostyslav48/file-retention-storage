<?php

namespace Tests\Support;

use RuntimeException;

/**
 * A local storage endpoint that never finishes answering, to test the s3 disk's timeouts.
 */
final class StorageEndpoint
{
    /**
     * @param  resource|null  $server  a listening socket nobody accepts on
     * @param  resource|null  $process  a child process serving the endpoint
     */
    private function __construct(
        public readonly string $url,
        private $server = null,
        private $process = null,
    ) {}

    /**
     * Accepts TCP connections (the kernel completes the handshake) but never reads or answers:
     * the same as a paused MinIO container.
     */
    public static function silent(): self
    {
        $server = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
        if ($server === false) {
            throw new RuntimeException("Could not listen: {$error}");
        }

        return new self('http://'.stream_socket_get_name($server, false), server: $server);
    }

    /**
     * Answers with headers and the first $sentBytes of the body, then goes silent.
     */
    public static function stallingMidBody(int $sentBytes, int $declaredBytes): self
    {
        $process = proc_open(
            [PHP_BINARY, __DIR__.'/stalling-server.php', (string) $sentBytes, (string) $declaredBytes],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
        );
        if (! is_resource($process)) {
            throw new RuntimeException('Could not start the stalling server.');
        }

        $port = (int) trim((string) fgets($pipes[1]));
        if ($port === 0) {
            throw new RuntimeException('Stalling server failed: '.stream_get_contents($pipes[2]));
        }

        return new self("http://127.0.0.1:{$port}", process: $process);
    }

    /**
     * How many connections were opened to the silent endpoint so far (= attempts the client made).
     */
    public function connections(): int
    {
        if ($this->server === null) {
            throw new RuntimeException('Only the silent endpoint counts connections.');
        }

        $count = 0;
        while (@stream_socket_accept($this->server, 0) !== false) {
            $count++;
        }

        return $count;
    }

    public function close(): void
    {
        if (is_resource($this->server)) {
            fclose($this->server);
        }
        if (is_resource($this->process)) {
            proc_terminate($this->process, 9);
            proc_close($this->process);
        }
        $this->server = $this->process = null;
    }

    public function __destruct()
    {
        $this->close();
    }
}
