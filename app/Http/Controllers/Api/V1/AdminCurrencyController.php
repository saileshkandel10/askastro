<?php

namespace App\Http\Controllers\Api\V1;

/** API v1 admin currencies (reference data; see AdminReferenceController). */
class AdminCurrencyController extends AdminReferenceController
{
    protected function resource(): string
    {
        return 'currencies';
    }
}
