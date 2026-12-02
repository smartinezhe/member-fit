<?php

declare(strict_types=1);

namespace App\Filament\Exports;

use Filament\Actions\Exports\Enums\ExportFormat;
use Filament\Actions\Exports\Exporter;
use Filament\Actions\Exports\Models\Export;

/**
 * Base de los exportadores a Excel del proyecto (RF-24, RF-25, DP-08).
 *
 * - Solo Excel: el documento pide Excel y PDF, y el PDF se genera aparte.
 * - Avisos de la exportación en español.
 * - El Excel es el listado filtrado, sin totales (DP-11): los totales van en el PDF.
 *
 * Seguridad: Filament no comprueba Policies por registro al exportar, y la descarga
 * solo la hace quien generó el archivo (disco privado, RNF-11). Por eso la acción
 * de exportar se muestra solo al administrador y cada exportador restringe su
 * consulta en modifyQuery().
 */
abstract class ReportExporter extends Exporter
{
    /** Nombre del reporte, en plural, para los avisos («asistencias»). */
    abstract protected static function reportName(): string;

    public static function getCompletedNotificationBody(Export $export): string
    {
        $body = 'La exportación de '.static::reportName().' terminó. Filas exportadas: '.self::formatCount($export->successful_rows).'.';

        if ($failedRows = $export->getFailedRowsCount()) {
            $body .= ' Filas con error: '.self::formatCount($failedRows).'.';
        }

        return $body;
    }

    /**
     * @return array<ExportFormat>
     */
    public function getFormats(): array
    {
        return [ExportFormat::Xlsx];
    }

    private static function formatCount(int $count): string
    {
        return number_format($count, 0, ',', '.');
    }
}
