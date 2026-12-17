<?php
namespace App\Modules\Courses\Models\Concerns;
trait Localized
{
    public function localized(string $field, ?string $locale = null): ?string
    {
        $l = $locale ?: app()->getLocale();
        return $this->{$field.'_'.$l} ?: $this->{$field.'_en'};
    }
    public function localizedName(?string $locale = null): string { return (string) $this->localized('name', $locale); }
    public function localizedTitle(?string $locale = null): string { return (string) $this->localized('title', $locale); }
    public function localizedDescription(?string $locale = null): ?string { return $this->localized('description', $locale); }
}
