<?php

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Aturan jam kerja absensi (murni, tanpa database, agar mudah diuji):
 *  - check-in hanya dapat dilakukan dalam jam kerja (default 09:00 s.d. 17:00 WIB)
 *  - check-out baru dapat dilakukan setelah bekerja minimal N menit sejak check-in (default 8 jam)
 */
class AttendanceRules
{
    private static function atTime(int $ts, string $tz, string $hm): int
    {
        [$h, $m] = array_map('intval', explode(':', $hm));

        return (new DateTimeImmutable('@' . $ts))->setTimezone(new DateTimeZone($tz))->setTime($h, $m, 0)->getTimestamp();
    }

    /** Pesan penolakan bila check-in di luar jam kerja; null bila diperbolehkan. */
    public static function checkIn(int $nowTs, string $tz, string $open, string $close): ?string
    {
        $from = self::atTime($nowTs, $tz, $open);
        $until = self::atTime($nowTs, $tz, $close) + 59; // sampai akhir menit jam tutup

        if ($nowTs < $from) {
            return "Check-in baru dibuka pukul {$open} WIB. Jam kerja {$open}–{$close} WIB.";
        }
        if ($nowTs > $until) {
            return "Check-in sudah ditutup. Jam kerja {$open}–{$close} WIB; di luar jam tersebut check-in tidak dapat dilakukan.";
        }

        return null;
    }

    /** Pesan penolakan bila jam kerja sejak check-in belum mencapai minimum; null bila diperbolehkan. */
    public static function checkOut(int $nowTs, int $checkInTs, int $minMinutes, string $tz): ?string
    {
        $worked = $nowTs - $checkInTs;
        if ($worked >= $minMinutes * 60) {
            return null;
        }
        $earliest = (new DateTimeImmutable('@' . ($checkInTs + $minMinutes * 60)))->setTimezone(new DateTimeZone($tz))->format('H:i');

        return sprintf(
            'Check-out belum bisa dilakukan. Jam kerja minimal %s (Anda baru bekerja %s). Check-out paling cepat pukul %s WIB.',
            self::human($minMinutes * 60), self::human($worked), $earliest
        );
    }

    /** 28800 -> "8 jam", 3660 -> "1 jam 1 menit", 600 -> "10 menit" */
    public static function human(int $seconds): string
    {
        $seconds = max(0, $seconds);
        $h = intdiv($seconds, 3600);
        $m = intdiv($seconds % 3600, 60);
        $parts = [];
        if ($h > 0) {
            $parts[] = "$h jam";
        }
        if ($m > 0 || !$parts) {
            $parts[] = "$m menit";
        }

        return implode(' ', $parts);
    }
}
