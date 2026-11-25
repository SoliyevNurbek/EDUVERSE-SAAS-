<?php

use Illuminate\Support\Facades\Route;

Route::get('/', fn () => response()->json([
    'name' => config('app.name'),
    'message' => 'EDUVERSE API ishlayapti. Frontend: '.config('eduverse.frontend_url'),
    'api' => url('/api/v1'),
    'health' => url('/up'),
]));
