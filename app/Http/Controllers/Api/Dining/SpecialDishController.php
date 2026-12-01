<?php

namespace App\Http\Controllers\Api\Dining;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Dining\WriteSpecialDishRequest;
use App\Http\Resources\Api\Dining\SpecialDishResource;
use App\Models\SpecialDish;
use App\Models\User;
use App\Services\Dining\DiningAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class SpecialDishController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $operator = $request->user();
        $canManage = $operator instanceof User && DiningAccess::allows($operator, 'settings.manage');

        $query = SpecialDish::query();

        if (! $canManage) {
            $query->where('active', true);
        } elseif ($request->has('active')) {
            $query->where('active', $request->boolean('active'));
        }

        return SpecialDishResource::collection(
            $query->orderBy('name')->orderBy('id')->get(),
        );
    }

    public function store(WriteSpecialDishRequest $request): JsonResponse
    {
        $data = $request->validated();

        $dish = SpecialDish::query()->create([
            'name' => $data['name'],
            'price_cents' => $data['price_cents'],
            'active' => $data['active'] ?? true,
        ]);

        return (new SpecialDishResource($dish))->response()->setStatusCode(201);
    }

    public function update(WriteSpecialDishRequest $request, SpecialDish $specialDish): SpecialDishResource
    {
        $specialDish->update($request->validated());

        return new SpecialDishResource($specialDish->refresh());
    }

    public function destroy(SpecialDish $specialDish): Response
    {
        $specialDish->delete();

        return response()->noContent();
    }
}
