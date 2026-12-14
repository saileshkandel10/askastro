<?php

namespace App\Http\Controllers\Web\Admin;

use App\Modules\Admin\ReferenceDataDefinitions;

/**
 * Admin countries (reference data). Definitions (fields/rules/search)
 * live in ReferenceDataDefinitions, shared with the API v1 controllers.
 */
class CountryController extends ReferenceController
{
    protected function modelClass(): string
    {
        return ReferenceDataDefinitions::modelClass('countries');
    }

    protected function resource(): string
    {
        return 'countries';
    }

    protected function permission(): string
    {
        return 'countries';
    }

    protected function auditPrefix(): string
    {
        return ReferenceDataDefinitions::auditPrefix('countries');
    }

    protected function searchable(): array
    {
        return ReferenceDataDefinitions::searchable('countries');
    }

    protected function orderBy(): string
    {
        return ReferenceDataDefinitions::orderBy('countries');
    }

    protected function fields(): array
    {
        return ReferenceDataDefinitions::fields('countries');
    }

    protected function rules(?int $id): array
    {
        return ReferenceDataDefinitions::rules('countries', $id);
    }

    protected function normalize(array $data): array
    {
        return ReferenceDataDefinitions::normalize('countries', $data);
    }
}
