<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\DocumentType;
use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Demostración ampliada: 500 socios ficticios con membresías, pagos y
 * asistencias, para que listados, panel y reportes se vean poblados.
 *
 * NO corre con «db:seed» a secas: se ejecuta a mano con
 * «php artisan db:seed --class=PopulatedDemoSeeder», después de
 * «php artisan migrate:fresh --seed» (necesita al administrador inicial y,
 * si existen, usa los planes y los entrenadores del DemoSeeder).
 *
 * Inserta con DB::table()->insert(), que omite los eventos y mutadores de los
 * modelos: el teléfono se genera ya con solo dígitos (RN-11) y las fechas se
 * escriben como texto en la zona America/Bogota.
 *
 * Reparto de estados (RN-05): ~60 % Vigente, ~15 % Por vencer, ~15 % Vencida y
 * ~10 % Sin membresía. Cada socio con membresía tiene la vigente (o la última
 * vencida) y hasta MAX_PREVIOUS_MEMBERSHIPS anteriores, todas continuas
 * (RN-02), cada una con su pago único (RN-04). Las asistencias caen solo en
 * días cubiertos por una membresía (RN-01), a lo sumo una por día (RN-06) y
 * nunca hoy, para que el check-in de hoy dé «Permitido» al probarlo.
 *
 * Los tres primeros socios tienen un estado fijo para poder probar el check-in:
 * 3100000001 Vigente, 3100000002 Vencida y 3100000003 Sin membresía.
 *
 * No genera membresías anuladas (eso lo cubre el DemoSeeder). Es idempotente:
 * si ya existen estos socios, no hace nada.
 */
class PopulatedDemoSeeder extends Seeder
{
    /** Cantidad de socios. Pública para poder reducirla en las pruebas. */
    public int $totalMembers = 500;

    /** El socio i tiene el documento DOCUMENT_BASE + i + 1 (distinto del de demostración y del de carga). */
    private const int DOCUMENT_BASE = 3100000000;

    /** Filas por INSERT (MySQL admite 65.535 parámetros por sentencia). */
    private const int INSERT_BATCH = 1000;

    /** Días hacia atrás en los que se generan asistencias. */
    private const int HISTORY_DAYS = 120;

    /** Membresías anteriores (continuas) que se añaden a la principal, de 0 a este valor. */
    private const int MAX_PREVIOUS_MEMBERSHIPS = 3;

    /** Tirada fija (1 a 100) de los primeros socios: 30 = Vigente, 85 = Vencida, 100 = Sin membresía. */
    private const array FIXED_ROLLS = [0 => 30, 1 => 85, 2 => 100];

    /** Peso de cada plan al elegirlo, por nombre; los demás planes pesan 1. */
    private const array PLAN_WEIGHTS = ['Mensual' => 6, 'Trimestral' => 3, 'Anual' => 1];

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

    /** @var list<Plan> Planes repetidos según su peso: elegir uno al azar los pondera. */
    private array $planPool = [];

    /** @var array<int, string> Precio de cada plan, por id. */
    private array $priceByPlan = [];

    /** @var list<int> Administrador y recepcionistas activos: quienes registran membresías y asistencias. */
    private array $staffIds = [];

    /** @var list<int> Entrenadores activos, para asignar a una parte de los socios. */
    private array $trainerIds = [];

    /** Marca de tiempo de created_at y updated_at de los socios y las membresías. */
    private string $now;

    /** @var array<int, string> Caché de fechas (Y-m-d) por desplazamiento en días desde hoy. */
    private array $dates = [];

    public function run(): void
    {
        $firstDocument = (string) (self::DOCUMENT_BASE + 1);
        $lastDocument = (string) (self::DOCUMENT_BASE + $this->totalMembers);

        if (DB::table('members')->whereBetween('document_number', [$firstDocument, $lastDocument])->exists()) {
            $this->command?->warn('Los socios de la demostración ampliada ya existen: no se genera nada. Usa «php artisan migrate:fresh --seed» para empezar de cero.');

            return;
        }

        // Falla con un mensaje claro si falta el administrador inicial.
        User::query()->where('email', 'admin@memberfit.test')->firstOrFail();

        $this->loadPlans();
        $this->staffIds = User::query()
            ->whereIn('role', [Role::Admin->value, Role::Receptionist->value])
            ->where('is_active', true)
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();
        $this->trainerIds = User::query()
            ->where('role', Role::Trainer->value)
            ->where('is_active', true)
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        $this->random = new Randomizer(new Mt19937(20261210));
        $this->now = now()->toDateTimeString();

        $startedAt = hrtime(true);

        $counts = DB::transaction(fn (): array => $this->seedMembers());

        $this->command?->info(sprintf(
            'Demostración ampliada creada: %d socios, %d membresías y pagos, %d asistencias (%.1f s).',
            $this->totalMembers,
            $counts['memberships'],
            $counts['attendances'],
            (hrtime(true) - $startedAt) / 1e9,
        ));
    }

