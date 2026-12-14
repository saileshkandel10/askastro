<?php

namespace App\Http\Controllers\Api\V1;

/** API v1 admin countries (reference data; see AdminReferenceController). */
class AdminCountryController extends AdminReferenceController
{
    protected function resource(): string
    {
        return 'countries';
    }
}
