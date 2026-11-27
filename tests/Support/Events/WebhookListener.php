<?php

namespace Connectato\PrestaShop\Tests\Support\Events;

/**
 * Connectato's webhook endpoint for a test that goes through the shop's own
 * web server: PHP's built-in server on the container's loopback, recording
 * every request it gets (webhook-listener.php).
 */
final class WebhookListener
{
    public const PORT = 18765;

    /** @var resource */
    private $process;

    /** @var string */
    private $file;

    /**
     * @param resource $process
     * @param string $file
     */
    private function __construct($process, $file)
    {
        $this->process = $process;
        $this->file = $file;
    }

    /**
     * @return self
     */
    public static function start()
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'connectato-listener');
        $env = ['CONNECTATO_LISTENER_FILE' => $file, 'PATH' => (string) getenv('PATH')];
        $process = proc_open(
            'exec ' . escapeshellarg(PHP_BINARY) . ' -S 127.0.0.1:' . self::PORT . ' ' . escapeshellarg(__DIR__ . '/webhook-listener.php'),
            [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
            $pipes,
            null,
            $env
        );
        if (!is_resource($process)) {
            throw new \RuntimeException('The listener could not start.');
        }

        for ($try = 0; $try < 50; ++$try) {
            $socket = @fsockopen('127.0.0.1', self::PORT, $code, $message, 0.1);
            if (is_resource($socket)) {
                fclose($socket);

                return new self($process, $file);
            }
            usleep(100000);
        }

        proc_terminate($process);
        throw new \RuntimeException('The listener does not answer.');
    }

    /**
     * @param string $path
     *
     * @return string the listener's address for the path
     */
    public function url($path)
    {
        return 'http://127.0.0.1:' . self::PORT . $path;
    }

    /**
     * The requests received, waiting up to $seconds for at least $count.
     *
     * @param int $count
     * @param int $seconds
     *
     * @return list<array{method: string, path: string, headers: array<string, string>, body: string}>
     */
    public function received($count, $seconds = 10)
    {
        $deadline = microtime(true) + $seconds;

        do {
            $requests = $this->read();
            if (count($requests) >= $count) {
                return $requests;
            }
            usleep(100000);
        } while (microtime(true) < $deadline);

        return $this->read();
    }

    /**
     * @return void
     */
    public function stop()
    {
        proc_terminate($this->process);
        proc_close($this->process);
        @unlink($this->file);
    }

    /**
     * @return list<array{method: string, path: string, headers: array<string, string>, body: string}>
     */
    private function read()
    {
        $requests = [];
        $lines = file($this->file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

        foreach (is_array($lines) ? $lines : [] as $line) {
            $request = json_decode($line, true);
            if (is_array($request) && is_string($request['method'] ?? null) && is_string($request['path'] ?? null)
                && is_array($request['headers'] ?? null) && is_string($request['body'] ?? null)) {
                /** @var array<string, string> $headers */
                $headers = $request['headers'];
                $requests[] = ['method' => $request['method'], 'path' => $request['path'], 'headers' => $headers, 'body' => $request['body']];
            }
        }

        return $requests;
    }
}