    /**
     * Carga los planes activos (o crea el Mensual si no hay ninguno) y arma
     * el conjunto ponderado del que se elige el plan de cada membresía.
     */
    private function loadPlans(): void
    {
        /** @var Collection<int, Plan> $plans */
        $plans = Plan::query()->where('is_active', true)->get();

        if ($plans->isEmpty()) {
            $plans = collect([Plan::factory()->create([
                'name' => 'Mensual',
                'description' => 'Acceso ilimitado durante 30 días.',
                'duration_days' => 30,
                'price' => 80000,
            ])]);
        }

        foreach ($plans as $plan) {
            $this->priceByPlan[(int) $plan->id] = (string) $plan->price;

            for ($i = 0; $i < (self::PLAN_WEIGHTS[$plan->name] ?? 1); $i++) {
                $this->planPool[] = $plan;
            }
        }
    }

    /**
     * Inserta los socios con sus membresías, pagos y asistencias.
     *
     * @return array{memberships: int, attendances: int}
     */
    private function seedMembers(): array
    {
        $memberRows = [];
        $chains = [];

        for ($i = 0; $i < $this->totalMembers; $i++) {
            $first = self::FIRST_NAMES[$this->random->getInt(0, count(self::FIRST_NAMES) - 1)];
            $lastA = self::LAST_NAMES[$this->random->getInt(0, count(self::LAST_NAMES) - 1)];
            $lastB = self::LAST_NAMES[$this->random->getInt(0, count(self::LAST_NAMES) - 1)];
            $hasContacts = $this->random->getInt(1, 100) <= 50;
            $trainerId = $this->trainerIds !== [] && $this->random->getInt(1, 100) <= 50
                ? $this->trainerIds[$this->random->getInt(0, count($this->trainerIds) - 1)]
                : null;

            // Todas las filas llevan las mismas columnas: lo exige el INSERT masivo.
            $memberRows[] = [
                'document_type' => DocumentType::CC->value,
                'document_number' => (string) (self::DOCUMENT_BASE + $i + 1),
                'first_name' => $first,
                'last_name' => $lastA.' '.$lastB,
                'phone' => '3'.$this->random->getInt(100000000, 999999999),
                'email' => $hasContacts ? Str::slug("{$first} {$lastA}", '.').($i + 1).'@example.test' : null,
                'birth_date' => today()
                    ->subYears($this->random->getInt(18, 60))
                    ->subDays($this->random->getInt(0, 364))
                    ->toDateString(),
                'emergency_contact_name' => $hasContacts
                    ? self::FIRST_NAMES[$this->random->getInt(0, count(self::FIRST_NAMES) - 1)].' '.$lastA
                    : null,
                'emergency_contact_phone' => $hasContacts ? '3'.$this->random->getInt(100000000, 999999999) : null,
                'trainer_id' => $trainerId,
                'created_at' => $this->now,
                'updated_at' => $this->now,
            ];

            $roll = self::FIXED_ROLLS[$i] ?? $this->random->getInt(1, 100);
            $chains[$i] = $this->buildChain($roll);
        }

        $this->insertInBatches('members', $memberRows);

        // Los ids se leen por documento: no se asume que sean consecutivos.
        $memberIds = DB::table('members')
            ->whereBetween('document_number', [
                (string) (self::DOCUMENT_BASE + 1),
                (string) (self::DOCUMENT_BASE + $this->totalMembers),
            ])
            ->pluck('id', 'document_number');

        $membershipRows = [];
        $attendanceRows = [];
        $membersWithMembership = [];

        foreach ($chains as $i => $chain) {
            if ($chain === []) {
                continue;
            }

            $memberId = (int) $memberIds[self::DOCUMENT_BASE + $i + 1];
            $membersWithMembership[] = $memberId;

            // La cadena viene de la más reciente a la más antigua: se inserta en orden cronológico.
            foreach (array_reverse($chain) as $item) {
                $membershipRows[] = [
                    'member_id' => $memberId,
                    'plan_id' => $item['plan']->id,
                    'created_by' => $this->randomStaffId(),
                    'starts_on' => $this->dateFor($item['start']),
                    'ends_on' => $this->dateFor($item['end']),
                    'created_at' => $this->now,
                    'updated_at' => $this->now,
                ];
            }

            // Solo hay asistencias en días cubiertos (RN-01) y anteriores a hoy.
            // Cada socio tiene su propia frecuencia: unos van mucho y otros poco.
            $attendanceRate = $this->random->getInt(8, 50);
            $firstDay = max(-self::HISTORY_DAYS, $chain[array_key_last($chain)]['start']);
            $lastDay = min(-1, $chain[0]['end']);

            for ($day = $firstDay; $day <= $lastDay; $day++) {
                if ($this->random->getInt(1, 100) > $attendanceRate) {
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
                    'checked_in_by' => $this->randomStaffId(),
                    'attended_on' => $this->dateFor($day),
                    'checked_in_at' => $checkedInAt,
                    'created_at' => $checkedInAt,
                    'updated_at' => $checkedInAt,
                ];
            }
        }

        $this->insertInBatches('memberships', $membershipRows);

        // Un pago por membresía (RN-04), registrado el día de inicio.
        $methods = PaymentMethod::cases();
        $paymentRows = [];

        $memberships = DB::table('memberships')
            ->whereIn('member_id', $membersWithMembership)
            ->orderBy('id')
            ->get(['id', 'plan_id', 'starts_on']);

        foreach ($memberships as $membership) {
            $paidAt = sprintf(
                '%s %02d:%02d:00',
                $membership->starts_on,
                $this->random->getInt(8, 19),
                $this->random->getInt(0, 59),
            );

            $paymentRows[] = [
                'membership_id' => $membership->id,
                'amount' => $this->priceByPlan[(int) $membership->plan_id],
                'method' => $methods[$this->random->getInt(0, count($methods) - 1)]->value,
                'paid_at' => $paidAt,
                'created_at' => $paidAt,
                'updated_at' => $paidAt,
            ];
        }

        $this->insertInBatches('payments', $paymentRows);
        $this->insertInBatches('attendances', $attendanceRows);

        return ['memberships' => count($membershipRows), 'attendances' => count($attendanceRows)];
    }

