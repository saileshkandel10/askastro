<?php

namespace App\Modules\Admin;

use App\Modules\Platform\Models\Country;
use App\Modules\Platform\Models\Currency;
use App\Modules\Platform\Models\Locale;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/**
 * Single source of truth for admin reference data (countries / currencies /
 * locales): model, audit prefix, searchable/order columns, form fields,
 * validation rules and normalization. Shared by the web admin panel
 * (ReferenceController subclasses) and the API v1 admin controllers so the
 * two surfaces cannot drift apart. Mutations themselves live in
 * AdminManagementService (audited, delete/default protections).
 */
final class ReferenceDataDefinitions
{
    /** @return list<string> */
    public static function resources(): array
    {
        return ['countries', 'currencies', 'locales'];
    }

    /** @return class-string<Model> */
    public static function modelClass(string $resource): string
    {
        return match ($resource) {
            'countries' => Country::class,
            'currencies' => Currency::class,
            'locales' => Locale::class,
            default => throw new InvalidArgumentException("Unknown reference resource [{$resource}]."),
        };
    }

    /** Audit action prefix, e.g. "platform.country". */
    public static function auditPrefix(string $resource): string
    {
        return match ($resource) {
            'countries' => 'platform.country',
            'currencies' => 'platform.currency',
            'locales' => 'platform.locale',
            default => throw new InvalidArgumentException("Unknown reference resource [{$resource}]."),
        };
    }

    /** Singular key used in API payloads, e.g. "country". */
    public static function singular(string $resource): string
    {
        return match ($resource) {
            'countries' => 'country',
            'currencies' => 'currency',
            'locales' => 'locale',
            default => throw new InvalidArgumentException("Unknown reference resource [{$resource}]."),
        };
    }

    /** @return list<string> columns searched by the index search box */
    public static function searchable(string $resource): array
    {
        return match ($resource) {
            'countries' => ['name', 'iso2', 'iso3', 'currency_code'],
            'currencies' => ['name', 'code', 'symbol'],
            'locales' => ['name', 'code', 'native_name'],
            default => throw new InvalidArgumentException("Unknown reference resource [{$resource}]."),
        };
    }

    public static function orderBy(string $resource): string
    {
        return $resource === 'currencies' ? 'code' : 'sort_order';
    }

    /** Currencies/locales have exactly one default; countries do not. */
    public static function defaultable(string $resource): bool
    {
        return in_array($resource, ['currencies', 'locales'], true);
    }

    /**
     * Field definitions: name => [label i18n key, type, options?]
     * type: text|number|checkbox|select. Drives the generic Vue form and
     * the API row shape.
     *
     * @return array<string, array{label: string, type: string, options?: array<string, string>}>
     */
    public static function fields(string $resource): array
    {
        return match ($resource) {
            'countries' => [
                'name' => ['label' => 'app.admin.field_name', 'type' => 'text'],
                'iso2' => ['label' => 'app.admin.field_iso2', 'type' => 'text'],
                'iso3' => ['label' => 'app.admin.field_iso3', 'type' => 'text'],
                'phone_code' => ['label' => 'app.admin.field_phone_code', 'type' => 'text'],
                'currency_code' => ['label' => 'app.admin.field_currency_code', 'type' => 'text'],
                'sort_order' => ['label' => 'app.admin.field_sort_order', 'type' => 'number'],
                'is_active' => ['label' => 'app.admin.field_active', 'type' => 'checkbox'],
            ],
            'currencies' => [
                'code' => ['label' => 'app.admin.field_code', 'type' => 'text'],
                'name' => ['label' => 'app.admin.field_name', 'type' => 'text'],
                'symbol' => ['label' => 'app.admin.field_symbol', 'type' => 'text'],
                'exponent' => ['label' => 'app.admin.field_exponent', 'type' => 'number'],
                'is_active' => ['label' => 'app.admin.field_active', 'type' => 'checkbox'],
                'is_default' => ['label' => 'app.admin.field_default', 'type' => 'checkbox'],
            ],
            'locales' => [
                'code' => ['label' => 'app.admin.field_code', 'type' => 'text'],
                'name' => ['label' => 'app.admin.field_name', 'type' => 'text'],
                'native_name' => ['label' => 'app.admin.field_native_name', 'type' => 'text'],
                'direction' => ['label' => 'app.admin.field_direction', 'type' => 'select',
                    'options' => ['ltr' => 'LTR', 'rtl' => 'RTL']],
                'sort_order' => ['label' => 'app.admin.field_sort_order', 'type' => 'number'],
                'is_active' => ['label' => 'app.admin.field_active', 'type' => 'checkbox'],
                'is_default' => ['label' => 'app.admin.field_default', 'type' => 'checkbox'],
            ],
            default => throw new InvalidArgumentException("Unknown reference resource [{$resource}]."),
        };
    }

