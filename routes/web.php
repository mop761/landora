<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\WebhookController;

/*
|--------------------------------------------------------------------------
| Rutas web de Landora
|--------------------------------------------------------------------------
*/

// La raíz lleva al panel; si no hay sesión, el middleware 'auth' redirige al login.
Route::get('/', function () {
    return redirect()->route('dashboard');
});

// Rutas solo para invitados (sin sesión iniciada).
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    // Máximo 5 intentos de login por minuto (protección contra fuerza bruta).
    // El tercer parámetro ("login") da a este límite su propio contador.
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1,login');
});

// Rutas solo para usuarios autenticados.
Route::middleware('auth')->group(function () {
    // Panel principal con el resumen de analítica de todas las landings.
    Route::get('/dashboard', [AnalyticsController::class, 'dashboard'])->name('dashboard');

    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    // Gestión de landings.
    Route::get('/landings', [LandingController::class, 'index'])->name('landings.index');
    Route::post('/landings', [LandingController::class, 'store'])->name('landings.store');
    Route::post('/landings/import', [LandingController::class, 'importXml'])->name('landings.import');
    Route::get('/landings/{landing}/export', [LandingController::class, 'exportXml'])->name('landings.export');
    Route::get('/landings/{landing}/editor', [LandingController::class, 'edit'])->name('landings.editor');
    Route::put('/landings/{landing}/layout', [LandingController::class, 'updateLayout'])->name('landings.layout');
    Route::get('/landings/{landing}/settings', [LandingController::class, 'settings'])->name('landings.settings');
    Route::put('/landings/{landing}/settings', [LandingController::class, 'updateSettings'])->name('landings.settings.update');
    Route::post('/landings/{landing}/publish', [LandingController::class, 'togglePublish'])->name('landings.publish');
    Route::get('/landings/{landing}/leads', [LandingController::class, 'leads'])->name('landings.leads');
    Route::get('/landings/{landing}/analytics', [AnalyticsController::class, 'landing'])->name('landings.analytics');
    Route::delete('/landings/{landing}', [LandingController::class, 'destroy'])->name('landings.destroy');
    Route::delete('/leads/{lead}', [LandingController::class, 'destroyLead'])->name('leads.destroy');

    // Webhook de cada landing: configuración, prueba y reintentos.
    Route::get('/landings/{landing}/webhook', [WebhookController::class, 'edit'])->name('landings.webhook');
    Route::put('/landings/{landing}/webhook', [WebhookController::class, 'update'])->name('landings.webhook.update');
    Route::post('/landings/{landing}/webhook/test', [WebhookController::class, 'test'])->name('landings.webhook.test');
    Route::post('/landings/{landing}/webhook/secret', [WebhookController::class, 'regenerateSecret'])->name('landings.webhook.secret');
    Route::post('/webhook-deliveries/{delivery}/retry', [WebhookController::class, 'retry'])->name('webhook.retry');

    // Zona de administración: solo para usuarios con rol 'admin' (middleware propio).
    Route::middleware('role:admin')->group(function () {
        Route::get('/admin', [AdminController::class, 'index'])->name('admin');
        Route::post('/admin/users', [AdminController::class, 'store'])->name('admin.users.store');
        Route::put('/admin/users/{user}/role', [AdminController::class, 'updateRole'])->name('admin.users.role');
        Route::delete('/admin/users/{user}', [AdminController::class, 'destroy'])->name('admin.users.destroy');
    });
});

// Rutas públicas de la landing (sin login), enlazadas por el slug.
// Van al final a propósito: así no interceptan rutas como /login o /dashboard.
Route::get('/{landing:slug}', [LandingController::class, 'show'])->name('landings.show');
// Máximo 10 envíos de formulario por minuto desde la misma IP (antispam).
Route::post('/{landing:slug}', [LandingController::class, 'storeLead'])->middleware('throttle:10,1,leads')->name('landings.lead');
