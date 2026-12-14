<?php

namespace App\Http\Controllers\Web\Admin;

use App\Modules\Admin\ReferenceDataDefinitions;

/**
 * Admin locales (reference data). Definitions (fields/rules/search)
 * live in ReferenceDataDefinitions, shared with the API v1 controllers.
 */
class LocaleController extends ReferenceController
{
    protected function modelClass(): string
    {
        return ReferenceDataDefinitions::modelClass('locales');
    }

    protected function resource(): string
    {
        return 'locales';
    }

    protected function permission(): string
    {
        return 'locales';
    }

    protected function auditPrefix(): string
    {
        return ReferenceDataDefinitions::auditPrefix('locales');
    }

    protected function searchable(): array
    {
        return ReferenceDataDefinitions::searchable('locales');
    }

    protected function orderBy(): string
    {
        return ReferenceDataDefinitions::orderBy('locales');
    }

    protected function defaultable(): bool
    {
        return ReferenceDataDefinitions::defaultable('locales');
    }

    protected function fields(): array
    {
        return ReferenceDataDefinitions::fields('locales');
    }

    protected function rules(?int $id): array
    {
        return ReferenceDataDefinitions::rules('locales', $id);
    }

    protected function normalize(array $data): array
    {
        return ReferenceDataDefinitions::normalize('locales', $data);
    }
}
