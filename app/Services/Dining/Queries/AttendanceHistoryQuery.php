<?php

namespace App\Services\Dining\Queries;

use App\Http\Requests\Api\Dining\AttendanceIndexRequest;
use App\Models\Attendance;
use App\Models\User;
use App\Services\Dining\DiningAccess;
use Illuminate\Database\Eloquent\Builder;

class AttendanceHistoryQuery
{
    /** @return Builder<Attendance> */
    public function forRequest(AttendanceIndexRequest $request, User $operator): Builder
    {
        $canViewConsumptions = DiningAccess::allows($operator, 'consumptions.view');
        $canViewPayments = DiningAccess::allows($operator, 'payments.view');

        $query = Attendance::query();

        if ($canViewConsumptions) {
            $query->with('items');
        } else {
            $query->where('tickets_count', '>', 0);
        }

        if ($canViewPayments) {
            $query->with('ticketMovement');
        } else {
            $query->where('consumption_cents', '>', 0);
        }

        foreach (['pensioner_id', 'source'] as $filter) {
            if ($request->filled($filter)) {
                $query->where($filter, $request->input($filter));
            }
        }

        if ($request->filled('from')) {
            $query->where('service_date', '>=', $request->string('from')->value());
        }

        if ($request->filled('to')) {
            $query->where('service_date', '<=', $request->string('to')->value());
        }

        return $query->orderByDesc('service_date')->orderByDesc('id');
    }
}
