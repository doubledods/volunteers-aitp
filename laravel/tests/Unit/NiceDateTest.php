<?php

namespace Tests\Unit;

use App\Helpers;
use PHPUnit\Framework\TestCase;

class NiceDateTest extends TestCase
{
    public function test_nice_dates()
    {
        $this->assertSame('Fri, Mar 19, 2027', Helpers::niceDate('2027-03-19'));
        $this->assertSame('', Helpers::niceDate(null));
        $this->assertSame('Sat, Mar 20, 2027', Helpers::niceDateRange('2027-03-20', '2027-03-20'));
        $this->assertSame('Fri, Mar 19 – Sun, Mar 21, 2027', Helpers::niceDateRange('2027-03-19', '2027-03-21'));
        $this->assertSame('Thu, Dec 31, 2026 – Fri, Jan 1, 2027', Helpers::niceDateRange('2026-12-31', '2027-01-01'));
    }
}
