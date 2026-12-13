<?php namespace EC\Date;
defined('_ESPADA') or die(NO_ACCESS);

use E, EC;
use EC\Text\HText;

class HDate {
    const Span_Second = 1;
    const Span_Minute = 60;
    const Span_Hour = 60 * self::Span_Minute;
    const Span_Day = 24 * self::Span_Hour;
    const Span_Year = 365 * self::Span_Day;

    const Millis_Span_Second = 1000;
    const Millis_Span_Minute = 60 * self::Millis_Span_Second;
    const Millis_Span_Hour = 60 * self::Millis_Span_Minute;
    const Millis_Span_Day = 24 * self::Millis_Span_Hour;
    const Millis_Span_Year = 365 * self::Millis_Span_Day;


    static private $TimeZone = null;

    static public function ExcelToTime(string|null $str): int|null {
        if ($str === null || $str === '')
            return null;

        if (!is_numeric($str))
            return null;

        /* Modify by (1970-01-01 - 1900-01-01) days difference. */
        $modificator = 25567;
        $diff = (intval($str) - $modificator - 2) * self::Span_Day;
        $start = strtotime("1970-01-01 UTC");

        return ($start + $diff);
    }

    static public function GetDay(int|null $time = null): int {
        if ($time === null)
            $time = self::GetTime();

        return self::GetDay_UTC($time + self::GetUTCOffset_Time($time)) -
                self::GetUTCOffset_Time($time);
    }

    static public function GetDay_UTC(int|null $time = null): int {
        if ($time === null)
            $time = self::GetTime();

        $time  = (int)floor($time / self::Span_Day) * self::Span_Day;

        return $time;
    }

    static public function GetDayNr(int|null $time = null): int {
        if ($time === null)
            $time = time();

        return intval(self::Format("d", $time)) - 1;
    }

    static public function GetDayNr_UTC(int|null $time = null): int {
        if ($time === null)
            $time = time();

        return intval(self::Format_UTC("d", $time)) - 1;
    }

    static public function GetDayOfWeek(int|null $time = null): int {
        $time = $time === null ? self::GetTime() : $time;
        return intval(gmdate('N', $time + self::GetUTCOffset_Time($time))) - 1;
    }

    static public function GetDayOfWeek_UTC(int|null $time = null): int {
        return intval(gmdate('N', $time === null ? self::GetTime() : $time)) - 1;
    }

    static public function GetMonthNr(int|null $time = null): int {
        if ($time === null)
            $time = time();

        return intval(self::Format("m", $time)) - 1;
    }

    static public function GetMonthNr_UTC(int|null $time = null): int {
        if ($time === null)
            $time = time();

        return intval(self::Format_UTC("m", $time)) - 1;
    }

    static public function GetMonthName($monthNr): int {
        return HText::_('Date:MonthNames_' . $monthNr);
    }

    static public function GetTime(): int {
        return time();
    }

    static public function GetTime_FromNrs(int $year, int $month, int $day): int {
        $month++;
        $day++;

        return self::StrToTime("{$year}-{$month}-{$day} 00:00");
    }

    static public function GetTime_FromNrs_Rel(int $year, int $month, int $day): int {
        $month++;
        $day++;

        return self::StrToTime_RelNeg("{$year}-{$month}-{$day} 00:00");
    }

    static public function GetTime_Rel(int|null $time = null): int {
        if ($time === null)
            $time = time();

        return $time + self::GetUTCOffset($time) * self::Span_Hour;
    }

    static public function GetTime_RelNeg(int|null $time = null): int {
        if ($time === null)
            $time = time();

        return $time - self::GetUTCOffset($time) * self::Span_Hour;
    }

    static public function GetTimeMillis(): int {
        return (int)round(microtime(true) * 1000);
    }

    static public function GetTimeZone(): \DateTimeZone {
        if (self::$TimeZone == null)
            return new \DateTimeZone('UTC');

        return self::$TimeZone;
    }

    static public function GetUTCOffset(int $time): int {
        return self::GetUTCOffset_Time($time) / 60 / 60;
    }

    static public function GetUTCOffset_Time(int $time) {
        $dateTime = new \DateTime();
        $dateTime->setTimestamp($time);
        
        return self::GetTimeZone()->getOffset($dateTime);
    }

    static public function GetTimeZoneOffset($timezone_name): int {
        $utc_time = new \DateTime('now', new \DateTimeZone('UTC'));

        $timezone = new \DateTimeZone($timezone_name);
        $timezone_offset = $timezone->getOffset($utc_time) / 60 / 60;

        return $timezone_offset;
    }

    static public function GetYearNr(int|null $time = null): int {
        if ($time === null)
            $time = time();

        return intval(self::Format("Y", $time));
    }

    static public function GetYearNr_UTC(int|null $time = null): int {
        if ($time === null)
            $time = time();

        return intval(self::Format_UTC("Y", $time));
    }

    static public function Format(string $format, int|null $time): string {
        if ($time === null)
            $time = time();

        $time += self::GetUTCOffset_Time($time);

        return gmdate($format, $time);
    }

    static public function Format_UTC(string $format, int|null $time): string {
        if ($time === null)
            $time = time();

        return gmdate($format, $time);
    }

    static public function Format_Date($time): string {
        if ($time === null)
            return '-';

        $time += self::GetUTCOffset_Time($time);

        return gmdate(HText::_('Date:Format_Date'), $time);
    }

    static public function Format_Date_UTC($time): string {
        if ($time === null)
            return '-';

        return gmdate(HText::_('Date:Format_Date'), $time);
    }

    static public function Format_Date_Rel($time): string {
        if ($time === null)
            return '-';

        return gmdate(HText::_('Date:Format_Date'), $time);
    }

    static public function Format_DateTime($time): string {
        if ($time === null)
            return '-';

        $time += self::GetUTCOffset_Time($time);

        return gmdate(HText::_('Date:Format_DateTime'), $time);
    }

    static public function Format_DateTime_UTC($time): string {
        if ($time === null)
            return '-';

        return gmdate(HText::_('Date:Format_DateTime'), $time);
    }

    static public function Format_Time($time): string {
        if ($time === null)
            return '-';

        return gmdate(HText::_('Date:Format_Time'), $time);
    }

    static public function Format_Time_Rel($time): string {
        if ($time === null)
            return '-';

        return gmdate(HText::_('Date:Format_Time'), $time);
    }

    static public function Format_DayOfWeek($time): string {
        if ($time === null)
            return '-';

        $day_of_week = gmdate('l', $time);
        return HText::_("Date:Format_DayOfWeek_{$day_of_week}");
    }

    static public function Round_Day(int $time): int {
        return (int)floor($time / self::Span_Day) * self::Span_Day;
    }

    static public function SetTimeZone(string $timeZoneName): void {
        self::$TimeZone = new \DateTimeZone($timeZoneName);
    }

    static public function StrToTime(string|null $str): int|null {
        if ($str === null || $str === '')
            return null;

        return strtotime($str . ' UTC');
    }

    static public function StrToTime_RelNeg(string|null $str): int|null {
        if ($str === null || $str === '')
            return null;

        $time = strtotime($str . ' UTC');

        return $time - self::GetUTCOffset($time) * self::Span_Hour;
    }
}
