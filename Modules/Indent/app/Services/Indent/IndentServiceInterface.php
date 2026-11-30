<?php

namespace Modules\Indent\Services\Indent;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Indent\Models\Indent;
use Modules\User\Models\User;

interface IndentServiceInterface
{
    /**
     * Paginated indents for the actor's branch scope, filtered by status, department, date and number.
     *
     * @param  array<string, mixed>  $filters
     */
    public function paginate(array $filters = [], int $perPage = 20): LengthAwarePaginator;

    public function find(int $id): Indent;

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): Indent;

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(int $id, array $data, User $actor): Indent;

    public function submit(int $id, User $actor): Indent;

    public function withdraw(int $id, User $actor): Indent;

    /**
     * @param  array<string, mixed>  $data
     */
    public function decide(int $id, array $data, User $actor): Indent;
}
