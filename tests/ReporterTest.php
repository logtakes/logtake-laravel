<?php

namespace Logtakes\Laravel\Tests;

use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Logtakes\Laravel\DeliverException;
use Logtakes\Laravel\DeliveryFailure;
use Logtakes\Laravel\Integration;
use Logtakes\Laravel\LogtakesServiceProvider;
use Logtakes\Laravel\Reporter;
use Orchestra\Testbench\TestCase;
use RuntimeException;

final class ReporterTest extends TestCase
{
    protected function getPackageProviders($app)
    {
        return [LogtakesServiceProvider::class];
    }

    protected function defineEnvironment($app)
    {
        $app['config']->set('logtakes.dsn', 'https://token123@ingest.example.test/api/v1/laravel/7/events');
    }

    protected function setUp(): void
    {
        parent::setUp();
        Integration::handlesHandler($this->app->make(ExceptionHandler::class));
    }

    private function accept(array $receipt = ['project' => 'Demo', 'event_id' => 'e1', 'issue_url' => 'https://app.example.test/i/1']): void
    {
        Http::fake(['*' => Http::response($receipt, 201)]);
    }

    private function sent(): array
    {
        return Http::recorded()->map(fn ($pair) => $pair[0])->all();
    }

    public function test_test_command_prints_the_receipt(): void
    {
        $this->accept();

        $this->assertSame(0, Artisan::call('logtakes:test'));
        $this->assertStringContainsString('Demo · e1', Artisan::output());
    }

    public function test_test_command_accepts_a_receipt_with_only_an_issue_url(): void
    {
        $this->accept(['issue_url' => 'https://app.example.test/i/1']);

        $this->assertSame(0, Artisan::call('logtakes:test'));
    }

    public function test_reported_exception_is_sent_with_a_redacted_message(): void
    {
        $this->accept();

        report(new RuntimeException('customer 017 secret'));

        $request = $this->sent()[0];
        $this->assertSame('https://ingest.example.test/api/v1/laravel/7/events', $request->url());
        $this->assertSame('Bearer token123', $request->header('Authorization')[0]);
        $this->assertSame('[redacted]', $request['message']);
        $this->assertSame('RuntimeException', $request['class']);
    }

    public function test_null_public_messages_still_reports(): void
    {
        $this->accept();
        config(['logtakes.public_messages' => null]);

        report(new RuntimeException('x'));

        $this->assertCount(1, $this->sent());
    }

    public function test_same_exception_is_reported_once(): void
    {
        $this->accept();
        $error = new RuntimeException('job failed');

        report($error);
        app(Reporter::class)->capture($error, 'a0eebc99-9c0b-4ef8-bb6d-6bb9bd380a11');

        $this->assertCount(1, $this->sent());
    }

    public function test_failed_delivery_is_not_reported_again(): void
    {
        Http::fake(['*' => Http::response('down', 500)]);
        Queue::fake();
        config(['logtakes.queue' => 'redis']);

        try {
            (new DeliverException(['event_id' => 'x']))->handle();
            $this->fail('A failed delivery must throw.');
        } catch (DeliveryFailure $failure) {
            // The queue worker reports every job exception through the handler.
            $this->app->make(ExceptionHandler::class)->report($failure);
        }

        Queue::assertNothingPushed();
    }

    public function test_closure_frames_carry_no_source_path(): void
    {
        $this->accept();

        try {
            (function () { throw new RuntimeException('x'); })();
        } catch (RuntimeException $error) {
            report($error);
        }

        $this->assertStringEndsWith('{closure}', $this->sent()[0]['frames'][0][0]);
    }
}
