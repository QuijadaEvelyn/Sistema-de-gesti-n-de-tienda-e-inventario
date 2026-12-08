<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Catalogo;
use App\Models\Existencia;
use App\Models\Producto;
use App\Models\Rol;
use App\Models\Sucursal;
use App\Models\Usuario;
use App\Models\VarianteSku;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class GerenteEmpleadosRbacTest extends TestCase
{
    use RefreshDatabase;

    private function crearSucursalesBase(): array
    {
        $texcoco = Sucursal::create([
            'nombre' => 'Sucursal Texcoco',
            'direccion' => 'Av. Juárez Norte 102, Texcoco, Edo. Méx.',
            'ciudad' => 'Texcoco',
            'telefono' => '5959541200',
            'activa' => true,
        ]);

        $bellasArtes = Sucursal::create([
            'nombre' => 'Sucursal Central Bellas Artes',
            'direccion' => 'Av. Juárez 42, Centro Histórico, CDMX',
            'ciudad' => 'CDMX',
            'telefono' => '5555124200',
            'activa' => true,
        ]);

        $catalogo = Catalogo::create([
            'nombre' => 'Libros',
            'tipo' => 'libro',
            'activo' => true,
        ]);

        $prodTexcoco = Producto::create([
            'catalogo_id' => $catalogo->id,
            'nombre' => 'Crónica de Texcoco Edición Especial',
            'descripcion' => 'Ejemplar custodiado en Texcoco',
            'precio' => 950.00,
            'activo' => true,
        ]);
        $skuTexcoco = VarianteSku::create([
            'producto_id' => $prodTexcoco->id,
            'sku' => 'TEX-LIB-001',
            'descripcion' => 'MINT · Texcoco',
            'precio' => 950.00,
            'activa' => true,
        ]);
        Existencia::create([
            'variante_sku_id' => $skuTexcoco->id,
            'sucursal_id' => $texcoco->id,
            'cantidad' => 6,
            'stock_minimo' => 2,
        ]);

        $prodBellas = Producto::create([
            'catalogo_id' => $catalogo->id,
            'nombre' => 'Incunable Exclusivo Bellas Artes',
            'descripcion' => 'Ejemplar custodiado en Bellas Artes',
            'precio' => 4500.00,
            'activo' => true,
        ]);
        $skuBellas = VarianteSku::create([
            'producto_id' => $prodBellas->id,
            'sku' => 'BA-LIB-999',
            'descripcion' => 'MINT · Bellas Artes',
            'precio' => 4500.00,
            'activa' => true,
        ]);
        Existencia::create([
            'variante_sku_id' => $skuBellas->id,
            'sucursal_id' => $bellasArtes->id,
            'cantidad' => 3,
            'stock_minimo' => 1,
        ]);

        return compact('texcoco', 'bellasArtes', 'skuTexcoco', 'skuBellas');
    }

    private function crearUsuarioConRol(string $rolNombre, string $email, ?int $sucursalId = null): Usuario
    {
        $rol = Rol::firstOrCreate(
            ['nombre' => $rolNombre],
            ['descripcion' => 'Rol '.ucfirst($rolNombre)]
        );

        $usuario = Usuario::create([
            'nombre' => 'Usuario '.ucfirst($rolNombre),
            'email' => $email,
            'password' => Hash::make('password123'),
            'activo' => true,
            'sucursal_id' => $sucursalId,
        ]);

        $usuario->roles()->sync([$rol->id]);

        return $usuario->fresh(['roles', 'sucursal']);
    }

    public function test_alta_de_gerente_y_empleados_guarda_su_rol_id_exacto_y_jamas_asigna_administrador_por_defecto(): void
    {
        $escenario = $this->crearSucursalesBase();
        $texcoco = $escenario['texcoco'];
        $admin = $this->crearUsuarioConRol('administrador', 'admin.alta@archivum.com');

        // 1. El administrador intenta crear un Gerente sin sucursal -> falla validación exigiendo sucursal
        $this->actingAs($admin)
            ->post(route('admin.empleados.store'), [
                'nombre' => 'Gerente Sin Sede',
                'email' => 'gerente.sinsede@archivum.com',
                'password' => 'ClaveSegura123',
                'rol' => 'gerente',
                'sucursal_id' => '',
            ])
            ->assertSessionHasErrors('sucursal_id');

        // 2. El administrador da de alta a gerente.texcoco@archivum.com con rol 'gerente' y sucursal Texcoco
        $this->actingAs($admin)
            ->post(route('admin.empleados.store'), [
                'nombre' => 'Valeria Gerente Texcoco',
                'email' => 'gerente.texcoco@archivum.com',
                'password' => 'ClaveSegura123',
                'rol' => 'gerente',
                'sucursal_id' => $texcoco->id,
                'activo' => 1,
            ])
            ->assertRedirect(route('admin.empleados.index'));

        $gerente = Usuario::where('email', 'gerente.texcoco@archivum.com')->with('roles')->firstOrFail();
        $rolGerente = Rol::where('nombre', 'gerente')->firstOrFail();

        $this->assertSame($texcoco->id, (int) $gerente->sucursal_id);
        $this->assertCount(1, $gerente->roles);
        $this->assertSame((int) $rolGerente->id, (int) $gerente->roles->first()->id);
        $this->assertTrue($gerente->esGerente());
        $this->assertFalse($gerente->esAdmin(), 'El gerente jamás debe quedar marcado como Administrador');

        // 3. También soporta envío por rol_id explícito sin caer en Administrador por defecto
        $rolCompras = Rol::firstOrCreate(['nombre' => 'compras']);
        $this->actingAs($admin)
            ->post(route('admin.empleados.store'), [
                'nombre' => 'Comprador Texcoco',
                'email' => 'compras.texcoco@archivum.com',
                'password' => 'ClaveSegura123',
                'rol_id' => $rolCompras->id,
                'sucursal_id' => $texcoco->id,
            ])
            ->assertRedirect(route('admin.empleados.index'));

        $comprador = Usuario::where('email', 'compras.texcoco@archivum.com')->with('roles')->firstOrFail();
        $this->assertCount(1, $comprador->roles);
        $this->assertTrue($comprador->esCompras());
        $this->assertFalse($comprador->esAdmin());

        // 4. El Gerente de Texcoco puede dar de alta personal operativo (ventas, almacen, compras) SOLO en su sucursal,
        //    pero NO puede asignar rol 'administrador' ni 'gerente'
        $this->actingAs($gerente)
            ->post(route('admin.empleados.store'), [
                'nombre' => 'Intento Escalación Admin',
                'email' => 'escalacion@archivum.com',
                'password' => 'ClaveSegura123',
                'rol' => 'administrador',
                'sucursal_id' => $texcoco->id,
            ])
            ->assertSessionHasErrors('rol');

        // Si un Gerente intenta enviar otra sucursal distinta a la suya (ej. Bellas Artes), el middleware sucursal.acceso lo bloquea con 403
        $this->actingAs($gerente)
            ->post(route('admin.empleados.store'), [
                'nombre' => 'Intento Otra Sede',
                'email' => 'otra.sede@archivum.com',
                'password' => 'ClaveSegura123',
                'rol' => 'ventas',
                'sucursal_id' => $escenario['bellasArtes']->id,
            ])
            ->assertForbidden();

        // Al dar de alta personal en su propia sede (Texcoco), se crea con rol 'ventas' y sucursal Texcoco
        $this->actingAs($gerente)
            ->post(route('admin.empleados.store'), [
                'nombre' => 'Vendedor Texcoco',
                'email' => 'ventas.texcoco@archivum.com',
                'password' => 'ClaveSegura123',
                'rol' => 'ventas',
                'sucursal_id' => $texcoco->id,
            ])
            ->assertRedirect(route('admin.empleados.index'));

        $vendedor = Usuario::where('email', 'ventas.texcoco@archivum.com')->with('roles')->firstOrFail();
        $this->assertSame($texcoco->id, (int) $vendedor->sucursal_id);
        $this->assertTrue($vendedor->esVentas());
        $this->assertFalse($vendedor->esAdmin());
        $this->assertFalse($vendedor->esGerente());
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function rolesNoAdministradoresProvider(): array
    {
        return [
            'gerente' => ['gerente'],
            'ventas' => ['ventas'],
            'almacen' => ['almacen'],
            'compras' => ['compras'],
            'encargado' => ['encargado'],
        ];
    }

    #[DataProvider('rolesNoAdministradoresProvider')]
    public function test_ningun_rol_no_administrador_puede_entrar_a_modulos_exclusivos_de_administrador(string $rolNombre): void
    {
        $escenario = $this->crearSucursalesBase();
        $usuario = $this->crearUsuarioConRol($rolNombre, "{$rolNombre}.strict@archivum.com", $escenario['texcoco']->id);

        $rutasExclusivasAdmin = [
            route('admin.dashboard'),
            route('admin.reportes'),
            route('admin.reportes.csv'),
            route('admin.reportes.ventas.csv'),
            route('admin.reportes.pdf'),
            route('admin.sucursales'),
            route('admin.bitacora'),
            route('admin.bitacoras'),
            route('admin.roles'),
        ];

        foreach ($rutasExclusivasAdmin as $url) {
            $this->actingAs($usuario)
                ->get($url)
                ->assertForbidden();
        }
    }

    public function test_gerente_de_sucursal_ve_unicamente_sus_modulos_permitidos_sin_selector_global_ni_opciones_de_admin(): void
    {
        $escenario = $this->crearSucursalesBase();
        $texcoco = $escenario['texcoco'];
        $bellasArtes = $escenario['bellasArtes'];

        $gerente = $this->crearUsuarioConRol('gerente', 'gerente.texcoco@archivum.com', $texcoco->id);

        // Al iniciar sesión o ir a /panel, el Gerente aterriza en Inventario Unificado de su sede (no en /admin Dashboard General)
        $this->assertSame(route('admin.inventario'), $gerente->rutaPanelPorRol());

        $resInventario = $this->actingAs($gerente)->get(route('admin.inventario'));
        $resInventario->assertOk();

        // Sidebar estricto: NO contiene ninguno de los 5 enlaces exclusivos de Administrador
        $resInventario->assertDontSee('<span>Dashboard General</span>', false);
        $resInventario->assertDontSee('<span>Reportes &amp; Exportación</span>', false);
        $resInventario->assertDontSee('<span>Sucursales &amp; Sedes</span>', false);
        $resInventario->assertDontSee('<span>Bitácora del Sistema</span>', false);
        $resInventario->assertDontSee('<span>Roles y Permisos</span>', false);

        // Header estricto: NO renderiza el selector global <select id="branch-select"> ni "Todas las Sedes", sino su sede fija con candado
        $resInventario->assertDontSee('id="branch-select"', false);
        $resInventario->assertDontSee('Todas las Sedes');
        $resInventario->assertSee('Sucursal Texcoco');

        // Aislamiento de datos por sucursal: ve productos de Texcoco y NO ve existencias de Bellas Artes
        $resInventario->assertSee('TEX-LIB-001');
        $resInventario->assertDontSee('BA-LIB-999');

        // Si intenta forzar otra sucursal por query string (?sucursal_id=bellasArtes), recibe 403 Forbidden
        $this->actingAs($gerente)
            ->get(route('admin.inventario', ['sucursal_id' => $bellasArtes->id]))
            ->assertForbidden();

        // Puede abrir los módulos operativos de su sede: Productos, Ajustes, Ventas, Proveedores, Empleados y Archivo de Bajas
        $this->actingAs($gerente)->get(route('admin.productos.index'))->assertOk();
        $this->actingAs($gerente)->get(route('almacen.ajustes'))->assertOk();
        $this->actingAs($gerente)->get(route('admin.ventas'))->assertOk();
        $this->actingAs($gerente)->get(route('compras.proveedores'))->assertOk();
        $this->actingAs($gerente)->get(route('admin.empleados.index'))->assertOk();
        $this->actingAs($gerente)->get(route('admin.bajas.index'))->assertOk();
    }

    public function test_matriz_estricta_de_permisos_para_empleados_ventas_almacen_y_compras(): void
    {
        $escenario = $this->crearSucursalesBase();
        $sedeId = $escenario['texcoco']->id;

        $ventas = $this->crearUsuarioConRol('ventas', 'emp.ventas@archivum.com', $sedeId);
        $almacen = $this->crearUsuarioConRol('almacen', 'emp.almacen@archivum.com', $sedeId);
        $compras = $this->crearUsuarioConRol('compras', 'emp.compras@archivum.com', $sedeId);

        // VENTAS: accede a Ventas/Pagos/Devoluciones/Mensajes; bloqueado en Inventario, Productos, Almacén, Compras y Empleados
        $resVentas = $this->actingAs($ventas)->get(route('ventas.dashboard'));
        $resVentas->assertOk()
            ->assertSee('<span>Administración de Ventas</span>', false)
            ->assertDontSee('<span>Inventario Unificado</span>', false)
            ->assertDontSee('<span>Proveedores</span>', false)
            ->assertDontSee('<span>Alta de Empleado</span>', false)
            ->assertDontSee('<span>Dashboard General</span>', false);

        $this->actingAs($ventas)->get(route('admin.mensajes'))->assertOk();
        $this->actingAs($ventas)->get(route('admin.inventario'))->assertForbidden();
        $this->actingAs($ventas)->get(route('admin.productos.index'))->assertForbidden();
        $this->actingAs($ventas)->get(route('almacen.ajustes'))->assertForbidden();
        $this->actingAs($ventas)->get(route('compras.proveedores'))->assertForbidden();
        $this->actingAs($ventas)->get(route('admin.empleados.index'))->assertForbidden();

        // ALMACÉN: accede a Inventario, Productos, Ajustes, Transferencias y Envíos; bloqueado en Ventas, Compras y Empleados
        $resAlmacen = $this->actingAs($almacen)->get(route('almacen.dashboard'));
        $resAlmacen->assertOk()
            ->assertSee('<span>Inventario Unificado</span>', false)
            ->assertSee('<span>Ajustes &amp; Recepciones</span>', false)
            ->assertDontSee('<span>Administración de Ventas</span>', false)
            ->assertDontSee('<span>Proveedores</span>', false)
            ->assertDontSee('<span>Alta de Empleado</span>', false)
            ->assertDontSee('<span>Archivo de Bajas</span>', false);

        $this->actingAs($almacen)->get(route('admin.productos.index'))->assertOk();
        $this->actingAs($almacen)->get(route('almacen.ajustes'))->assertOk();
        $this->actingAs($almacen)->get(route('ventas.dashboard'))->assertForbidden();
        $this->actingAs($almacen)->get(route('compras.proveedores'))->assertForbidden();
        $this->actingAs($almacen)->get(route('admin.empleados.index'))->assertForbidden();
        $this->actingAs($almacen)->get(route('admin.bajas.index'))->assertForbidden();

        // COMPRAS: accede a Proveedores, Órdenes de Compra, Productos e Inventario Unificado; bloqueado en Ajustes/Transferencias/Envíos, Ventas y Empleados
        $resCompras = $this->actingAs($compras)->get(route('compras.dashboard'));
        $resCompras->assertOk()
            ->assertSee('<span>Proveedores</span>', false)
            ->assertSee('<span>Órdenes de Compra</span>', false)
            ->assertSee('<span>Inventario Unificado</span>', false)
            ->assertDontSee('<span>Ajustes &amp; Recepciones</span>', false)
            ->assertDontSee('<span>Administración de Ventas</span>', false)
            ->assertDontSee('<span>Alta de Empleado</span>', false);

        $this->actingAs($compras)->get(route('admin.inventario'))->assertOk();
        $this->actingAs($compras)->get(route('admin.productos.index'))->assertOk();
        $this->actingAs($compras)->get(route('almacen.ajustes'))->assertForbidden();
        $this->actingAs($compras)->get(route('almacen.transferencias'))->assertForbidden();
        $this->actingAs($compras)->get(route('ventas.dashboard'))->assertForbidden();
        $this->actingAs($compras)->get(route('admin.empleados.index'))->assertForbidden();
    }

    #[DataProvider('rolesDesconocidosProvider')]
    public function test_roles_nuevos_no_reconocidos_o_sin_rol_reciben_403_en_rutas_administrativas(string $rolDesconocido): void
    {
        $escenario = $this->crearSucursalesBase();

        $usuario = Usuario::create([
            'nombre' => 'Usuario Rol No Reconocido',
            'email' => "intruso.{$rolDesconocido}@archivum.com",
            'password' => Hash::make('password123'),
            'activo' => true,
            'sucursal_id' => $escenario['texcoco']->id,
        ]);

        if ($rolDesconocido !== 'sin_rol') {
            $rol = Rol::firstOrCreate(['nombre' => $rolDesconocido]);
            $usuario->roles()->sync([$rol->id]);
        }

        $this->assertFalse($usuario->esAdmin());
        $this->assertFalse($usuario->esEmpleado());

        foreach ([
            route('admin.dashboard'),
            route('admin.inventario'),
            route('admin.productos.index'),
            route('admin.reportes'),
            route('admin.empleados.index'),
            route('admin.terminal'),
            route('ventas.dashboard'),
            route('almacen.dashboard'),
            route('compras.dashboard'),
        ] as $rutaProtegida) {
            $this->actingAs($usuario)
                ->get($rutaProtegida)
                ->assertForbidden();
        }
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function rolesDesconocidosProvider(): array
    {
        return [
            'auditor_externo' => ['auditor_externo'],
            'becario' => ['becario'],
            'empleado_generico' => ['empleado'],
            'trabajador_generico' => ['trabajador'],
            'operador_generico' => ['operador'],
            'sin_rol' => ['sin_rol'],
        ];
    }

    public function test_numeric_input_guard_excluye_estrictamente_checkboxes_y_radios_en_inventario_unificado(): void
    {
        $escenario = $this->crearSucursalesBase();
        $admin = $this->crearUsuarioConRol('administrador', 'admin.guard@archivum.com');

        $response = $this->actingAs($admin)->get(route('admin.inventario', [
            'sucursal_id' => $escenario['texcoco']->id,
        ]));

        $response->assertOk()
            ->assertSee('type="checkbox" name="bajo_stock"', false)
            ->assertSee('Solo stock crítico')
            ->assertSee("const ALLOWED_INPUT_TYPES = ['text', 'tel', 'number'];", false)
            ->assertSee('if (!ALLOWED_INPUT_TYPES.includes(type)) return null;', false)
            ->assertSee('querySelectorAll(\'input[type="text"], input[type="tel"], input[type="number"], input:not([type])\')', false);
    }

    public function test_sidebar_administrativo_conserva_scroll_top_en_todas_las_rutas_del_panel(): void
    {
        $escenario = $this->crearSucursalesBase();
        $admin = $this->crearUsuarioConRol('administrador', 'admin.scroll@archivum.com');

        $rutasPanel = [
            route('compras.ordenes'),
            route('admin.productos.alta'),
            route('admin.empleados.baja'),
            route('admin.inventario', ['sucursal_id' => $escenario['texcoco']->id]),
        ];

        foreach ($rutasPanel as $ruta) {
            $this->actingAs($admin)
                ->get($ruta)
                ->assertOk()
                ->assertSee('id="admin-sidebar-scroll"', false)
                ->assertSee('archivum_admin_sidebar_scroll_top', false)
                ->assertSee('window.__archivumSidebarScroll', false)
                ->assertSee('beforeunload', false);
        }
    }
}
