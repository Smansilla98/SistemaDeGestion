<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\Storage;

/**
 * Tutoriales en PDF del disco público (sección Tutoriales de la web y de la app).
 */
final class TutorialLibrary
{
    public const DIR = 'tutoriales';

    /** JSON con títulos personalizados (nombre_archivo => título). */
    public const META_FILE = 'tutoriales/_meta.json';

    /** @return array<string, string> */
    public function titles(): array
    {
        $disk = Storage::disk('public');
        if (! $disk->exists(self::META_FILE)) {
            return [];
        }
        $data = json_decode((string) $disk->get(self::META_FILE), true);

        return is_array($data) ? $data : [];
    }

    /** @param  array<string, string>  $meta */
    public function saveTitles(array $meta): void
    {
        Storage::disk('public')->put(self::META_FILE, json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    }

    /**
     * PDFs disponibles ordenados por título.
     *
     * @return list<array{name: string, title: string, url: string, size: int}>
     */
    public function list(): array
    {
        $disk = Storage::disk('public');
        if (! $disk->exists(self::DIR)) {
            $disk->makeDirectory(self::DIR);
        }

        $titles = $this->titles();
        $pdfs = [];
        foreach ($disk->files(self::DIR) as $path) {
            $name = basename($path);
            if (strtolower(pathinfo($name, PATHINFO_EXTENSION)) !== 'pdf') {
                continue;
            }
            $pdfs[] = [
                'name' => $name,
                'title' => $titles[$name] ?? pathinfo($name, PATHINFO_FILENAME),
                'url' => asset('storage/'.$path),
                'size' => (int) $disk->size($path),
            ];
        }
        usort($pdfs, fn ($a, $b) => strcasecmp($a['title'], $b['title']));

        return $pdfs;
    }
}
