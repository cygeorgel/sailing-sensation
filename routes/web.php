<?php

use App\Http\Controllers\SiteController;
use Illuminate\Support\Facades\Route;

// Single language site: no locale prefix.
Route::get('/', [SiteController::class, 'home'])->name('home');

// URL segment => collection folder under content/, which is also the route
// name prefix. The collection reaches the controller as a route default.
$sections = [
    'plywood-sailboats' => 'plywood',
    'sailings' => 'sailings',
    'maintenance' => 'maintenance',
];

foreach ($sections as $segment => $collection) {
    Route::get("/{$segment}", [SiteController::class, 'index'])
        ->defaults('section', $collection)
        ->name("{$collection}.index");

    Route::get("/{$segment}/{slug}", [SiteController::class, 'show'])
        ->defaults('section', $collection)
        ->where('slug', '[a-z0-9][a-z0-9-]*')
        ->name("{$collection}.show");
}

// Generated content links to /about; the about page is the home page hero.
Route::redirect('/about', '/');
