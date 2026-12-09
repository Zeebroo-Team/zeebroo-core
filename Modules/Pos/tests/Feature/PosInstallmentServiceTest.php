<?php

use Carbon\CarbonImmutable;
use Modules\Pos\Services\PosInstallmentService;

// Installment sales: due dates and how a payment spreads over the schedule.

test('monthly plans fall due one month after the sale, never spilling into the next month', function () {
    expect(PosInstallmentService::dueDates(CarbonImmutable::parse('2026-01-31 15:20'), 'monthly', 4))
        ->toBe(['2026-02-28', '2026-03-31', '2026-04-30', '2026-05-31']);
});

test('daily, weekly and yearly plans step by their own period', function () {
    $sold = CarbonImmutable::parse('2026-12-08');

    expect(PosInstallmentService::dueDates($sold, 'daily', 2))->toBe(['2026-12-09', '2026-12-10'])
        ->and(PosInstallmentService::dueDates($sold, 'weekly', 2))->toBe(['2026-12-15', '2026-12-22'])
        ->and(PosInstallmentService::dueDates(CarbonImmutable::parse('2028-02-29'), 'yearly', 1))->toBe(['2029-02-28']);
});

test('a payment of two installments clears both', function () {
    $rows = [
        ['no' => 1, 'amount' => 5000, 'paid' => 0],
        ['no' => 2, 'amount' => 5000, 'paid' => 0],
        ['no' => 3, 'amount' => 5000, 'paid' => 0],
    ];

    expect(PosInstallmentService::allocate($rows, 10000))->toBe([
        ['no' => 1, 'amount' => 5000.0, 'cleared' => true],
        ['no' => 2, 'amount' => 5000.0, 'cleared' => true],
    ]);
});

test('a part payment fills the oldest open installment first and carries the rest', function () {
    $rows = [
        ['no' => 1, 'amount' => 5000, 'paid' => 5000],
        ['no' => 2, 'amount' => 5000, 'paid' => 3000],
        ['no' => 3, 'amount' => 5000, 'paid' => 0],
    ];

    expect(PosInstallmentService::allocate($rows, 3500))->toBe([
        ['no' => 2, 'amount' => 2000.0, 'cleared' => true],
        ['no' => 3, 'amount' => 1500.0, 'cleared' => false],
    ]);
});

test('cents add up exactly', function () {
    $rows = [['no' => 1, 'amount' => 33.33, 'paid' => 0], ['no' => 2, 'amount' => 33.34, 'paid' => 0]];
    $split = PosInstallmentService::allocate($rows, 66.67);

    expect(round(array_sum(array_column($split, 'amount')), 2))->toBe(66.67)
        ->and(array_column($split, 'cleared'))->toBe([true, true]);
});
