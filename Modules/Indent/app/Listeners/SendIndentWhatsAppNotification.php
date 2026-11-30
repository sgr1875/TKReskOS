<?php

namespace Modules\Indent\Listeners;

use Illuminate\Support\Facades\Log;
use Modules\Indent\Events\IndentStatusChanged;
use Modules\Sms\Services\WhatsApp\WhatsAppService;
use Throwable;

/**
 * Sends a WhatsApp message to the indent requester on rejection, return, or issue.
 * Uses the branch's own WhatsApp instance. Failures are logged and never block the indent workflow.
 */
class SendIndentWhatsAppNotification
{
    public function handle(IndentStatusChanged $event): void
    {
        $requester = $event->indent->requester;
        $number = $requester?->phone;
        if (! $number) {
            return;
        }

        $whatsapp = app(WhatsAppService::class)->forBranch((int) $event->indent->branch_id);
        if (! $whatsapp->enabled()) {
            return;
        }

        $reference = (string) ($event->indent->number ?: $event->indent->id);
        $text = match ($event->status) {
            'rejected' => "Indent {$reference} was rejected.".($event->remarks ? " Reason: {$event->remarks}" : ''),
            'returned' => "Indent {$reference} was returned for clarification. Please review and resubmit.".($event->remarks ? " Remarks: {$event->remarks}" : ''),
            'issued' => "Indent {$reference} has been issued from the store.",
            'submitted' => "Indent {$reference} was submitted for approval.",
            'approved' => "Indent {$reference} is fully approved and queued at the store.",
            default => null,
        };
        if ($text === null) {
            return;
        }

        try {
            $whatsapp->sendText($number, $text);
        } catch (Throwable $e) {
            Log::warning('Indent WhatsApp notification failed.', ['indent_id' => $event->indent->id, 'error' => $e->getMessage()]);
        }
    }
}
