<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\PaymentMethod;
use App\Models\Attendance;
use App\Models\Member;
use App\Models\Membership;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\User;
use Carbon\CarbonInterface;
use Database\Factories\MembershipFactory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Datos de demostración ficticios (RNF-10).
 *
 * Crea 1 recepcionista, 2 entrenadores, 3 planes y 30 socios repartidos en los
 * cuatro estados de RN-05, con membresías, pagos y asistencias de los últimos
 * 60 días. Todas las fechas son relativas a hoy (America/Bogota), así que los
 * estados se ven bien sin importar cuándo se ejecute.
 *
 * NO usa la Action RenewMembership: esta calcula las fechas desde hoy (RN-02) y
 * no permite crear historial pasado. Aquí se usan las factories con fechas
 * explícitas, respetando de todos modos la continuidad entre membresías.
 *
 * Cómo ampliarlo: añade un elemento a scenarios(). Cada escenario describe a un
 * socio; las claves están explicadas en DEFAULT_SCENARIO.
 *
 * Los datos de colas, correo y 2FA no se tocan: los usuarios de demostración
 * nacen con el 2FA activo (UserFactory), igual que un usuario real (RF-04).
 */
class DemoSeeder extends Seeder
{
    /** Días de asistencias que se generan hacia atrás, contando hoy. */
    private const int HISTORY_DAYS = 60;

    /** Base de los documentos ficticios: el socio i tiene 1020300100 + i + 1. */
    private const int DOCUMENT_BASE = 1020300100;

    /**
     * Probabilidad (%) de que un socio asista en un día con membresía vigente.
     * Se asigna por turnos para que unos socios sean más constantes que otros.
     */
    private const array ATTENDANCE_RATES = [70, 50, 35, 60, 45];

    /**
     * Valores por defecto de un escenario:
     * - end: días desde hoy hasta el vencimiento de la última membresía no
     *   anulada (negativo = ya venció; null = sin membresías vigentes);
     * - plan: plan de esa última membresía (monthly, quarterly o annual);
     * - history: membresías mensuales anteriores y continuas (RN-02);
     * - cancelled_start: inicio (en días desde hoy) de una membresía mensual
     *   anulada; no cuenta para el estado ni para los ingresos (RN-08);
     * - attended_days: asistencias explícitas, en días atrás (para mostrar que
     *   las asistencias se conservan al anular una membresía, RN-08).
     */
    private const array DEFAULT_SCENARIO = [
        'end' => null,
        'plan' => 'monthly',
        'history' => 0,
        'cancelled_start' => null,
        'attended_days' => [],
    ];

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

    public function run(): void
    {
        if (Member::withTrashed()->exists()) {
            $this->command?->warn('Ya hay socios registrados: no se generan datos de demostración. Usa «php artisan migrate:fresh --seed» para empezar de cero.');

            return;
        }

        $admin = User::query()->where('email', 'admin@memberfit.test')->firstOrFail();
        $this->random = new Randomizer(new Mt19937(20261208));

        DB::transaction(function () use ($admin): void {
            $receptionist = User::factory()->receptionist()->create([
                'name' => 'Camila Rojas',
                'email' => 'recepcion@memberfit.test',
            ]);

            $trainers = [
                User::factory()->trainer()->create([
                    'name' => 'Andrés Gómez',
                    'email' => 'entrenador1@memberfit.test',
                ]),
                User::factory()->trainer()->create([
                    'name' => 'Laura Pineda',
                    'email' => 'entrenador2@memberfit.test',
                ]),
            ];

            $plans = $this->createPlans();

            foreach ($this->scenarios() as $index => $scenario) {
                $this->createMember($index, $scenario + self::DEFAULT_SCENARIO, $plans, $admin, $receptionist, $trainers);
            }
        });

        $this->command?->info(sprintf(
            'Datos de demostración creados: %d socios, %d membresías y %d asistencias.',
            Member::query()->count(),
            Membership::query()->count(),
            Attendance::query()->count(),
        ));
    }

