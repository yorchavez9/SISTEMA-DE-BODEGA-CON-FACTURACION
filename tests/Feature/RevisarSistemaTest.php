<?php

namespace Tests\Feature;

use App\Modules\Configuracion\Enums\Regimen;
use App\Modules\Configuracion\Models\Empresa;
use App\Modules\Facturacion\Enums\Entorno;
use App\Modules\Facturacion\Models\ConexionFacturacion;
use App\Modules\Seguridad\Enums\RolBase;
use App\Support\EstadoCola;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Soporte\ApiSunatFalsa;
use Tests\Soporte\CreaProductos;
use Tests\TestCase;

class RevisarSistemaTest extends TestCase
{
    use CreaProductos, RefreshDatabase;

    public function test_un_sistema_recien_instalado_no_esta_listo(): void
    {
        $this->artisan('sistema:revisar')
            ->expectsOutputToContain('APP_ENV debe ser production.')
            ->expectsOutputToContain('Faltan datos de la empresa: RUC, razón social, régimen')
            ->expectsOutputToContain('No está conectada a la API de facturación.')
            ->expectsOutputToContain('No hay ningún administrador activo.')
            ->expectsOutputToContain('No empieces a vender')
            ->assertFailed();
    }

    public function test_senala_beta_series_faltantes_y_administradores_sin_dos_pasos(): void
    {
        ApiSunatFalsa::activar();
        ApiSunatFalsa::series($this->principal());
        $this->sucursal('Norte', '0001');
        Empresa::principal()->update(['ruc' => '20100070970', 'razon_social' => 'BODEGA SAC', 'regimen' => Regimen::Mype, 'direccion' => 'Jr. Lima 1', 'ubigeo' => '150101']);
        $admin = $this->usuarioConRol(RolBase::Administrador);
        app(EstadoCola::class)->registrarLatido();

        $this->artisan('sistema:revisar')
            ->expectsOutputToContain('Datos de la empresa completos')
            ->expectsOutputToContain('La cola y las tareas programadas funcionan')
            ->expectsOutputToContain('La conexión está en beta')
            ->expectsOutputToContain('Series de Principal: ')
            ->expectsOutputToContain('Norte no tiene serie de boleta ni de factura en beta.')
            ->expectsOutputToContain("Sin verificación en dos pasos: {$admin->email}.")
            ->assertFailed();

        ConexionFacturacion::query()->update(['entorno' => Entorno::Produccion]);
        $this->artisan('sistema:revisar')->expectsOutputToContain('Principal no tiene serie de boleta ni de factura en production.')->assertFailed();
    }

    public function test_avisa_de_cuentas_de_prueba_contrasenas_conocidas_y_correo_sin_configurar(): void
    {
        config(['mail.default' => 'log']);
        $prueba = $this->usuarioConRol(RolBase::Cajero);
        $prueba->update(['email' => 'cajero@bodega.test', 'password' => 'ClaveLarga-2026']);
        $facil = $this->usuarioConRol(RolBase::Administrador);
        $facil->update(['email' => 'rosa@bodegarosita.pe', 'password' => 'password']);
        $bien = $this->usuarioConRol(RolBase::Cajero);
        $bien->update(['email' => 'juan@bodegarosita.pe', 'password' => 'OtraClave-Segura-9']);

        $this->artisan('sistema:revisar')
            ->expectsOutputToContain('Cuentas de prueba activas: cajero@bodega.test.')
            ->expectsOutputToContain('Con una contraseña fácil de adivinar: rosa@bodegarosita.pe.')
            ->expectsOutputToContain('MAIL_MAILER=log')
            ->assertFailed();

        // Desactivadas ya no cuentan.
        $prueba->forceFill(['activo' => false])->save();
        $facil->update(['password' => 'Nueva-Clave-Larga-7']);
        $this->artisan('sistema:revisar')
            ->expectsOutputToContain('No quedan cuentas de prueba')
            ->expectsOutputToContain('Ninguna cuenta usa una contraseña conocida')
            ->assertFailed();
    }
}
