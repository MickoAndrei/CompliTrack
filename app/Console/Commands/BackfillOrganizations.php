<?php

namespace App\Console\Commands;

use App\Services\OrganizationBackfill;
use Illuminate\Console\Command;

class BackfillOrganizations extends Command
{
    protected $signature = 'organizations:backfill {--apply : Persist additive links and recovery journal} {--rollback : Preview recovery; combine with --apply to recover unchanged fields}';
    protected $description = 'Preview or apply non-destructive pilot organization links; never seed or reset data';

    public function handle(OrganizationBackfill $backfill): int
    {
        $result = $backfill->run((bool) $this->option('apply'), (bool) $this->option('rollback'));
        $this->line(json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        return $result['unresolved'] === [] ? self::SUCCESS : self::FAILURE;
    }
}
