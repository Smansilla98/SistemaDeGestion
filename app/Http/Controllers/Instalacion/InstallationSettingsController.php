<?php

declare(strict_types=1);

namespace App\Http\Controllers\Instalacion;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Services\ModuleLicenseService;
use App\Support\InstallationSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

/** Panel de superadmin: marca, paleta, portada, módulos por defecto y datos legales de la instalación. */
class InstallationSettingsController extends Controller
{
    public function index(ModuleLicenseService $licencias): View
    {
        $historial = AuditLog::hasAuditColumn('event')
            ? AuditLog::query()->with('user')->where('event', InstallationSettings::EVENTO_AUDITORIA)->latest('id')->limit(10)->get()
            : collect();

        return view('instalacion.index', [
            'campos' => InstallationSettings::CAMPOS,
            'valores' => InstallationSettings::efectivos(),
            'bloqueados' => InstallationSettings::bloqueados(),
            'modulos' => $licencias->catalog(),
            'historial' => $historial,
        ]);
    }

    public function update(Request $request, ModuleLicenseService $licencias): RedirectResponse
    {
        $editables = array_diff_key(InstallationSettings::CAMPOS, InstallationSettings::bloqueados());
        $claves = array_keys($licencias->catalog());

        // Validamos con nombres sin puntos: Validator trata "a.b" como ruta anidada.
        $entrada = [];
        $reglas = [];
        $etiquetas = [];
        foreach ($editables as $campo => $definicion) {
            $nombre = self::nombreFormulario($campo);
            $etiquetas[$nombre] = $definicion['label'];

            if ($definicion['tipo'] === 'bool') {
                $entrada[$nombre] = $request->boolean($nombre);
                $reglas[$nombre] = $definicion['regla'];
            } elseif ($definicion['tipo'] === 'modulos') {
                $entrada[$nombre] = array_values((array) $request->input($nombre, []));
                $reglas[$nombre] = $definicion['regla'];
                $reglas[$nombre.'.*'] = ['string', 'in:'.implode(',', $claves)];
            } else {
                $entrada[$nombre] = $request->input($nombre);
                $reglas[$nombre] = $definicion['regla'];
            }
        }

        $validador = Validator::make($entrada, $reglas, [], $etiquetas);

        if ($validador->fails()) {
            return back()->withErrors($validador)->withInput();
        }

        $validados = [];
        foreach ($validador->validated() as $nombre => $valor) {
            $validados[self::campoDesdeFormulario((string) $nombre)] = $valor;
        }

        $cambios = InstallationSettings::guardar($validados, $request->user()?->id);

        if ($cambios !== []) {
            AuditLog::record(
                $request->user(),
                InstallationSettings::EVENTO_AUDITORIA,
                old: array_map(fn (array $par) => $par[0], $cambios),
                new: array_map(fn (array $par) => $par[1], $cambios),
            );
        }

        return redirect()
            ->route('instalacion.index')
            ->with('success', $cambios === [] ? 'No cambió ningún valor.' : 'Ajustes de la instalación guardados.');
    }

    /** Nombre del campo en el formulario: los puntos no sirven en los nombres de HTML ni en Validator. */
    public static function nombreFormulario(string $campo): string
    {
        return str_replace('.', '__', $campo);
    }

    public static function campoDesdeFormulario(string $nombre): string
    {
        return str_replace('__', '.', $nombre);
    }
}
