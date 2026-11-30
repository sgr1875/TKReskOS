<?php

namespace Modules\Core\Traits;

use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Modules\Branch\Models\Branch;
use Modules\Core\Support\Tenancy\CurrentCompany;

/**
 * Company ownership for every tenant record.
 *
 * Reads: signed-in users only see rows from their own company.
 * Creates: company_id is taken from the current user, or the default company without a user.
 * Writes: a record may not point at a branch that belongs to another company.
 *
 * Branch scoping (HasBranch) still applies on top of this.
 *
 * @property int|null $company_id
 */
trait HasCompany
{
    /**
     * The company key.
     */
    const COMPANY_COLUMN_NAME = 'company_id';

    /**
     * Boot the company ownership constraints.
     */
    public static function bootHasCompany(): void
    {
        static::addGlobalScope('company_permission', function (Builder $builder): void {
            $companyId = CurrentCompany::id();

            if ($companyId !== null) {
                $builder->where($builder->getModel()->qualifyColumn(self::COMPANY_COLUMN_NAME), $companyId);
            }
        });

        static::creating(function ($model): void {
            if (! CurrentCompany::enabled()) {
                return;
            }

            if (empty($model->{self::COMPANY_COLUMN_NAME})) {
                $model->{self::COMPANY_COLUMN_NAME} = CurrentCompany::idForWrite();
            }

            static::assertBranchBelongsToCompany($model);
        });

        static::updating(function ($model): void {
            if (! CurrentCompany::enabled()) {
                return;
            }

            static::assertBranchBelongsToCompany($model);
        });
    }

    /**
     * Refuse a branch link to a branch in a different company.
     */
    protected static function assertBranchBelongsToCompany($model): void
    {
        if (empty($model->branch_id)) {
            return;
        }

        $branchCompanyId = Branch::query()
            ->withoutGlobalScopes()
            ->whereKey($model->branch_id)
            ->value(self::COMPANY_COLUMN_NAME);

        if ($branchCompanyId !== null && (int) $branchCompanyId !== (int) $model->{self::COMPANY_COLUMN_NAME}) {
            throw new DomainException('Branch belongs to a different company.');
        }
    }

    /**
     * Scope a query to one company, ignoring the current user (for admin and system work).
     */
    public function scopeWhereCompany(Builder $query, int $id): void
    {
        $query->where(self::COMPANY_COLUMN_NAME, $id);
    }

    /**
     * Scope a query without the company permission scope.
     */
    public function scopeWithOutGlobalCompanyPermission(Builder $query): void
    {
        $query->withOutGlobalScope('company_permission');
    }
}
