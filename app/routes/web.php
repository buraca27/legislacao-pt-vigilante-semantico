<?php

use App\Http\Controllers\ChatController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FavoritoController;
use App\Http\Controllers\LegislacaoController;
use App\Http\Controllers\MetricasController;
use App\Http\Controllers\PerfilInteresseController;
use App\Http\Controllers\PreferenciasNotificacaoController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PushSubscriptionController;
use App\Models\Publicacao;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('Welcome', [
        'canLogin' => Route::has('login'),
        'canRegister' => Route::has('register'),
        'totalPublicacoes' => Publicacao::count(),
        'totalComEmbedding' => Publicacao::whereNotNull('processado_em')->count(),
    ]);
});

Route::get('/dashboard', [DashboardController::class, 'index'])
    ->middleware(['auth', 'verified'])
    ->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    Route::patch('/profile/preferencias-notificacao', [PreferenciasNotificacaoController::class, 'update'])->name('preferencias-notificacao.update');

    Route::resource('perfis-interesse', PerfilInteresseController::class)
        ->parameters(['perfis-interesse' => 'perfilInteresse'])
        ->only(['index', 'store', 'update', 'destroy']);

    Route::get('/legislacao', [LegislacaoController::class, 'index'])->name('legislacao.index');
    Route::get('/legislacao/{publicacao}', [LegislacaoController::class, 'show'])->name('legislacao.show');
    Route::post('/legislacao/{publicacao}/historico-completo', [LegislacaoController::class, 'carregarHistoricoCompleto'])->name('legislacao.historico-completo');
    Route::get('/legislacao/{publicacao}/comparar', [LegislacaoController::class, 'comparar'])->name('legislacao.comparar');
    Route::get('/legislacao/{publicacao}/pdf', [LegislacaoController::class, 'exportarPdf'])->name('legislacao.pdf');
    Route::get('/legislacao/{publicacao}/historico/pdf', [LegislacaoController::class, 'exportarHistoricoPdf'])->name('legislacao.historico-pdf');
    Route::get('/legislacao/{publicacao}/grafo', [LegislacaoController::class, 'grafo'])->name('legislacao.grafo');
    Route::get('/legislacao-exportar/pdf', [LegislacaoController::class, 'exportarTemaPdf'])->name('legislacao.exportar-tema-pdf');

    Route::get('/favoritos', [FavoritoController::class, 'index'])->name('favoritos.index');
    Route::post('/favoritos/{publicacao}', [FavoritoController::class, 'store'])->name('favoritos.store');
    Route::delete('/favoritos/{publicacao}', [FavoritoController::class, 'destroy'])->name('favoritos.destroy');

    Route::get('/metricas', [MetricasController::class, 'index'])
        ->middleware('admin')
        ->name('metricas.index');

    Route::post('/push/subscribe', [PushSubscriptionController::class, 'store'])->name('push.subscribe');
    Route::delete('/push/subscribe', [PushSubscriptionController::class, 'destroy'])->name('push.unsubscribe');

    Route::get('/assistente', [ChatController::class, 'index'])->name('chat.index');
    Route::get('/assistente/{conversa}', [ChatController::class, 'show'])->name('chat.show');
    Route::delete('/assistente/{conversa}', [ChatController::class, 'destroy'])->name('chat.destroy');
    Route::middleware('throttle:chat')->group(function () {
        Route::post('/assistente/perguntar', [ChatController::class, 'perguntar'])->name('chat.perguntar');
        Route::post('/assistente/perguntar-stream', [ChatController::class, 'perguntarStream'])->name('chat.perguntar-stream');
    });
});

require __DIR__.'/auth.php';