    /**
     * Un escenario por socio. El orden define el documento y el entrenador.
     *
     * @return list<array<string, mixed>>
     */
    private function scenarios(): array
    {
        return [
            // Vigente: vence después de hoy + N (RN-05).
            ['end' => 8, 'history' => 2],
            ['end' => 12, 'history' => 1],
            ['end' => 15],
            ['end' => 19, 'history' => 2],
            ['end' => 23, 'history' => 1],
            ['end' => 28],
            // Renovación anticipada: la nueva membresía empieza en 6 días y hoy figura como «Próxima» (RN-02).
            ['end' => 35, 'history' => 1],
            ['end' => 40, 'plan' => 'quarterly', 'history' => 1],
            ['end' => 55, 'plan' => 'quarterly'],
            ['end' => 70, 'plan' => 'quarterly', 'history' => 2],
            ['end' => 85, 'plan' => 'quarterly', 'history' => 1],
            ['end' => 120, 'plan' => 'annual'],
            ['end' => 200, 'plan' => 'annual'],
            ['end' => 300, 'plan' => 'annual'],

            // Por vencer: vence entre hoy y hoy + N, ambos inclusive (RN-05, RN-07).
            ['end' => 0, 'history' => 2],
            ['end' => 2, 'history' => 1],
            ['end' => 4],
            ['end' => 6, 'history' => 1],
            ['end' => 7, 'plan' => 'quarterly'],

            // Vencida: la última membresía no anulada venció antes de hoy.
            ['end' => -3, 'history' => 2],
            ['end' => -12, 'history' => 1],
            // La membresía anulada habría cubierto hasta dentro de 10 días, pero no cuenta (RN-08).
            ['end' => -20, 'history' => 1, 'cancelled_start' => -19],
            ['end' => -35, 'plan' => 'quarterly'],
            ['end' => -50],
            ['end' => -75, 'history' => 1],

            // Sin membresía: nunca tuvo una, o solo tiene una anulada.
            [],
            [],
            [],
            // Ingresó tres veces antes de que anularan su única membresía: las asistencias se conservan (RN-08).
            ['cancelled_start' => -10, 'attended_days' => [9, 8, 6]],
            ['cancelled_start' => -40],
        ];
    }

    /**
     * Tres planes en COP (RN-12). El precio se copia al pago, así que cambiarlo
     * después no altera los pagos ya creados (RN-03).
     *
     * @return array<string, Plan>
     */
    private function createPlans(): array
    {
        $definitions = [
            'monthly' => ['Mensual', 'Acceso ilimitado durante 30 días.', 30, 80000],
            'quarterly' => ['Trimestral', 'Acceso ilimitado durante 90 días.', 90, 210000],
            'annual' => ['Anual', 'Acceso ilimitado durante 365 días.', 365, 720000],
        ];

        $plans = [];

        foreach ($definitions as $key => [$name, $description, $days, $price]) {
            $plans[$key] = Plan::factory()->create([
                'name' => $name,
                'description' => $description,
                'duration_days' => $days,
                'price' => $price,
            ]);
        }

        return $plans;
    }

    /**
     * Crea un socio con sus membresías, pagos y asistencias.
     *
     * @param  array{end: int|null, plan: string, history: int, cancelled_start: int|null, attended_days: list<int>}  $scenario
     * @param  array<string, Plan>  $plans
     * @param  list<User>  $trainers
     */
    private function createMember(
        int $index,
        array $scenario,
        array $plans,
        User $admin,
        User $receptionist,
        array $trainers,
    ): void {
        $firstName = self::FIRST_NAMES[$index % count(self::FIRST_NAMES)];
        $surnames = [
            self::LAST_NAMES[($index * 7) % count(self::LAST_NAMES)],
            self::LAST_NAMES[($index * 11 + 3) % count(self::LAST_NAMES)],
        ];

        $member = Member::factory()->create([
            'document_number' => (string) (self::DOCUMENT_BASE + $index + 1),
            'first_name' => $firstName,
            'last_name' => implode(' ', $surnames),
            'phone' => '3'.$this->random->getInt(100000000, 999999999),
            'email' => $index % 2 === 0
                ? Str::slug("{$firstName} {$surnames[0]}", '.').'@example.com'
                : null,
            'birth_date' => today()->subYears(18 + ($index * 7) % 40)->subDays(($index * 37) % 300)->toDateString(),
            'emergency_contact_name' => $index % 2 === 0
                ? self::FIRST_NAMES[($index + 9) % count(self::FIRST_NAMES)].' '.$surnames[0]
                : null,
            'emergency_contact_phone' => $index % 2 === 0
                ? '3'.$this->random->getInt(100000000, 999999999)
                : null,
            'notes' => match ($index) {
                3 => 'Prefiere entrenar en las mañanas.',
                17 => 'Pide que le avisen antes de que venza la membresía.',
                default => null,
            },
            // Dos de cada tres socios tienen entrenador, repartidos entre los dos (RN-13).
            'trainer_id' => match ($index % 3) {
                0 => $trainers[0]->id,
                1 => $trainers[1]->id,
                default => null,
            },
        ]);

        $creator = $index % 2 === 0 ? $receptionist : $admin;

        // Vigencias de las membresías NO anuladas: solo en ellas hay asistencias (RN-01).
        $windows = [];

        if ($scenario['end'] !== null) {
            $plan = $plans[$scenario['plan']];
            $endsOn = today()->addDays($scenario['end']);
            $startsOn = $endsOn->copy()->subDays((int) $plan->duration_days - 1);

            $this->createMembership($member, $plan, $startsOn, $creator);
            $windows[] = [$startsOn, $endsOn];

            // Historial: membresías mensuales anteriores y continuas (RN-02).
            $monthly = $plans['monthly'];

            for ($i = 0; $i < $scenario['history']; $i++) {
                $endsOn = $startsOn->copy()->subDay();
                $startsOn = $endsOn->copy()->subDays((int) $monthly->duration_days - 1);

                $this->createMembership($member, $monthly, $startsOn, $creator);
                $windows[] = [$startsOn, $endsOn];
            }
        }

        if ($scenario['cancelled_start'] !== null) {
            $this->createMembership(
                $member,
                $plans['monthly'],
                today()->addDays($scenario['cancelled_start']),
                $creator,
                cancelled: true,
            );
        }

        $this->createAttendances(
            $member,
            $windows,
            $scenario['attended_days'],
            $receptionist,
            self::ATTENDANCE_RATES[$index % count(self::ATTENDANCE_RATES)],
        );
    }

