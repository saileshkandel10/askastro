<?php

namespace App\Http\Controllers\Web\Admin;

use App\Modules\Admin\ReferenceDataDefinitions;

/**
 * Admin currencies (reference data). Definitions (fields/rules/search)
 * live in ReferenceDataDefinitions, shared with the API v1 controllers.
 */
class CurrencyController extends ReferenceController
{
    protected function modelClass(): string
    {
        return ReferenceDataDefinitions::modelClass('currencies');
    }

    protected function resource(): string
    {
        return 'currencies';
    }

    protected function permission(): string
    {
        return 'currencies';
    }

    protected function auditPrefix(): string
    {
        return ReferenceDataDefinitions::auditPrefix('currencies');
    }

    protected function searchable(): array
    {
        return ReferenceDataDefinitions::searchable('currencies');
    }

    protected function orderBy(): string
    {
        return ReferenceDataDefinitions::orderBy('currencies');
    }

    protected function defaultable(): bool
    {
        return ReferenceDataDefinitions::defaultable('currencies');
    }

    protected function fields(): array
    {
        return ReferenceDataDefinitions::fields('currencies');
    }

    protected function rules(?int $id): array
    {
        return ReferenceDataDefinitions::rules('currencies', $id);
    }

    protected function normalize(array $data): array
    {
        return ReferenceDataDefinitions::normalize('currencies', $data);
    }
}