    /** @return array<string, mixed> validation rules; $id is null on create */
    public static function rules(string $resource, ?int $id): array
    {
        return match ($resource) {
            'countries' => [
                'name' => ['required', 'string', 'max:100'],
                'iso2' => ['required', 'string', 'size:2', Rule::unique('countries', 'iso2')->ignore($id)],
                'iso3' => ['required', 'string', 'size:3', Rule::unique('countries', 'iso3')->ignore($id)],
                'phone_code' => ['required', 'string', 'max:8'],
                'currency_code' => ['required', 'string', 'size:3'],
                'sort_order' => ['sometimes', 'integer', 'min:0', 'max:10000'],
                'is_active' => ['sometimes', 'boolean'],
            ],
            'currencies' => [
                'code' => ['required', 'string', 'size:3', Rule::unique('currencies', 'code')->ignore($id)],
                'name' => ['required', 'string', 'max:100'],
                'symbol' => ['required', 'string', 'max:8'],
                'exponent' => ['required', 'integer', 'min:0', 'max:6'],
                'is_active' => ['sometimes', 'boolean'],
                'is_default' => ['sometimes', 'boolean'],
            ],
            'locales' => [
                'code' => ['required', 'string', 'max:10', 'regex:/^[a-z]{2}(-[A-Za-z]{2,})?$/',
                    Rule::unique('locales', 'code')->ignore($id)],
                'name' => ['required', 'string', 'max:100'],
                'native_name' => ['required', 'string', 'max:100'],
                'direction' => ['required', Rule::in(['ltr', 'rtl'])],
                'sort_order' => ['sometimes', 'integer', 'min:0', 'max:10000'],
                'is_active' => ['sometimes', 'boolean'],
                'is_default' => ['sometimes', 'boolean'],
            ],
            default => throw new InvalidArgumentException("Unknown reference resource [{$resource}]."),
        };
    }

    /** Upper-case code fields before validation so uniqueness is case-safe. */
    public static function uppercaseCodes(string $resource, Request $request): void
    {
        $fields = $resource === 'locales' ? [] : ['iso2', 'iso3', 'currency_code', 'code'];
        foreach ($fields as $field) {
            if (is_string($request->input($field))) {
                $request->merge([$field => strtoupper(trim($request->input($field)))]);
            }
        }
    }

    /**
     * Normalize validated input (upper-case codes, boolean defaults).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function normalize(string $resource, array $data): array
    {
        if ($resource === 'countries') {
            $data['iso2'] = strtoupper($data['iso2']);
            $data['iso3'] = strtoupper($data['iso3']);
            $data['currency_code'] = strtoupper($data['currency_code']);
        }
        if ($resource === 'currencies') {
            $data['code'] = strtoupper($data['code']);
        }
        $data['is_active'] = (bool) ($data['is_active'] ?? false);
        if (self::defaultable($resource)) {
            $data['is_default'] = (bool) ($data['is_default'] ?? false);
        }

        return $data;
    }

    /** @return array<string, mixed> row shape shared by web props and API */
    public static function props(string $resource, Model $row): array
    {
        $props = ['id' => $row->getKey()];
        foreach (array_keys(self::fields($resource)) as $name) {
            $props[$name] = $row->{$name};
        }

        return $props;
    }
}
