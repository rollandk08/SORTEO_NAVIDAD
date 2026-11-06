<?php

use App\Http\Middleware\EnsureActiveInvitation;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

$application = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [SecurityHeaders::class]);
        $middleware->alias(['invitation.active' => EnsureActiveInvitation::class]);
        $middleware->redirectGuestsTo(fn (Request $request) => route('login'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['code', 'password', 'password_confirmation', 'current_password']);
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();

// Edge instances need writable scratch space for Blade. Persistent state lives in MySQL.
$scratchPath = getenv('APP_STORAGE_PATH');
if (is_string($scratchPath) && $scratchPath !== '') {
    $application->useStoragePath($scratchPath);
    foreach (['framework/views', 'framework/cache', 'framework/sessions', 'logs'] as $directory) {
        $path = $scratchPath.'/'.$directory;
        if (! is_dir($path) && ! @mkdir($path, 0700, true) && ! is_dir($path)) {
            throw new RuntimeException('Application scratch directory is not writable.');
        }
    }
    $mysqlCa = getenv('MYSQL_CA_PEM');
    if (is_string($mysqlCa) && $mysqlCa !== '') {
        $pem = str_replace('\\n', "\n", $mysqlCa);
        $caPath = $scratchPath.'/mysql-ca-'.hash('sha256', $pem).'.pem';
        if (! is_file($caPath) && file_put_contents($caPath, $pem, LOCK_EX) === false) {
            throw new RuntimeException('MySQL CA could not be configured.');
        }
        $_ENV['MYSQL_ATTR_SSL_CA'] = $_SERVER['MYSQL_ATTR_SSL_CA'] = $caPath;
    }
}

return $application;
