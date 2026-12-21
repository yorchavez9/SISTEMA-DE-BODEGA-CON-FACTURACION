<?php

namespace App\Modules\Importacion\Services;

use App\Models\User;
use App\Modules\Configuracion\Actions\GuardarAuditado;
use App\Modules\Configuracion\Models\Sucursal;
use App\Modules\Seguridad\Enums\AccionAuditada;
use App\Modules\Seguridad\Enums\Permiso;
use App\Modules\Seguridad\Services\Auditor;
use App\Modules\Terceros\Enums\TipoDocumento;
use App\Modules\Terceros\Models\Cliente;
use App\Modules\Terceros\Services\ReglasDeDocumento;
use App\Modules\Ventas\Enums\DocumentoVenta;
use App\Modules\Ventas\Models\Venta;
use App\Support\Dinero;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Crea clientes y anota lo que ya debían. A un cliente registrado solo le
 * agrega la deuda, una vez: cargar dos veces el archivo no la duplica.
 */
class ImportadorClientes implements Importador
{
    public function __construct(private readonly GuardarAuditado $guardar, private readonly Auditor $auditor) {}

    public function columnas(): array
    {
        return [
            'nombre' => ['titulo' => 'Nombre', 'obligatoria' => true, 'ayuda' => 'Nombre completo o razón social.', 'ejemplo' => 'Rosa Quispe Flores'],
            'num_doc' => ['titulo' => 'Documento', 'codigo' => true, 'ayuda' => 'DNI, RUC, carnet o pasaporte. Puede faltar.', 'ejemplo' => '45678912'],
            'tipo_doc' => ['titulo' => 'Tipo de documento', 'ayuda' => 'Solo hace falta si no es DNI ni RUC: Carnet de extranjería o Pasaporte.', 'ejemplo' => 'DNI'],
            'telefono' => ['titulo' => 'Teléfono', 'codigo' => true, 'ayuda' => 'Puede faltar.', 'ejemplo' => '999888777'],
            'direccion' => ['titulo' => 'Dirección', 'ayuda' => 'Puede faltar.', 'ejemplo' => 'Jr. Lima 123'],
            'limite_credito' => ['titulo' => 'Límite de crédito', 'ayuda' => 'Cuánto se le puede fiar en total. Vacío es 0: no se le fía más.', 'ejemplo' => '100'],
            'deuda' => ['titulo' => 'Deuda actual', 'ayuda' => 'Lo que debe hoy. Se cobra desde Fiados y no cuenta como venta.', 'ejemplo' => '45.50'],
            'vence_el' => ['titulo' => 'Vence', 'ayuda' => 'Fecha límite para pagar la deuda. Puede faltar.', 'ejemplo' => '31/01/2027'],
        ];
    }

    public function revisar(array $filas, User $usuario, Sucursal $sucursal): Revision
    {
        $revision = new Revision;
        $registrados = Cliente::query()->get();
        $conDeuda = Venta::query()->where('es_deuda_anterior', true)->where('devuelto', 0)->pluck('cliente_id', 'cliente_id');
        $porDocumento = $registrados->filter(fn (Cliente $cliente): bool => $cliente->tipo_doc !== null)
            ->keyBy(fn (Cliente $cliente): string => $cliente->tipo_doc?->value.$cliente->num_doc);
        $porNombre = $registrados->filter(fn (Cliente $cliente): bool => $cliente->tipo_doc === null)
            ->keyBy(fn (Cliente $cliente): string => Celda::clave($cliente->nombre));
        $autoriza = $usuario->can(Permiso::CreditoAutorizar->value);
        $vistos = [];
        $total = Dinero::cero();
        $nuevos = 0;

        foreach ($filas as $fila) {
            [$tipo, $documento] = $this->documento($fila, $revision);
            $datos = [
                'nombre' => $fila->texto('nombre'),
                'tipo_doc' => $tipo?->value,
                'num_doc' => $documento ?: null,
                'telefono' => $fila->texto('telefono') ?: null,
                'direccion' => $fila->texto('direccion') ?: null,
                'limite_credito' => $fila->numero('limite_credito') ?: '0',
                'deuda' => $fila->numero('deuda') ?: '0',
                'vence_el' => Celda::fecha($fila->texto('vence_el')) ?: null,
            ];
            $errores = $this->errores($datos, $tipo);

            if ($errores !== []) {
                $revision->rechazar($fila, $errores);

                continue;
            }

            $deuda = Dinero::de($datos['deuda']);
            $clave = $tipo === null ? 'n'.Celda::clave($datos['nombre']) : 'd'.$tipo->value.$documento;
            $cliente = $tipo === null ? $porNombre->get(substr($clave, 1)) : $porDocumento->get(substr($clave, 1));

            $error = match (true) {
                isset($vistos[$clave]) => "Este cliente está repetido: también está en la fila {$vistos[$clave]}. Suma sus deudas en una sola fila.",
                ! $autoriza && ! ($deuda->esCero() && Dinero::de($datos['limite_credito'])->esCero()) => 'No tienes permiso para registrar créditos. Deja vacíos el límite y la deuda.',
                $cliente !== null && $deuda->esCero() => "{$cliente->nombre} ya está registrado.",
                $cliente !== null && $conDeuda->has($cliente->id) => "{$cliente->nombre} ya tiene cargada su deuda anterior.",
                default => null,
            };
            $vistos[$clave] ??= $fila->numero;

            if ($error !== null) {
                $revision->rechazar($fila, [$error]);

                continue;
            }

            if ($cliente !== null) {
                $revision->avisar($fila, "{$cliente->nombre} ya está registrado: solo se agrega la deuda.");
            } else {
                $nuevos++;
            }

            $total = $total->sumar($deuda);
            $revision->registros[] = [...$datos, 'cliente_id' => $cliente?->id];
        }

        $revision->resumen = [
            ['titulo' => 'Clientes nuevos', 'valor' => (string) $nuevos],
            ['titulo' => 'Con deuda', 'valor' => (string) count(array_filter($revision->registros, fn (array $datos): bool => ! Dinero::de($datos['deuda'])->esCero()))],
            ['titulo' => 'Deuda total', 'valor' => "S/ {$total}"],
        ];

        return $revision;
    }

