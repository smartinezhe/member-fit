<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Role;
use Carbon\CarbonInterface;
use Database\Factories\AttendanceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Asistencia de un socio: una por socio y día (RN-06).
 *
 * Solo se registra un ingreso permitido; los intentos denegados no se guardan
 * (RN-06, DP-05). La unicidad por socio y día la garantiza el índice único de
 * la base de datos. La crea la Action RegisterCheckIn (Día 6, Paso 2). Un
 * administrador puede eliminar una asistencia registrada por error (RF-19):
 * es una eliminación real, la tabla no tiene eliminación lógica.
 */
#[Fillable(['member_id', 'checked_in_by', 'attended_on', 'checked_in_at'])]
class Attendance extends Model
{
    /** @use HasFactory<AttendanceFactory> */
    use HasFactory;

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'attended_on' => 'date',
            'checked_in_at' => 'datetime',
        ];
    }

    /**
     * Acota la consulta a las asistencias que el usuario puede ver (RF-23).
     *
     * Administrador y recepcionista ven todas; el entrenador solo las de sus
     * socios asignados, incluso si el socio fue eliminado lógicamente después.
     * Es la contraparte en listas de AttendancePolicy::view().
     *
     * @param  Builder<Attendance>  $query
     */
    #[Scope]
    protected function visibleTo(Builder $query, User $user): void
    {
        if ($user->hasRole(Role::Trainer)) {
            $query->whereHas(
                'member',
                fn (Builder $member) => $member->withTrashed()->where('trainer_id', $user->id),
            );
        }
    }

    /**
     * Asistencias dentro de un rango de días, con extremos inclusivos (RN-10).
     * Un extremo nulo deja el rango abierto de ese lado. Es el equivalente de
     * Payment::paidBetween() y lo reutilizarán el listado y los reportes.
     *
     * @param  Builder<Attendance>  $query
     */
    #[Scope]
    protected function attendedBetween(Builder $query, ?CarbonInterface $from, ?CarbonInterface $until): void
    {
        if ($from !== null) {
            $query->where('attended_on', '>=', $from->toDateString());
        }

        if ($until !== null) {
            $query->where('attended_on', '<=', $until->toDateString());
        }
    }

    /**
     * Socio que ingresó. Incluye al socio eliminado lógicamente: la asistencia
     * es un registro histórico y debe seguir mostrando a quién pertenece (RN-11).
     *
     * @return BelongsTo<Member, $this>
     */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class)->withTrashed();
    }

    /**
     * Usuario que registró el ingreso.
     *
     * @return BelongsTo<User, $this>
     */
    public function checkedInBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_in_by');
    }
}