    /**
     * Crea una membresía y su pago único (RN-04). La vigencia es inclusiva:
     * termina starts_on + duración - 1 día (RN-02).
     */
    private function createMembership(
        Member $member,
        Plan $plan,
        CarbonInterface $startsOn,
        User $creator,
        bool $cancelled = false,
    ): void {
        $endsOn = $startsOn->copy()->addDays((int) $plan->duration_days - 1);

        $membership = Membership::factory()
            ->when($cancelled, fn (MembershipFactory $factory) => $factory->cancelled('Registrada por error'))
            ->create([
                'member_id' => $member->id,
                'plan_id' => $plan->id,
                'created_by' => $creator->id,
                'starts_on' => $startsOn->toDateString(),
                'ends_on' => $endsOn->toDateString(),
            ]);

        // El pago se registra el día de inicio; si ese día es futuro (renovación anticipada), se registra ahora.
        $paidAt = $startsOn->copy()->setTime($this->random->getInt(8, 19), $this->random->getInt(0, 59));

        if ($paidAt->isFuture()) {
            $paidAt = now();
        }

        $methods = PaymentMethod::cases();

        Payment::factory()->create([
            'membership_id' => $membership->id,
            'amount' => $plan->price,
            'method' => $methods[$this->random->getInt(0, count($methods) - 1)],
            'paid_at' => $paidAt,
            'created_at' => $paidAt,
            'updated_at' => $paidAt,
        ]);
    }

    /**
     * Genera las asistencias de los últimos HISTORY_DAYS días, solo en días
     * cubiertos por una membresía no anulada (RN-01), a lo sumo una por día
     * (RN-06). Los domingos la probabilidad se reduce a la mitad.
     *
     * @param  list<array{0: CarbonInterface, 1: CarbonInterface}>  $windows
     * @param  list<int>  $extraDaysAgo
     */
    private function createAttendances(
        Member $member,
        array $windows,
        array $extraDaysAgo,
        User $receptionist,
        int $rate,
    ): void {
        $days = [];

        for ($daysAgo = self::HISTORY_DAYS - 1; $daysAgo >= 0; $daysAgo--) {
            $day = today()->subDays($daysAgo);
            $covered = collect($windows)->contains(
                fn (array $window): bool => $day->between($window[0], $window[1]),
            );

            if ($covered && $this->random->getInt(1, 100) <= ($day->isSunday() ? intdiv($rate, 2) : $rate)) {
                $days[] = $day;
            }
        }

        foreach ($extraDaysAgo as $daysAgo) {
            $days[] = today()->subDays($daysAgo);
        }

        foreach ($days as $day) {
            $checkedInAt = $day->copy()->setTime($this->random->getInt(5, 20), $this->random->getInt(0, 59));

            // Hoy solo se registran ingresos que ya "ocurrieron".
            if ($checkedInAt->isFuture()) {
                continue;
            }

            Attendance::factory()->create([
                'member_id' => $member->id,
                'checked_in_by' => $receptionist->id,
                'attended_on' => $day->toDateString(),
                'checked_in_at' => $checkedInAt,
                'created_at' => $checkedInAt,
                'updated_at' => $checkedInAt,
            ]);
        }
    }
}
