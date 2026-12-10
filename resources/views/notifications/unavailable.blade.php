<!doctype html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Notification unavailable</title>
<style>body{margin:0;background:#f1f5f9;color:#0f172a;font:16px/1.6 system-ui,sans-serif;min-height:100dvh;display:grid;place-items:center}.card{width:min(560px,calc(100% - 32px));padding:28px;border:1px solid #dbe2ec;border-radius:18px;background:#fff;box-shadow:0 18px 48px #00205b12}h1{margin:0 0 10px;color:#00205b;font-size:22px}p{margin:0 0 20px;color:#475569}.card a{display:inline-block;padding:10px 16px;border-radius:999px;background:#00205b;color:#fff;text-decoration:none;font-weight:650}.card a:focus-visible{outline:3px solid #ffc72c;outline-offset:3px}</style></head>
<body><main class="card"><h1>Notification unavailable</h1><p>This notification's related record is no longer available or you do not have permission to access it.</p>
@php($inbox = match ((int) auth()->user()->roleId) { 0 => '/super-admin/notifications', 1 => '/admin/notifications', 2 => '/auditor/notifications', default => '/auditee/notifications' })
<a href="{{ $inbox }}">Return to notifications</a></main></body>
</html>
