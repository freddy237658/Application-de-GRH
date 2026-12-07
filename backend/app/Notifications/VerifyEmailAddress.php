<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class VerifyEmailAddress extends Notification
{
    use Queueable;

    public function __construct(private readonly string $token) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = config('app.url').'/verify-email?'.http_build_query(['token' => $this->token]);

        return (new MailMessage)
            ->subject('Confirmez votre adresse e-mail INNOVPOINTAGE')
            ->greeting('Bonjour,')
            ->line('Confirmez votre adresse pour accéder à votre espace INNOVPOINTAGE.')
            ->action('Confirmer mon adresse', $url)
            ->line('Si vous n\'êtes pas à l\'origine de cette demande, ignorez cet e-mail.')
            ->salutation('L\'équipe INNOVPOINTAGE');
    }
}
