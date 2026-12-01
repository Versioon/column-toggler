<?php

declare(strict_types = 1);

namespace DigitalCreative\ColumnToggler;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Laravel\Nova\Events\ServingNova;
use Laravel\Nova\Fields\Field;
use Laravel\Nova\Nova;

class ColumnTogglerServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Field::macro('hideByDefault', function ($hiddenByDefault = true) {
            return $this->withMeta([ 'columnToggleVisible' => !$hiddenByDefault ]);
        });

        Nova::serving(function (ServingNova $event): void {

            Nova::provideToScript([
                'column_toggler' => fn (Request $request) => [
                    ...config('nova.vendors.column_toggler'),
                    'state' => $this->userState($request),
                ],
            ]);

            Nova::script('column-toggler', __DIR__ . '/../dist/js/tool.js');
            Nova::style('column-toggler', __DIR__ . '/../dist/css/tool.css');

        });

        $this->app->booted(function (): void {

            if ($this->app->routesAreCached() || blank(config('nova.vendors.column_toggler.user_column'))) {
                return;
            }

            Route::domain(config('nova.domain'))
                ->middleware('nova:api')
                ->put('nova-vendor/column-toggler', SaveColumnStateController::class);

        });
    }

    /**
     * Null means the feature is disabled and the browser should fall back to localStorage.
     */
    private function userState(Request $request): ?array
    {
        $column = config('nova.vendors.column_toggler.user_column');

        if (blank($column)) {
            return null;
        }

        return (array) json_decode(Nova::user($request)?->getRawOriginal($column) ?? '', true);
    }

    public function register(): void
    {
        $this->mergeConfigFrom(
            __DIR__ . '/../config/nova.php', 'nova.vendors.column_toggler',
        );
    }
}
