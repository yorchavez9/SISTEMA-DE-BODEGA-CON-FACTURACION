<?php

namespace App\Modules\Documentos\Services;

use App\Modules\Documentos\Exceptions\FallaDeConsulta;
use App\Modules\Documentos\Models\ConexionDocumentos;
use Illuminate\Support\Str;

/** Reduce la respuesta de APIsPERU a lo que necesita un comprobante. */
class ConsultarDocumento
{
    public function __construct(private readonly ApisPeruClient $api) {}

    /** @return array{nombre: string, direccion: string|null, advertencia: string|null} */
    public function dni(string $numero): array
    {
        $datos = $this->api->dni($this->conexion(), $numero);

        return [
            'nombre' => Str::squish(implode(' ', array_map(
                fn (string $campo): string => $this->texto($datos, $campo) ?? '',
                ['nombres', 'apellidoPaterno', 'apellidoMaterno'],
            ))),
            'direccion' => null,
            'advertencia' => null,
        ];
    }

    /** @return array{nombre: string, direccion: string|null, advertencia: string|null} */
    public function ruc(string $numero): array
    {
        $datos = $this->api->ruc($this->conexion(), $numero);
        $situacion = array_filter([
            $this->distinto($datos, 'estado', 'ACTIVO'),
            $this->distinto($datos, 'condicion', 'HABIDO'),
        ]);

        return [
            'nombre' => $this->texto($datos, 'razonSocial') ?? '',
            'direccion' => $this->texto($datos, 'direccion'),
            'advertencia' => $situacion === [] ? null : 'SUNAT muestra este RUC como '.implode(' y ', $situacion).'.',
        ];
    }

    private function conexion(): ConexionDocumentos
    {
        return ConexionDocumentos::actual()
            ?? throw new FallaDeConsulta('La consulta de DNI y RUC no está configurada.');
    }

    /** @param  array<string, mixed>  $datos */
    private function distinto(array $datos, string $campo, string $esperado): ?string
    {
        $valor = $this->texto($datos, $campo);

        return $valor === null || Str::upper($valor) === $esperado ? null : $valor;
    }

    /** @param  array<string, mixed>  $datos */
    private function texto(array $datos, string $campo): ?string
    {
        $valor = $datos[$campo] ?? null;
        $valor = is_string($valor) ? Str::squish($valor) : '';

        // SUNAT usa un guion para los datos que no tiene.
        return in_array($valor, ['', '-'], true) ? null : $valor;
    }
}
