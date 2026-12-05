<?php

namespace App\Services;

use Illuminate\Support\Facades\{DB, Http};

class SuperAdminDashboardHealth
{
    public function measure(): array
    {
        $mongo = 'Unavailable';
        $database = ['allocatedBytes' => null, 'capacityBytes' => null, 'availableBytes' => null,
            'lastSuccessfulBackup' => null, 'lastSuccessfulRestorationTest' => null];
        // Bound server selection/socket waits without changing the active connection.
        $active = config('database.connections.mongodb');
        config(['database.connections.dashboard_health' => [...$active,
            'options' => [...($active['options'] ?? []), 'serverSelectionTimeoutMS' => 1500,
                'connectTimeoutMS' => 1000, 'socketTimeoutMS' => 1500]]]);
        DB::purge('dashboard_health');
        try {
            $connection = DB::connection('dashboard_health')->getMongoDB();
            $connection->command(['ping' => 1, 'maxTimeMS' => 1000]);
            $mongo = 'Operational';
            try {
                $stats = $connection->command(['dbStats' => 1, 'scale' => 1, 'maxTimeMS' => 1000])->toArray()[0];
                // Allocation includes indexes; host free disk is not a database quota.
                if (isset($stats->storageSize, $stats->indexSize)) {
                    $database['allocatedBytes'] = (int) ($stats->storageSize + $stats->indexSize);
                }
            } catch (\Throwable) { /* Stats privilege is separate from connectivity. */ }
        } catch (\Throwable) { /* Never expose connection strings or exception details. */ }
        finally { DB::purge('dashboard_health'); config(['database.connections.dashboard_health' => null]); }

        $realtimeUrl = config('services.complitrack.realtime_health_url')
            ?: rtrim(config('services.complitrack.realtime_url') ?: '', '/').'/health';
        $components = [
            ['name' => 'Laravel web application', 'status' => app()->isDownForMaintenance() ? 'Degraded' : 'Operational', 'detail' => 'This authenticated request reached Laravel.'],
            ['name' => 'MongoDB', 'status' => $mongo, 'detail' => 'Live connection ping.'],
            ['name' => 'Node.js realtime service', 'status' => $this->probe($realtimeUrl, 'realtime'), 'detail' => 'Realtime health endpoint and its database dependency.'],
            ['name' => 'Document storage', ...$this->storage()],
            ['name' => 'ONLYOFFICE', 'status' => $this->probe(config('documents.internal_url') ? rtrim(config('documents.internal_url'), '/').'/healthcheck' : null, 'onlyoffice'), 'detail' => 'Editor health endpoint; editing workflow is not tested.'],
            ['name' => 'Mobile API', 'status' => $this->probe(config('services.complitrack.mobile_health_url'), 'api'), 'detail' => 'Independent API probe; not inferred from web availability.'],
        ];
        $states = array_column($components, 'status');
        $overall = in_array('Unavailable', $states, true) || in_array('Degraded', $states, true) ? 'Degraded'
            : (in_array('Unknown', $states, true) || in_array('Not monitored', $states, true) ? 'Unknown' : 'Operational');
        $attention = [];
        foreach ($components as $service) {
            if ($service['status'] !== 'Operational') {
                $attention[] = ['label' => $service['name'].': '.$service['status'],
                    'severity' => in_array($service['status'], ['Degraded', 'Unavailable'], true) ? 'warning' : 'info',
                    'href' => '#system-health'];
            }
        }
        $attention[] = ['label' => 'Environment-specific backup and restoration testing: Not recorded', 'severity' => 'info', 'href' => '/super-admin/settings'];
        return ['overall' => $overall, 'components' => $components, 'database' => $database,
            'attention' => $attention, 'checkedAt' => now()->utc()->toIso8601String(), 'validForSeconds' => 120];
    }

    private function probe(?string $url, string $type): string
    {
        if (!$url || !filter_var($url, FILTER_VALIDATE_URL)) { return 'Not monitored'; }
        try {
            $response = Http::connectTimeout(1)->timeout(2)->withoutRedirecting()->get($url);
            if (!$response->successful()) { return 'Unavailable'; }
            if ($type === 'onlyoffice') { return trim($response->body()) === 'true' ? 'Operational' : 'Unknown'; }
            if ($response->json('status') !== 'ok') { return 'Unknown'; }
            if ($type === 'realtime' && $response->json('database') !== 'ok') { return 'Degraded'; }
            return 'Operational';
        } catch (\Throwable) { return 'Unavailable'; }
    }

    private function storage(): array
    {
        $disk = config('filesystems.disks.local');
        if (($disk['driver'] ?? null) !== 'local' || empty($disk['root'])) {
            return ['status' => 'Not monitored', 'detail' => 'No supported local storage probe.'];
        }
        $root = $disk['root'];
        return ['status' => !is_dir($root) || !is_readable($root) ? 'Unavailable' : (is_writable($root) ? 'Operational' : 'Degraded'),
            'detail' => 'Local document root permissions; no file contents or storage quota measured.'];
    }
}
