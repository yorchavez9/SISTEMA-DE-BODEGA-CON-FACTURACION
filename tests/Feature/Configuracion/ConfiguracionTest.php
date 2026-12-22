<?php

namespace Tests\Feature\Configuracion;

use App\Modules\Configuracion\Models\Configuracion;
use App\Modules\Seguridad\Enums\Permiso;
use App\Modules\Seguridad\Enums\RolBase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class ConfiguracionTest extends TestCase
{
    use RefreshDatabase;

    public function test_la_entrada_lleva_a_la_primera_seccion_que_se_puede_abrir(): void
    {
        $this->actingAs($this->usuarioConRol(RolBase::Administrador))->get('/configuracion')->assertRedirect('/configuracion/empresas');

        $cajero = $this->usuarioConRol(RolBase::Cajero);
        $this->actingAs($cajero)->get('/configuracion')->assertForbidden();

        // Quien solo gestiona conexiones entra directo a ellas.
        $cajero->givePermissionTo(Permiso::ConexionesGestionar->value);
        $this->actingAs($cajero->fresh())->get('/configuracion')->assertRedirect('/configuracion/conexiones');
    }

    public function test_cada_ajuste_se_muestra_en_su_pagina_con_el_valor_al_que_se_puede_volver(): void
    {
        $this->actingAs($this->usuarioConRol(RolBase::Administrador));

        $this->get('/configuracion/cobro')->assertInertia(fn (AssertableInertia $pagina) => $pagina
            ->component('configuracion/cobro')
            ->where('descuento_maximo', '10')
            ->where('descuento_predeterminado', '10')
            ->missing('impresion')
            ->missing('avisos'));

        $this->put('/configuracion/impresion', ['ancho_mm' => 58, 'mensaje' => 'Vuelva pronto', 'automatica' => true])->assertSessionHasNoErrors();
        $this->get('/configuracion/tickets')->assertInertia(fn (AssertableInertia $pagina) => $pagina
            ->component('configuracion/tickets')
            ->where('impresion', ['ancho_mm' => 58, 'mensaje' => 'Vuelva pronto', 'automatica' => true])
            ->where('predeterminada', Configuracion::IMPRESION_PREDETERMINADA));

        $this->get('/configuracion/fiados')->assertInertia(fn (AssertableInertia $pagina) => $pagina
            ->component('configuracion/fiados')
            ->where('avisos.dias_fiado', 30)
            ->where('predeterminados.mensaje_cobro', Configuracion::MENSAJE_COBRO));

        // Guardar lo predeterminado lo deja igual que si nunca se hubiera cambiado.
        $this->put('/configuracion/impresion', Configuracion::IMPRESION_PREDETERMINADA)->assertSessionHasNoErrors();
        $this->assertSame(Configuracion::IMPRESION_PREDETERMINADA, Configuracion::impresion());
    }
}
