<?php

namespace Modules\Indent\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Modules\Indent\Models\Indent;

/**
 * Fired after an indent moves to a status the requester should hear about.
 * Only the requester is notified; the event carries no stock or price detail.
 */
class IndentStatusChanged
{
    use Dispatchable;

    public function __construct(
        public readonly Indent $indent,
        public readonly string $status,
        public readonly ?string $remarks = null,
    ) {}
}
