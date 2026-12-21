<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use App\Modules\Seguridad\Enums\AccionAuditada;
use App\Modules\Seguridad\Services\Auditor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    public function edit(): Response
    {
        return Inertia::render('settings/profile');
    }

    public function update(ProfileUpdateRequest $request, Auditor $auditor): RedirectResponse
    {
        $usuario = $request->user();

        DB::transaction(function () use ($request, $usuario, $auditor): void {
            $antes = ['nombre' => $usuario->name, 'correo' => $usuario->email];

            $usuario->update($request->validated());

            $auditor->registrarCambios(AccionAuditada::UsuarioActualizado, $usuario, $usuario, $usuario->name, $antes, [
                'nombre' => $usuario->name,
                'correo' => $usuario->email,
            ]);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Profile updated.')]);

        return to_route('profile.edit');
    }
}
