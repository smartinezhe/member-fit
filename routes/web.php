<?php

use Illuminate\Support\Facades\Route;

// La raíz lleva al inicio de sesión del panel de Filament (id "admin", path "admin").
Route::redirect('/', '/admin/login');
