<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\IsolateTabSession;
use App\Models\Bitacora;
use App\Models\Carrito;
use App\Models\CarritoItem;
use App\Models\Catalogo;
use App\Models\Cliente;
use App\Models\Existencia;
use App\Models\Libro;
use App\Models\PiezaUnica;
use App\Models\Producto;
use App\Models\Rol;
use App\Models\Sucursal;
use App\Models\Usuario;
use App\Models\VarianteSku;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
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

    public function test_reserved_unique_piece_shows_reserved_and_blocks_second_user(): void
    {
        $rolCliente = Rol::create(['nombre' => 'cliente', 'descripcion' => 'Cliente']);
        $sucursal = Sucursal::create([
            'nombre' => 'Sucursal Bellas Artes',
            'direccion' => 'Av. Juárez 1',
            'activa' => true,
        ]);

        $catalogo = Catalogo::create([
            'nombre' => 'Libros',
            'tipo' => 'libro',
            'activo' => true,
        ]);

        $producto = Producto::create([
            'catalogo_id' => $catalogo->id,
            'nombre' => 'El Aleph (1ª Edición Losada)',
            'descripcion' => 'Primera edición histórica de Jorge Luis Borges.',
            'precio' => 28000,
            'activo' => true,
        ]);

        Libro::create([
            'producto_id' => $producto->id,
            'autor' => 'Jorge Luis Borges',
            'editorial' => 'Losada',
            'anio_publicacion' => 1949,
            'genero' => 'clasicos',
        ]);

        $variante = VarianteSku::create([
            'producto_id' => $producto->id,
            'sku' => 'LIB-1949-LOS',
            'descripcion' => 'MINT (M) · PIEZA ÚNICA 1/1',
            'precio' => 28000,
        ]);

        $existencia = Existencia::create([
            'variante_sku_id' => $variante->id,
            'sucursal_id' => $sucursal->id,
            'cantidad' => 1,
        ]);

        PiezaUnica::create([
            'existencia_id' => $existencia->id,
            'numero_serie' => 'LIB-1949-LOS-001',
            'estado' => 'disponible',
        ]);

        $usuario1 = Usuario::create([
            'nombre' => 'Cliente Uno',
            'email' => 'cliente1@archivum.com',
            'password' => Hash::make('Password123!'),
            'activo' => true,
        ]);
        $usuario1->roles()->attach($rolCliente->id);
        Cliente::create([
            'usuario_id' => $usuario1->id,
            'nombre' => 'Cliente',
            'apellidos' => 'Uno',
            'email' => $usuario1->email,
            'telefono' => '5511111111',
        ]);

        $usuario2 = Usuario::create([
            'nombre' => 'Cliente Dos',
            'email' => 'cliente2@archivum.com',
            'password' => Hash::make('Password123!'),
            'activo' => true,
        ]);
        $usuario2->roles()->attach($rolCliente->id);
        Cliente::create([
            'usuario_id' => $usuario2->id,
            'nombre' => 'Cliente',
            'apellidos' => 'Dos',
            'email' => $usuario2->email,
            'telefono' => '5522222222',
        ]);

        // 1. Cliente 1 reserva la pieza única por 5 minutos
        $resp1 = $this->actingAs($usuario1)->postJson('/carrito/agregar', [
            'variante_sku_id' => $variante->id,
            'cantidad' => 1,
        ]);
        $resp1->assertOk()->assertJsonPath('status', 'success');

        // 2. Cliente 2 consulta la portada: debe verla RESERVADA y con botón deshabilitado (En Reserva)
        $homeCliente2 = $this->actingAs($usuario2)->get('/');
        $homeCliente2->assertOk()
            ->assertSee('RESERVADA (5 MIN)')
            ->assertSee('En Reserva');

        // 3. Cliente 2 intenta reservar la misma pieza única: backend bloquea con 422
        $resp2 = $this->actingAs($usuario2)->postJson('/carrito/agregar', [
            'variante_sku_id' => $variante->id,
            'cantidad' => 1,
        ]);
        $resp2->assertStatus(422)
            ->assertJsonPath('status', 'error');

        // 4. Cliente 1 sin dirección previa confirma el pago en POST /checkout/pagar sin error de llave foránea
        $pagoResp = $this->actingAs($usuario1)->post('/checkout/pagar', [
            'nombre_completo' => 'Cliente Uno',
            'email' => $usuario1->email,
            'telefono' => '5511111111',
            'calle' => 'Av. Reforma 123',
            'colonia' => 'Juárez',
            'ciudad' => 'Ciudad de México',
            'estado' => 'CDMX',
            'codigo_postal' => '06600',
            'nombre_titular' => 'Cliente Uno',
            'numero_tarjeta' => '4242424242424242',
            'expiracion' => '12/29',
            'cvv' => '123',
        ]);

        $pagoResp->assertRedirect();
        $this->assertDatabaseHas('direcciones', [
            'calle' => 'Av. Reforma 123',
            'codigo_postal' => '06600',
        ]);
        $this->assertDatabaseHas('pedidos', [
            'estatus' => 'pagado',
        ]);
    }

    public function test_multi_unit_product_can_be_reserved_updated_and_paid_consistently(): void
    {
        $rolCliente = Rol::create(['nombre' => 'cliente', 'descripcion' => 'Cliente']);
        $sucursal = Sucursal::create([
            'nombre' => 'Sucursal Coyoacán',
            'direccion' => 'Plaza Hidalgo 10',
            'activa' => true,
        ]);

        $catalogo = Catalogo::create([
            'nombre' => 'Discos',
            'tipo' => 'disco',
            'activo' => true,
        ]);

        $producto = Producto::create([
            'catalogo_id' => $catalogo->id,
            'nombre' => 'Led Zeppelin IV (Prensado Audiófilo Atlantic 180g)',
            'descripcion' => 'Vinilo LP 180g.',
            'precio' => 3200,
            'activo' => true,
        ]);

        $variante = VarianteSku::create([
            'producto_id' => $producto->id,
            'sku' => 'VIN-1971-ATL',
            'descripcion' => 'MINT (M) · 180G',
            'precio' => 3200,
        ]);

        Existencia::create([
            'variante_sku_id' => $variante->id,
            'sucursal_id' => $sucursal->id,
            'cantidad' => 11,
        ]);

        $usuario = Usuario::create([
            'nombre' => 'Melomano Prueba',
            'email' => 'melomano@archivum.com',
            'password' => Hash::make('Password123!'),
            'activo' => true,
        ]);
        $usuario->roles()->attach($rolCliente->id);
        Cliente::create([
            'usuario_id' => $usuario->id,
            'nombre' => 'Melomano',
            'apellidos' => 'Prueba',
            'email' => $usuario->email,
            'telefono' => '5544332211',
        ]);

        $addResp = $this->actingAs($usuario)->postJson('/carrito/agregar', [
            'variante_sku_id' => $variante->id,
            'cantidad' => 2,
        ]);
        $addResp->assertOk()->assertJsonPath('status', 'success');

        $updResp = $this->actingAs($usuario)->patchJson('/carrito/actualizar/'.$variante->id, [
            'cantidad' => 3,
        ]);
        $updResp->assertOk()->assertJsonPath('status', 'success');

        $pagoResp = $this->actingAs($usuario)->post('/checkout/pagar', [
            'nombre_completo' => 'Melomano Prueba',
            'email' => $usuario->email,
            'telefono' => '5544332211',
            'calle' => 'Calle Londres 45',
            'colonia' => 'Del Carmen',
            'ciudad' => 'Ciudad de México',
            'estado' => 'CDMX',
            'codigo_postal' => '04100',
            'nombre_titular' => 'Melomano Prueba',
            'numero_tarjeta' => '4242424242424242',
            'expiracion' => '12/29',
            'cvv' => '123',
        ]);

        $pagoResp->assertRedirect();
        $this->assertDatabaseHas('existencias', [
            'variante_sku_id' => $variante->id,
            'cantidad' => 8,
        ]);
        $this->assertDatabaseHas('pedidos', [
            'estatus' => 'pagado',
            'total' => 9600,
        ]);
    }

    public function test_header_hides_search_only_on_nosotros_and_contacto_routes(): void
    {
        $placeholderDesktop = 'Buscar libros raros, vinilos 180g, primeras ediciones, memorabilia o SKU...';

        foreach ([route('public.nosotros'), route('public.contacto')] as $urlSinBuscador) {
            $this->get($urlSinBuscador)
                ->assertOk()
                ->assertDontSee($placeholderDesktop)
                ->assertDontSee('id="mobile-search-toggle-btn"', false)
                ->assertDontSee('id="mobile-search-bar"', false)
                ->assertSee('ARCHIVUM')
                ->assertSee('id="btn-toggle-theme"', false)
                ->assertSee('id="btn-toggle-audio"', false)
                ->assertSee('id="open-cart-btn"', false)
                ->assertSee('Conoce más de nosotros')
                ->assertSee('Contacto &amp; Horarios', false);
        }

        foreach ([route('public.home'), route('public.libros')] as $urlConBuscador) {
            $this->get($urlConBuscador)
                ->assertOk()
                ->assertSee($placeholderDesktop)
                ->assertSee('id="mobile-search-toggle-btn"', false)
                ->assertSee('id="mobile-search-bar"', false);
        }
    }

    public function test_promociones_dates_enforce_min_today_and_custom_spanish_validation_messages(): void
    {
        $rolVentas = Rol::create(['nombre' => 'ventas', 'descripcion' => 'Ventas']);
        $usuarioVentas = Usuario::create([
            'nombre' => 'Vendedor Prueba',
            'email' => 'ventas.promo@archivum.com',
            'password' => Hash::make('Password123!'),
            'activo' => true,
        ]);
        $usuarioVentas->roles()->attach($rolVentas->id);

        $hoy = now()->toDateString();

        $this->actingAs($usuarioVentas)
            ->get(route('ventas.promociones'))
            ->assertOk()
            ->assertSee('min="'.$hoy.'"', false);

        $resp = $this->actingAs($usuarioVentas)->postJson(route('ventas.promociones.store'), [
            'nombre' => 'Promo Fechas Inválidas',
            'tipo_descuento' => 'porcentaje',
            'valor' => 15,
            'preventa_inicia_en' => now()->subDay()->toDateString(),
            'apertura_publica_en' => now()->subDays(2)->toDateString(),
            'termina_en' => now()->subDays(3)->toDateString(),
        ]);

        $resp->assertStatus(422)
            ->assertJsonPath('errors.preventa_inicia_en.0', 'La fecha de inicio de preventa VIP no puede ser anterior al día de hoy.')
            ->assertJsonPath('errors.apertura_publica_en.0', 'La fecha de apertura al público general debe ser igual o posterior al inicio de la preventa VIP.')
            ->assertJsonPath('errors.termina_en.0', 'La fecha de cierre de la promoción debe ser igual o posterior a la apertura al público general.');
    }

    public function test_contact_form_blocks_honeypot_fast_bots_and_enforces_rate_limit(): void
    {
        $this->get(route('public.contacto'))
            ->assertOk()
            ->assertSee('name="website"', false)
            ->assertSee('name="form_loaded_at"', false);

        $basePayload = [
            'nombre' => 'Bot Spam',
            'email' => 'bot@spam.example',
            'asunto' => 'Oferta automática',
            'mensaje' => 'Este es un mensaje automatizado de prueba con más de diez caracteres.',
        ];

        // 1. Honeypot lleno -> redirige con éxito falso y NO guarda nada
        $this->post(route('public.contacto.enviar'), array_merge($basePayload, [
            'website' => 'https://spam.example',
            'form_loaded_at' => now()->subSeconds(10)->timestamp,
        ]))
            ->assertRedirect(route('public.contacto'))
            ->assertSessionHas('status');

        $this->assertDatabaseCount('mensajes_contacto', 0);

        // 2. Envío en menos de 2 segundos -> redirige con éxito falso y NO guarda nada
        $this->post(route('public.contacto.enviar'), array_merge($basePayload, [
            'website' => '',
            'form_loaded_at' => now()->timestamp,
        ]))
            ->assertRedirect(route('public.contacto'))
            ->assertSessionHas('status');

        $this->assertDatabaseCount('mensajes_contacto', 0);

        // 3. Envío legítimo (>= 2 segundos, sin honeypot) -> se guarda correctamente
        $this->post(route('public.contacto.enviar'), array_merge($basePayload, [
            'nombre' => 'Cliente Real',
            'email' => 'cliente.real@archivum.com',
            'website' => '',
            'form_loaded_at' => now()->subSeconds(5)->timestamp,
        ]))
            ->assertRedirect(route('public.contacto'))
            ->assertSessionHas('status');

        $this->assertDatabaseCount('mensajes_contacto', 1);

        // 4. Cuarto envío en la misma ventana de 10 minutos -> bloqueado por throttle:3,10 (HTTP 429)
        $this->post(route('public.contacto.enviar'), array_merge($basePayload, [
            'website' => '',
            'form_loaded_at' => now()->subSeconds(5)->timestamp,
        ]))
            ->assertStatus(429);
    }

    public function test_contact_form_validates_recaptcha_v2_when_configured(): void
    {
        config([
            'services.recaptcha.site_key' => 'test-site-key',
            'services.recaptcha.secret_key' => 'test-secret-key',
        ]);

        $this->get(route('public.contacto'))
            ->assertOk()
            ->assertSee('https://www.google.com/recaptcha/api.js?hl=es', false)
            ->assertSee('class="g-recaptcha" data-sitekey="test-site-key"', false);

        $payload = [
            'nombre' => 'Cliente Verificado',
            'email' => 'verificado@archivum.com',
            'asunto' => 'Consulta con reCAPTCHA',
            'mensaje' => 'Mensaje legítimo de prueba con más de diez caracteres.',
            'website' => '',
            'form_loaded_at' => now()->subSeconds(5)->timestamp,
        ];

        // 1. Sin token g-recaptcha-response -> error claro en español
        $this->post(route('public.contacto.enviar'), $payload)
            ->assertSessionHasErrors(['g-recaptcha-response' => 'Por favor, confirma que no eres un robot.']);

        $this->assertDatabaseCount('mensajes_contacto', 0);

        // 2 y 3. Secuencia: primero rechazado por Google siteverify, luego aprobado
        Http::fake([
            'https://www.google.com/recaptcha/api/siteverify' => Http::sequence()
                ->push(['success' => false], 200)
                ->push(['success' => true], 200),
        ]);

        $this->post(route('public.contacto.enviar'), array_merge($payload, [
            'g-recaptcha-response' => 'invalid-token',
        ]))
            ->assertSessionHasErrors(['g-recaptcha-response' => 'Por favor, confirma que no eres un robot.']);

        $this->assertDatabaseCount('mensajes_contacto', 0);

        $this->post(route('public.contacto.enviar'), array_merge($payload, [
            'g-recaptcha-response' => 'valid-token',
        ]))
            ->assertRedirect(route('public.contacto'))
            ->assertSessionHas('status');

        $this->assertDatabaseCount('mensajes_contacto', 1);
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
