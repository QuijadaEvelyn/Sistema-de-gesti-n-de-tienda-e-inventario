<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\IsolateTabSession;
use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class TabSessionDbConnectionOptimizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_storage_fallback_route_has_no_web_or_database_middleware(): void
    {
        $route = Route::getRoutes()->getByName('storage.public.fallback');

        $this->assertNotNull($route);
        $this->assertSame([], app('router')->gatherRouteMiddleware($route));
    }

    public function test_login_with_isolated_tab_and_loading_home_with_tab_query_succeeds_without_redundant_cache_writes(): void
    {
        $rolCliente = Rol::create([
            'nombre' => 'cliente',
            'descripcion' => 'Cliente de tienda',
        ]);

        $usuario = Usuario::create([
            'nombre' => 'Coleccionista Prueba',
            'email' => 'coleccionista.tab@archivum.com',
            'password' => Hash::make('Password123!'),
            'activo' => true,
        ]);
        $usuario->roles()->attach($rolCliente->id);

        $tabToken = 'tab_test_optimizado_123456';

        $loginResponse = $this->postJson('/login', [
            'email' => 'coleccionista.tab@archivum.com',
            'password' => 'Password123!',
            'tab_token' => $tabToken,
        ], [
            'X-Tab-Token' => $tabToken,
        ]);

        $loginResponse->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('tab_token', $tabToken);

        $redirectUrl = (string) $loginResponse->json('redirect');
        $this->assertStringContainsString('_tab='.$tabToken, $redirectUrl);

        $cacheKey = IsolateTabSession::CACHE_PREFIX.$tabToken;
        $cachedBeforeHome = Cache::get($cacheKey);
        $this->assertIsArray($cachedBeforeHome);
        $updatedAtBeforeHome = $cachedBeforeHome['updated_at'] ?? null;

        // Cargar /?_tab=... en solo lectura no debe reescribir el estado de caché si nada cambió
        $homeResponse = $this->get('/?_tab='.$tabToken);
        $homeResponse->assertOk();

        $cachedAfterHome = Cache::get($cacheKey);
        $this->assertSame($updatedAtBeforeHome, $cachedAfterHome['updated_at'] ?? null);
    }
}
