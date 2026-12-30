<?php

namespace Tests\Unit;

use App\Helpers;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ShortTimeRangeTest extends TestCase
{
    public static function ranges()
    {
        return [
            ['15:00:00', '17:00:00', '3–5 pm'],
            ['09:00:00', '11:00:00', '9–11 am'],
            ['17:30:00', '19:00:00', '5:30–7 pm'],
            ['08:15', '09:45', '8:15–9:45 am'],
            ['11:00:00', '13:00:00', '11 am–1 pm'],
            ['12:00:00', '14:00:00', '12–2 pm'],
            ['22:00:00', '00:00:00', '10 pm–12 am'],
            ['23:00:00', '01:30:00', '11 pm–1:30 am'],
            ['15:00:00', '13:00:00', '3 pm–1 pm'],
        ];
    }

    #[DataProvider('ranges')]
    public function test_short_time_range($start, $end, $expected)
    {
        $this->assertSame($expected, Helpers::shortTimeRange($start, $end));
    }
}
