<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Member;
use Illuminate\Support\Collection;

/**
 * Resultado de la búsqueda de la pantalla de check-in (RF-16).
 */
final readonly class MemberSearchResult
{
    /**
     * @param  Collection<int, Member>  $members
     * @param  bool  $isExactDocument  El texto coincidió exactamente con un número de documento.
     */
    public function __construct(
        public Collection $members,
        public bool $isExactDocument,
    ) {}

    /**
     * Un documento exacto con un solo socio se valida directamente (RF-16).
     * Con un texto parcial, o con varios socios de igual número y distinto
     * tipo de documento, se lista para elegir.
     */
    public function shouldValidateDirectly(): bool
    {
        return $this->isExactDocument && $this->members->count() === 1;
    }
}
