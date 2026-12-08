<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Catalogo;
use App\Models\Coleccionable;
use App\Models\Disco;
use App\Models\Existencia;
use App\Models\Libro;
use App\Models\Producto;
use App\Models\Sucursal;
use App\Models\VarianteSku;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Tests\TestCase;

class InicioCatalogoAcotadoTest extends TestCase
{
    use RefreshDatabase;

    private function sembrarProductosCategoria(
        Catalogo $catalogo,
        Sucursal $sucursal,
        string $prefijo,
        int $total,
        float $precioBase
    ): Collection {
        $creados = collect();

        for ($i = 1; $i <= $total; $i++) {
            $producto = Producto::create([
                'catalogo_id' => $catalogo->id,
                'nombre' => "{$prefijo} Pieza #{$i}",
                'descripcion' => "Descripción curatorial de {$prefijo} #{$i}",
                'precio' => $precioBase - ($i * 100),
                'activo' => true,
            ]);

            $variante = VarianteSku::create([
                'producto_id' => $producto->id,
                'sku' => strtoupper(substr($prefijo, 0, 3))."-SKU-{$sucursal->id}-{$i}",
                'descripcion' => "MINT (M) · {$prefijo} #{$i}",
                'precio' => $producto->precio,
                'activa' => true,
            ]);

            Existencia::create([
                'variante_sku_id' => $variante->id,
                'sucursal_id' => $sucursal->id,
                'cantidad' => 3,
                'stock_minimo' => 1,
            ]);

            if ($catalogo->tipo === 'libro') {
                Libro::create([
                    'producto_id' => $producto->id,
                    'autor' => "Autor {$i}",
                    'editorial' => 'Editorial ARCHIVUM',
                    'genero' => 'novela',
                    'anio_publicacion' => 1980 + $i,
                ]);
            } elseif ($catalogo->tipo === 'disco') {
                Disco::create([
                    'producto_id' => $producto->id,
                    'artista' => "Artista {$i}",
                    'sello' => 'Sello ARCHIVUM',
                    'genero' => 'Jazz',
                    'formato' => 'vinilo',
                    'anio_lanzamiento' => 1970 + $i,
                ]);
            } else {
                Coleccionable::create([
                    'producto_id' => $producto->id,
                    'marca' => "Marca {$i}",
                    'serie' => 'Serie Histórica',
                    'categoria' => 'figuras',
                    'material' => 'Resina',
                    'edicion_limitada' => ($i === 3),
                ]);
            }

            $creados->push($producto);
        }

        return $creados;
    }

