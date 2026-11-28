<?php

declare(strict_types=1);

use App\Actions\FindMembersForCheckIn;
use App\Enums\DocumentType;
use App\Models\Member;
use App\Support\MemberSearchResult;

function findForCheckIn(string $term): MemberSearchResult
{
    return app(FindMembersForCheckIn::class)->handle($term);
}

// --- Documento exacto (RF-16, decisión 1A) ---

it('validates directly on an exact document with a single member (RF-16)', function () {
    $member = Member::factory()->create(['document_number' => '1234567890']);
    Member::factory()->create();

    $result = findForCheckIn('1234567890');

    expect($result->isExactDocument)->toBeTrue()
        ->and($result->members->pluck('id')->all())->toBe([$member->id])
        ->and($result->shouldValidateDirectly())->toBeTrue();
});

it('lists to choose when the same number exists with different document types (RF-16)', function () {
    Member::factory()->create(['document_type' => DocumentType::CC, 'document_number' => '1234567890']);
    Member::factory()->create(['document_type' => DocumentType::PA, 'document_number' => '1234567890']);

    $result = findForCheckIn('1234567890');

    expect($result->isExactDocument)->toBeTrue()
        ->and($result->members)->toHaveCount(2)
        ->and($result->shouldValidateDirectly())->toBeFalse();
});

// --- Texto parcial (RF-16) ---

it('lists to choose on a partial text even with a single match (RF-16)', function () {
    $member = Member::factory()->create(['document_number' => '1234567890']);

    $result = findForCheckIn('12345');

    expect($result->isExactDocument)->toBeFalse()
        ->and($result->members->pluck('id')->all())->toBe([$member->id])
        ->and($result->shouldValidateDirectly())->toBeFalse();
});

it('searches by name, last name, full name, document and phone (RF-16)', function () {
    $ana = Member::factory()->create([
        'first_name' => 'Ana',
        'last_name' => 'Gómez',
        'document_number' => '1111111111',
        'phone' => '3001112233',
    ]);
    Member::factory()->create([
        'first_name' => 'Luis',
        'last_name' => 'Pérez',
        'document_number' => '2222222222',
        'phone' => '3204445566',
    ]);

    foreach (['Ana', 'Gómez', 'Ana Gómez', 'gómez ana', '11111', '300 111', '(300) 111-2233'] as $term) {
        expect(findForCheckIn($term)->members->pluck('id')->all())->toBe([$ana->id]);
    }
});

it('ignores case and accents when searching (RF-16)', function () {
    $ana = Member::factory()->create(['first_name' => 'Ana', 'last_name' => 'Gómez']);

    foreach (['gomez', 'GÓMEZ', 'ANA gomez'] as $term) {
        expect(findForCheckIn($term)->members->pluck('id')->all())->toBe([$ana->id]);
    }
});

it('never returns soft deleted members (RN-06)', function () {
    $member = Member::factory()->create(['document_number' => '1234567890', 'last_name' => 'Zapata']);
    $member->delete();

    expect(findForCheckIn('1234567890')->members)->toBeEmpty()
        ->and(findForCheckIn('Zapata')->members)->toBeEmpty()
        ->and(findForCheckIn('1234567890')->isExactDocument)->toBeFalse();
});

it('caps the partial matches at ten (RF-16)', function () {
    Member::factory()->count(12)->create(['last_name' => 'Zapata']);

    expect(findForCheckIn('Zapata')->members)->toHaveCount(FindMembersForCheckIn::MAX_RESULTS);
});

it('returns nothing for a blank text or without matches (RF-16)', function () {
    Member::factory()->create();

    foreach (['', '   ', 'zzzzzz'] as $term) {
        $result = findForCheckIn($term);

        expect($result->members)->toBeEmpty()
            ->and($result->isExactDocument)->toBeFalse()
            ->and($result->shouldValidateDirectly())->toBeFalse();
    }
});
