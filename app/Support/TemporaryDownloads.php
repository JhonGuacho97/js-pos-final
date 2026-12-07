<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Archivos que se generan para descargarlos en el momento (Excel, PDF).
 * Cada uno va en una carpeta con nombre al azar para que nadie adivine la
 * dirección, y las carpetas de hace más de media hora se borran.
 */
class TemporaryDownloads
{
    public const MINUTES = 30;

    /** Ruta relativa (en el disco por defecto) donde guardar el archivo. */
    public static function path(string $folder, string $filename): string
    {
        $limit = now()->subMinutes(self::MINUTES)->getTimestamp();
        foreach (Storage::directories($folder) as $directory) {
            $newest = collect(Storage::files($directory))->map(fn ($file) => Storage::lastModified($file))->max() ?? 0;
            if ($newest < $limit) {
                Storage::deleteDirectory($directory);
            }
        }

        $path = $folder.'/'.Str::random(40).'/'.$filename;
        Storage::makeDirectory(dirname($path));

        return $path;
    }

    /** Guarda el contenido y devuelve la ruta relativa. */
    public static function put(string $folder, string $filename, string $contents): string
    {
        $path = self::path($folder, $filename);
        Storage::put($path, $contents);

        return $path;
    }
}
