<?php

namespace App\Services\PhoneSync;

use App\Http\Controllers\PhoneSyncController;

/** The small separate server that phones talk to. It is started from the PC's Phone App page whenever it is off. */
class PhoneServer
{
    public static function running(): bool
    {
        $s = @fsockopen('127.0.0.1', PhoneSyncController::PORT, $code, $error, 0.5);
        if ($s) {
            fclose($s);
        }

        return (bool) $s;
    }

    /** True when phones can connect; starts the server first if needed. */
    public static function ensure(): bool
    {
        if (app()->runningUnitTests() || self::running()) {
            return true;
        }
        if (PHP_OS_FAMILY !== 'Windows') {
            return false;
        }
        $ps = (getenv('SystemRoot') ?: 'C:\\Windows') . '\\System32\\WindowsPowerShell\\v1.0\\powershell.exe';
        exec(escapeshellarg($ps) . ' -NoProfile -NonInteractive -ExecutionPolicy Bypass -File ' . escapeshellarg(base_path('phone-server\\start.ps1')) . ' -Php ' . escapeshellarg(PHP_BINARY) . ' 2>&1', $out, $code);
        for ($i = 0; $code === 0 && $i < 12; $i++) {
            if (self::running()) {
                return true;
            }
            usleep(250000);
        }
        \Illuminate\Support\Facades\Log::warning('Phone server did not start', ['code' => $code, 'output' => $out]);

        return false;
    }
}
