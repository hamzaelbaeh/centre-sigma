<?php
namespace Tests\Unit;

use App\Models\SchoolClass;
use App\Services\PeriodBilling;
use Carbon\Carbon;
use Tests\TestCase;

class PeriodBillingTest extends TestCase
{
    public function test_period_of_day(): void
    {
        $expect = [1 => 1, 5 => 1, 6 => 2, 10 => 2, 11 => 3, 15 => 3, 16 => 4, 20 => 4, 21 => 5, 25 => 5, 26 => 6, 28 => 6, 31 => 6];
        foreach ($expect as $day => $p) $this->assertSame($p, PeriodBilling::periodOf($day), "day $day");
    }

    public function test_amounts(): void
    {
        $table = [
            150 => [1 => 150.0, 6 => 125.0, 11 => 100.0, 16 => 75.0, 21 => 50.0, 24 => 50.0, 25 => 0.0, 26 => 0.0, 31 => 0.0],
            130 => [1 => 130.0, 6 => 108.33, 11 => 86.67, 16 => 65.0, 21 => 43.33, 25 => 0.0],
            100 => [1 => 100.0, 6 => 83.33, 11 => 66.67, 16 => 50.0, 21 => 33.33, 25 => 0.0],
        ];
        foreach ($table as $prix => $rows) {
            foreach ($rows as $day => $amount) {
                $this->assertSame($amount, PeriodBilling::amount($prix, PeriodBilling::periodsFrom($day)), "$prix day $day");
            }
        }
    }

    public function test_days_13_to_16_are_half_the_month(): void
    {
        foreach ([11 => 4, 12 => 4, 13 => 3, 14 => 3, 15 => 3, 16 => 3, 17 => 3, 20 => 3] as $day => $n) {
            $this->assertSame($n, PeriodBilling::periodsFrom($day), "day $day");
        }
        $this->assertSame(100.0, PeriodBilling::amount(200, PeriodBilling::periodsFrom(15)));
    }

    public function test_billing_start_needs_a_class_and_uses_the_later_date(): void
    {
        $this->assertNull(PeriodBilling::billingStart(null, Carbon::parse('2026-11-03'), '2026-11'));
        $c = new SchoolClass();
        $c->date_debut = null; // no start date = already running
        $this->assertSame('2026-11-03', PeriodBilling::billingStart($c, Carbon::parse('2026-11-03'), '2026-11')->toDateString());
        $this->assertSame('2026-11-01', PeriodBilling::billingStart($c, Carbon::parse('2026-10-15'), '2026-11')->toDateString(), 'registered earlier: full month');
        $c->date_debut = Carbon::parse('2026-12-07');
        $this->assertNull(PeriodBilling::billingStart($c, Carbon::parse('2026-11-03'), '2026-11'), 'class starts next month');
        $this->assertSame('2026-12-07', PeriodBilling::billingStart($c, Carbon::parse('2026-11-03'), '2026-12')->toDateString());
        $this->assertSame('2026-12-18', PeriodBilling::billingStart($c, Carbon::parse('2026-12-18'), '2026-12')->toDateString(), 'later of the two');
        $this->assertSame('2027-01-01', PeriodBilling::billingStart($c, Carbon::parse('2026-11-03'), '2027-01')->toDateString(), 'next months full');
        $this->assertNull(PeriodBilling::billingStart($c, Carbon::parse('2027-02-02'), '2027-01'), 'registered after that month');
    }
}
