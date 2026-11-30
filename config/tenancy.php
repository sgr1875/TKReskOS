<?php

return [
    /*
     * Company tenancy. Keep false until the company migrations have run on the target database.
     * When false, company scoping, company_id writes and branch-company checks are all skipped.
     */
    'enabled' => (bool) env('TENANCY_ENABLED', false),
];
