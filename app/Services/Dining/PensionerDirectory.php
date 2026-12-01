<?php

namespace App\Services\Dining;

use App\Enums\Dining\CashMovementType;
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
        return CashMovement::query()->where('pensioner_id', $pensioner->id)->whereIn('type', [
            CashMovementType::TicketCredit->value,
            CashMovementType::CashPayment->value,
        ]);
    }

    /**
     * @param  Builder<Attendance>|Builder<CashMovement>  $query
     * @param  array<literal-string, literal-string>  $sums
     * @return list<array<string, int|string>>
     */
    public function monthly(Builder $query, array $sums): array
    {
        $monthExpression = match ($query->getModel()->getConnection()->getDriverName()) {
            'sqlite' => "strftime('%Y-%m', service_date)",
            'pgsql' => "to_char(service_date, 'YYYY-MM')",
            'sqlsrv' => 'CONVERT(char(7), service_date, 126)',
            default => "DATE_FORMAT(service_date, '%Y-%m')",
        };
        $query = $query->toBase()
            ->selectRaw($monthExpression.' AS report_month')
            ->selectRaw('COUNT(*) AS entries')
            ->groupByRaw($monthExpression);
        foreach ($sums as $field => $expression) {
            $query->selectRaw('COALESCE(SUM('.$expression.'), 0) AS '.$field);
        }

        $rows = [];
        foreach ($query->orderByDesc('report_month')->get() as $month) {
            $row = ['month' => $month->report_month, 'entries' => (int) $month->entries];
            foreach (array_keys($sums) as $field) {
                $row[$field] = (int) $month->{$field};
            }

            $rows[] = $row;
        }

        return $rows;
    }
}
