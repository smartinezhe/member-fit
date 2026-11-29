<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Enums\MembershipStatus;
use App\Filament\Resources\Members\MemberResource;
use App\Models\Member;
use App\Models\Membership;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

/**
 * Socios por vencer (RF-20, RN-07).
 *
 * Lista a los socios cuya membresía más reciente vence entre hoy y hoy + N, con
 * el scope inStatus(ExpiringSoon) (que es la definición de RN-05 y RN-07),
 * ordenados por fecha de vencimiento. El entrenador ve solo los de sus socios
 * asignados (RF-23). Solo configura la interfaz.
 *
 * «Renovar» abre la ficha del socio, donde ya está «Registrar membresía» con su
 * formulario y sus reglas: no se duplica la acción. El botón solo lo ven quienes
 * pueden registrar membresías (administrador y recepcionista).
 */
class ExpiringMembers extends TableWidget
{
    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        return $table
            ->heading('Socios por vencer')
            ->query(function (): Builder {
                $query = Member::query()
                    ->inStatus(MembershipStatus::ExpiringSoon)
                    ->withLatestEndDate();

                $user = Auth::user();

                // Sin un usuario válido no se muestra ningún registro.
                if (! $user instanceof User) {
                    return $query->whereRaw('1 = 0');
                }

                return $query
                    ->visibleTo($user)
                    ->orderBy('latest_ends_on')
                    ->orderBy('first_name')
                    ->orderBy('last_name');
            })
            ->columns([
                TextColumn::make('full_name')
                    ->label('Socio'),
                TextColumn::make('phone')
                    ->label('Teléfono'),
                TextColumn::make('latest_ends_on')
                    ->label('Vence')
                    ->date('d/m/Y'),
            ])
            ->recordUrl(fn (Member $record): string => MemberResource::getUrl('view', ['record' => $record]))
            ->recordActions([
                Action::make('renew')
                    ->label('Renovar')
                    ->icon('heroicon-m-arrow-path')
                    ->url(fn (Member $record): string => MemberResource::getUrl('view', ['record' => $record]))
                    ->visible(fn (): bool => Gate::allows('create', Membership::class)),
            ])
            ->emptyStateHeading('No hay socios por vencer')
            ->defaultPaginationPageOption(25);
    }
}
