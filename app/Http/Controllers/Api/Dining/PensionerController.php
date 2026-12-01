<?php

namespace App\Http\Controllers\Api\Dining;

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
use App\Services\Dining\DiningAccess;
use App\Services\Dining\PensionerDirectory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PensionerController extends Controller
{
    public function __construct(private PensionerDirectory $directory) {}

    public function index(PensionerIndexRequest $request): AnonymousResourceCollection
    {
        $operator = $request->operator();
        $directory = DiningAccess::allows($operator, 'pensioners.view', 'pensioners.manage');
        $canSearch = DiningAccess::allows($operator, 'pensioners.search');
        $purpose = $request->string('purpose', $directory || $canSearch ? 'directory' : 'attendance')->value();
        $term = $request->string('q')->trim()->value();
        $pensioners = Pensioner::query();
        if ($purpose === 'attendance') {
            abort_unless(DiningAccess::allows($operator, 'attendance.register'), 403);
            $pensioners->where('active', true);
        } else {
            abort_unless($directory || ($canSearch && $term !== ''), 403);
        }

        if ($term !== '') {
            $this->directory->search($pensioners, $term);
        }

        match ($request->string('filter')->value()) {
            'active' => $pensioners->where('active', true),
            'inactive' => $pensioners->where('active', false),
            'enrolled' => $pensioners->where('fingerprint_enrolled', true),
            default => null,
        };

        foreach (['active', 'fingerprint_enrolled'] as $flag) {
            if ($request->has($flag)) {
                $pensioners->where($flag, $request->boolean($flag));
            }
        }

        $page = $pensioners->orderBy('search_name')->orderBy('id')->paginate($request->pageSize())->withQueryString();

        return $directory && $purpose === 'directory'
            ? PensionerResource::collection($page)
            : PensionerSummaryResource::collection($page);
    }

    public function store(WritePensionerRequest $request): JsonResponse
    {
        $pensioner = $this->directory->save(new Pensioner, $request->validated());

        return (new PensionerResource($pensioner))->response()->setStatusCode(201);
    }

    public function identified(Pensioner $pensioner): JsonResponse
    {
        return response()->json(['data' => [
            'id' => $pensioner->id,
            'full_name' => $pensioner->full_name,
            'active' => $pensioner->active,
            'fingerprint_enrolled' => $pensioner->fingerprint_enrolled,
            'balance_cents' => $pensioner->balance_cents,
        ]]);
    }

    public function show(PensionerDetailRequest $request, Pensioner $pensioner): JsonResponse
    {
        $operator = $request->operator();
        $data = ['pensioner' => new PensionerResource($pensioner)];

        if (DiningAccess::allows($operator, 'consumptions.view')) {
            $history = $this->directory->consumptions($pensioner);
            $data['monthly']['consumptions'] = $this->directory->monthly(clone $history, [
                'breakfasts' => 'breakfasts',
                'lunches' => 'lunches',
                'consumption_cents' => 'consumption_cents',
            ]);
            $data['consumptions'] = DirectoryAttendanceResource::collection(
                $history->with('items')->orderByDesc('service_date')->orderByDesc('id')
                    ->paginate($request->pageSize(), pageName: 'consumptions_page')->withQueryString(),
            )->response($request)->getData(true);
        }

        if (DiningAccess::allows($operator, 'payments.view')) {
            $history = $this->directory->payments($pensioner);
            $data['monthly']['payments'] = $this->directory->monthly(clone $history, [
                'tickets_count' => 'ticket_count',
                'amount_cents' => 'amount_cents',
            ]);
            $data['payments'] = PaymentResource::collection(
                $history->orderByDesc('service_date')->orderByDesc('id')
                    ->paginate($request->pageSize(), pageName: 'payments_page')->withQueryString(),
            )->response($request)->getData(true);
        }

        return response()->json(['data' => $data]);
    }

    public function update(WritePensionerRequest $request, Pensioner $pensioner): PensionerResource
    {
        return new PensionerResource($this->directory->save($pensioner, $request->validated()));
    }

    public function status(PensionerStatusRequest $request, Pensioner $pensioner): PensionerSummaryResource
    {
        return new PensionerSummaryResource(
            $this->directory->save($pensioner, ['active' => $request->boolean('active')]),
        );
    }

    public function fingerprint(FingerprintStatusRequest $request, Pensioner $pensioner): PensionerSummaryResource
    {
        return new PensionerSummaryResource(
            $this->directory->save($pensioner, ['fingerprint_enrolled' => $request->boolean('fingerprint_enrolled')]),
        );
    }
}
