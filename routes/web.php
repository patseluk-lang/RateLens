<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\DocumentationController;

Route::get('/', function () {
    return redirect('/docs');
});

Route::get('/docs', DocumentationController::class);
