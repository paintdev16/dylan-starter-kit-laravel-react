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
use App\Models\SpecialDish;
use App\Models\User;
use App\Services\Dining\DiningLedger;
use App\Services\Dining\Queries\AttendanceHistoryQuery;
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
        $specialDishes = SpecialDish::query()
            ->where('active', true)
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'name', 'price_cents'])
            ->map(fn (SpecialDish $dish): array => [
                'id' => $dish->id,
                'name' => $dish->name,
                'price_cents' => $dish->price_cents,
            ])
            ->values()
            ->all();

        return response()->json(['data' => [
            'pensioner' => new PensionerSummaryResource($pensioner),
            'balance_cents' => $pensioner->balance_cents,
            'ticket_value_cents' => $settings->ticket_value_cents,
            'breakfast_price_cents' => $settings->breakfast_price_cents,
            'lunch_price_cents' => $settings->lunch_price_cents,
            'cash_open' => $ledger->openSession() !== null,
            'special_dishes' => $specialDishes,
        ]]);
    }

    public function index(AttendanceIndexRequest $request, AttendanceHistoryQuery $history): AnonymousResourceCollection
    {
        return AttendanceResource::collection(
            $history->forRequest($request, $request->operator())
                ->paginate($request->pageSize())
                ->withQueryString(),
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
            $request->extraSurchargeCents(),
        );

        return AttendanceResource::forConfirmation($attendance)->response()->setStatusCode($created ? 201 : 200);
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

        return AttendanceResource::forConfirmation($attendance);
    }
}
