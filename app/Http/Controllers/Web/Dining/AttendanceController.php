<?php

namespace App\Http\Controllers\Web\Dining;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Dining\AttendanceIndexRequest;
use App\Http\Requests\Api\Dining\AttendanceLookupRequest;
use App\Http\Requests\Api\Dining\ConfirmAttendanceRequest;
use App\Http\Resources\Api\Dining\AttendanceResource;
use App\Models\Pensioner;
use App\Services\Dining\DiningAccess;
use App\Services\Dining\DiningLedger;
use App\Services\Dining\PensionerDirectory;
use App\Services\Dining\Queries\AttendanceHistoryQuery;
use App\Services\Dining\RegisterAttendance;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AttendanceController extends Controller
{
    public function index(
        AttendanceIndexRequest $request,
        DiningLedger $ledger,
        AttendanceHistoryQuery $history,
    ): Response {
        $operator = $request->operator();
        $canViewHistory = DiningAccess::allows($operator, 'consumptions.view', 'payments.view');

        $attendances = $canViewHistory
            ? AttendanceResource::collection(
                $history->forRequest($request, $operator)
                    ->paginate($request->integer('per_page', 15))
                    ->withQueryString(),
            )->response($request)->getData(true)
            : null;

        $settings = $ledger->settings();

        $selected = $canViewHistory && $request->filled('pensioner_id')
            ? Pensioner::query()->find($request->integer('pensioner_id'), ['id', 'full_name', 'active'])
            : null;

        return Inertia::render('dining/attendances/index', [
            'attendances' => $attendances,
            'selectedPensioner' => $selected === null ? null : $this->historyPensioner($selected),
            'historyPensionersUrl' => $canViewHistory ? route('dining.attendances.history-pensioners', absolute: false) : null,
            'context' => [
                'ticket_value_cents' => $settings->ticket_value_cents,
                'breakfast_price_cents' => $settings->breakfast_price_cents,
                'lunch_price_cents' => $settings->lunch_price_cents,
                'cash_open' => $ledger->openSession() !== null,
            ],
            'filters' => [
                'pensioner_id' => $request->string('pensioner_id')->value(),
                'source' => $request->string('source')->value(),
                'from' => $request->string('from')->value(),
                'to' => $request->string('to')->value(),
            ],
        ]);
    }

    public function historyPensioners(Request $request): JsonResponse
    {
        $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);

        $term = $request->string('q')->trim()->value();
        $query = Pensioner::query();
        if (preg_match('/^p-(\d+)$/iD', $term, $code) === 1) {
            $query->whereKey((int) $code[1]);
        } elseif ($term !== '') {
            $words = preg_split('/\s+/u', Pensioner::normalizeName($term), -1, PREG_SPLIT_NO_EMPTY) ?: [];
            foreach ($words as $word) {
                $pattern = '%'.strtr($word, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
                $query->whereRaw("search_name LIKE ? ESCAPE '!'", [$pattern]);
            }
        }

        $page = $query->orderBy('search_name')->orderBy('id')
            ->simplePaginate(20, ['id', 'full_name', 'active']);

        return response()->json([
            'data' => $page->getCollection()->map($this->historyPensioner(...))->all(),
            'has_more' => $page->hasMorePages(),
        ]);
    }

    /** @return array{id: int, code: string, full_name: string, active: bool} */
    private function historyPensioner(Pensioner $pensioner): array
    {
        return [
            'id' => $pensioner->id,
            'code' => Pensioner::codeFor($pensioner->id),
            'full_name' => $pensioner->full_name,
            'active' => $pensioner->active,
        ];
    }

    public function lookup(AttendanceLookupRequest $request, PensionerDirectory $directory, DiningLedger $ledger): JsonResponse
    {
        $operator = $request->operator();
        $canViewDirectory = DiningAccess::allows($operator, 'pensioners.view', 'pensioners.manage');
        $canViewDni = DiningAccess::allows($operator, 'pensioners.view', 'pensioners.manage', 'pensioners.update', 'pensioners.search');
        $canViewFingerprint = DiningAccess::allows($operator, 'pensioners.view', 'pensioners.manage', 'biometrics.enroll', 'identification.use');

        $term = $request->string('q')->trim()->value();
        $includeInactive = $canViewDirectory && $request->boolean('include_inactive');
        $query = Pensioner::query();

        if (! $includeInactive) {
            $query->where('active', true);
        }

        if ($term !== '') {
            $directory->search($query, $term);
        }

        $pensioners = $query
            ->orderBy('search_name')
            ->orderBy('id')
            ->limit(20)
            ->get(['id', 'full_name', 'dni', 'active', 'fingerprint_enrolled', 'balance_cents'])
            ->map(fn (Pensioner $p): array => [
                'id' => $p->id,
                'code' => Pensioner::codeFor($p->id),
                'full_name' => $p->full_name,
                ...($canViewDni ? ['dni' => $p->dni] : []),
                'active' => $p->active,
                ...($canViewFingerprint ? ['fingerprint_enrolled' => $p->fingerprint_enrolled] : []),
                'balance_cents' => $p->active ? $p->balance_cents : 0,
            ])
            ->values()
            ->all();

        $settings = $ledger->settings();

        return response()->json([
            'pensioners' => $pensioners,
            'context' => [
                'ticket_value_cents' => $settings->ticket_value_cents,
                'breakfast_price_cents' => $settings->breakfast_price_cents,
                'lunch_price_cents' => $settings->lunch_price_cents,
                'cash_open' => $ledger->openSession() !== null,
            ],
        ]);
    }

    public function store(ConfirmAttendanceRequest $request, RegisterAttendance $registration): RedirectResponse
    {
        [, $created] = $registration->confirm(
            $request->operator(),
            strtolower($request->string('idempotency_key')->value()),
            $request->integer('pensioner_id'),
            $request->string('source')->value(),
            $request->items(),
            $request->integer('tickets_count'),
            $request->pickup(),
            $request->extraSurchargeCents(),
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $created ? 'Atención registrada correctamente.' : 'La atención ya había sido confirmada.',
        ]);

        return back();
    }
}
