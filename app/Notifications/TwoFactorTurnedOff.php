<?php

namespace App\Notifications;

use Filament\Support\Icons\Heroicon;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Security notice: the account's two-factor sign-in was turned off, by its
 * owner or by someone who manages users (App\Support\SecurityNotices).
 */
class TwoFactorTurnedOff extends InAppNotification
{
    /** @param  ?string  $turnedOffBy  name of the person who turned it off, when it was not the owner */
    public function __construct(public ?string $turnedOffBy = null) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return $this->channels(queued: false);
    }

    public function inAppData(): array
    {
        return ['by' => $this->turnedOffBy];
    }

    public static function message(array $data): InAppMessage
    {
        return new InAppMessage(
            title: filled($data['by'] ?? null)
                ? __(':person turned off your two-factor sign-in', ['person' => $data['by']])
                : __('Two-factor sign-in was turned off'),
            body: __('Your account is now protected by your password only. If you did not expect this, choose a new password and turn two-factor sign-in on again.'),
            url: route('profile.edit'),
            icon: Heroicon::OutlinedShieldExclamation,
        );
    }

    public function toMail(object $notifiable): MailMessage
    {
        $site = config('app.name');

        return (new MailMessage)
            ->subject(__('Two-factor sign-in was turned off at :site', ['site' => $site]))
            ->greeting(__('Hello :name,', ['name' => $notifiable->name]))
            ->line($this->turnedOffBy
                ? __(':person turned off two-factor sign-in for your account at :site.', ['person' => $this->turnedOffBy, 'site' => $site])
                : __('Two-factor sign-in was turned off for your account at :site.', ['site' => $site]))
            ->line(__('Your account is now protected by your password only. If you did not expect this, choose a new password and turn two-factor sign-in on again.'))
            ->action(__('Open profile'), route('profile.edit'));
    }
}