    public function test_inicio_muestra_exactamente_3_libros_3_coleccionables_y_3_discos_sin_repetir_el_carrusel_y_con_enlaces_a_secciones(): void
    {
        $sucursal = Sucursal::create([
            'nombre' => 'Sucursal Central Bellas Artes',
            'direccion' => 'Av. Juárez 42, CDMX',
            'activa' => true,
        ]);

        $catLibros = Catalogo::create(['nombre' => 'Libros', 'tipo' => 'libro', 'activo' => true]);
        $catColeccionables = Catalogo::create(['nombre' => 'Coleccionables', 'tipo' => 'coleccionable', 'activo' => true]);
        $catDiscos = Catalogo::create(['nombre' => 'Discos', 'tipo' => 'disco', 'activo' => true]);

        // Sembrar 7 productos por categoría (2 irán al carrusel 3D, 3 al catálogo general de portada y 2 quedarán solo en su sección completa)
        $this->sembrarProductosCategoria($catLibros, $sucursal, 'Libro', 7, 10000);
        $this->sembrarProductosCategoria($catColeccionables, $sucursal, 'Coleccionable', 7, 15000);
        $this->sembrarProductosCategoria($catDiscos, $sucursal, 'Disco', 7, 12000);

        $response = $this->get(route('public.home'));
        $response->assertOk();

        /** @var Collection<int, Producto> $carrusel */
        $carrusel = $response->viewData('productosCarrusel');
        /** @var Collection<int, Producto> $librosInicio */
        $librosInicio = $response->viewData('librosInicio');
        /** @var Collection<int, Producto> $coleccionablesInicio */
        $coleccionablesInicio = $response->viewData('coleccionablesInicio');
        /** @var Collection<int, Producto> $discosInicio */
        $discosInicio = $response->viewData('discosInicio');
        /** @var Collection<int, Producto> $productosTotalesInicio */
        $productosTotalesInicio = $response->viewData('productos');

        // 1. El carrusel tiene 6 productos (2 de cada categoría)
        $this->assertCount(6, $carrusel);

        // 2. El catálogo general de portada tiene exactamente 3 libros, 3 coleccionables y 3 discos (9 en total)
        $this->assertCount(3, $librosInicio);
        $this->assertCount(3, $coleccionablesInicio);
        $this->assertCount(3, $discosInicio);
        $this->assertCount(9, $productosTotalesInicio);

        // 3. Cero intersección entre los IDs del carrusel superior y los 9 productos del catálogo general
        $idsCarrusel = $carrusel->pluck('id')->all();
        $idsCatalogoInicio = $productosTotalesInicio->pluck('id')->all();
        $this->assertEmpty(
            array_intersect($idsCarrusel, $idsCatalogoInicio),
            'Ningún producto del carrusel superior debe repetirse en el catálogo general de inicio.'
        );

        // 4. Botones/enlaces claros hacia cada sección completa y conservación de estética/tarjetas
        $response->assertSee('Ver todos los libros')
            ->assertSee(route('public.libros'), false)
            ->assertSee('Ver todos los coleccionables')
            ->assertSee(route('public.memorabilia'), false)
            ->assertSee('Ver todos los discos')
            ->assertSee(route('public.vinilos'), false)
            ->assertSee('PIEZA ÚNICA')
            ->assertSee('Libro Pieza #3')
            ->assertSee('Coleccionable Pieza #3')
            ->assertSee('Disco Pieza #3')
            ->assertDontSee('Libro Pieza #7')
            ->assertDontSee('Coleccionable Pieza #7')
            ->assertDontSee('Disco Pieza #7');
    }

    public function test_inicio_maneja_categorias_con_menos_de_tres_productos_disponibles_sin_romper_la_vista(): void
    {
        $sucursalTexcoco = Sucursal::create([
            'nombre' => 'Sucursal Texcoco',
            'direccion' => 'Texcoco Centro',
            'activa' => true,
        ]);
        $otraSucursal = Sucursal::create([
            'nombre' => 'Sucursal Coyoacán',
            'direccion' => 'Coyoacán Centro',
            'activa' => true,
        ]);

        $catLibros = Catalogo::create(['nombre' => 'Libros', 'tipo' => 'libro', 'activo' => true]);
        $catColeccionables = Catalogo::create(['nombre' => 'Coleccionables', 'tipo' => 'coleccionable', 'activo' => true]);
        $catDiscos = Catalogo::create(['nombre' => 'Discos', 'tipo' => 'disco', 'activo' => true]);

        // En Texcoco: 3 libros (2 al carrusel -> queda solo 1 disponible para catálogo), 2 coleccionables (ambos al carrusel -> quedan 0 adicionales), 0 discos
        $this->sembrarProductosCategoria($catLibros, $sucursalTexcoco, 'LibroTex', 3, 5000);
        $this->sembrarProductosCategoria($catColeccionables, $sucursalTexcoco, 'ColTex', 2, 6000);
        // En otra sucursal hay 5 discos que NO deben mezclarse cuando se filtra por sucursal_id de Texcoco
        $this->sembrarProductosCategoria($catDiscos, $otraSucursal, 'DiscoCoyoacan', 5, 7000);

        $response = $this->get(route('public.home', ['sucursal_id' => $sucursalTexcoco->id]));
        $response->assertOk();

        $this->assertCount(1, $response->viewData('librosInicio'));
        $this->assertCount(0, $response->viewData('coleccionablesInicio'));
        $this->assertCount(0, $response->viewData('discosInicio'));

        $idsCarrusel = $response->viewData('productosCarrusel')->pluck('id')->all();
        $idsCatalogo = $response->viewData('productos')->pluck('id')->all();
        $this->assertEmpty(array_intersect($idsCarrusel, $idsCatalogo));

        $response->assertSee('LibroTex Pieza #3')
            ->assertDontSee('DiscoCoyoacan Pieza #1')
            ->assertSee('Ver todos los libros')
            ->assertSee('Ver todos los coleccionables')
            ->assertSee('Ver todos los discos');
    }
}
