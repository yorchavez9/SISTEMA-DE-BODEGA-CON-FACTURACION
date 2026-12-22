<?php

namespace Tests\Feature\Configuracion;

use App\Modules\Configuracion\Models\Empresa;
use App\Modules\Configuracion\Models\MetodoPago;
use App\Modules\Configuracion\Models\Sucursal;
use App\Modules\Seguridad\Enums\Permiso;
use App\Modules\Seguridad\Enums\RolBase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class SucursalesTest extends TestCase
{
    use RefreshDatabase;

    public function test_un_usuario_no_entra_a_una_sucursal_que_no_tiene_asignada(): void
    {
        $norte = $this->norte();
        $cajero = $this->usuarioConRol(RolBase::Cajero);
        $principal = Sucursal::query()->where('cod_local', '0000')->value('id');

        $this->actingAs($cajero)->put('/sucursal-activa', ['sucursal' => $norte->id])->assertForbidden();
        $this->get('/dashboard')->assertInertia(fn (AssertableInertia $pagina) => $pagina
            ->where('acceso_sucursales.activa', $principal)->has('acceso_sucursales.disponibles', 1));

        $cajero->sucursales()->attach($norte);
        $this->put('/sucursal-activa', ['sucursal' => $norte->id])->assertRedirect();
        $this->get('/dashboard')->assertInertia(fn (AssertableInertia $pagina) => $pagina->where('acceso_sucursales.activa', $norte->id));

        // Le retiran el acceso mientras la usa.
        $cajero->sucursales()->detach($norte);
        $this->get('/dashboard')->assertInertia(fn (AssertableInertia $pagina) => $pagina->where('acceso_sucursales.activa', $principal));
    }

    public function test_el_administrador_accede_a_todas_menos_a_las_desactivadas(): void
    {
        $norte = $this->norte();
        $this->actingAs($this->usuarioConRol(RolBase::Administrador));

        $this->put('/sucursal-activa', ['sucursal' => $norte->id])->assertRedirect();
        $norte->update(['activa' => false]);
        $this->put('/sucursal-activa', ['sucursal' => $norte->id])->assertForbidden();
    }

    public function test_ninguna_pagina_pisa_los_datos_del_selector(): void
    {
        $this->actingAs($this->usuarioConRol(RolBase::Administrador));

        foreach (['/usuarios', '/configuracion/sucursales', '/configuracion/empresas/'.Empresa::principal()->id] as $ruta) {
            $this->get($ruta)->assertInertia(fn (AssertableInertia $pagina) => $pagina->has('acceso_sucursales.disponibles', 1));
        }
    }

    public function test_la_sucursal_principal_no_se_desactiva(): void
    {
        $principal = Sucursal::query()->firstOrFail();

        $this->actingAs($this->usuarioConRol(RolBase::Administrador))
            ->put("/configuracion/sucursales/{$principal->id}", ['empresa_id' => $principal->empresa_id, 'nombre' => 'Centro', 'cod_local' => '0000', 'direccion' => 'Av. 1', 'ubigeo' => '150101', 'activa' => false])
            ->assertInertiaFlash('toast.type', 'error');

        $this->assertTrue($principal->refresh()->activa);
    }

    public function test_al_editar_un_usuario_se_conservan_las_sucursales_que_el_editor_no_ve(): void
    {
        $norte = $this->norte();
        $cajero = $this->usuarioConRol(RolBase::Cajero);
        $cajero->sucursales()->attach($norte);
        $datos = ['name' => 'Ana', 'email' => $cajero->email, 'rol' => 'Cajero', 'activo' => true];
        $propia = Sucursal::query()->where('cod_local', '0000')->value('id');

        $this->actingAs($this->usuarioConPermisos(Permiso::UsuariosGestionar, ...$this->permisosIniciales(RolBase::Cajero)));
        $this->put("/usuarios/{$cajero->id}", [...$datos, 'sucursales' => [$norte->id]])->assertSessionHasErrors('sucursales.0');
        $this->put("/usuarios/{$cajero->id}", $datos)->assertSessionHasErrors('sucursales');
        $this->put("/usuarios/{$cajero->id}", [...$datos, 'sucursales' => [$propia]])->assertSessionHasNoErrors();

        $this->assertCount(2, $cajero->sucursales()->get());
    }

    public function test_la_serie_debe_corresponder_al_tipo_y_no_repetirse_en_su_entorno(): void
    {
        $this->actingAs($this->usuarioConRol(RolBase::Administrador));
        $serie = ['sucursal_id' => $this->norte()->id, 'tipo_comprobante' => '03', 'serie' => 'b001', 'ultimo_correlativo' => 0, 'entorno' => 'beta', 'activa' => true];

        $this->post('/configuracion/empresas/'.Empresa::principal()->id.'/series', [...$serie, 'serie' => 'F001'])->assertSessionHasErrors('serie');
        $this->post('/configuracion/empresas/'.Empresa::principal()->id.'/series', $serie)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('series', ['serie' => 'B001']);
        $this->post('/configuracion/empresas/'.Empresa::principal()->id.'/series', $serie)->assertSessionHasErrors('serie');
        $this->post('/configuracion/empresas/'.Empresa::principal()->id.'/series', [...$serie, 'entorno' => 'production'])->assertSessionHasNoErrors();
    }

    public function test_siempre_queda_un_metodo_de_pago_activo(): void
    {
        MetodoPago::query()->where('nombre', '!=', 'Efectivo')->update(['activo' => false]);
        $efectivo = MetodoPago::query()->where('activo', true)->firstOrFail();

        $this->actingAs($this->usuarioConRol(RolBase::Administrador))
            ->put("/configuracion/metodos-pago/{$efectivo->id}", ['nombre' => 'Efectivo', 'tipo' => 'efectivo', 'requiere_referencia' => false, 'activo' => false])
            ->assertInertiaFlash('toast.type', 'error');

        $this->assertTrue($efectivo->refresh()->activo);
    }

    public function test_guarda_empresa_boletas_impresion_y_logo(): void
    {
        Storage::fake('local');
        $this->actingAs($this->usuarioConRol(RolBase::Administrador));
        $empresa = ['ruc' => '20100070970', 'razon_social' => 'BODEGA SAC', 'direccion' => 'Av. 1', 'ubigeo' => '150101', 'departamento' => 'Lima', 'provincia' => 'Lima', 'distrito' => 'Lima'];

        $this->put('/configuracion/empresas/'.Empresa::principal()->id, [...$empresa, 'ruc' => '20100070971'])->assertSessionHasErrors('ruc');
        $this->put('/configuracion/empresas/'.Empresa::principal()->id, $empresa)->assertSessionHasNoErrors();
        $this->put('/configuracion/empresas/'.Empresa::principal()->id.'/boletas', ['modo_envio_boletas' => 'resumen', 'hora_resumen' => '22:30'])->assertSessionHasNoErrors();
        $this->put('/configuracion/impresion', ['ancho_mm' => 58, 'mensaje' => 'Vuelva pronto', 'automatica' => true])->assertSessionHasNoErrors();

        $this->get('/configuracion/empresas/'.Empresa::principal()->id.'/logo')->assertNotFound();
        $this->post('/configuracion/empresas/'.Empresa::principal()->id.'/logo', ['logo' => UploadedFile::fake()->create('logo.svg', 5, 'image/svg+xml')])->assertSessionHasErrors('logo');
        $this->post('/configuracion/empresas/'.Empresa::principal()->id.'/logo', ['logo' => UploadedFile::fake()->image('a.png')])->assertSessionHasNoErrors();
        $this->post('/configuracion/empresas/'.Empresa::principal()->id.'/logo', ['logo' => UploadedFile::fake()->image('b.png')])->assertSessionHasNoErrors();

        $this->get('/configuracion/empresas/'.Empresa::principal()->id.'/logo')->assertOk();
        $this->assertCount(1, Storage::disk('local')->allFiles('empresas'));
        $this->assertSame('22:30', Empresa::principal()->hora_resumen);
        $this->get('/configuracion/tickets')->assertInertia(fn (AssertableInertia $pagina) => $pagina->where('impresion.ancho_mm', 58));
    }

    private function norte(): Sucursal
    {
        return Sucursal::query()->create(['empresa_id' => Empresa::principal()->id, 'nombre' => 'Norte', 'cod_local' => '0001']);
    }
}
