<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Spatie\LaravelData\Data;

final class MomentData extends Data
{
    public function __construct(public CarbonImmutable $moment) {}
}

test('a moment keeps its time when it is sent', function (): void {
    expect(new MomentData(CarbonImmutable::parse('2026-03-07T10:15:30+00:00'))->toArray())
        ->toBe(['moment' => '2026-03-07T10:15:30+00:00']);
});

test('moments and plain dates from a browser are read', function (string $written, string $read): void {
    expect(MomentData::from(['moment' => $written])->moment->toIso8601String())->toBe($read);
})->with([
    'what the application sent' => ['2026-03-07T10:15:30+00:00', '2026-03-07T10:15:30+00:00'],
    'another offset' => ['2026-03-07T10:15:30+05:00', '2026-03-07T05:15:30+00:00'],
    'toISOString' => ['2026-03-07T10:15:30.123Z', '2026-03-07T10:15:30+00:00'],
    'a date field' => ['2026-03-07', '2026-03-07T00:00:00+00:00'],
]);
