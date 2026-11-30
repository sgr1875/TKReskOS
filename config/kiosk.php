<?php

return [
    /*
     * Reasons staff can pick when temporarily closing the kiosk. Edit this list to add or remove reasons.
     */
    'temp_close_reasons' => [
        'Kitchen issue',
        'Equipment breakdown',
        'Power or network issue',
        'Staff shortage',
        'Cleaning in progress',
        'Other',
    ],

    /* Message shown to customers while the kiosk is temporarily closed. */
    'temp_close_message' => 'Kiosk will resume soon.',

    /*
     * Emergency override. When true, the kiosk accepts orders at any time: the opening
     * hours and the staff temporary-close switch are both ignored. Use only for an
     * urgent or unplanned opening; set back to false afterwards.
     * Env: KIOSK_EMERGENCY_OPEN=true|false
     */
    'emergency_open' => (bool) env('KIOSK_EMERGENCY_OPEN', false),
];