    /**
     * Membresías continuas de un socio, de la más reciente a la más antigua
     * (cada elemento: plan, inicio y fin como días desde hoy). Vacío si el
     * socio no tiene membresías.
     *
     * La más reciente se elige según la tirada (1 a 100): hasta 60 Vigente,
     * hasta 75 Por vencer, hasta 90 Vencida y el resto Sin membresía. En los
     * dos primeros casos empezó a más tardar ayer, así que cubre hoy y no hay
     * membresías futuras ni pagos con fecha futura.
     *
     * @return list<array{plan: Plan, start: int, end: int}>
     */
    private function buildChain(int $roll): array
    {
        if ($roll > 90) {
            return [];
        }

        $alertDays = (int) config('memberfit.expiry_alert_days');
        $plan = $this->pickPlan();
        $maxEnd = max(0, (int) $plan->duration_days - 2);

        $end = match (true) {
            // Vence después de hoy + N (RN-05).
            $roll <= 60 => $this->random->getInt(min($alertDays + 1, $maxEnd), $maxEnd),
            // Vence entre hoy y hoy + N.
            $roll <= 75 => $this->random->getInt(0, min($alertDays, $maxEnd)),
            // Venció hace entre 1 y 90 días.
            default => -$this->random->getInt(1, 90),
        };

        $chain = [];
        $previous = $this->random->getInt(0, self::MAX_PREVIOUS_MEMBERSHIPS);

        for ($k = 0; $k <= $previous; $k++) {
            if ($k > 0) {
                $plan = $this->pickPlan();
            }

            // Fechas inclusivas (RN-02): cada membresía empieza el día después de que venza la anterior.
            $start = $end - (int) $plan->duration_days + 1;
            $chain[] = ['plan' => $plan, 'start' => $start, 'end' => $end];
            $end = $start - 1;
        }

        return $chain;
    }

    private function pickPlan(): Plan
    {
        return $this->planPool[$this->random->getInt(0, count($this->planPool) - 1)];
    }

    private function randomStaffId(): int
    {
        return $this->staffIds[$this->random->getInt(0, count($this->staffIds) - 1)];
    }

    /**
     * Fecha (Y-m-d, America/Bogota) a $offset días de hoy. Se guarda en caché
     * porque se pide miles de veces.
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
