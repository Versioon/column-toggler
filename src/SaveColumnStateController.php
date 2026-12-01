<?php

declare(strict_types = 1);

namespace DigitalCreative\ColumnToggler;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Laravel\Nova\Nova;

class SaveColumnStateController
{
    public function __invoke(Request $request): Response
    {
        $data = $request->validate([
            'key' => [ 'required', 'string', 'max:255', 'starts_with:column-toggler/' ],
            'state' => [ 'required', 'array', 'max:500' ],
            'state.*.attribute' => [ 'required', 'string', 'size:32' ],
            'state.*.label' => [ 'present', 'nullable', 'string' ],
            'state.*.visible' => [ 'required', 'boolean' ],
        ]);

        $column = config('nova.vendors.column_toggler.user_column');
        $user = Nova::user($request);

        /**
         * Goes through the base query builder so that saving a UI preference does not touch updated_at,
         * fire model events or depend on the casts of the application's user model.
         */
        $query = $user->newQueryWithoutScopes()->whereKey($user->getKey())->toBase();

        $query->getConnection()->transaction(function () use ($query, $column, $data): void {

            $states = (array) json_decode($query->clone()->lockForUpdate()->value($column) ?? '', true);
            $states[ $data[ 'key' ] ] = array_values($data[ 'state' ]);

            $query->update([ $column => json_encode($states) ]);

        });

        return response()->noContent();
    }
}
