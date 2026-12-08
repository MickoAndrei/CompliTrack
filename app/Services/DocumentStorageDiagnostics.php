<?php

namespace App\Services;

class DocumentStorageDiagnostics
{
    private function localRoot(): ?string
    {
        $disk = config('filesystems.disks.local');

        return ($disk['driver'] ?? null) === 'local' && ! empty($disk['root']) ? $disk['root'] : null;
    }

    private function storageDirectory(string $root): string
    {
        // The archive directory is created on first upload.
        $archive = $root.DIRECTORY_SEPARATOR.'archives';

        return file_exists($archive) || is_link($archive) ? $archive : $root;
    }

    public function availability(): array
    {
        $root = $this->localRoot();
        if ($root === null) {
            return ['status' => 'Not monitored', 'detail' => 'No supported local storage probe.'];
        }

        $path = $this->storageDirectory($root);
        $status = ! is_dir($path) || ! is_readable($path) ? 'Unavailable' : (is_writable($path) ? 'Operational' : 'Degraded');

        return ['status' => $status, 'detail' => 'Read and write permissions on the local document storage directory.'];
    }

    public function capacity(): ?array
    {
        $root = $this->localRoot();
        if ($root === null) {
            return null;
        }

        $path = $this->storageDirectory($root);
        $total = @disk_total_space($path);
        $free = @disk_free_space($path);
        if ($total === false || $total <= 0 || $free === false || $free > $total) {
            return null;
        }

        return ['total' => $total, 'free' => $free, 'usedPercent' => round(100 * ($total - $free) / $total, 1)];
    }

    public function checkIntegrity(): string
    {
        $root = $this->localRoot();
        if ($root === null) {
            return 'Not monitored';
        }

        // Keep the probe outside the archive directory so backups and uploads never include it.
        $path = $root.DIRECTORY_SEPARATOR.'.storage-probe-'.bin2hex(random_bytes(16));
        $contents = random_bytes(32);
        $file = @fopen($path, 'x+b');
        if ($file === false) {
            return 'Verification failed';
        }

        try {
            $written = @fwrite($file, $contents) === strlen($contents) && @fflush($file) && @rewind($file);
            $read = $written ? @stream_get_contents($file, strlen($contents) + 1) : false;
            $verified = $read !== false && hash_equals(hash('sha256', $contents), hash('sha256', $read));
        } finally {
            fclose($file);
            $removed = @unlink($path);
        }

        return $verified && $removed ? 'Verified' : 'Verification failed';
    }
}
