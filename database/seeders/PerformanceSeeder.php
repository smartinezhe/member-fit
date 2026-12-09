<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\DocumentType;
use App\Enums\PaymentMethod;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Datos de carga para medir el rendimiento (RNF-04): 5.000 socios y unas
 * 100.000 asistencias ficticias.
 *
 * NO corre con «db:seed» a secas: se ejecuta a mano con
 * «php artisan db:seed --class=PerformanceSeeder», después de
 * «php artisan migrate:fresh --seed» (necesita al administrador inicial).
 *
 * Inserta con DB::table()->insert() por bloques porque con factories serían
 * decenas de miles de consultas. Eso omite los eventos y mutadores de los
 * modelos: el teléfono se genera aquí ya con solo dígitos (RN-11) y las
 * fechas se escriben como texto en la zona America/Bogota.
 *
 * Reparto: ~70 % de los socios con membresía vigente (vence entre hoy y +28
 * días), ~15 % con la última membresía vencida y ~15 % sin membresía. Cada
 * socio con membresía tiene hasta MONTHS_OF_HISTORY membresías mensuales
 * continuas (RN-02), cada una con su pago único (RN-04). Las asistencias solo
 * caen en días cubiertos por una membresía (RN-01), a lo sumo una por día
 * (RN-06) y nunca hoy, para que el check-in de hoy dé «Permitido» al medirlo.
 *
 * Es idempotente: si ya existen los socios de carga, no hace nada.
 */
class PerformanceSeeder extends Seeder
{
    /** Cantidad de socios de carga. Pública para poder reducirla en las pruebas. */
    public int $totalMembers = 5000;

    /** El socio i tiene el documento DOCUMENT_BASE + i + 1 (distinto del de demostración). */
    private const int DOCUMENT_BASE = 3000000000;

    /** Socios por bloque: mantiene acotada la memoria y el tamaño de cada INSERT. */
    private const int CHUNK_SIZE = 500;

    /** Filas por INSERT (MySQL admite 65.535 parámetros por sentencia). */
    private const int INSERT_BATCH = 1000;

    /** Días hacia atrás en los que se generan asistencias. */
    private const int HISTORY_DAYS = 180;

    /** Membresías consecutivas por socio con historial. */
    private const int MONTHS_OF_HISTORY = 6;

    /** Probabilidad (%) de asistir en un día cubierto por una membresía. */
    private const int ATTENDANCE_RATE = 15;

    private const array FIRST_NAMES = [
        'Juan',
        'María',
        'Carlos',
        'Luisa',
        'Ricardo',
        'Valentina',
        'Santiago',
        'Daniela',
        'Camilo',
        'Paula',
        'Felipe',
        'Natalia',
        'Sebastián',
        'Carolina',
        'David',
        'Juliana',
        'Mateo',
        'Sofía',
        'Jorge',
        'Lucía',
        'Diego',
        'Ángela',
        'Nicolás',
        'Alejandra',
        'Esteban',
        'Mariana',
        'Julián',
        'Catalina',
        'Óscar',
        'Isabela',
    ];

    private const array LAST_NAMES = [
        'Rodríguez',
        'Gómez',
        'Martínez',
        'López',
        'García',
        'Hernández',
        'Ramírez',
        'Torres',
        'Díaz',
        'Vargas',
        'Castro',
        'Moreno',
        'Rojas',
        'Jiménez',
        'Ortiz',
        'Gutiérrez',
        'Mendoza',
        'Cárdenas',
        'Ruiz',
        'Herrera',
        'Medina',
        'Aguilar',
        'Parra',
        'Salazar',
        'Quintero',
        'Villegas',
        'Restrepo',
        'Cortés',
        'Arias',
        'Bedoya',
    ];

    private Randomizer $random;

    private Plan $plan;

    private int $adminId;

    /** Marca de tiempo de created_at y updated_at de todo lo que se inserta. */
    private string $now;

    /** @var array<int, string> Caché de fechas (Y-m-d) por desplazamiento en días desde hoy. */
    private array $dates = [];

    private int $membershipCount = 0;

    private int $attendanceCount = 0;

    public function run(): void
    {
        $firstDocument = (string) (self::DOCUMENT_BASE + 1);
        $lastDocument = (string) (self::DOCUMENT_BASE + $this->totalMembers);

        if (DB::table('members')->whereBetween('document_number', [$firstDocument, $lastDocument])->exists()) {
            $this->command?->warn('Los socios de carga ya existen: no se genera nada. Usa «php artisan migrate:fresh --seed» para empezar de cero.');

            return;
        }

        $this->adminId = (int) User::query()->where('email', 'admin@memberfit.test')->firstOrFail()->id;
        $this->plan = Plan::query()->where('name', 'Mensual')->first()
            ?? Plan::factory()->create([
                'name' => 'Mensual',
                'description' => 'Acceso ilimitado durante 30 días.',
                'duration_days' => 30,
                'price' => 80000,
            ]);
        $this->random = new Randomizer(new Mt19937(20261209));
        $this->now = now()->toDateTimeString();

        $startedAt = hrtime(true);

        for ($from = 0; $from < $this->totalMembers; $from += self::CHUNK_SIZE) {
            $count = min(self::CHUNK_SIZE, $this->totalMembers - $from);

            DB::transaction(fn () => $this->seedChunk($from, $count));
        }

        $this->command?->info(sprintf(
            'Datos de carga creados: %d socios, %d membresías y pagos, %d asistencias (%.1f s).',
            $this->totalMembers,
            $this->membershipCount,
            $this->attendanceCount,
            (hrtime(true) - $startedAt) / 1e9,
        ));
    }

