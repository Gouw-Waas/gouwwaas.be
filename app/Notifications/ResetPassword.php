<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword as BaseResetPassword;
use Illuminate\Notifications\Messages\MailMessage;

/** Dutch password reset e-mail. */
class ResetPassword extends BaseResetPassword
{
    public function toMail($notifiable): MailMessage
    {
        $url = $this->resetUrl($notifiable);
        $hours = intdiv(config('auth.passwords.'.config('auth.defaults.passwords').'.expire'), 60);

        return (new MailMessage)
            ->subject('Wachtwoord opnieuw instellen')
            ->greeting('Hallo '.$notifiable->name.'!')
            ->line('Je ontvangt deze e-mail omdat er een nieuw wachtwoord is aangevraagd voor je account op de website van Gouw Waas.')
            ->action('Nieuw wachtwoord kiezen', $url)
            ->line("Deze link is {$hours} uur geldig.")
            ->line('Heb je dit niet zelf aangevraagd en kan je nog gewoon inloggen? Dan hoef je niets te doen.')
            ->salutation('Groetjes, Gouw Waas');
    }
}
