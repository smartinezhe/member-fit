<?php

declare(strict_types=1);

namespace App\Actions;

use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdf;
use Carbon\CarbonInterface;
use Illuminate\Validation\ValidationException;

/**
 * Convierte una vista Blade de reporte en los bytes de un PDF (RF-24, RF-25).
 *
 * Seguridad: Dompdf interpreta HTML y CSS. Aquí se cierra lo que no hace falta:
 * sin recursos remotos, sin PHP embebido y sin JavaScript embebido en el PDF.
 * Los reportes son solo texto y tablas, y todos los datos se escapan con {{ }}
 * en las vistas. Se usa DejaVu Sans, que incluye tildes y la ñ en UTF-8.
 *
 * También concentra lo que comparten los reportes: el tope de filas (Dompdf arma
 * todo el documento en memoria) y la redacción del periodo.
 */
class RenderReportPdf
{
    /** Opciones de Dompdf que fija el proyecto. */
    public const OPTIONS = [
        'enable_remote' => false,
        'enable_php' => false,
        'enable_javascript' => false,
        'default_font' => 'DejaVu Sans',
    ];

    /**
     * Arma el documento con las opciones cerradas del proyecto, sin generar aún los bytes.
     *
     * @param  array<string, mixed>  $data
     */
    public function make(string $view, array $data): DomPdf
    {
        return Pdf::loadView($view, $data)
            ->setOptions(self::OPTIONS, mergeWithDefaults: true);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(string $view, array $data): string
    {
        return $this->make($view, $data)->output();
    }

    /**
     * Rechaza un reporte con más filas que el máximo permitido para PDF.
     *
     * @throws ValidationException
     */
    public function assertWithinRowLimit(int $rows): void
    {
        $max = (int) config('memberfit.report_pdf_max_rows');

        if ($rows > $max) {
            throw ValidationException::withMessages([
                'rows' => 'El reporte tiene '.number_format($rows, 0, ',', '.').' filas y el máximo para PDF es '
                    .number_format($max, 0, ',', '.').'. Acote el rango de fechas o use la exportación a Excel.',
            ]);
        }
    }

    /** Texto del periodo del reporte; un extremo vacío deja el rango abierto. */
    public function periodLabel(?CarbonInterface $from, ?CarbonInterface $until): string
    {
        return match (true) {
            $from !== null && $until !== null => 'Del '.$from->format('d/m/Y').' al '.$until->format('d/m/Y'),
            $from !== null => 'Desde el '.$from->format('d/m/Y'),
            $until !== null => 'Hasta el '.$until->format('d/m/Y'),
            default => 'Todas las fechas',
        };
    }
}
