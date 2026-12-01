<?php

namespace Modules\Order\Services\WhatsApp;

use Illuminate\Support\Facades\DB;
use Modules\Sms\Services\WhatsApp\WhatsAppService;
use Modules\User\Models\User;
use Modules\User\Services\Customer\CustomerService;

/**
 * Saves a WhatsApp number as a customer. The name comes from Evolution (the WhatsApp display name for
 * that number); when WhatsApp has no name, the customer is saved as "WhatsApp <number>".
 * An existing customer with the same phone is left unchanged.
 */
class WhatsAppCustomerSync
{
    public function __construct(
        private WhatsAppService $whatsapp,
        private CustomerService $customers,
    ) {}

    /**
     * @return array{status: string, customer_id: ?int, name: ?string}
     */
    public function sync(string $number, string $source): array
    {
        $digits = preg_replace('/\D+/', '', $number) ?? '';
        if (strlen($digits) < 8 || strlen($digits) > 15) {
            return ['status' => 'invalid_number', 'customer_id' => null, 'name' => null];
        }

        // Indian numbers are stored the way the ERP already stores customers: national number plus IN.
        $phone = $digits;
        $iso = null;
        if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            $phone = substr($digits, 2);
            $iso = 'IN';
        }

        // Match on the last 10 digits, ignoring "+", spaces and dashes, so "+918190001155" and "8190001155" are the same customer.
        $tail = substr($phone, -10);
        $existing = DB::table('users')
            ->whereNull('deleted_at')
            ->whereRaw("REPLACE(REPLACE(REPLACE(phone, '+', ''), ' ', ''), '-', '') LIKE ?", ['%'.$tail])
            ->value('id');
        if ($existing) {
            return ['status' => 'exists', 'customer_id' => (int) $existing, 'name' => null];
        }

        $name = $this->whatsapp->contactName($digits);
        $name = $name !== null ? trim(preg_replace('/\s+/', ' ', $name)) : '';
        if ($name === '') {
            $name = 'WhatsApp '.$phone;
        }

        /** @var User $customer */
        $customer = $this->customers->store([
            'name' => mb_substr($name, 0, 190),
            'phone' => $phone,
            'phone_country_iso_code' => $iso,
            'is_active' => true,
            'customer_type' => 'regular',
            'note' => 'Added from WhatsApp ('.$source.')',
        ]);

        return ['status' => 'created', 'customer_id' => (int) $customer->id, 'name' => $customer->name];
    }
}
