<?php

declare(strict_types = 1);

/**
 * Run with: php tests/user-state.php
 */

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Orchestra\Testbench\Foundation\Application;
use Orchestra\Testbench\Foundation\Config;
use Workbench\App\Models\User;
use Workbench\Database\Factories\UserFactory;

use function Orchestra\Testbench\default_migration_path;

define('TESTBENCH_WORKING_PATH', dirname(__DIR__));

require __DIR__ . '/../vendor/autoload.php';

$app = Application::createFromConfig(Config::loadFromYaml(dirname(__DIR__)));

config([
    'database.default' => 'testing',
    'database.connections.testing' => [ 'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '' ],
    'session.driver' => 'array',
    'cache.default' => 'array',
]);

function check(string $label, bool $passed): void
{
    echo ($passed ? 'ok   ' : 'FAIL ') . $label . PHP_EOL;

    if (!$passed) {
        exit(1);
    }
}

function column(string $name, bool $visible = true): array
{
    return [ 'attribute' => md5($name), 'label' => $name, 'visible' => $visible ];
}

function save(?User $user, array $payload): int
{
    Auth::forgetGuards();
    $user === null ?: Auth::setUser($user);

    $request = Request::create('/nova-vendor/column-toggler', 'PUT', content: json_encode($payload), server: [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_ACCEPT' => 'application/json',
    ]);

    return app(Kernel::class)->handle($request)->getStatusCode();
}

function stored(User $user): ?array
{
    return json_decode($user->fresh()->getRawOriginal('column_toggler') ?? 'null', true);
}

check('running on the in-memory database', DB::connection()->getDatabaseName() === ':memory:');

Artisan::call('migrate', [
    '--force' => true,
    '--realpath' => true,
    '--path' => [ default_migration_path(), __DIR__ . '/../workbench/database/migrations' ],
]);

[ $user, $other ] = UserFactory::new()->count(2)->create([ 'updated_at' => '2020-01-01 00:00:00' ])->all();

$users = 'column-toggler/users//true';
$lens = 'column-toggler/users/all-users/true';

check('a CSRF token is required', save($user, [ 'key' => $users, 'state' => [ column('Name') ] ]) === 419);

// Laravel skips the CSRF check while testing.
$app->instance('env', 'testing');

check('guests are rejected', save(null, [ 'key' => $users, 'state' => [ column('Name') ] ]) === 401);
check('state is saved', save($user, [ 'key' => $users, 'state' => [ column('Name'), column('Email') ] ]) === 204);
check('lens is saved', save($user, [ 'key' => $lens, 'state' => [ column('ID') ] ]) === 204);
check('tables do not overwrite each other', stored($user) === [
    $users => [ column('Name'), column('Email') ],
    $lens => [ column('ID') ],
]);

check('state is replaced', save($user, [ 'key' => $users, 'state' => [ column('Email', false), column('Name') + [ 'extra' => 1 ] ] ]) === 204);
check('order, visibility and only known keys are stored', stored($user)[ $users ] === [ column('Email', false), column('Name') ]);
check('updated_at is untouched', $user->fresh()->updated_at->year === 2020);
check('other users are untouched', stored($other) === null);

check('unknown keys are rejected', save($user, [ 'key' => 'foo', 'state' => [ column('Name') ] ]) === 422);
check('invalid state is rejected', save($user, [ 'key' => $users, 'state' => [ [ 'attribute' => 'foo' ] ] ]) === 422);

$request = Request::create('/nova');
$request->setUserResolver(fn () => $user->fresh());

$state = (new ReflectionMethod(DigitalCreative\ColumnToggler\ColumnTogglerServiceProvider::class, 'userState'));
$provider = $app->getProvider(DigitalCreative\ColumnToggler\ColumnTogglerServiceProvider::class);

check('state is provided to the browser', $state->invoke($provider, $request) === stored($user));

$request->setUserResolver(fn () => null);
check('guests are provided an empty state', $state->invoke($provider, $request) === []);

config([ 'nova.vendors.column_toggler.user_column' => null ]);
check('state is null when disabled', $state->invoke($provider, $request) === null);
