<?php

namespace Logtakes\Laravel;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

final class Reporter
{
    public bool $testing = false;
    public ?array $receipt = null;
    public ?string $failure = null;

    private function file(string $path): string
    {
        $prefix = base_path().DIRECTORY_SEPARATOR;
        return str_starts_with($path, $prefix) ? substr($path, strlen($prefix)) : basename($path);
    }

    public function capture(Throwable $error): void
    {
        $frames = [];
        foreach (array_slice($error->getTrace(), 0, 12) as $frame) {
            if (isset($frame['file'], $frame['line'])) {
                $frames[] = [substr(($frame['class'] ?? '').($frame['type'] ?? '').($frame['function'] ?? ''), 0, 240), $this->file($frame['file']).':'.$frame['line']];
            }
        }
        $message = $error->getMessage();
        $public = in_array($message, config('logtakes.public_messages', []), true) || ($this->testing && $message === TestCommand::MESSAGE);
        $event = ['event_id' => (string) Str::uuid(), 'class' => get_class($error),
            'message' => $public ? mb_substr($message, 0, 512) : '[redacted]',
            'file' => $this->file($error->getFile()), 'line' => $error->getLine(), 'frames' => $frames,
            'environment' => app()->environment(), 'release' => config('logtakes.release'),
            'route' => app()->runningInConsole() ? 'CLI' : (request()->route()?->uri() ?? 'HTTP'),
            'occurred_at' => now()->toISOString()];
        if ($this->testing) {
            try { $this->receipt = self::send($event); }
            catch (Throwable $e) { $this->failure = $e instanceof RuntimeException && str_starts_with($e->getMessage(), 'Logtakes ') ? $e->getMessage() : 'Logtakes endpoint unreachable.'; }
        } elseif ($connection = config('logtakes.queue')) {

            dispatch((new DeliverException($event))->onConnection($connection));
        } elseif (app()->runningInConsole()) {
            self::send($event);
        } else {
            app()->terminating(static function () use ($event) {
                try { self::send($event); } catch (Throwable) {}
            });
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
