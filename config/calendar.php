<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Business days
    |--------------------------------------------------------------------------
    |
    | Driver bound to App\Calendar\BusinessDays, used for the boleto due date
    | and the days the order stays reserved after it:
    | - "local": banking calendar computed here (national holidays, Good
    |   Friday, Carnival and Corpus Christi);
    | - "calendario-api": asks the calendario-api service (cached by ETag,
    |   2 s timeout) and falls back to "local" when it is down.
    |
    */

    'driver' => env('HOLIDAY_DRIVER', 'local'),

    'drivers' => [

        'calendario-api' => [
            'url' => env('CALENDARIO_API_URL', ''),
            'key' => env('CALENDARIO_API_KEY', ''),
            // banking, national or the id of a calendar of your own on the service
            'calendar' => env('CALENDARIO_API_CALENDAR', 'banking'),
            'timeout' => (int) env('CALENDARIO_API_TIMEOUT', 2),
        ],

    ],

];
