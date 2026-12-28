<?php

namespace Tests\Unit;

use App\Support\ChecklistValidity;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ChecklistValidityTest extends TestCase
{
    #[DataProvider('remainingCases')]
    public function test_formats_remaining_and_overdue_validity(string $expiry, string $expected, string $expectedState): void
    {
        $today = Carbon::create(2026, 12, 28, 0, 0, 0, 'Asia/Manila');

        $result = ChecklistValidity::describe($expiry, $today);

        $this->assertSame($expected, $result['label']);
        $this->assertSame($expectedState, $result['state']);
    }

    /** @return array<string, array{0: string, 1: string, 2: string}> */
    public static function remainingCases(): array
    {
        return [
            'due today' => ['2026-12-28', 'Due today', 'expiring'],
            'one day left omits zero months and years' => ['2026-12-29', '1 day left', 'expiring'],
            'twelve days left omits zero months' => ['2027-01-09', '12 days left', 'expiring'],
            'months and days left' => ['2027-02-15', '1 month 18 days left', 'expiring'],
            'two months zero days left keeps zero days' => ['2027-02-28', '2 months 0 days left', 'expiring'],
            'one year zero days left omits zero months' => ['2027-12-28', '1 year 0 days left', 'current'],
            'year months and zero days left' => ['2028-02-28', '1 year 2 months 0 days left', 'current'],
            'one day overdue' => ['2026-12-27', '1 day overdue', 'expired'],
            'five days overdue' => ['2026-12-23', '5 days overdue', 'expired'],
            'one month zero days overdue' => ['2026-11-28', '1 month 0 days overdue', 'expired'],
            'year month and days overdue' => ['2025-11-20', '1 year 1 month 8 days overdue', 'expired'],
        ];
    }

    public function test_handles_undated_and_permanent_entries(): void
    {
        $today = Carbon::create(2026, 12, 28, 0, 0, 0, 'Asia/Manila');

        $this->assertSame(['date' => null, 'state' => 'undated', 'label' => '—'], ChecklistValidity::describe(null, $today));
        $this->assertSame(['date' => null, 'state' => 'undated', 'label' => 'n/a'], ChecklistValidity::describe(null, $today, permanent: true));
    }
}
