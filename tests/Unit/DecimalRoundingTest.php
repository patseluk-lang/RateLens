<?php

namespace Tests\Unit;

use App\Support\Decimal;
use PHPUnit\Framework\TestCase;

class DecimalRoundingTest extends TestCase
{
    public function test_half_up_rounding_at_two_decimal_places(): void
    {
        $this->assertSame('1.24', Decimal::roundHalfUp('1.2350', 2));
        $this->assertSame('1.23', Decimal::roundHalfUp('1.2349', 2));
    }

    public function test_half_up_rounding_to_an_integer(): void
    {
        $this->assertSame('2', Decimal::roundHalfUp('1.5', 0));
    }

    public function test_negative_values_round_away_from_zero(): void
    {
        $this->assertSame('-1.24', Decimal::roundHalfUp('-1.235', 2));
        $this->assertSame('-1.23', Decimal::roundHalfUp('-1.2349', 2));
    }
}
