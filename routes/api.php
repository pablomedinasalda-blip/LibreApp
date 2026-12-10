<?php

use Illuminate\Support\Facades\Route;

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\AuthorController;
use App\Http\Controllers\Api\V1\UserController;
use App\Http\Controllers\Api\V1\BookController;
use App\Http\Controllers\Api\V1\CategoryController;
use App\Http\Controllers\Api\V1\LoanController;
use App\Http\Controllers\Api\V1\SummaryController;
use App\Http\Controllers\Api\V1\DepartmentController;
use App\Http\Controllers\Api\V1\LoanReportController;

// API VERSION 2
Route::prefix('v2')->name('api.v2.')->middleware('auth:sanctum')->group(function () {
    Route::get('/books', [\App\Http\Controllers\Api\V2\BookController::class, 'index'])
        ->name('books.index');
});
// Prefijo de nombre propio: sin él, los apiResource sobrescriben los nombres
// de las rutas web (books.index, categories.index...) y el menú apunta a la API.
Route::prefix('v1')->name('api.v1.')->group(function () {

    // AUTENTICACION
    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:5,1');

    // CONSULTA PUBLICA DE DEPARTAMENTOS
    Route::get('/departamentos', [DepartmentController::class, 'index']);

    // RUTAS PROTEGIDAS CON SANCTUM
    Route::middleware('auth:sanctum')->group(function () {

        // REPORTE DE ERRORES DE LA APLICACION MOVIL
        Route::post('/mobile-errors', [\App\Http\Controllers\Api\V1\MobileMonitoringController::class, 'store'])
            ->middleware('throttle:10,1')
            ->name('mobile-errors.store');
        // SESION Y PERFIL
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::get('/me', [AuthController::class, 'me']);

        // RESUMEN ESTADISTICO
        Route::get('/resumen', SummaryController::class);

        // CRUD DE LIBROS
        Route::apiResource('books', BookController::class);

        // CRUD DE AUTORES
        Route::apiResource('authors', AuthorController::class);

        // USUARIOS (solo administrador)
        Route::get('/users', [UserController::class, 'index']);

        // CRUD DE CATEGORIAS
        Route::apiResource('categories', CategoryController::class);

        // CRUD DE PRESTAMOS
        Route::apiResource('loans', LoanController::class);

        // OPERACIONES ESPECIALES DE PRESTAMOS
        Route::post('/loans/{loan}/approve', [LoanController::class, 'approve']);
        Route::post('/loans/{loan}/reject', [LoanController::class, 'reject']);
        Route::post('/loans/{loan}/return', [LoanController::class, 'returnBook']);

        // HISTORIAL DE EVENTOS DE UN PRESTAMO
        Route::get('/loans/{loan}/events', [LoanController::class, 'events']);

        Route::get('/reports/loans/excel', [LoanReportController::class, 'excel']);
        Route::get('/reports/loans/pdf', [LoanReportController::class, 'pdf']);
    });

});