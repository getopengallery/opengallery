<?php

namespace App\Notifications;

use Filament\Support\Icons\Heroicon;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Security notice: someone got through the first step of signing in to the
 * account and then entered too many wrong two-factor codes. Sent at most once
 * per SecurityNotices::LOCKOUT_QUIET_SECONDS.
 */
class SignInCodesBlocked extends InAppNotification
{
    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return $this->channels(queued: false);
    }

    public function inAppData(): array
    {
        return [];
    }

    public static function message(array $data): InAppMessage
    {
        return new InAppMessage(
            title: __('Logging in to your account was blocked for a short time'),
            body: __('Someone got past your password and then tried too many two-factor codes. Nobody got in. If this was not you, choose a new password right away.'),
            url: route('profile.edit'),
            icon: Heroicon::OutlinedShieldExclamation,
            color: 'warning',
        );
    }

    public function toMail(object $notifiable): MailMessage
    {
        $site = config('app.name');

        return (new MailMessage)
            ->subject(__('Several wrong sign-in codes for your account at :site', ['site' => $site]))
            ->greeting(__('Hello :name,', ['name' => $notifiable->name]))
            ->line(__('Someone got past your password for :site and then tried too many two-factor codes, so logging in is blocked for a short time.', ['site' => $site]))
            ->line(__('Nobody got in. If this was not you, choose a new password right away.'))
            ->action(__('Choose a new password'), route('password.request'));
    }
}