    public function guardar(Revision $revision, User $usuario, Sucursal $sucursal): string
    {
        foreach ($revision->registros as $datos) {
            $cliente = Cliente::query()->whereKey($datos['cliente_id'])->first() ?? new Cliente;

            if (! $cliente->exists) {
                $this->guardar->ejecutar($usuario, $cliente, [
                    ...array_diff_key($datos, array_flip(['deuda', 'vence_el', 'cliente_id'])),
                    'activo' => true,
                ], AccionAuditada::ClienteCreado, $datos['nombre']);
            }

            if (Dinero::de($datos['deuda'])->esCero()) {
                continue;
            }

            $deuda = new Venta([
                'uuid' => (string) Str::uuid(),
                'sucursal_id' => $sucursal->id,
                'cliente_id' => $cliente->id,
                'user_id' => $usuario->id,
                'tipo_documento' => DocumentoVenta::Nota,
                'igv_tasa' => '0',
                'subtotal' => $datos['deuda'],
                'descuento' => '0',
                'impuestos' => '0',
                'icbper' => '0',
                'total' => $datos['deuda'],
                'redondeo' => '0',
                'saldo' => $datos['deuda'],
                'vence_el' => $datos['vence_el'],
            ]);
            $deuda->forceFill(['es_deuda_anterior' => true])->save();
            $this->auditor->registrar(AccionAuditada::DeudaAnteriorCargada, $usuario, $cliente, $cliente->nombre, despues: ['monto' => $datos['deuda']]);
        }

        return count($revision->registros).' clientes cargados.';
    }

    /** @return array{TipoDocumento|null, string} */
    private function documento(Fila $fila, Revision $revision): array
    {
        $documento = Str::upper(str_replace(' ', '', $fila->texto('num_doc')));
        $escrito = Celda::clave($fila->texto('tipo_doc'));
        $tipo = null;

        foreach (TipoDocumento::cases() as $caso) {
            if ($escrito !== '' && str_starts_with(Celda::clave($caso->etiqueta()), $escrito)) {
                $tipo = $caso;
            }
        }

        // Excel borra el cero inicial de un DNI escrito como número.
        if (($tipo === TipoDocumento::Dni || $escrito === '') && preg_match('/^\d{7}$/', $documento) === 1) {
            $documento = "0{$documento}";
            $revision->avisar($fila, "El documento tenía 7 cifras: se guardará como DNI {$documento}. Revisa que sea correcto.");
        }

        if ($escrito === '') {
            $tipo = match (true) {
                preg_match('/^\d{8}$/', $documento) === 1 => TipoDocumento::Dni,
                preg_match('/^\d{11}$/', $documento) === 1 => TipoDocumento::Ruc,
                default => null,
            };
        }

        return [$tipo, $documento];
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return list<string>
     */
    private function errores(array $datos, ?TipoDocumento $tipo): array
    {
        if ($tipo === null && $datos['num_doc'] !== null) {
            return ['No se reconoce el tipo de documento: escribe DNI, RUC, Carnet de extranjería o Pasaporte.'];
        }

        $monto = ['decimal:0,2', 'min:0', 'max:999999.99'];

        return array_values(Validator::make($datos, [
            'nombre' => ['required', 'max:200'],
            'num_doc' => ['nullable', 'required_with:tipo_doc', ...($tipo === null ? [] : ReglasDeDocumento::formato($tipo))],
            'telefono' => ['nullable', 'max:30'],
            'direccion' => ['nullable', 'max:255'],
            'limite_credito' => $monto,
            'deuda' => $monto,
            'vence_el' => ['nullable', 'date_format:Y-m-d'],
        ], [
            'num_doc.regex' => 'El documento no tiene el formato correcto.',
            'num_doc.required_with' => 'Falta el número de documento.',
            'decimal' => 'El campo :attribute no es un número o tiene demasiados decimales.',
            'vence_el.date_format' => 'La fecha de vencimiento debe ser como 31/01/2027.',
        ], ['limite_credito' => 'límite de crédito', 'deuda' => 'deuda actual'])->errors()->all());
    }
}
