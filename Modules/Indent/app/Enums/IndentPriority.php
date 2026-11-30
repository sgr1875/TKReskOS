<?php

namespace Modules\Indent\Enums;

enum IndentPriority: string
{
    case Normal = 'normal';
    case Urgent = 'urgent';
    case Critical = 'critical';
}
