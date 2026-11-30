<?php

namespace Modules\Indent\Enums;

enum IndentItemStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case PartiallyApproved = 'partially_approved';
    case Rejected = 'rejected';
}
