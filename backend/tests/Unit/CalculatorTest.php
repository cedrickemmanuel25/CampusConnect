<?php

namespace Tests\Unit;

use App\Domain\Grading\Calculator;
use PHPUnit\Framework\TestCase;

/** Exemples de référence du cahier : §10.5 (13,80/20) et §10.9 (UE A = 11, compensation 9,8). */
class CalculatorTest extends TestCase
{
    private array $rule = ['scale' => 20, 'absence' => 'block', 'unit_pass_threshold' => 10,
        'compensation' => ['enabled' => false, 'threshold' => 10], 'rounding' => ['decimals' => 2, 'mode' => 'half_up']];

    public function test_reference_weighted_subject_average_is_13_80(): void
    {
        $r = Calculator::subjectAverage([
            ['score' => '12', 'absence_status' => 'none', 'max_score' => '20', 'weight' => '0.40'],
            ['score' => '30', 'absence_status' => 'none', 'max_score' => '40', 'weight' => '0.60'],
        ], $this->rule);
        $this->assertSame(Calculator::OK, $r['status']);
        $this->assertSame(13.80, Calculator::round($r['value'], $this->rule));
    }

    public function test_missing_absence_blocks_instead_of_zero(): void
    {
        $r = Calculator::subjectAverage([
            ['score' => '12', 'absence_status' => 'none', 'max_score' => '20', 'weight' => '0.40'],
            ['score' => null, 'absence_status' => 'missing', 'max_score' => '40', 'weight' => '0.60'],
        ], $this->rule);
        $this->assertSame(Calculator::BLOCKED, $r['status']);
        $this->assertNull($r['value']);
        $r = Calculator::subjectAverage([['score' => null, 'absence_status' => 'absent', 'max_score' => 20, 'weight' => 1]], $this->rule);
        $this->assertSame(Calculator::BLOCKED, $r['status']);
    }

    public function test_reference_lmd_example_without_and_with_compensation(): void
    {
        $unitA = Calculator::unitAverage([
            ['status' => 'ok', 'value' => 12.0, 'coefficient' => 2],
            ['status' => 'ok', 'value' => 9.0, 'coefficient' => 1],
        ]);
        $this->assertEqualsWithDelta(11.0, $unitA['value'], 1e-9);
        $units = [
            ['unit_id' => 1, 'status' => 'ok', 'value' => $unitA['value'], 'credits' => 6],
            ['unit_id' => 2, 'status' => 'ok', 'value' => 8.0, 'credits' => 4],
        ];

        $without = Calculator::period($units, $this->rule);
        $this->assertSame(6.0, $without['credits_acquired']);
        $this->assertSame(10.0, $without['credits_total']);
        $this->assertSame(9.8, $without['average']);

        $with = Calculator::period($units, ['compensation' => ['enabled' => true, 'threshold' => 10]] + $this->rule);
        $this->assertSame(6.0, $with['credits_acquired']); // 9,8 < 10 : compensation insuffisante
        $this->assertSame('not_acquired', $with['units'][1]['outcome']);
    }

    public function test_calculation_is_deterministic(): void
    {
        $units = [['unit_id' => 1, 'status' => 'ok', 'value' => 10.4, 'credits' => 3]];
        $this->assertSame(Calculator::period($units, $this->rule), Calculator::period($units, $this->rule));
    }
}
