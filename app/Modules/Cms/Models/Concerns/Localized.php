<?php
namespace App\Modules\Cms\Models\Concerns;
trait Localized {
 public function localized(string $field, ?string $locale=null): ?string {
  $locale ??= app()->getLocale();
  foreach (array_unique([$locale,'en','ne','hi']) as $l) { $v=$this->{"{$field}_{$l}"} ?? null; if ($v!==null && $v!=='') return $v; }
  return null;
 }
}
