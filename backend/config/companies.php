<?php

return [
    'countries' => ['US'],
    'organization_types' => ['LLC', 'Corp'],
    'us_regions' => explode(' ', 'AL AK AZ AR CA CO CT DE DC FL GA HI ID IL IN IA KS KY LA ME MD MA MI MN MS MO MT NE NV NH NJ NM NY NC ND OH OK OR PA RI SC SD TN TX UT VT VA WA WV WI WY AS GU MP PR VI AA AE AP'),
    'tax_hash_key' => env('COMPANY_TAX_KEY'),
    'idempotency_hours' => 24,
];
