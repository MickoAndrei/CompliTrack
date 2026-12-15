<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * Opt-in mobile list synchronization. Always run the authorized query first.
 * No response bodies or manifests are retained on the server or in HTTP caches.
 */
final class MobileSync
{
    /** Called only after authorization, integrity verification and access logging. */
    public static function verifiedFile(Request $request, string $bytes, string $checksum, array $headers): \Illuminate\Http\Response
    {
        $known = $request->header('X-CT-Pdf');
        if ($known && str_starts_with($bytes, '%PDF')) {
            $headers['X-CT-Pdf'] = $checksum;
            if (hash_equals($checksum, $known)) {
                return response('', 204, ['X-CT-Pdf' => $checksum, 'Cache-Control' => 'private, no-store']);
            }
        }

        return response($bytes, 200, $headers);
    }

    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);
        $manifest = $request->header('X-CT-Sync');
        if (!$manifest || !$request->isMethod('GET') || !$response instanceof JsonResponse
            || $response->getStatusCode() !== 200 || strlen($manifest) > 3200
            || !preg_match('/^v1(?:,[A-Za-z0-9_-]{22}){0,129}$/D', $manifest)
            || !$request->is('api/v1/notifications', 'api/v1/admin/workspace', 'api/v1/admin/audit-reviews',
                'api/v1/admin/cars', 'api/v1/audit-plans', 'api/v1/audit-plans/*/assignments',
                'api/v1/audit-plans/historical-assignments', 'api/v1/auditor/audits', 'api/v1/auditor/metrics',
                'api/v1/auditee/metrics', 'api/v1/auditee/evidence-requests', 'api/v1/auditee/my-findings',
                'api/v1/documents', 'api/v1/documents/tree', 'api/v1/documents/audit-folders',
                'api/v1/compliance-checks', 'api/v1/system/dashboard', 'api/v1/users', 'api/v1/logs')) {
            return $response;
        }

        $raw = $response->getContent();
        $size = strlen($raw);
        if ($size < 256 || $size > 2097152 || $raw[0] !== '{') {
            return $response;
        }
        $scope = hash_hmac('sha256', $request->user()->getAuthIdentifier().'|'.$request->getRequestUri(), config('app.key'), true);
        $tag = static fn ($json) => rtrim(strtr(base64_encode(substr(hash_hmac('sha256', $json, $scope, true), 0, 16)), '+/', '-_'), '=');
        $version = $tag($raw);
        $known = explode(',', $manifest);
        $packet = ['ctSyncV1' => $version];
        if (($known[1] ?? '') !== $version) {
            $rows = [];
            $have = array_fill_keys(array_slice($known, 2), true);
            $body = json_decode($raw);
            if (!is_object($body)) { return $response; }
            $this->split($body, [], $tag, $have, $rows);
            $packet += ['body' => $body, 'rows' => $rows, 'size' => $size];
        }
        $response->setData($packet);
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->remove('Content-Length');
        $response->headers->remove('ETag');
        return $response;
    }

    private function split(object $node, array $path, Closure $tag, array $have, array &$rows): void
    {
        foreach ($node as $key => $value) {
            if (count($rows) >= 128) { return; }
            if (is_object($value) && count($path) < 3) {
                $this->split($value, [...$path, $key], $tag, $have, $rows);
            } elseif (is_array($value)) {
                foreach ($value as $index => $row) {
                    if (count($rows) >= 128) { return; }
                    if (!is_object($row)) { continue; }
                    $json = json_encode($row, JSON_THROW_ON_ERROR);
                    if (strlen($json) < 96) { continue; }
                    $hash = $tag($json);
                    $rows[] = [[...$path, $key, $index], $hash];
                    if (isset($have[$hash])) { $node->{$key}[$index] = null; }
                }
            }
        }
    }
}