    /**
     * Inserta un bloque de socios con sus membresías, pagos y asistencias.
     */
    private function seedChunk(int $from, int $count): void
    {
        $memberRows = [];

        for ($i = $from; $i < $from + $count; $i++) {
            $memberRows[] = [
                'document_type' => DocumentType::CC->value,
                'document_number' => (string) (self::DOCUMENT_BASE + $i + 1),
                'first_name' => self::FIRST_NAMES[$this->random->getInt(0, count(self::FIRST_NAMES) - 1)],
                'last_name' => self::LAST_NAMES[$this->random->getInt(0, count(self::LAST_NAMES) - 1)]
                    .' '.self::LAST_NAMES[$this->random->getInt(0, count(self::LAST_NAMES) - 1)],
                'phone' => '3'.$this->random->getInt(100000000, 999999999),
                'created_at' => $this->now,
                'updated_at' => $this->now,
            ];
        }

        DB::table('members')->insert($memberRows);

        // Los ids se leen por documento: no se asume que sean consecutivos.
        $memberIds = DB::table('members')
            ->whereBetween('document_number', [
                (string) (self::DOCUMENT_BASE + $from + 1),
                (string) (self::DOCUMENT_BASE + $from + $count),
            ])
            ->pluck('id', 'document_number');

        $duration = (int) $this->plan->duration_days;
        $coveredDays = self::MONTHS_OF_HISTORY * $duration;

        $membershipRows = [];
        $attendanceRows = [];
        $membersWithMembership = [];

        for ($i = $from; $i < $from + $count; $i++) {
            $end = $this->pickEndOffset();

            if ($end === null) {
                continue;
            }

            $memberId = (int) $memberIds[self::DOCUMENT_BASE + $i + 1];
            $membersWithMembership[] = $memberId;

            // Membresías consecutivas hacia atrás; la vigencia es inclusiva (RN-02).
            for ($month = 0; $month < self::MONTHS_OF_HISTORY; $month++) {
                $endsOn = $end - $month * $duration;

                $membershipRows[] = [
                    'member_id' => $memberId,
                    'plan_id' => $this->plan->id,
                    'created_by' => $this->adminId,
                    'starts_on' => $this->dateFor($endsOn - $duration + 1),
                    'ends_on' => $this->dateFor($endsOn),
                    'created_at' => $this->now,
                    'updated_at' => $this->now,
                ];
            }

            // Solo hay asistencias en días cubiertos (RN-01) y anteriores a hoy.
            $firstDay = max(-self::HISTORY_DAYS, $end - $coveredDays + 1);
            $lastDay = min(-1, $end);

            for ($day = $firstDay; $day <= $lastDay; $day++) {
                if ($this->random->getInt(1, 100) > self::ATTENDANCE_RATE) {
                    continue;
                }

                $checkedInAt = sprintf(
                    '%s %02d:%02d:00',
                    $this->dateFor($day),
                    $this->random->getInt(5, 20),
                    $this->random->getInt(0, 59),
                );

                $attendanceRows[] = [
                    'member_id' => $memberId,
                    'checked_in_by' => $this->adminId,
                    'attended_on' => $this->dateFor($day),
                    'checked_in_at' => $checkedInAt,
                    'created_at' => $checkedInAt,
                    'updated_at' => $checkedInAt,
                ];
            }
        }

        $this->insertInBatches('memberships', $membershipRows);

        // Un pago por membresía (RN-04), registrado el día de inicio.
        $paymentRows = [];
        $methods = PaymentMethod::cases();

        $memberships = DB::table('memberships')
            ->whereIn('member_id', $membersWithMembership)
            ->orderBy('id')
            ->get(['id', 'starts_on']);

        foreach ($memberships as $membership) {
            $paidAt = sprintf(
                '%s %02d:%02d:00',
                $membership->starts_on,
                $this->random->getInt(8, 19),
                $this->random->getInt(0, 59),
            );

            $paymentRows[] = [
                'membership_id' => $membership->id,
                'amount' => (string) $this->plan->price,
                'method' => $methods[$this->random->getInt(0, count($methods) - 1)]->value,
                'paid_at' => $paidAt,
                'created_at' => $paidAt,
                'updated_at' => $paidAt,
            ];
        }

        $this->insertInBatches('payments', $paymentRows);
        $this->insertInBatches('attendances', $attendanceRows);

        $this->membershipCount += count($membershipRows);
        $this->attendanceCount += count($attendanceRows);
    }

    /**
     * Desplazamiento (en días desde hoy) del vencimiento de la última
     * membresía de un socio, o null si el socio no tiene membresías.
     */
    private function pickEndOffset(): ?int
    {
        $roll = $this->random->getInt(1, 100);

        return match (true) {
            $roll <= 70 => $this->random->getInt(0, 28),
            $roll <= 85 => -$this->random->getInt(1, 60),
            default => null,
        };
    }

    /**
     * Fecha (Y-m-d, America/Bogota) a $offset días de hoy. Se guarda en caché
     * porque se pide cientos de miles de veces.
     */
    private function dateFor(int $offset): string
    {
        return $this->dates[$offset] ??= today()->addDays($offset)->toDateString();
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function insertInBatches(string $table, array $rows): void
    {
        foreach (array_chunk($rows, self::INSERT_BATCH) as $batch) {
            DB::table($table)->insert($batch);
        }
    }
}
