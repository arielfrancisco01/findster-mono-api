<?php

use Illuminate\Support\Facades\Route;

// O backend só serve a API; a interface é o frontend em Next.js.
Route::get('/', fn () => redirect()->away(config('findster.frontend_url')));
