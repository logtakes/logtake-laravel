<?php

namespace Logtakes\Laravel;

use Illuminate\Console\Command;
use RuntimeException;

final class TestCommand extends Command
{
    public const MESSAGE = 'Inventory service unavailable';
    protected $signature = 'logtakes:test';
    protected $description = 'Report a controlled exception and verify Logtakes ingestion';

    public function handle(Reporter $reporter): int
    {
        if (!config('logtakes.dsn')) { $this->error('Configure LOGTAKES_DSN first.'); return 1; }
        $reporter->testing = true;
        try {
            $error = new RuntimeException(self::MESSAGE);
            report($error);
        } finally { $reporter->testing = false; }
        if (!$reporter->receipt) { $this->error($reporter->failure ?? 'No receipt. Check the Logtake reporting hook and exception filters.'); return 1; }
        $this->info(($reporter->receipt['project'] ?? 'Logtakes').' · '.($reporter->receipt['event_id'] ?? ''));
        $this->line($error->getMessage().' · '.basename($error->getFile()).':'.$error->getLine());
        $this->line($reporter->receipt['issue_url']);
        return 0;
    }
}
