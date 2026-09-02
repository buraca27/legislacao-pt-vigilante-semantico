<?php

use App\Models\AdminAuditLog;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;

test('promover um utilizador a admin fica registado na auditoria', function () {
    $user = User::factory()->create(['email' => 'novo-admin@example.com', 'is_admin' => false]);

    Artisan::call('user:tornar-admin', ['email' => 'novo-admin@example.com']);

    expect($user->fresh()->is_admin)->toBeTrue();
    $log = AdminAuditLog::where('acao', 'admin.promovido')->first();
    expect($log)->not->toBeNull();
    expect($log->detalhes['email'])->toBe('novo-admin@example.com');
    expect($log->user_id)->toBeNull(); // corre por linha de comandos, sem utilizador autenticado
});

test('revogar o estatuto de admin fica registado com a ação certa', function () {
    User::factory()->create(['email' => 'ex-admin@example.com', 'is_admin' => true]);

    Artisan::call('user:tornar-admin', ['email' => 'ex-admin@example.com', '--revogar' => true]);

    $log = AdminAuditLog::where('acao', 'admin.revogado')->first();
    expect($log)->not->toBeNull();
});

test('a página de auditoria só é acessível a administradores', function () {
    $utilizadorComum = User::factory()->create(['is_admin' => false]);
    $admin = User::factory()->create(['is_admin' => true]);

    $this->actingAs($utilizadorComum)->get(route('admin.auditoria'))->assertForbidden();
    $this->actingAs($admin)->get(route('admin.auditoria'))->assertOk();
});

test('a página de auditoria lista as ações registadas, mais recente primeiro', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    // created_at não está em $fillable de propósito (é o sistema que a
    // define, não quem chama registar()) — forceFill() para o teste
    // conseguir simular "mais antigo", sem abrir mão dessa proteção.
    AdminAuditLog::create(['acao' => 'admin.promovido', 'detalhes' => ['email' => 'a@example.com']])
        ->forceFill(['created_at' => now()->subDay()])->save();
    AdminAuditLog::create(['acao' => 'backup.criado', 'detalhes' => ['ficheiro' => 'x.dump']]);

    $response = $this->actingAs($admin)->get(route('admin.auditoria'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('Admin/Auditoria')
        ->where('logs.data.0.acao', 'backup.criado')
        ->where('logs.data.1.acao', 'admin.promovido')
    );
});
