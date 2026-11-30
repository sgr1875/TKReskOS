<?php

namespace Modules\Sms\Enums;

use Modules\Support\Traits\EnumArrayable;
use Modules\Support\Traits\EnumTranslatable;

enum WhatsAppProvider: string
{
    use EnumArrayable, EnumTranslatable;

    case Evolution = 'evolution';
    case MetaCloud = 'meta_cloud';

    /** {@inheritDoc} */
    public static function getTransKey(): string
    {
        return 'sms::enums.whatsapp_providers';
    }
}
