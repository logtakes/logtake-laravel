<?php

namespace Logtakes\Laravel;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\ErrorHandler\Error\FatalError;
use Throwable;
use WeakMap;

final class Reporter
{
    public bool $testing = false;
    public ?array $receipt = null;
    public ?string $failure = null;
    private ?WeakMap $seen = null;

    private function file(string $path): string
    {
        $prefix = base_path().DIRECTORY_SEPARATOR;
        return str_starts_with($path, $prefix) ? substr($path, strlen($prefix)) : basename($path);
    }

    private function frameName(array $frame): string
    {
        // PHP can embed a source path in generated closure and anonymous class names.
        $class = $frame['class'] ?? '';
        $function = $frame['function'] ?? '';
        if (str_contains($class, '@anonymous')) {
            $class = 'AnonymousClass';
        }
        if (str_contains($function, '{closure')) {
            $function = '{closure}';
        }

        return substr($class.($frame['type'] ?? '').$function, 0, 240);
    }

    public function capture(Throwable $error, ?string $requestId = null): void
    {
        // One report per exception object: Laravel reports a failed job itself, and failed() may report it again.
        $this->seen ??= new WeakMap();
        if (isset($this->seen[$error])) return;
        $this->seen[$error] = true;
        $frames = [];
        foreach (array_slice($error->getTrace(), 0, 12) as $frame) {
            if (isset($frame['file'], $frame['line'])) {
                $frames[] = [$this->frameName($frame), $this->file($frame['file']).':'.$frame['line']];
            }
        }
        $message = $error->getMessage();
        $public = in_array($message, (array) config('logtakes.public_messages'), true) || ($this->testing && $message === TestCommand::MESSAGE);
        $event = ['event_id' => (string) Str::uuid(), 'class' => str_contains($error::class, '@anonymous') ? 'AnonymousException' : $error::class,
            'message' => $public ? mb_substr($message, 0, 512) : '[redacted]',
            'file' => $this->file($error->getFile()), 'line' => $error->getLine(), 'frames' => $frames,
            'environment' => app()->environment(), 'release' => config('logtakes.release'),
            'route' => app()->runningInConsole() ? 'CLI' : (request()->route()?->uri() ?? 'HTTP'),
            'occurred_at' => now()->toISOString()];
        if ($requestId === null && ! app()->runningInConsole()) {
            $requestId = request()->header('X-Logtake-Request-Id');
        }
        if (is_string($requestId) && Str::isUuid($requestId)) {
            $event['request_id'] = strtolower($requestId);
        }
        if ($this->testing) {
            try { $this->receipt = self::send($event); }
            catch (Throwable $e) { $this->failure = $e instanceof RuntimeException && str_starts_with($e->getMessage(), 'Logtakes ') ? $e->getMessage() : 'Logtakes endpoint unreachable.'; }
        } else {
            try {
                if ($connection = config('logtakes.queue')) {
                    dispatch((new DeliverException($event))->onConnection($connection));
                } elseif (app()->runningInConsole() || $error instanceof FatalError) {
                    // After a fatal error PHP is already shutting down, so terminating callbacks never run.
                    self::send($event);
                } else {
                    app()->terminating(static function () use ($event) {
                        try { self::send($event); } catch (Throwable) {}
                    });
                }
            } catch (Throwable) {
                // Delivery and queue failures must not replace the application's exception.
            }
        }
    }

    public static function send(array $event): array
    {
        $dsn = parse_url((string) config('logtakes.dsn'));
        if (!isset($dsn['scheme'], $dsn['host'], $dsn['user'], $dsn['path']) || !in_array($dsn['scheme'], ['https','http'], true)) {
            throw new RuntimeException('Logtakes DSN is invalid.');
        }
        $url = $dsn['scheme'].'://'.$dsn['host'].(isset($dsn['port']) ? ':'.$dsn['port'] : '').$dsn['path'];
        $response = Http::withoutRedirecting()->connectTimeout(1)->timeout(2)->acceptJson()->withToken($dsn['user'])->post($url, $event);
        if (!$response->successful() || !$response->json('issue_url')) throw new RuntimeException('Logtakes ingest returned HTTP '.$response->status().'.');
        return $response->json();
    }
}
