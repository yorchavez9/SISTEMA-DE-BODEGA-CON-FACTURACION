<?php

namespace Tests\Feature;

use App\Jobs\RegistrarLatidoCola;
use App\Support\EstadoCola;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ColaTest extends TestCase
{
    use RefreshDatabase;

    public function test_un_worker_procesa_el_trabajo_y_registra_el_latido(): void
    {
        config(['queue.default' => 'database']);

        RegistrarLatidoCola::dispatch();

        $this->assertDatabaseCount('jobs', 1);
        $this->artisan('cola:estado')->assertFailed();

        $this->artisan('queue:work', ['--once' => true])->assertSuccessful();

        $this->assertDatabaseCount('jobs', 0);
        $this->artisan('cola:estado')->assertSuccessful();
    }

    public function test_la_cola_se_considera_detenida_si_el_latido_es_antiguo(): void
    {
        $estado = app(EstadoCola::class);
        $estado->registrarLatido();

        $this->assertTrue($estado->activa());

        $this->travel(4)->minutes();

        $this->assertFalse($estado->activa());
    }
}
