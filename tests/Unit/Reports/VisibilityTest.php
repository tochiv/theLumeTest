<?php

namespace Tests\Unit\Reports;

use App\Reports\Visibility;
use PHPUnit\Framework\TestCase;

class VisibilityTest extends TestCase
{
    public function test_percent_of_responses_with_mentions(): void
    {
        $this->assertSame(66.67, (new Visibility(responses: 3, mentions: 2))->percent);
        $this->assertSame(0.04, (new Visibility(responses: 10000, mentions: 4))->percent);
        $this->assertSame(0.0, (new Visibility(responses: 3, mentions: 0))->percent);
        $this->assertSame(100.0, (new Visibility(responses: 3, mentions: 3))->percent);
    }

    public function test_unknown_until_there_are_responses(): void
    {
        $this->assertNull((new Visibility(responses: 0, mentions: 0))->percent);
    }
}
