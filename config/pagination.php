<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Pagination Size
    |--------------------------------------------------------------------------
    |
    | The global default number of records returned per page across all
    | application-owned Eloquent models when no explicit size or model
    | override is supplied.
    |
    */

    'default' => (int) env('PAGINATION_DEFAULT', 15),

    /*
    |--------------------------------------------------------------------------
    | Maximum Client-Controlled Page Size
    |--------------------------------------------------------------------------
    |
    | The upper bound enforced when validating client-controlled pagination
    | parameters (such as `per_page`).
    |
    */

    'max' => (int) env('PAGINATION_MAX', 100),

    /*
    |--------------------------------------------------------------------------
    | Model-Specific Page Size Overrides
    |--------------------------------------------------------------------------
    |
    | Optional per-model default page sizes keyed by the model's fully
    | qualified class name, e.g.:
    |
    | App\Models\Gym::class => 25,
    |
    */

    'models' => [
        //
    ],

];
