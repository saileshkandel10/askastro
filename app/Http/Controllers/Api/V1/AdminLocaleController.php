<?php

namespace App\Http\Controllers\Api\V1;

/** API v1 admin locales (reference data; see AdminReferenceController). */
class AdminLocaleController extends AdminReferenceController
{
    protected function resource(): string
    {
        return 'locales';
    }
}
