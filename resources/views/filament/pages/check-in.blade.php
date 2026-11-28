@php
    use App\Enums\CheckInOutcome;

    // Clases completas escritas a mano para que Tailwind las detecte al compilar el tema.
    $palette = [
        'success' =>
            'bg-green-50 text-green-900 ring-green-600/30 dark:bg-green-500/10 dark:text-green-100 dark:ring-green-400/30',
        'info' =>
            'bg-blue-50 text-blue-900 ring-blue-600/30 dark:bg-blue-500/10 dark:text-blue-100 dark:ring-blue-400/30',
        'danger' => 'bg-red-50 text-red-900 ring-red-600/30 dark:bg-red-500/10 dark:text-red-100 dark:ring-red-400/30',
    ];
@endphp

<x-filament-panels::page>
    {{-- Al terminar cada intento se vuelve a enfocar el campo para el siguiente socio. --}}
    <div class="mx-auto w-full max-w-3xl space-y-6" x-data
        x-on:check-in-feedback.window="$nextTick(() => $refs.search.focus())">
        <form wire:submit="submit" class="flex gap-3">
            <label for="check-in-search" class="sr-only">Buscar socio por documento, nombre o teléfono</label>
            <input id="check-in-search" x-ref="search" x-init="$nextTick(() => $el.focus())" type="text" wire:model="search" autofocus
                autocomplete="off" placeholder="Documento, nombre o teléfono"
                class="block w-full rounded-lg border border-gray-300 bg-white px-4 py-3 text-lg text-gray-950 focus:border-blue-600 focus:outline-hidden focus:ring-2 focus:ring-blue-600 dark:border-white/10 dark:bg-white/5 dark:text-white" />
            <x-filament::button type="submit" size="lg">
                Validar
            </x-filament::button>
        </form>

        {{-- Resultado inequívoco: icono, texto y color (RNF-05). --}}
        @if ($feedback !== null)
            @php($outcome = CheckInOutcome::from($feedback['outcome']))

            <div role="status" aria-live="polite"
                class="flex items-start gap-4 rounded-xl p-6 ring-1 ring-inset {{ $palette[$outcome->getColor()] }}">
                <x-filament::icon :icon="$outcome->getIcon()" class="size-12 shrink-0" />

                <div class="space-y-1">
                    <p class="text-3xl font-bold">{{ $outcome->getLabel() }}</p>

                    @if (filled($feedback['member']))
                        <p class="text-xl font-semibold">{{ $feedback['member'] }}</p>
                    @endif

                    @foreach ($feedback['lines'] as $line)
                        <p class="text-base">{{ $line }}</p>
                    @endforeach

                    @if (filled($feedback['warning']))
                        <p class="flex items-center gap-2 text-base font-semibold text-amber-800 dark:text-amber-300">
                            <x-filament::icon icon="heroicon-m-exclamation-triangle" class="size-5 shrink-0" />
                            {{ $feedback['warning'] }}
                        </p>
                    @endif
                </div>
            </div>
        @endif

        {{-- Varios socios posibles: se elige uno (RF-16). --}}
        @if ($this->candidates->isNotEmpty())
            <section class="space-y-3">
                <h2 class="text-lg font-semibold text-gray-950 dark:text-white">Seleccione al socio</h2>

                <ul
                    class="divide-y divide-gray-200 rounded-xl bg-white ring-1 ring-gray-950/5 dark:divide-white/10 dark:bg-gray-900 dark:ring-white/10">
                    @foreach ($this->candidates as $candidate)
                        <li wire:key="candidate-{{ $candidate->id }}">
                            <button type="button" wire:click="select({{ $candidate->id }})"
                                class="flex w-full items-center justify-between gap-4 px-4 py-3 text-left hover:bg-gray-50 focus:bg-gray-50 focus:outline-hidden dark:hover:bg-white/5 dark:focus:bg-white/5">
                                <span
                                    class="font-medium text-gray-950 dark:text-white">{{ $candidate->full_name }}</span>
                                <span class="text-sm text-gray-600 dark:text-gray-400">
                                    {{ $candidate->document_type->value }} {{ $candidate->document_number }} ·
                                    {{ $candidate->phone }}
                                </span>
                            </button>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        {{-- Últimas 10 asistencias del día (RF-18). --}}
        <section class="space-y-3">
            <h2 class="text-lg font-semibold text-gray-950 dark:text-white">Últimas asistencias de hoy</h2>

            @if ($this->recentAttendances->isEmpty())
                <p class="text-sm text-gray-600 dark:text-gray-400">Aún no hay asistencias registradas hoy.</p>
            @else
                <ul
                    class="divide-y divide-gray-200 rounded-xl bg-white ring-1 ring-gray-950/5 dark:divide-white/10 dark:bg-gray-900 dark:ring-white/10">
                    @foreach ($this->recentAttendances as $attendance)
                        <li wire:key="attendance-{{ $attendance->id }}"
                            class="flex items-center justify-between gap-4 px-4 py-3">
                            <span
                                class="font-medium text-gray-950 dark:text-white">{{ $attendance->member?->full_name }}</span>
                            <span
                                class="text-sm tabular-nums text-gray-600 dark:text-gray-400">{{ $attendance->checked_in_at->format('H:i') }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>
</x-filament-panels::page>
