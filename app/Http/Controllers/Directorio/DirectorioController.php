<?php

declare(strict_types=1);

namespace App\Http\Controllers\Directorio;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\Supplier;
use App\Services\Campos\CamposService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Directorio de clientes y proveedores de la organización. Un solo controlador para los dos tipos:
 * cada uno tiene su modelo, sus campos de formulario y su entidad de campos personalizados.
 * Ninguno de los modelos tiene scope global: cada consulta y cada escritura filtra por restaurante.
 */
class DirectorioController extends Controller
{
    /** @var array<string, array{modelo: class-string<Model>, titulo: string, entidad: string, campos: list<string>}> */
    private const TIPOS = [
        'clientes' => [
            'modelo' => Client::class,
            'titulo' => 'Clientes',
            'entidad' => 'cliente',
            'campos' => ['name', 'phone', 'email', 'notes'],
        ],
        'proveedores' => [
            'modelo' => Supplier::class,
            'titulo' => 'Proveedores',
            'entidad' => 'proveedor',
            'campos' => ['name', 'contact_name', 'phone', 'email', 'address', 'notes', 'is_active'],
        ],
    ];

    public function __construct(private readonly CamposService $campos) {}

    public function index(string $tipo): View
    {
        $cfg = $this->config($tipo);
        $restauranteId = $this->restaurante();

        return view('directorio.index', [
            'tipo' => $tipo,
            'titulo' => $cfg['titulo'],
            'registros' => $cfg['modelo']::query()->where('restaurant_id', $restauranteId)->orderBy('name')->get(),
        ]);
    }

    public function create(string $tipo): View
    {
        $cfg = $this->config($tipo);

        return view('directorio.form', $this->datosFormulario($tipo, new $cfg['modelo']));
    }

    public function store(Request $request, string $tipo): RedirectResponse
    {
        $cfg = $this->config($tipo);
        $restauranteId = $this->restaurante();
        $datos = $this->validados($request, $tipo);
        $datosCampos = (array) $request->input('campos', []);
        $this->campos->validar($cfg['entidad'], $restauranteId, $datosCampos);

        $registro = $cfg['modelo']::query()->create($datos + ['restaurant_id' => $restauranteId]);
        $this->campos->guardar($cfg['entidad'], $restauranteId, $registro->getKey(), $datosCampos);

        return redirect()->route('directorio.index', $tipo)->with('success', $cfg['titulo'].': registro creado.');
    }

    public function edit(string $tipo, int $id): View
    {
        $cfg = $this->config($tipo);

        return view('directorio.form', $this->datosFormulario($tipo, $this->propio($cfg['modelo'], $id)));
    }

    public function update(Request $request, string $tipo, int $id): RedirectResponse
    {
        $cfg = $this->config($tipo);
        $restauranteId = $this->restaurante();
        $registro = $this->propio($cfg['modelo'], $id);
        $datos = $this->validados($request, $tipo);
        $datosCampos = (array) $request->input('campos', []);
        $this->campos->validar($cfg['entidad'], $restauranteId, $datosCampos);

        $registro->update($datos);
        $this->campos->guardar($cfg['entidad'], $restauranteId, $registro->getKey(), $datosCampos);

        return redirect()->route('directorio.index', $tipo)->with('success', $cfg['titulo'].': registro actualizado.');
    }

    public function destroy(string $tipo, int $id): RedirectResponse
    {
        $cfg = $this->config($tipo);
        $this->propio($cfg['modelo'], $id)->delete();

        return redirect()->route('directorio.index', $tipo)->with('success', $cfg['titulo'].': registro eliminado.');
    }

    /** @return array{modelo: class-string<Model>, titulo: string, entidad: string, campos: list<string>} */
    private function config(string $tipo): array
    {
        abort_unless(isset(self::TIPOS[$tipo]), 404);

        return self::TIPOS[$tipo];
    }

    private function restaurante(): int
    {
        return (int) auth()->user()->restaurant_id;
    }

    /** Registro de la organización actual o 404 (nunca de otra). */
    private function propio(string $modelo, int $id): Model
    {
        return $modelo::query()->where('restaurant_id', $this->restaurante())->whereKey($id)->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function validados(Request $request, string $tipo): array
    {
        $reglas = [
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
        if ($tipo === 'proveedores') {
            $reglas += [
                'contact_name' => ['nullable', 'string', 'max:255'],
                'address' => ['nullable', 'string', 'max:255'],
                'is_active' => ['nullable', 'boolean'],
            ];
        }
        $datos = $request->validate($reglas);
        if ($tipo === 'proveedores') {
            $datos['is_active'] = $request->boolean('is_active');
        }

        return $datos;
    }

    /** @return array<string, mixed> */
    private function datosFormulario(string $tipo, Model $registro): array
    {
        $cfg = self::TIPOS[$tipo];
        $restauranteId = $this->restaurante();

        return [
            'tipo' => $tipo,
            'titulo' => $cfg['titulo'],
            'registro' => $registro,
            'camposPersonalizados' => $this->campos->visibles($cfg['entidad'], $restauranteId, 'formulario'),
            'valoresCampos' => $registro->exists ? $this->campos->valores($cfg['entidad'], $restauranteId, $registro->getKey()) : [],
        ];
    }
}
