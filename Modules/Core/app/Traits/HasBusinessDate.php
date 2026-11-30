<?php

namespace Modules\Core\Traits;

use Modules\Branch\Models\Branch;
use Modules\Core\Support\Business\BusinessDate;

/**
 * Stores the business date on a critical transaction when it is created.
 * Requires a branch_id column. The date comes from the branch's timezone and day start time.
 *
 * @property string|null $business_date
 */
trait HasBusinessDate
{
    public static function bootHasBusinessDate(): void
    {
        static::creating(function ($model): void {
            if (! empty($model->business_date)) {
                return;
            }

            $branch = empty($model->branch_id)
                ? null
                : Branch::query()->withoutGlobalScopes()->whereKey($model->branch_id)->first(['id', 'timezone', 'business_day_starts_at']);

            $timezone = $branch?->timezone ?: config('app.timezone', 'UTC');
            $dayStartsAt = $branch?->business_day_starts_at ?: BusinessDate::DEFAULT_DAY_STARTS_AT;

            $model->business_date = BusinessDate::for(now(), $timezone, (string) $dayStartsAt);
        });
    }
}
