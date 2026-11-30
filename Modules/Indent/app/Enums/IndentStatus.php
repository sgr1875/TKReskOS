<?php

namespace Modules\Indent\Enums;

enum IndentStatus: string
{
    case Draft = 'draft';
    case PendingApproval = 'pending_approval';
    case Returned = 'returned';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Withdrawn = 'withdrawn';
    case Cancelled = 'cancelled';
    case StoreQueue = 'store_queue';
    case PartiallyIssued = 'partially_issued';
    case Issued = 'issued';
    case ShortIssued = 'short_issued';
    case PartiallyReceived = 'partially_received';
    case Received = 'received';

    /**
     * Only drafts and indents returned for clarification can be edited.
     */
    public function isEditable(): bool
    {
        return in_array($this, [self::Draft, self::Returned], true);
    }

    /**
     * Indents still in the requester's hands can be withdrawn.
     */
    public function isWithdrawable(): bool
    {
        return in_array($this, [self::Draft, self::PendingApproval, self::Returned], true);
    }

    public function isTerminal(): bool
    {
        return in_array($this, [self::Approved, self::Rejected, self::Withdrawn, self::Cancelled], true);
    }
}
