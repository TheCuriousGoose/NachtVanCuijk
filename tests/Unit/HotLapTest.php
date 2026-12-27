<?php

namespace Tests\Unit;

use App\Models\HotLap;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class HotLapTest extends TestCase
{
    #[DataProvider('validTimes')]
    public function test_it_parses_lap_times(string $time, int $milliseconds): void
    {
        $this->assertSame($milliseconds, HotLap::parse($time));
    }

    public static function validTimes(): array
    {
        return [
            'dot' => ['1:16.330', 76330],
            'colon' => ['1:16:330', 76330],
            'two decimals are padded on the right' => ['1:16.33', 76330],
            'one decimal is padded on the right' => ['1:16.3', 76300],
            'leading zeros in the fraction' => ['0:59.005', 59005],
            'two digit minutes' => ['12:00.000', 720000],
            'surrounding spaces' => [' 1:16.330 ', 76330],
        ];
    }

    #[DataProvider('invalidTimes')]
    public function test_it_rejects_other_input(string $time): void
    {
        $this->expectException(InvalidArgumentException::class);

        HotLap::parse($time);
    }

    public static function invalidTimes(): array
    {
        return [
            'empty' => [''],
            'text' => ['fast'],
            'no minutes' => ['16.330'],
            'no fraction' => ['1:16'],
            'sixty seconds' => ['1:60.000'],
            'one digit seconds' => ['1:6.000'],
            'four decimals' => ['1:16.3300'],
            'other separator' => ['1:16,330'],
            'negative' => ['-1:16.330'],
            'trailing text' => ['1:16.330s'],
        ];
    }

    public function test_it_formats_the_time(): void
    {
        $this->assertSame('1:16.330', (new HotLap(['lap_time_ms' => 76330]))->formatted_time);
        $this->assertSame('0:59.005', (new HotLap(['lap_time_ms' => 59005]))->formatted_time);
        $this->assertSame('12:00.000', (new HotLap(['lap_time_ms' => 720000]))->formatted_time);
    }
}
