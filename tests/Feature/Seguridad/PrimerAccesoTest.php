<?php

namespace Tests\Feature\Seguridad;

use App\Models\User;
use App\Modules\Caja\Models\Caja;
use App\Modules\Caja\Services\CajaService;
use App\Modules\Configuracion\Enums\Regimen;
use App\Modules\Configuracion\Models\Empresa;
use App\Modules\Configuracion\Models\MetodoPago;
use App\Modules\Inventario\Actions\RegistrarMovimiento;
use App\Modules\Seguridad\Enums\RolBase;
use App\Support\Cantidad;
use App\Support\Dinero;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\UsuariosDePruebaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\Soporte\CreaProductos;
use Tests\TestCase;

class PrimerAccesoTest extends TestCase
{
    use CreaProductos, RefreshDatabase;

    /** @return array<string, string> */
    private function datos(): array
    {
        return ['name' => 'Dueña', 'email' => 'DUENA@Bodega.pe', 'password' => 'clave-segura-1', 'password_confirmation' => 'clave-segura-1'];
    }

    public function test_sin_usuarios_el_login_lleva_al_registro_del_administrador(): void
    {
        $this->assertDatabaseCount('users', 0);

        $this->get('/login')->assertRedirect('/registro');
        $this->get('/registro')->assertInertia(fn (AssertableInertia $pagina) => $pagina->component('auth/registro')->has('requisitos'));
    }

    public function test_una_instalacion_nueva_empieza_por_el_registro_del_administrador(): void
    {
        // Incluso en desarrollo: db:seed ya no crea usuarios de prueba.
        $this->seed(DatabaseSeeder::class);
        $this->assertDatabaseCount('users', 0);
        $this->get('/login')->assertRedirect('/registro');

        $this->post('/registro', $this->datos())->assertRedirect('/dashboard');
        $this->post('/logout');

        $this->get('/registro')->assertRedirect('/login');
        $this->post('/registro', [...$this->datos(), 'email' => 'otro@bodega.pe'])->assertForbidden();
        $this->assertDatabaseCount('users', 1);
    }

    public function test_los_usuarios_de_prueba_solo_se_crean_si_se_piden_y_en_desarrollo(): void
    {
        $this->app['env'] = 'production';
        $this->artisan('db:seed', ['--class' => UsuariosDePruebaSeeder::class, '--force' => true])->assertSuccessful();
        $this->assertDatabaseCount('users', 0);

        $this->app['env'] = 'local';
        $this->seed(UsuariosDePruebaSeeder::class);
        $this->assertTrue(User::query()->where('email', 'admin@bodega.test')->sole()->hasRole(RolBase::Administrador->value));
        $this->get('/registro')->assertRedirect('/login');
    }

    public function test_el_inicio_guia_al_administrador_hasta_la_primera_venta(): void
    {
        $this->post('/registro', $this->datos());
        $pasos = fn (): mixed => $this->get('/dashboard')->viewData('page')['props']['primeros_pasos'];

        $this->assertSame(['empresa', 'regimen', 'productos', 'stock', 'caja', 'venta', 'facturacion'], array_column($pasos(), 'clave'));
        $this->assertSame([false, false, false, false, false, false, false], array_column($pasos(), 'hecho'));

        // Solo el administrador la ve.
        $admin = User::query()->sole();
        $this->actingAs($this->usuarioConRol(RolBase::Cajero));
        $this->assertNull($pasos());
        $this->actingAs($admin);

        Empresa::principal()->update(['ruc' => '20601030013', 'razon_social' => 'BODEGA ROSITA S.A.C.', 'regimen' => Regimen::Mype]);
        $this->assertSame([true, true], array_slice(array_column($pasos(), 'hecho'), 0, 2));

        // Con lo necesario hecho la guía desaparece, aunque no se conecte la facturación (opcional).
        $usuario = $admin;
        $producto = $this->producto();
        app(RegistrarMovimiento::class)->entrada($usuario, $this->principal(), $producto, Cantidad::de(10), '2', 'Inicial');
        app(CajaService::class)->abrir($usuario, Caja::query()->firstOrFail(), Dinero::de(0));
        $this->assertNotNull($pasos());
        $this->postJson('/ventas', [
            'uuid' => (string) Str::uuid(), 'sucursal_id' => $this->principal()->id, 'cliente_id' => null,
            'tipo_documento' => '00', 'modo_envio' => null, 'credito' => false, 'vence_el' => null, 'total' => $producto->precio_venta,
            'lineas' => [['producto_id' => $producto->id, 'presentacion_id' => null, 'cantidad' => '1', 'descuento' => '0']],
            'pagos' => [['metodo_pago_id' => MetodoPago::query()->where('nombre', 'Efectivo')->value('id'), 'monto' => $producto->precio_venta, 'referencia' => null]],
        ])->assertOk();

        $this->assertNull($pasos());
    }

    public function test_el_primer_registro_crea_al_administrador_y_entra(): void
    {
        $this->post('/registro', $this->datos())->assertRedirect('/dashboard');

        $usuario = User::query()->sole();
        $this->assertSame('duena@bodega.pe', $usuario->email);
        $this->assertTrue($usuario->activo);
        $this->assertTrue($usuario->hasRole(RolBase::Administrador->value));
        $this->assertAuthenticatedAs($usuario);
    }

    public function test_con_un_usuario_el_registro_queda_cerrado(): void
    {
        User::factory()->create();

        $this->get('/login')->assertOk();
        $this->get('/registro')->assertRedirect('/login');
        $this->post('/registro', $this->datos())->assertForbidden();
        $this->assertDatabaseCount('users', 1);
    }

    public function test_valida_los_datos_del_administrador(): void
    {
        $this->post('/registro', [...$this->datos(), 'password_confirmation' => 'otra'])->assertSessionHasErrors('password');
        $this->post('/registro', [...$this->datos(), 'email' => 'no-es-correo'])->assertSessionHasErrors('email');
        $this->assertDatabaseCount('users', 0);
        $this->assertGuest();
    }
}
