<?php

namespace App\Services\Dining;

use App\Models\Attendance;
use App\Models\CashMovement;
use App\Models\Pensioner;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PensionerDirectory
{
    /** @param array<string, mixed> $attributes */
    public function save(Pensioner $pensioner, array $attributes): Pensioner
    {
        try {
            return DB::transaction(function () use ($pensioner, $attributes): Pensioner {
                $pensioner->fill($attributes)->save();
                if ($pensioner->id > Pensioner::MAX_ID) {
                    throw ValidationException::withMessages(['pensioner' => 'Se agotaron los identificadores disponibles.']);
                }

                if ($pensioner->wasRecentlyCreated || $pensioner->wasChanged()) {
                    DiningVersions::advance(DiningVersions::PENSIONERS);
                }

                return $pensioner->refresh();
            });
        } catch (UniqueConstraintViolationException $exception) {
            $errors = [];
            foreach (['dni' => 'El DNI', 'user_id' => 'El usuario'] as $field => $label) {
                if (isset($attributes[$field]) && Pensioner::query()->where($field, $attributes[$field])
                    ->when($pensioner->exists, fn (Builder $query) => $query->whereKeyNot($pensioner->id))->exists()) {
                    $errors[$field] = $label.' ya está vinculado a otra ficha.';
                }
            }

            if ($errors === []) {
                throw $exception;
            }

            throw ValidationException::withMessages($errors);
        }
    }

    /** @param Builder<Pensioner> $pensioners */
    public function search(Builder $pensioners, string $term): void
    {
        if (preg_match('/^p-(\d+)$/iD', $term, $code) === 1) {
            $pensioners->whereKey((int) $code[1]);

            return;
        }

        $terms = preg_split('/\s+/u', Pensioner::normalizeName($term), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        foreach ($terms as $word) {
            $pattern = '%'.strtr($word, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $pensioners->where(function (Builder $query) use ($pattern): void {
                $query->whereRaw("search_name LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("dni LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("phone LIKE ? ESCAPE '!'", [$pattern]);
            });
        }
    }

    /** @return Builder<Attendance> */
    public function consumptions(Pensioner $pensioner): Builder
    {
        return Attendance::query()->where('pensioner_id', $pensioner->id)->where('consumption_cents', '>', 0);
    }

    /** @return Builder<CashMovement> */
    public function payments(Pensioner $pensioner): Builder
    {
        return CashMovement::query()->where('pensioner_id', $pensioner->id)->whereIn('type', ['ticket_credit', 'cash_payment']);
    }

    /**
     * @param  Builder<Attendance>|Builder<CashMovement>  $query
     * @param  array<literal-string, literal-string>  $sums
     * @return list<array<string, int|string>>
     */
    public function monthly(Builder $query, array $sums): array
    {
        $query->select('service_date')->groupBy('service_date')->selectRaw('COUNT(*) AS entries');
        foreach ($sums as $field => $expression) {
            $query->selectRaw('COALESCE(SUM('.$expression.'), 0) AS '.$field);
        }

        $months = [];
        $fields = ['entries', ...array_keys($sums)];
        foreach ($query->toBase()->orderByDesc('service_date')->get() as $day) {
            $month = substr($day->service_date, 0, 7);
            $months[$month] ??= array_fill_keys($fields, 0);
            foreach ($fields as $field) {
                $months[$month][$field] += (int) $day->{$field};
            }
        }

        $rows = [];
        foreach ($months as $month => $totals) {
            $rows[] = ['month' => $month, ...$totals];
        }

        return $rows;
    }
}
