<?php

declare(strict_types=1);

use App\Filament\Exports\PaymentExporter;
use App\Models\User;
use Filament\Actions\Exports\Models\Export;

// --- La descarga es solo de quien generó el archivo (RNF-11) ---

it('does not let another user download an export they did not generate (RNF-11)', function () {
    $owner = User::factory()->admin()->create();
    $other = User::factory()->admin()->create();

    // Se crea igual que lo hace la acción de exportar de Filament.
    $export = app(Export::class);
    $export->user()->associate($owner);
    $export->exporter = PaymentExporter::class;
    $export->total_rows = 1;
    $export->file_disk = 'local';
    $export->file_name = 'pagos-prueba';
    $export->save();

    $this->actingAs($other)
        ->get(route('filament.exports.download', ['export' => $export, 'format' => 'xlsx']))
        ->assertForbidden();
});
