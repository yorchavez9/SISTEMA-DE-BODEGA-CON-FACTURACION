<?php

namespace Tests\Feature;

use App\Exceptions\ErrorDeNegocio;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia;
use RuntimeException;
use Tests\TestCase;

class ManejoDeErroresTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware('web')->post('/_prueba/negocio', fn () => throw new class('Stock insuficiente') extends ErrorDeNegocio {});
        Route::middleware('web')->get('/_prueba/fallo', fn () => throw new RuntimeException('clave-interna'));
    }

    public function test_un_error_de_negocio_vuelve_con_su_mensaje(): void
    {
        $this->from('/login')->post('/_prueba/negocio')
            ->assertRedirect('/login')
            ->assertInertiaFlash('toast.message', 'Stock insuficiente');
    }

    public function test_un_error_de_negocio_responde_422_en_json(): void
    {
        $this->postJson('/_prueba/negocio')
            ->assertStatus(422)
            ->assertExactJson(['message' => 'Stock insuficiente', 'errors' => ['general' => ['Stock insuficiente']]]);
    }

    public function test_un_fallo_interno_muestra_referencia_sin_detalles(): void
    {
        config(['app.debug' => false]);

        $this->get('/_prueba/fallo')
            ->assertStatus(500)
            ->assertDontSee('clave-interna')
            ->assertInertia(fn (AssertableInertia $pagina) => $pagina
                ->component('error')
                ->where('estado', 500)
                ->where('referencia', fn (string $referencia) => strlen($referencia) === 8));
    }

    public function test_una_ruta_inexistente_muestra_la_pagina_de_error(): void
    {
        $this->get('/no-existe')
            ->assertNotFound()
            ->assertInertia(fn (AssertableInertia $pagina) => $pagina->component('error')->where('estado', 404));
    }

    public function test_abrir_una_direccion_que_solo_recibe_formularios_muestra_no_encontrada(): void
    {
        $this->get('/_prueba/negocio')
            ->assertNotFound()
            ->assertInertia(fn (AssertableInertia $pagina) => $pagina->component('error')->where('estado', 404));
    }
}
