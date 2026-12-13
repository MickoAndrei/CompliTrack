<?php
// Render production content with an unsaved synthetic actor and a non-listening database sentinel.
putenv('APP_ENV=testing');
putenv('MONGODB_ACTIVE_ENVIRONMENT=');
putenv('MONGODB_URI=mongodb://127.0.0.1:1/ct_cluster_render?serverSelectionTimeoutMS=100');
putenv('APP_CONFIG_CACHE='.__DIR__.'/../../storage/framework/testing/clusters-v74-20261204/no-config.php');
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$directory = storage_path('framework/testing/clusters-v74-20261204');
Illuminate\Support\Facades\File::ensureDirectoryExists($directory.'/views-browser');
config(['organization.institutionalGovernanceEnabled'=>getenv('IQA_BROWSER_GOVERNANCE') === '1']);
config(['view.compiled'=>$directory.'/views-browser','session.driver'=>'array']);
$user = new App\Models\User(['fullName'=>'Synthetic ICT fixture','roleId'=>0,'isActive'=>true]);
$user->setAttribute('_id',new MongoDB\BSON\ObjectId('f74000000000000000000001'));
Illuminate\Support\Facades\Auth::setUser($user);
view()->share('errors',new Illuminate\Support\ViewErrorBag());
foreach (['registry'=>'super-admin/organizations','users'=>'super-admin/users','plans'=>'audit-plans/index'] as $name=>$file) {
    $source = file_get_contents(resource_path('views/'.$file.'.blade.php'));
    $content = explode("@section('content')",$source,2)[1];
    $content = substr($content,0,strrpos($content,'@endsection'));
    file_put_contents($directory.'/'.$name.'.html',Illuminate\Support\Facades\Blade::render($content,[],true));
}
echo "Rendered current registry, user and plan content with a database sentinel; no database writes.\n";
