<?php

namespace App\Importacion;

use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Concerns\Import;
use Maatwebsite\Excel\Concerns\SkipsUnknownSheets;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use SplFileObject;

/** PBI-13: lee las dos hojas de la plantilla como filas con encabezado. */
class LectorCarga implements Import, SkipsUnknownSheets, WithMultipleSheets
{
    public function sheets(): array
    {
        $hoja = new class implements Import, WithHeadingRow {};

        return [
            PlantillaCarga::HOJA_VEHICULOS => $hoja,
            PlantillaCarga::HOJA_VENTAS => $hoja,
        ];
    }

    public function onUnknownSheet(string|int $sheetName): void
    {
        // Si falta una hoja, simplemente no se carga nada de ella.
    }

    /** Un CSV equivale a una hoja de la plantilla. Los identificadores se leen como texto. */
    public static function leerCsv(string $ruta): array
    {
        $archivo = new SplFileObject($ruta, 'rb');
        $linea = $archivo->fgets();
        $separador = substr_count($linea, ';') > substr_count($linea, ',') ? ';' : ',';
        $linea = Str::chopStart($linea, "\xEF\xBB\xBF");
        $columnas = array_map(
            fn ($titulo) => Str::slug((string) $titulo, '_'),
            str_getcsv($linea, $separador, '"', ''),
        );

        $vehiculo = ['chasis', 'marca', 'modelo', 'anio', 'costo_usd', 'precio_usd'];
        $venta = ['chasis', 'ci_comprador', 'nombre_comprador', 'fecha_venta', 'precio', 'inicial', 'numero_cuotas', 'primer_vencimiento'];
        if (! array_diff($vehiculo, $columnas) && ! array_diff($columnas, PlantillaCarga::COLUMNAS_VEHICULOS)) {
            $hoja = PlantillaCarga::HOJA_VEHICULOS;
        } elseif (! array_diff($venta, $columnas) && ! array_diff($columnas, PlantillaCarga::COLUMNAS_VENTAS)) {
            $hoja = PlantillaCarga::HOJA_VENTAS;
        } else {
            throw ValidationException::withMessages(['archivo' => 'Revisa los encabezados del CSV. Usa la plantilla de vehículos o la de ventas.']);
        }
        if (count($columnas) !== count(array_unique($columnas))) {
            throw ValidationException::withMessages(['archivo' => 'El CSV tiene encabezados repetidos.']);
        }

        return [$hoja => self::filasCsv($archivo, $separador, $columnas)];
    }

    private static function filasCsv(SplFileObject $archivo, string $separador, array $columnas): \Generator
    {
        $indice = 0;
        while (($valores = $archivo->fgetcsv($separador, '"', '')) !== false) {
            if ($valores !== [null]) {
                yield $indice => count($valores) === count($columnas) ? array_combine($columnas, $valores) : null;
            }
            $indice++;
        }
    }
}
