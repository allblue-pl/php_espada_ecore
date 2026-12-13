<?php namespace EC\Security;
defined('_ESPADA') or die(NO_ACCESS);

use E, EC;
use EC\Config\HConfig;
use EC\Date\HDate;
use Espada;
use Exception;

class HIPValidator {
    static public function Validate() {
        $ip = self::GetVisitorIP();
        if ($ip === null)
            return;

        $whitelist = HConfig::Get("Security", "whitelist", []);
        foreach ($whitelist as $whitelistedIP) {
            if (self::IP_IsInList($ip, $whitelistedIP))
                return;
        }

        $blacklist = HConfig::Get("Security", "blacklist", []);
        foreach ($blacklist as $blacklistedIP) {
            if (self::IP_IsInList($ip, $blacklistedIP)) {
                Espada::Forbidden("IP blacklisted.");
                return;
            }
        }

        if (!E\Path::Data_Exists("Security", "visits"))
            mkdir(E\Path::Data("Security", "visits"));

        /* By Minute */
        $time_M = HDate::GetTime();
        $time_M = (int)floor($time_M / HDate::Span_Minute) * HDate::Span_Minute;

        $dirName_M = HDate::Format_UTC("Y-m-d_H-i", $time_M);
        $dirPath_M = E\Path::Data("Security", "visits/{$dirName_M}");
        if (!file_exists($dirPath_M))
            mkdir($dirPath_M);
        
        $visitsCount_M = self::GetVisitsCount($dirPath_M, $ip);
        if ($visitsCount_M >= HConfig::GetRequired("Security", "maxVisitsPerMinute")) {
            Espada::TooManyRequests("Too many requests from this ip.");
            return;
        }

        /* By Hour */
        $time_H = HDate::GetTime();
        $time_H = (int)floor($time_H / HDate::Span_Hour) * HDate::Span_Hour;

        $dirName_H = HDate::Format_UTC("Y-m-d_H", $time_H);
        $dirPath_H = E\Path::Data("Security", "visits/{$dirName_H}");
        if (!file_exists($dirPath_H))
            mkdir($dirPath_H);
        
        $visitsCount_H = self::GetVisitsCount($dirPath_H, $ip);
        if ($visitsCount_H >= HConfig::GetRequired("Security", "maxVisitsPerHour")) {
            Espada::TooManyRequests("Too many requests from this ip.");
            return;
        }

        file_put_contents("{$dirPath_M}/$ip", 1, FILE_APPEND);
        file_put_contents("{$dirPath_H}/$ip", 1, FILE_APPEND);
    }


    static private function GetVisitsCount(string $dirPath, string $ip): int {
        try {
            if (!file_exists("{$dirPath}/$ip"))
                return 0;

            return filesize("{$dirPath}/$ip");
        } catch (Exception $e) {
            return 0;
        }
    }

    static private function GetVisitorIP(): string|null {
        /* Cloud Flare */
        if (!empty($_SERVER['HTTP_CF_CONNECTING_IP']) && filter_var($_SERVER['HTTP_CF_CONNECTING_IP'], FILTER_VALIDATE_IP)) {
            return $_SERVER['HTTP_CF_CONNECTING_IP'];
        }

        /* Standard Proxy */
        if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $ipList = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
            $clientIp = trim($ipList[0]); // The first IP is usually the original client
            if (filter_var($clientIp, FILTER_VALIDATE_IP)) {
                return $clientIp;
            }
        }

        /* Direct IP */
        return $_SERVER['REMOTE_ADDR'] ?? null;
    }

    static function IP_IsInList(string $ip, string $listedIP): bool {
        $listedIp_Arr = explode("-", $listedIP);
        if (count($listedIp_Arr) === 1)
            return $ip === $listedIP;

        $startIP = $listedIp_Arr[0];
        $endIP = $listedIp_Arr[1];

        $ipBin = inet_pton($ip);
        $startBin = inet_pton($startIP);
        $endBin = inet_pton($endIP);

        if ($ipBin === false || $startBin === false || $endBin === false) {
            return false;
        }

        if (strlen($ipBin) !== strlen($startBin) || strlen($ipBin) !== strlen($endBin))
            return false;

        return ($ipBin >= $startBin) && ($ipBin <= $endBin);
    }
}