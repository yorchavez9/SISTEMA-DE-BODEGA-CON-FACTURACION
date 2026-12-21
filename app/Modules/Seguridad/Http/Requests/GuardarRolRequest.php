<?php

namespace App\Modules\Seguridad\Http\Requests;

use App\Modules\Seguridad\Enums\Permiso;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;

class GuardarRolRequest extends FormRequest
{
    public function authorize(): bool
    {
        $rol = $this->rol();

        // La ruta ya exige el permiso para crear.
        return $rol === null || $this->user()?->can('update', $rol) === true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'nombre' => ['required', 'string', 'max:50', Rule::unique('roles', 'name')->ignore($this->rol()?->id)],
            'permisos' => ['present', 'array'],
            'permisos.*' => ['string', Rule::enum(Permiso::class), function (string $atributo, mixed $valor, Closure $fallar): void {
                if (! is_string($valor) || $this->user()?->can($valor) !== true) {
                    $fallar('No puedes otorgar un permiso que no tienes.');
                }
            }],
        ];
    }

    /** @return list<string> */
    public function permisos(): array
    {
        /** @var list<string> */
        return array_values(array_unique($this->array('permisos')));
    }

    private function rol(): ?Role
    {
        $rol = $this->route('rol');

        return $rol instanceof Role ? $rol : null;
    }
}
