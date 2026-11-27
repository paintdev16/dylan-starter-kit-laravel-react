<?php

namespace App\Services\Dining;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class DiningVersions
{
    public const PENSIONERS = 'pensioners';

    public const ATTENDANCES = 'attendances';

    public const CASH = 'cash';

    /** @param self::PENSIONERS|self::ATTENDANCES|self::CASH ...$modules */
    public static function advance(string ...$modules): void
    {
        DB::table('dining_versions')->where('id', 1)->incrementEach(array_fill_keys($modules, 1));
    }

    /** @return array{dashboard: string, pensioners: ?int, attendances: ?int, cash: ?int, reports: ?int} */
    public static function forUser(User $user): array
    {
        $versions = DB::table('dining_versions')->where('id', 1)->firstOrFail();
        $pensioners = (int) $versions->pensioners;
        $attendances = (int) $versions->attendances;
        $cash = (int) $versions->cash;

        $directory = DiningAccess::allows($user, 'pensioners.view', 'pensioners.manage');
        $canReadPensioners = $directory || DiningAccess::allows($user, 'pensioners.search', 'attendance.register');
        $canReadAttendances = DiningAccess::allows($user, 'consumptions.view', 'payments.view');
        $canReadCash = DiningAccess::allows($user, 'cash.view', 'cash.manage');
        $canReadReports = DiningAccess::allows($user, 'reports.view');

        return [
            'dashboard' => implode(':', [
                $directory ? $pensioners : '-',
                $canReadAttendances || $canReadReports || $canReadCash ? $attendances : '-',
                $canReadCash ? $cash : '-',
            ]),
            'pensioners' => $canReadPensioners ? $pensioners : null,
            'attendances' => $canReadAttendances ? $attendances : null,
            'cash' => $canReadCash ? $cash : null,
            'reports' => $canReadReports ? $attendances : null,
        ];
    }
}
