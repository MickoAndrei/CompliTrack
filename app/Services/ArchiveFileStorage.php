<?php

namespace App\Services;

/** Shared private storage and format checks for canonical archive uploads. */
class ArchiveFileStorage
{
    public const MIME_TYPES = [
        'pdf' => 'application/pdf',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
    ];

    public function writeEncryptedFile(string $relativePath, string $contents): bool
    {
        $path = $this->encryptedFilePath($relativePath);
        $directory = dirname($path);
        if (! is_dir($directory) && ! mkdir($directory, 0775, true) && ! is_dir($directory)) {
            return false;
        }

        return file_put_contents($path, $contents, LOCK_EX) !== false;
    }

    public function readEncryptedFile(string $relativePath): ?string
    {
        $path = $this->encryptedFilePath($relativePath);
        if (! is_file($path)) {
            return null;
        }

        $contents = file_get_contents($path);

        return $contents === false ? null : $contents;
    }

    public function deleteEncryptedFile(string $relativePath): void
    {
        $path = $this->encryptedFilePath($relativePath);
        if (is_file($path)) {
            unlink($path);
        }
    }

    public function encryptedFilePath(string $relativePath): string
    {
        abort_unless(
            preg_match('/^archives\\/[A-Za-z0-9._-]+\\.enc$/', $relativePath) === 1,
            500,
            'The encrypted archive path is invalid.',
        );

        return rtrim(config('filesystems.disks.local.root'), DIRECTORY_SEPARATOR)
            .DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
    }

    public function matchesFileSignature(string $extension, string $contents): bool
    {
        return match ($extension) {
            'pdf' => str_starts_with($contents, '%PDF-'),
            'png' => str_starts_with($contents, "\x89PNG\r\n\x1a\n"),
            'jpg', 'jpeg' => str_starts_with($contents, "\xff\xd8\xff"),
            // DOCX is a ZIP package; verify its ZIP signature without requiring fileinfo.
            'docx', 'xlsx', 'pptx' => $this->isOfficePackage($contents, $extension),
            default => false,
        };
    }

    public function isOfficePackage(string $contents, string $extension): bool
    {
        if (!class_exists(\ZipArchive::class)) { return false; }
        $path = tempnam(sys_get_temp_dir(), 'ct-docx-');
        try {
            file_put_contents($path, $contents);
            $zip = new \ZipArchive();
            if ($zip->open($path) !== true) { return false; }
            $entry = ['docx' => 'word/document.xml', 'xlsx' => 'xl/workbook.xml', 'pptx' => 'ppt/presentation.xml'][$extension];
            $valid = $zip->locateName('[Content_Types].xml') !== false && $zip->locateName($entry) !== false;
            $zip->close(); return $valid;
        } finally { if (is_file($path)) { unlink($path); } }
    }
}
