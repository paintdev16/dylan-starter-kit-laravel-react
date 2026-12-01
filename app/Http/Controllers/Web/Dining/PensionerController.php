<?php

namespace App\Http\Controllers\Web\Dining;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Dining\FingerprintStatusRequest;
use App\Http\Requests\Api\Dining\PensionerDetailRequest;
use App\Http\Requests\Api\Dining\PensionerIndexRequest;
use App\Http\Requests\Api\Dining\PensionerStatusRequest;
use App\Http\Requests\Api\Dining\WritePensionerRequest;
use App\Http\Resources\Api\Dining\DirectoryAttendanceResource;
use App\Http\Resources\Api\Dining\PaymentResource;
use App\Http\Resources\Api\Dining\PensionerResource;
use App\Http\Resources\Api\Dining\PensionerSummaryResource;
use App\Models\Pensioner;
use App\Models\User;
use App\Services\Dining\DiningAccess;
use App\Services\Dining\PensionerDirectory;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class PensionerController extends Controller
{
    public function __construct(private PensionerDirectory $directory) {}

    public function index(PensionerIndexRequest $request): Response
    {
        $operator = $request->operator();
        $canViewDirectory = DiningAccess::allows($operator, 'pensioners.view', 'pensioners.manage');
        $canSearch = DiningAccess::allows($operator, 'pensioners.search');
        $term = $request->string('q')->trim()->value();
        $filter = $request->string('filter', 'all')->value();

        $query = Pensioner::query();

        if (! $canViewDirectory && (! $canSearch || $term === '')) {
            $query->whereRaw('1 = 0');
        } else {
            if ($term !== '') {
                $this->directory->search($query, $term);
            }

            match ($filter) {
                'active' => $query->where('active', true),
                'inactive' => $query->where('active', false),
                'enrolled' => $query->where('fingerprint_enrolled', true),
                default => null,
            };
        }

        $page = $query
            ->orderBy('search_name')
            ->orderBy('id')
            ->paginate($request->integer('per_page', 15))
            ->withQueryString();

        $users = [];
        if (DiningAccess::allows($operator, 'pensioners.create', 'pensioners.update', 'pensioners.manage')) {
            $linkedUserIds = Pensioner::query()->whereNotNull('user_id')->pluck('user_id')->all();
            $users = User::query()->orderBy('name')->limit(200)->get(['id', 'name', 'email'])->map(fn (User $u): array => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'linked' => in_array($u->id, $linkedUserIds, true),
            ])->values()->all();
        }

        $pensionerCollection = $canViewDirectory
            ? PensionerResource::collection($page)
            : PensionerSummaryResource::collection($page);

        return Inertia::render('dining/pensioners/index', [
            'pensioners' => $pensionerCollection->response($request)->getData(true),
            'filters' => [
                'q' => $term,
                'filter' => in_array($filter, ['active', 'inactive', 'enrolled'], true) ? $filter : 'all',
            ],
            'users' => $users,
            'searchOnly' => ! $canViewDirectory && $canSearch,
            'canFilterByFingerprint' => DiningAccess::canViewFingerprint($operator),
        ]);
    }

    public function show(PensionerDetailRequest $request, Pensioner $pensioner): Response
    {
        $operator = $request->operator();

        $consumptions = null;
        $monthlyConsumptions = [];
        if (DiningAccess::allows($operator, 'consumptions.view')) {
            $history = $this->directory->consumptions($pensioner);
            $monthlyConsumptions = $this->directory->monthly(clone $history, [
                'breakfasts' => 'breakfasts',
                'lunches' => 'lunches',
                'consumption_cents' => 'consumption_cents',
            ]);
            $consumptions = DirectoryAttendanceResource::collection(
                $history->with('items')->orderByDesc('service_date')->orderByDesc('id')
                    ->paginate(10, pageName: 'consumptions_page')->withQueryString(),
            )->response($request)->getData(true);
        }

        $payments = null;
        $monthlyPayments = [];
        if (DiningAccess::allows($operator, 'payments.view')) {
            $history = $this->directory->payments($pensioner);
            $monthlyPayments = $this->directory->monthly(clone $history, [
                'tickets_count' => 'ticket_count',
                'amount_cents' => 'amount_cents',
            ]);
            $payments = PaymentResource::collection(
                $history->orderByDesc('service_date')->orderByDesc('id')
                    ->paginate(10, pageName: 'payments_page')->withQueryString(),
            )->response($request)->getData(true);
        }

        $users = [];
        if (DiningAccess::allows($operator, 'pensioners.update', 'pensioners.manage')) {
            $linkedUserIds = Pensioner::query()
                ->whereNotNull('user_id')
                ->whereKeyNot($pensioner->id)
                ->pluck('user_id')
                ->all();

            $users = User::query()->orderBy('name')->limit(200)->get(['id', 'name', 'email'])->map(fn (User $u): array => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'linked' => in_array($u->id, $linkedUserIds, true),
            ])->values()->all();
        }

        return Inertia::render('dining/pensioners/show', [
            'pensioner' => (new PensionerResource($pensioner))->resolve($request),
            'monthly' => [
                'consumptions' => $monthlyConsumptions,
                'payments' => $monthlyPayments,
            ],
            'consumptions' => $consumptions,
            'payments' => $payments,
            'users' => $users,
        ]);
    }

    public function store(WritePensionerRequest $request): RedirectResponse
    {
        $this->directory->save(new Pensioner, $request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Ficha de pensionista registrada.']);

        return back();
    }

    public function update(WritePensionerRequest $request, Pensioner $pensioner): RedirectResponse
    {
        $this->directory->save($pensioner, $request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Ficha de pensionista actualizada.']);

        return back();
    }

    public function status(PensionerStatusRequest $request, Pensioner $pensioner): RedirectResponse
    {
        $active = $request->boolean('active');
        $this->directory->save($pensioner, ['active' => $active]);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $active ? 'Pensionista activado.' : 'Pensionista desactivado.',
        ]);

        return back();
    }

    public function fingerprint(FingerprintStatusRequest $request, Pensioner $pensioner): RedirectResponse
    {
        $enrolled = $request->boolean('fingerprint_enrolled');
        $this->directory->save($pensioner, ['fingerprint_enrolled' => $enrolled]);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $enrolled ? 'Huella biométrica registrada.' : 'Enrolamiento de huella removido.',
        ]);

        return back();
    }
}
