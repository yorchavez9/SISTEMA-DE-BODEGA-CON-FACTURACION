<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RaizTest extends TestCase
{
    use RefreshDatabase;

    public function test_la_raiz_lleva_al_inicio()
    {
        $response = $this->get(route('home'));

        $response->assertRedirect('/dashboard');
    }
}
