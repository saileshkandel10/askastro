<?php
namespace App\Modules\Courses\Notifications;
use App\Models\User;
use App\Modules\Notifications\Notifications\TemplatedNotification;
/** In-app Courses notification; localized lang fallback app.courses.notifications.{key}_*. */
class CourseNotification extends TemplatedNotification
{
    public function __construct(private readonly string $key, private readonly array $data = [], private readonly ?string $url = null) {}
    protected function templateKey(): string { return 'courses.'.$this->key; }
    protected function channels(): array { return ['database']; }
    protected function placeholders(User $user): array { return array_merge(['app_name'=>$this->appName(),'name'=>$user->name], $this->data); }
    protected function fallback(User $user): array
    {
        $locale = $user->locale ?: app()->getLocale();
        $replace = [];
        foreach ($this->placeholders($user) as $k=>$v) { $replace[':'.$k]=(string)($v ?? ''); }
        return [
            'subject'=>strtr((string) trans('app.courses.notifications.'.$this->key.'_subject',[],$locale),$replace),
            'body'=>strtr((string) trans('app.courses.notifications.'.$this->key.'_body',[],$locale),$replace),
        ];
    }
    public function toArray(object $notifiable): array
    {
        return array_merge(parent::toArray($notifiable),['courses_key'=>$this->key,'reference'=>$this->data['reference'] ?? null,'url'=>$this->url]);
    }
}
