<?php

namespace Logtakes\Laravel;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;

final class DeliverException implements ShouldQueue
{
    use Queueable;
    public int $tries = 3;
    public int $backoff = 10;
    public function __construct(public array $event) {}
    public function handle(): void
    {
        $this->failOnTransportError();
    }
    private function failOnTransportError(): void
    {
        try { Reporter::send($this->event); }
        catch (\Throwable) { throw new DeliveryFailure('Logtakes delivery failed.'); }
    }
}
