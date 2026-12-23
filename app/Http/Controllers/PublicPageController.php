<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Restaurant;
use App\Support\PublicPage;
use App\Support\PublicSite;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Editor de la página principal de la web pública: encabezado, secciones del contenido y pie.
 * Solo ADMIN y GERENTE (middleware en la ruta). Edita la organización del usuario.
 */
class PublicPageController extends Controller
{
    private const DISK = 'public';

    private const DIR = 'web-publica';

    private const MAX_IMAGE_KB = 8192;

    /** Fotos subidas durante el pedido actual. */
    private array $uploaded = [];

    /** Datos de contacto que llegaron en el formulario de la sección Contacto. */
    private ?array $contact = null;

    public function edit(): View
    {
        $org = $this->org();

        return view('configuration.public-page', [
            'page' => PublicPage::load($org),
            'types' => PublicPage::types(),
            'frames' => PublicPage::frameTypes(),
            'open' => session('open'),
            'info' => PublicSite::info($org),
        ]);
    }

    /** La portada tal como la ve el público, para la vista previa del editor (con sesión iniciada). */
    public function preview(): View
    {
        return app(PublicSiteController::class)->home($this->org());
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', 'string', 'in:'.implode(',', array_keys(PublicPage::types()))],
            'after' => ['nullable', 'string', 'max:20'],
        ]);
        $org = $this->org();
        $page = PublicPage::load($org);
        if (count($page['sections']) >= PublicPage::MAX_SECTIONS) {
            return back()->with('error', 'Llegaste al máximo de '.PublicPage::MAX_SECTIONS.' secciones.');
        }

        $section = ['id' => PublicPage::newId(), 'type' => $data['type'], 'visible' => true, 'data' => PublicPage::blank($data['type'])];
        // after: id de la sección anterior; "__start" = al principio; vacío = al final.
        $after = $data['after'] ?? null;
        $at = $after === '__start' ? 0 : (($i = $this->indexOf($page, $after)) === null ? count($page['sections']) : $i + 1);
        array_splice($page['sections'], $at, 0, [$section]);
        PublicPage::save($org, $page);

        return $this->back($section['id'], 'Sección «'.PublicPage::types()[$data['type']]['label'].'» agregada. Completala y guardá.');
    }

    public function update(Request $request, string $section): RedirectResponse
    {
        $org = $this->org();
        $page = PublicPage::load($org);

        if (in_array($section, ['header', 'footer'], true)) {
            $type = $section;
            $current = $page[$section];
        } else {
            $i = $this->indexOf($page, $section) ?? abort(404);
            $type = $page['sections'][$i]['type'];
            $current = $page['sections'][$i]['data'];
        }

        try {
            $data = $this->validated($request, $type, $current);
        } catch (ValidationException $e) {
            $this->deleteImages($this->uploaded);
            throw $e;
        }
        $this->deleteImages(array_diff(PublicPage::imagesIn($current), PublicPage::imagesIn($data)));

        if (isset($i)) {
            $page['sections'][$i]['data'] = $data;
        } else {
            $page[$section] = $data;
        }
        PublicPage::save($org, $page);
        if ($this->contact !== null) {
            PublicSite::saveContact($org, $this->contact);
        }

        return $this->back($section, 'Cambios guardados.');
    }

    public function move(Request $request, string $section): RedirectResponse
    {
        $dir = $request->input('dir') === 'up' ? -1 : 1;
        $org = $this->org();
        $page = PublicPage::load($org);
        $i = $this->indexOf($page, $section) ?? abort(404);
        $j = $i + $dir;
        if ($j >= 0 && $j < count($page['sections'])) {
            [$page['sections'][$i], $page['sections'][$j]] = [$page['sections'][$j], $page['sections'][$i]];
            PublicPage::save($org, $page);
        }

        return $this->back(null, null, $section);
    }

    public function toggle(string $section): RedirectResponse
    {
        $org = $this->org();
        $page = PublicPage::load($org);
        $i = $this->indexOf($page, $section) ?? abort(404);
        $page['sections'][$i]['visible'] = ! $page['sections'][$i]['visible'];
        PublicPage::save($org, $page);

        return $this->back(null, $page['sections'][$i]['visible'] ? 'La sección se muestra.' : 'Sección oculta: no aparece en la web.', $section);
    }

    public function duplicate(string $section): RedirectResponse
    {
        $org = $this->org();
        $page = PublicPage::load($org);
        $i = $this->indexOf($page, $section) ?? abort(404);
        if (count($page['sections']) >= PublicPage::MAX_SECTIONS) {
            return back()->with('error', 'Llegaste al máximo de '.PublicPage::MAX_SECTIONS.' secciones.');
        }

        $copy = $page['sections'][$i];
        $copy['id'] = PublicPage::newId();
        $copy['data']['anchor'] = '';
        // Las imágenes se copian para que borrar una sección no deje a la otra sin foto.
        foreach (['image'] as $k) {
            if (! empty($copy['data'][$k])) {
                $copy['data'][$k] = $this->copyImage($copy['data'][$k]);
            }
        }
        if (! empty($copy['data']['images']) && is_array($copy['data']['images'])) {
            $copy['data']['images'] = array_values(array_filter(array_map(fn ($p) => $this->copyImage($p), $copy['data']['images'])));
        }
        array_splice($page['sections'], $i + 1, 0, [$copy]);
        PublicPage::save($org, $page);

        return $this->back($copy['id'], 'Sección duplicada.');
    }

    public function destroy(string $section): RedirectResponse
    {
        $org = $this->org();
        $page = PublicPage::load($org);
        $i = $this->indexOf($page, $section) ?? abort(404);
        $this->deleteImages(PublicPage::imagesIn($page['sections'][$i]['data']));
        array_splice($page['sections'], $i, 1);
        PublicPage::save($org, $page);

        return $this->back(null, 'Sección eliminada.');
    }

    /** Vuelve a la página de fábrica (la que había antes del editor). Borra las fotos subidas. */
    public function reset(): RedirectResponse
    {
        $org = $this->org();
        $page = PublicPage::load($org);
        foreach ($page['sections'] as $s) {
            $this->deleteImages(PublicPage::imagesIn($s['data']));
        }
        PublicPage::save($org, PublicPage::defaults());

        return $this->back(null, 'La página volvió a su diseño original.');
    }

    // ───────────────────────── internos ─────────────────────────

    private function org(): Restaurant
    {
        return Restaurant::findOrFail(auth()->user()->restaurant_id);
    }

    private function indexOf(array $page, ?string $id): ?int
    {
        if ($id === null) {
            return null;
        }
        foreach ($page['sections'] as $i => $s) {
            if ($s['id'] === $id) {
                return $i;
            }
        }

        return null;
    }

    private function back(?string $open, ?string $message, ?string $focus = null): RedirectResponse
    {
        $to = redirect()->to(route('configuration.public-page.edit').'#sec-'.($open ?? $focus ?? 'top'));
        if ($open) {
            $to->with('open', $open);
        }

        return $message ? $to->with('success', $message) : $to;
    }

    /**
     * Valida y normaliza lo que llega del formulario según los campos del tipo.
     * Las imágenes se suben acá; las que se reemplazan o quitan se borran después de guardar.
     */
    private function validated(Request $request, string $type, array $current): array
    {
        $out = [];
        $errors = [];
        $this->uploaded = [];

        foreach (PublicPage::fieldsFor($type) as $f) {
            $key = $f['key'];
            $label = $f['label'];
            $raw = $request->input($key);

            switch ($f['type']) {
                case 'contact_info':
                    $v = validator((array) $request->input('contact', []), PublicSite::contactRules(), [], [
                        'hours' => 'horarios', 'address' => 'dirección', 'phone' => 'teléfono',
                    ]);
                    foreach ($v->errors()->messages() as $k => $msgs) {
                        $errors["contact.{$k}"] = $msgs[0];
                    }
                    $this->contact = $v->errors()->isEmpty() ? $v->validated() : null;
                    break;

                case 'bool':
                    $out[$key] = $request->boolean($key);
                    break;

                case 'select':
                    $out[$key] = array_key_exists((string) $raw, $f['options']) ? (string) $raw : array_key_first($f['options']);
                    break;

                case 'url':
                    $value = trim((string) $raw);
                    $safe = PublicPage::safeUrl($value);
                    if ($value !== '' && $safe === null) {
                        $errors[$key] = "«{$label}» no parece un enlace válido.";
                    }
                    $out[$key] = $safe ?? '';
                    break;

                case 'image':
                    $out[$key] = $current[$key] ?? null;
                    if ($request->boolean("{$key}_remove")) {
                        $out[$key] = null;
                    }
                    if ($request->hasFile($key)) {
                        $out[$key] = $this->storeImage($request->file($key), $key, $label);
                    }
                    break;

                case 'images':
                    $keep = array_values(array_intersect(
                        is_array($current[$key] ?? null) ? $current[$key] : [],
                        array_map('strval', (array) $request->input("{$key}_keep", []))
                    ));
                    foreach ((array) $request->file($key, []) as $file) {
                        if (count($keep) >= ($f['max_items'] ?? 12)) {
                            break;
                        }
                        if ($file instanceof UploadedFile) {
                            $keep[] = $this->storeImage($file, $key, $label);
                        }
                    }
                    $out[$key] = $keep;
                    break;

                case 'repeater':
                    $items = [];
                    foreach (array_values(array_filter((array) $raw, 'is_array')) as $n => $row) {
                        $item = [];
                        foreach ($f['fields'] as $sub) {
                            $v = trim((string) ($row[$sub['key']] ?? ''));
                            if ($sub['type'] === 'url') {
                                $safe = PublicPage::safeUrl($v);
                                if ($v !== '' && $safe === null) {
                                    $errors["{$key}.{$n}.{$sub['key']}"] = "Enlace inválido en «{$label}» (fila ".($n + 1).').';
                                }
                                $v = $safe ?? '';
                            } elseif ($sub['type'] === 'icon') {
                                $v = array_key_exists($v, PublicPage::ICONS) ? $v : '';
                            } else {
                                $v = mb_substr($v, 0, $sub['max'] ?? 200);
                            }
                            $item[$sub['key']] = $v;
                        }
                        // Una fila sin texto se descarta (así se borra un ítem: vaciándolo).
                        $hasText = collect($item)->except('icon')->filter(fn ($v) => $v !== '')->isNotEmpty();
                        if ($hasText && count($items) < ($f['max_items'] ?? 10)) {
                            $items[] = $item;
                        }
                    }
                    $out[$key] = $items;
                    break;

                default: // text, textarea, icon
                    $value = trim(str_replace("\r\n", "\n", (string) $raw));
                    if ($f['type'] === 'icon') {
                        $value = array_key_exists($value, PublicPage::ICONS) ? $value : '';
                    }
                    if ($key === 'anchor') {
                        $value = (string) PublicPage::anchor($value);
                    }
                    $max = $f['max'] ?? 255;
                    if (mb_strlen($value) > $max) {
                        $errors[$key] = "«{$label}» admite hasta {$max} caracteres.";
                    }
                    $out[$key] = $value;
            }
        }

        if ($errors) {
            // No dejar fotos sueltas si el formulario no se guardó.
            $this->deleteImages($this->uploaded);
            throw ValidationException::withMessages($errors);
        }

        return $out;
    }

    /** Guarda una foto achicada (máx. 2000 px, JPEG o PNG si tiene transparencia) y sin metadatos. */
    private function storeImage(UploadedFile $file, string $key, string $label): string
    {
        validator(['f' => $file], ['f' => 'image|mimes:jpeg,jpg,png,webp,gif|max:'.self::MAX_IMAGE_KB], [
            'f.image' => "«{$label}»: el archivo tiene que ser una imagen.",
            'f.mimes' => "«{$label}»: usá JPG, PNG o WebP.",
            'f.max' => "«{$label}»: la imagen pesa más de 8 MB.",
        ])->validate();

        $binary = $this->resize($file);
        $ext = $binary['ext'];
        $path = self::DIR.'/'.PublicPage::newId().'.'.$ext;
        Storage::disk(self::DISK)->put($path, $binary['data']);
        $this->uploaded[] = $path;

        return $path;
    }

    /** @return array{data: string, ext: string} */
    private function resize(UploadedFile $file): array
    {
        $raw = (string) file_get_contents($file->getRealPath());
        if (! function_exists('imagecreatefromstring')) {
            return ['data' => $raw, 'ext' => $file->guessExtension() ?: 'jpg'];
        }
        $img = @imagecreatefromstring($raw);
        if (! $img) {
            return ['data' => $raw, 'ext' => $file->guessExtension() ?: 'jpg'];
        }

        // Rotación según EXIF (fotos de celular).
        if (function_exists('exif_read_data') && in_array($file->getMimeType(), ['image/jpeg', 'image/jpg'], true)) {
            $exif = @exif_read_data($file->getRealPath());
            $angle = match ((int) ($exif['Orientation'] ?? 1)) {
                3 => 180, 6 => -90, 8 => 90, default => 0
            };
            if ($angle !== 0) {
                $rotated = imagerotate($img, $angle, 0);
                if ($rotated) {
                    imagedestroy($img);
                    $img = $rotated;
                }
            }
        }

        $w = imagesx($img);
        $h = imagesy($img);
        $max = 2000;
        if (max($w, $h) > $max) {
            $ratio = $max / max($w, $h);
            $nw = (int) round($w * $ratio);
            $nh = (int) round($h * $ratio);
            $dst = imagecreatetruecolor($nw, $nh);
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
            imagecopyresampled($dst, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
            imagedestroy($img);
            $img = $dst;
        }

        $png = $file->getMimeType() === 'image/png';
        ob_start();
        $png ? imagepng($img, null, 8) : imagejpeg($img, null, 84);
        $data = (string) ob_get_clean();
        imagedestroy($img);

        return ['data' => $data, 'ext' => $png ? 'png' : 'jpg'];
    }

    private function copyImage(string $path): ?string
    {
        if (! str_starts_with($path, self::DIR.'/') || ! Storage::disk(self::DISK)->exists($path)) {
            return null;
        }
        $copy = self::DIR.'/'.PublicPage::newId().'.'.pathinfo($path, PATHINFO_EXTENSION);
        Storage::disk(self::DISK)->copy($path, $copy);

        return $copy;
    }

    private function deleteImages(array $paths): void
    {
        foreach ($paths as $p) {
            if (is_string($p) && str_starts_with($p, self::DIR.'/')) {
                Storage::disk(self::DISK)->delete($p);
            }
        }
    }
}
