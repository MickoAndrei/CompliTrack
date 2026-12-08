<?php
// Browser fixtures only: render production templates without database writes.
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$app->instance('request', Illuminate\Http\Request::create('/super-admin/dashboard'));
config(['session.driver' => 'array']);
$compiled = storage_path('framework/testing/super-admin-browser/views-'.bin2hex(random_bytes(5)));
Illuminate\Support\Facades\File::ensureDirectoryExists($compiled);
config(['view.compiled' => $compiled]);
$user = new App\Models\User(['fullName' => 'Super Admin browser test', 'roleId' => 0, 'isActive' => true]);
$user->setAttribute('_id', new MongoDB\BSON\ObjectId('0123456789abcdef01234567'));
Illuminate\Support\Facades\Auth::setUser($user);
view()->share('errors', new Illuminate\Support\ViewErrorBag());
$directory = storage_path('framework/testing/super-admin-browser');
Illuminate\Support\Facades\File::ensureDirectoryExists($directory);
$manifest = json_decode(file_get_contents(public_path('build/manifest.json')), true);
$bundle = 'file:///'.str_replace('\\', '/', public_path('build/'.$manifest['resources/js/app.js']['file']));
$selected = array_filter(explode(',', getenv('CT_BROWSER_VIEWS') ?: ''));
foreach (['dashboard' => 'super-admin.dashboard', 'organizations' => 'super-admin.organizations', 'archives' => 'super-admin.archives', 'logs' => 'super-admin.logs', 'profile' => 'auth.profile', 'users' => 'super-admin.users'] as $view => $template) {
    if ($selected && !in_array($view, $selected, true)) { continue; }
    $path = $view === 'archives' ? 'documents' : $view;
    $app->instance('request', Illuminate\Http\Request::create('/super-admin/'.$path));
    $html = ($view === 'archives'
        ? $app->call([app(App\Http\Controllers\Web\DocumentStorageController::class), 'index'])
        : view($template))->render();
    // Keep production sidebar/appearance behavior. Session negotiation needs HTTP;
    // the file fixture intercepts requests and supplies its own bundle below.
    $html = preg_replace_callback('/<script\b[^>]*>.*?<\/script>/s',
        fn ($match) => str_contains($match[0], '/js/sidebar.js') || str_contains($match[0], '/js/appearance.js') || str_contains($match[0], '/js/organization-registry.js') ? $match[0] : '', $html);
    $html = preg_replace('/<link[^>]+(?:fonts\.googleapis|fonts\.gstatic)[^>]*>/', '', $html);
    $html = str_replace(['http://localhost', rtrim(config('app.url'), '/')], 'file:///'.str_replace('\\', '/', public_path()), $html);
    $html = str_replace('</body>', '<script type="module" src="'.$bundle.'"></script></body>', $html);
    file_put_contents($directory.'/'.$view.'.html', $html);
}
foreach ([1, 2, 3] as $role) {
    if ($selected && !in_array('profile', $selected, true)) { break; }
    $user->roleId = $role;
    $html = view('auth.profile')->render();
    $html = preg_replace('/<script\b[^>]*>.*?<\/script>/s', '', $html);
    $html = str_replace(['http://localhost', rtrim(config('app.url'), '/')], 'file:///'.str_replace('\\', '/', public_path()), $html);
    $html = str_replace('</body>', '<script type="module" src="'.$bundle.'"></script></body>', $html);
    file_put_contents($directory.'/profile-role-'.$role.'.html', $html);
}
file_put_contents($directory.'/departments.json', json_encode(config('qms.departments')));
echo "Super Admin browser fixtures rendered without database writes.\n";
