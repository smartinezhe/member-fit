<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Member;
use App\Support\MemberSearchResult;

/**
 * Busca socios para el check-in (RF-16).
 *
 * - Un documento exacto devuelve esos socios, sin tope: el tipo de documento
 *   solo admite cuatro valores, así que como mucho hay cuatro. Si hay uno solo
 *   se valida directo; si el mismo número existe con distinto tipo, se elige.
 * - Cualquier otro texto busca por nombre, apellido, documento y teléfono, los
 *   mismos campos que la tabla de socios (RF-11): cada palabra debe coincidir
 *   con alguno de ellos, y se devuelven como mucho MAX_RESULTS para elegir.
 * - Los socios eliminados lógicamente no aparecen (RN-06).
 *
 * La búsqueda no distingue mayúsculas ni tildes porque lo resuelve la
 * collation de MySQL (utf8mb4_unicode_ci).
 */
class FindMembersForCheckIn
{
    /** Máximo de coincidencias que se muestran para elegir. */
    public const MAX_RESULTS = 10;

    public function handle(string $term): MemberSearchResult
    {
        $term = trim($term);

        if ($term === '') {
            return new MemberSearchResult(collect(), false);
        }

        $exact = Member::query()
            ->where('document_number', $term)
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->get();

        if ($exact->isNotEmpty()) {
            return new MemberSearchResult($exact, true);
        }

        $query = Member::query();

        foreach (preg_split('/\s+/', $term, -1, PREG_SPLIT_NO_EMPTY) as $word) {
            $like = '%'.addcslashes($word, '%_\\').'%';
            // El teléfono se guarda solo con dígitos (RN-11): se compara así.
            $digits = preg_replace('/\D+/', '', $word);

            $query->where(function ($group) use ($like, $digits): void {
                $group->where('first_name', 'like', $like)
                    ->orWhere('last_name', 'like', $like)
                    ->orWhere('document_number', 'like', $like);

                if ($digits !== '') {
                    $group->orWhere('phone', 'like', "%{$digits}%");
                }
            });
        }

        $members = $query
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->limit(self::MAX_RESULTS)
            ->get();

        return new MemberSearchResult($members, false);
    }
}
