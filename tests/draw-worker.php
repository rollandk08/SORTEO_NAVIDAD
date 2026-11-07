<?php

use App\Domain\Draw\Contracts\DrawService;
use App\Domain\Draw\RevealService;
use App\Models\Event;
use App\Models\Invitation;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Validation\ValidationException;

require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! $app->environment('testing') || config('database.default') !== 'mysql') {
    exit(2);
}
try {
    $event = Event::findOrFail((int) $argv[2]);
    echo "ready\n";
    fflush(STDOUT);
    if (trim((string) fgets(STDIN)) !== 'go') {
        exit(2);
    }
    if ($argv[1] === 'draw') {
        app(DrawService::class)->draw($event);
    } else {
        $invitation = Invitation::findOrFail((int) $argv[3]);
        app(RevealService::class)->reveal($invitation->participant, $invitation->id);
    }
    echo 'committed';
} catch (ValidationException) {
    echo 'rejected';
} catch (Throwable) {
    fwrite(STDERR, 'Concurrent test worker failed.');
    exit(1);
}
