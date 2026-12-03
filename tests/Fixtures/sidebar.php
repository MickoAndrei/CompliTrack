<?php
// Render the actual role dashboards without database writes or real credentials.
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['session.driver' => 'array']);
app(Illuminate\Foundation\Vite::class)->useHotFile(storage_path('framework/testing/sidebar-no-hot'));
view()->share('errors', new Illuminate\Support\ViewErrorBag());
$directory = storage_path('framework/testing/sidebar');
Illuminate\Support\Facades\File::ensureDirectoryExists($directory);
foreach ([0 => 'super-admin', 1 => 'admin', 2 => 'auditor', 3 => 'auditee'] as $role => $portal) {
    $user = new App\Models\User(['fullName' => 'Sidebar Browser Test', 'roleId' => $role, 'isActive' => true]);
    $user->setAttribute('_id', new MongoDB\BSON\ObjectId('0123456789abcdef01234567'));
    Illuminate\Support\Facades\Auth::setUser($user);
    $request = Illuminate\Http\Request::create('/'.$portal.'/dashboard');
    $app->instance('request', $request);
    $html = view($portal.'.dashboard', ['checks' => collect(), 'requests' => collect(), 'published' => collect(), 'notifications' => collect()])->render();
    $html = str_replace(rtrim(asset('/'), '/'), '', $html);
    file_put_contents($directory.'/role-'.$role.'.html', $html);
}
echo "Sidebar fixtures rendered for all four roles without database writes.\n";
