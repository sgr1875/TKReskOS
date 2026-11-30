<?php

namespace Modules\Indent\Enums;

enum IndentDecision: string
{
    case Approve = 'approve';
    case Reject = 'reject';
    case Return = 'return';
}
