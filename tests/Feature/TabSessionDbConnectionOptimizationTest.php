<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\IsolateTabSession;
use App\Models\Bitacora;
use App\Models\Carrito;
use App\Models\CarritoItem;
use App\Models\Cliente;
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

    public function test_carrito_and_carrito_item_use_mysql_connection_matching_cliente(): void
    {
        $this->assertSame('mysql', (new Usuario)->getConnectionName());
        $this->assertSame('mysql', (new Cliente)->getConnectionName());
        $this->assertSame('mysql', (new Carrito)->getConnectionName());
        $this->assertSame('mysql', (new CarritoItem)->getConnectionName());
        $this->assertSame('mysql', (new Bitacora)->getConnectionName());
    }

    public function test_bitacora_sanitizes_nonexistent_usuario_id_to_null(): void
    {
        $registro = Bitacora::on('mysql')->create([
            'usuario_id' => 999999,
            'accion' => 'PRUEBA_INTEGRIDAD',
            'tabla_afectada' => 'usuarios',
            'registro_id' => null,
            'detalle' => ['origen' => 'test'],
            'ip' => '127.0.0.1',
            'created_at' => now(),
        ]);

        $this->assertNull($registro->usuario_id);
        $this->assertDatabaseHas('bitacoras', [
            'id' => $registro->id,
            'usuario_id' => null,
            'accion' => 'PRUEBA_INTEGRIDAD',
        ]);
    }

    public function test_register_requires_numeric_telefono_with_clear_spanish_errors(): void
    {
        $vacio = $this->postJson('/register', [
            'nombre' => 'Ana',
            'apellidos' => 'Lopez',
            'email' => 'ana.vacio@archivum.com',
            'telefono' => '',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ]);

        $vacio->assertStatus(422)
            ->assertJsonValidationErrors(['telefono'])
            ->assertJsonPath('errors.telefono.0', 'El número de teléfono es obligatorio.');

        $conLetras = $this->postJson('/register', [
            'nombre' => 'Ana',
            'apellidos' => 'Lopez',
            'email' => 'ana.letras@archivum.com',
            'telefono' => 'jfghfhg',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ]);

        $conLetras->assertStatus(422)
            ->assertJsonValidationErrors(['telefono'])
            ->assertJsonPath('errors.telefono.0', 'El teléfono solo puede contener números, no se permiten letras ni símbolos.');
    }

    public function test_profile_update_requires_numeric_telefono_for_clients(): void
    {
        $rolCliente = Rol::create(['nombre' => 'cliente', 'descripcion' => 'Cliente']);
        $usuario = Usuario::create([
            'nombre' => 'Carlos',
            'email' => 'carlos.perfil@archivum.com',
            'password' => Hash::make('Password123!'),
            'activo' => true,
        ]);
        $usuario->roles()->attach($rolCliente->id);

        Cliente::create([
            'usuario_id' => $usuario->id,
            'nombre' => 'Carlos',
            'apellidos' => 'Mendoza',
            'email' => $usuario->email,
            'telefono' => '5511223344',
        ]);

        $this->actingAs($usuario);

        $vacio = $this->putJson('/profile', [
            'nombre' => 'Carlos',
            'apellidos' => 'Mendoza',
            'email' => 'carlos.perfil@archivum.com',
            'telefono' => '',
        ]);

        $vacio->assertStatus(422)
            ->assertJsonValidationErrors(['telefono'])
            ->assertJsonPath('errors.telefono.0', 'El número de teléfono es obligatorio.');

        $conLetras = $this->putJson('/profile', [
            'nombre' => 'Carlos',
            'apellidos' => 'Mendoza',
            'email' => 'carlos.perfil@archivum.com',
            'telefono' => 'jfghfhg',
        ]);

        $conLetras->assertStatus(422)
            ->assertJsonValidationErrors(['telefono'])
            ->assertJsonPath('errors.telefono.0', 'El teléfono solo puede contener números, no se permiten letras ni símbolos.');

        $valido = $this->putJson('/profile', [
            'nombre' => 'Carlos',
            'apellidos' => 'Mendoza',
            'email' => 'carlos.perfil@archivum.com',
            'telefono' => '5599887766',
        ]);

        $valido->assertOk();
        $this->assertDatabaseHas('clientes', [
            'usuario_id' => $usuario->id,
            'telefono' => '5599887766',
        ]);
    }

    public function test_register_creates_usuario_cliente_and_carrito_atomically_on_mysql(): void
    {
        $tabToken = 'tab_reg_test_123456';

        $response = $this->postJson('/register', [
            'nombre' => 'Elena',
            'apellidos' => 'Ramirez',
            'email' => 'elena.registro@archivum.com',
            'telefono' => '5512345678',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
            'tab_token' => $tabToken,
        ], [
            'X-Tab-Token' => $tabToken,
        ]);

        $response->assertCreated()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('tab_token', $tabToken);

        $usuario = Usuario::on('mysql')->where('email', 'elena.registro@archivum.com')->first();
        $this->assertNotNull($usuario);

        $cliente = Cliente::on('mysql')->where('usuario_id', $usuario->id)->first();
        $this->assertNotNull($cliente);

        $carrito = Carrito::on('mysql')->where('cliente_id', $cliente->id)->first();
        $this->assertNotNull($carrito);
        $this->assertSame((int) $cliente->id, (int) $carrito->cliente_id);
    }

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
