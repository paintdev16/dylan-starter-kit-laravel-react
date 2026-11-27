<?php

namespace App\Http\Controllers\Api\Dining;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Dining\AttendanceContextRequest;
use App\Http\Requests\Api\Dining\AttendanceIndexRequest;
use App\Http\Requests\Api\Dining\ConfirmAttendanceRequest;
use App\Http\Resources\Api\Dining\AttendanceResource;
use App\Http\Resources\Api\Dining\PensionerSummaryResource;
use App\Models\Attendance;
use App\Models\Pensioner;
use App\Models\User;
use App\Services\Dining\DiningAccess;
use App\Services\Dining\DiningLedger;
use App\Services\Dining\RegisterAttendance;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AttendanceController extends Controller
{
    public function context(AttendanceContextRequest $request, DiningLedger $ledger): JsonResponse
    {
        $pensioner = Pensioner::query()->where('active', true)->findOrFail($request->integer('pensioner_id'));
        $settings = $ledger->settings();

        return response()->json(['data' => [
            'pensioner' => new PensionerSummaryResource($pensioner),
            'balance_cents' => $pensioner->balance_cents,
            'ticket_value_cents' => $settings->ticket_value_cents,
            'breakfast_price_cents' => $settings->breakfast_price_cents,
            'lunch_price_cents' => $settings->lunch_price_cents,
            'cash_open' => $ledger->openSession() !== null,
        ]]);
    }

    public function index(AttendanceIndexRequest $request): AnonymousResourceCollection
    {
        $operator = $request->operator();
        $consumptions = DiningAccess::allows($operator, 'consumptions.view');
        $payments = DiningAccess::allows($operator, 'payments.view');
        $query = Attendance::query();
        if ($consumptions) {
            $query->with('items');
        } else {
            $query->where('tickets_count', '>', 0);
        }

        if ($payments) {
            $query->with('ticketMovement');
        } else {
            $query->where('consumption_cents', '>', 0);
        }

        foreach (['pensioner_id', 'source'] as $filter) {
            if ($request->has($filter)) {
                $query->where($filter, $request->input($filter));
            }
        }
        if ($request->has('from')) {
            $query->where('service_date', '>=', $request->string('from')->value());
        }
        if ($request->has('to')) {
            $query->where('service_date', '<=', $request->string('to')->value());
        }

        return AttendanceResource::collection(
            $query->orderByDesc('service_date')->orderByDesc('id')->paginate($request->pageSize())->withQueryString(),
        );
    }

    public function store(ConfirmAttendanceRequest $request, RegisterAttendance $registration): JsonResponse
    {
        [$attendance, $created] = $registration->confirm(
            $request->operator(),
            strtolower($request->string('idempotency_key')->value()),
            $request->integer('pensioner_id'),
            $request->string('source')->value(),
            $request->items(),
            $request->integer('tickets_count'),
            $request->pickup(),
        );

        return (new AttendanceResource($attendance))->response()->setStatusCode($created ? 201 : 200);
    }

    public function byKey(Request $request, string $key): AttendanceResource
    {
        if (! Str::isUuid($key)) {
            throw ValidationException::withMessages(['key' => 'La clave debe ser un UUID válido.']);
        }

        $operator = $request->user();
        abort_unless($operator instanceof User, 401);
        $attendance = Attendance::query()->with(['items', 'ticketMovement'])
            ->where('idempotency_key', strtolower($key))->where('operator_id', $operator->id)->firstOrFail();

        return new AttendanceResource($attendance);
    }
}
