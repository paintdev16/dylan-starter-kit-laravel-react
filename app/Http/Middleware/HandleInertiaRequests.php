<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\Dining\DiningAccess;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => function () use ($request): array {
                $user = $request->user();
                $allows = static fn (string ...$permissions): bool => $user instanceof User && DiningAccess::allows($user, ...$permissions);

                return [
                    'user' => $user instanceof User
                        ? $user->only(['id', 'name', 'email', 'email_verified_at', 'created_at', 'updated_at'])
                        : null,
                    'canManageAccess' => $user?->can('manage.access') ?? false,
                    'dining' => [
                        'canViewPensioners' => $allows('pensioners.view', 'pensioners.manage', 'pensioners.search'),
                        'canCreatePensioners' => $allows('pensioners.create', 'pensioners.manage'),
                        'canUpdatePensioners' => $allows('pensioners.update', 'pensioners.manage'),
                        'canEnrollBiometrics' => $allows('biometrics.enroll'),
                        'canRegisterAttendance' => $allows('attendance.register'),
                        'canUseIdentification' => $allows('identification.use'),
                        'canViewConsumptions' => $allows('consumptions.view'),
                        'canViewPayments' => $allows('payments.view'),
                        'canViewAttendances' => $allows('attendance.register', 'consumptions.view', 'payments.view'),
                        'canViewCash' => $allows('cash.view', 'cash.manage'),
                        'canOperateCash' => $allows('cash.operate', 'cash.manage'),
                        'canManageCash' => $allows('cash.manage'),
                        'canViewReports' => $allows('reports.view'),
                        'canManageSettings' => $allows('settings.manage'),
                    ],
                ];
            },
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
