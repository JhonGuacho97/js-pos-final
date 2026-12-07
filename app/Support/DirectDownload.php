<?php

namespace App\Support;

use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\HeaderUtils;

/**
 * PDF y Excel que se entregan en la misma respuesta, sin dejar el archivo
 * guardado en una carpeta pública: solo los recibe quien inició sesión y
 * tiene permiso para pedirlos.
 */
class DirectDownload
{
    private const NO_CACHE = ['Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff'];

    /** PDF que el navegador abre en su visor. */
    public static function pdf(string $contents, string $filename): Response
    {
        return response($contents, 200, self::NO_CACHE + [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => self::disposition('inline', $filename),
        ]);
    }

    /** Excel de una clase de Laravel Excel (FromCollection, FromView...). */
    public static function excel(object $export, string $filename): BinaryFileResponse
    {
        return self::withoutCache(Excel::download($export, self::safe($filename)));
    }

    /** Excel armado a mano con PhpSpreadsheet. */
    public static function spreadsheet(Spreadsheet $spreadsheet, string $filename): BinaryFileResponse
    {
        $temporary = tempnam(sys_get_temp_dir(), 'xlsx');
        (new Xlsx($spreadsheet))->save($temporary);
        $spreadsheet->disconnectWorksheets();

        $response = new BinaryFileResponse($temporary, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
        $response->headers->set('Content-Disposition', self::disposition('attachment', $filename));
        $response->deleteFileAfterSend();

        return self::withoutCache($response);
    }

    private static function withoutCache(BinaryFileResponse $response): BinaryFileResponse
    {
        $response->headers->add(self::NO_CACHE);

        return $response;
    }

    private static function disposition(string $type, string $filename): string
    {
        $filename = self::safe($filename);

        return HeaderUtils::makeDisposition($type, $filename, Str::ascii($filename));
    }

    /** Sin barras ni caracteres raros que rompan la cabecera. */
    private static function safe(string $filename): string
    {
        $filename = preg_replace('/[^\pL\pN._ -]+/u', '-', $filename);

        return trim((string) $filename, '-. ') ?: 'archivo';
    }
}
