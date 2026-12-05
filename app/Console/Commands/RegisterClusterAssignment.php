<?php

namespace App\Console\Commands;

use App\Services\ClusterAssignmentRegistration;
use Illuminate\Console\Command;

class RegisterClusterAssignment extends Command
{
    protected $signature = 'organizations:register-account-cluster {sourceKey} {code} {name} {campusId}
        {--reference= : Evidence for the explicit account-to-campus mapping}
        {--apply : Register the cluster and replace matching account assignments atomically}';
    protected $description = 'Preview an exact-coverage conversion to registered cluster IDs';

    public function handle(ClusterAssignmentRegistration $registration): int
    {
        if ($this->option('apply') && !app()->environment(['local', 'testing'])) {
            $this->error('This registration command only applies to local or isolated testing environments.');
            return self::FAILURE;
        }
        $data = array_intersect_key($this->arguments(), array_flip(['sourceKey', 'code', 'name', 'campusId']));
        $data['reference'] = $this->option('reference');
        $this->line(json_encode($registration->run($data, (bool) $this->option('apply')), JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
        return self::SUCCESS;
    }
}
