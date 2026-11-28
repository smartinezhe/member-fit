<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Actions\FindMembersForCheckIn;
use App\Actions\RegisterCheckIn;
use App\Enums\CheckInOutcome;
use App\Models\Attendance;
use App\Models\Member;
use App\Models\User;
use App\Support\CheckInResult;
use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;

/**
 * Pantalla de check-in (RF-16, RF-17, RF-18).
 *
 * Solo configura la interfaz: la búsqueda vive en FindMembersForCheckIn y la
 * validación de vigencia y el registro en RegisterCheckIn (RN-01, RN-06).
 *
 * Flujo (RF-16): un documento exacto con un solo socio se valida directamente;
 * con un texto parcial, o con varios socios de igual número y distinto tipo
 * de documento, se muestra la lista para elegir (select()).
 *
 * El resultado se guarda aplanado en $feedback (solo cadenas y arreglos)
 * porque Livewire no conserva objetos propios entre peticiones.
 *
 * Solo entra quien tenga la habilidad create de AttendancePolicy
 * (administrador y recepcionista); el entrenador recibe 403.
 */
class CheckIn extends Page
{
    protected string $view = 'filament.pages.check-in';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-check-circle';

    protected static ?string $navigationLabel = 'Check-in';

    /** Texto de búsqueda. */
    public string $search = '';

    /**
     * Ids de los socios entre los que elegir.
     *
     * @var array<int, int>
     */
    public array $candidateIds = [];

    /**
     * Último resultado ya redactado para mostrar.
     *
     * @var array{outcome: string, member: ?string, lines: array<int, string>, warning: ?string}|null
     */
    public ?array $feedback = null;

    public static function canAccess(): bool
    {
        return Gate::allows('create', Attendance::class);
    }

    public function getTitle(): string|Htmlable
    {
        return 'Check-in';
    }

    /** Envío del campo de búsqueda (Enter o botón). */
    public function submit(): void
    {
        Gate::authorize('create', Attendance::class);

        $term = trim($this->search);

        $this->search = '';
        $this->candidateIds = [];
        $this->feedback = null;

        if ($term === '') {
            $this->dispatch('check-in-feedback');

            return;
        }

        $found = app(FindMembersForCheckIn::class)->handle($term);

        if ($found->members->isEmpty()) {
            $this->present(CheckInResult::notFound(), "No se encontró ningún socio con «{$term}».");

            return;
        }

        if ($found->shouldValidateDirectly()) {
            $this->checkIn($found->members->first());

            return;
        }

        $this->candidateIds = $found->members->pluck('id')->all();
        $this->dispatch('check-in-feedback');
    }

    /** Elección de un socio de la lista de coincidencias. */
    public function select(int $memberId): void
    {
        Gate::authorize('create', Attendance::class);

        $this->candidateIds = [];
        $this->feedback = null;

        $member = Member::query()->find($memberId);

        if ($member === null) {
            $this->present(CheckInResult::notFound());

            return;
        }

        $this->checkIn($member);
    }

    /**
     * Socios entre los que elegir.
     *
     * @return Collection<int, Member>
     */
    #[Computed]
    public function candidates(): Collection
    {
        if ($this->candidateIds === []) {
            return collect();
        }

        return Member::query()
            ->whereIn('id', $this->candidateIds)
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->get();
    }

    /**
     * Últimas 10 asistencias de hoy, la más reciente primero (RF-18).
     *
     * @return Collection<int, Attendance>
     */
    #[Computed]
    public function recentAttendances(): Collection
    {
        return Attendance::query()
            ->with(['member' => fn ($member) => $member->withTrashed()])
            ->where('attended_on', today()->toDateString())
            ->orderByDesc('checked_in_at')
            ->orderByDesc('id')
            ->limit(10)
            ->get();
    }

    private function checkIn(Member $member): void
    {
        $user = Auth::user();

        abort_unless($user instanceof User, 403);

        $this->present(app(RegisterCheckIn::class)->handle($member, $user));
    }

    /**
     * Redacta el resultado para la pantalla (RF-17) y lo deja en $feedback.
     *
     * Para «vencida desde» (RF-17) se muestra el día siguiente al último día
     * de vigencia, que es el primer día sin acceso.
     */
    private function present(CheckInResult $result, ?string $notFoundMessage = null): void
    {
        $lines = [];
        $warning = null;

        switch ($result->outcome) {
            case CheckInOutcome::Allowed:
            case CheckInOutcome::AlreadyCheckedIn:
                $time = $result->checkedInAt?->format('H:i');

                $lines[] = $result->outcome === CheckInOutcome::Allowed
                    ? "Ingreso registrado a las {$time}."
                    : "Ya había ingresado hoy a las {$time}. No se creó otro registro.";
                $lines[] = "Plan: {$result->membership?->plan?->name}";
                $lines[] = "Días restantes: {$result->daysRemaining}";
                $lines[] = "Vence: {$result->expiresOn?->format('d/m/Y')}";

                if ($result->isExpiringSoon) {
                    $warning = 'Atención: su membresía '.$this->daysPhrase((int) $result->daysRemaining).'.';
                }

                break;

            case CheckInOutcome::Expired:
                $since = $result->expiresOn?->copy()->addDay()->format('d/m/Y');
                $lines[] = "Membresía vencida desde {$since}.";

                break;

            case CheckInOutcome::NoMembership:
                $lines[] = 'El socio no tiene una membresía vigente.';

                break;

            case CheckInOutcome::NotFound:
                $lines[] = $notFoundMessage ?? 'Socio no encontrado.';

                break;
        }

        $this->feedback = [
            'outcome' => $result->outcome->value,
            'member' => $result->member?->full_name,
            'lines' => $lines,
            'warning' => $warning,
        ];

        $this->dispatch('check-in-feedback');
    }

    private function daysPhrase(int $days): string
    {
        return match (true) {
            $days === 0 => 'vence hoy',
            $days === 1 => 'vence mañana',
            default => "vence en {$days} días",
        };
    }
}
