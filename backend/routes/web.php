<?php

use Illuminate\Support\Facades\Route;

// Кабинет покупателя — Vue SPA, собранная в public/app.
$spa = function () {
    $index = public_path('app/index.html');
    abort_unless(is_file($index), 503, 'Фронтенд не собран: выполните npm run build в frontend/.');

    return response()->file($index, ['Cache-Control' => 'no-cache']);
};

Route::get('/', $spa);
Route::get('/o/{token}', $spa)->where('token', '[A-Za-z0-9]{1,64}');
