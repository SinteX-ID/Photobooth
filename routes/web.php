<?php

use Illuminate\Support\Facades\Route;

Route::view('/', 'booth.index')->name('booth.welcome');
