<?php

namespace Tests\Unit;

use App\Services\Channels\IcalParser;
use PHPUnit\Framework\TestCase;

class IcalParserTest extends TestCase
{
    public function test_lower_case_names_spaces_and_alarms_inside_an_event(): void
    {
        $ics = "begin:vcalendar\r\nversion:2.0\r\n"
            ."Begin:VEvent \r\nuid:abc@x\r\ndtstart;value=date:20270110\r\ndtend;value=date:20270113\r\nsummary:Airbnb (Not available)\r\n"
            ."BEGIN:VALARM\r\nACTION:DISPLAY\r\nSUMMARY:Reminder\r\nDTSTART:20270101\r\nEND:VALARM\r\n"
            ."end:vevent\r\nEND:VCALENDAR\r\n";

        $this->assertSame([[
            'uid' => 'abc@x', 'starts_on' => '2027-01-10', 'ends_on' => '2027-01-13', 'summary' => 'Airbnb (Not available)',
        ]], IcalParser::events($ics, 'Africa/Addis_Ababa'));
    }

    public function test_not_a_calendar_is_refused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        IcalParser::events('<html>Sign in</html>', 'Africa/Addis_Ababa');
    }
}
