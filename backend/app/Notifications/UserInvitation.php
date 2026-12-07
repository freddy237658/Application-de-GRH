<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class UserInvitation extends Notification
{
    use Queueable;

    public function __construct(
        private readonly string $token,
        private readonly string $organizationName,
        private readonly string $inviterName,
        private readonly int $ttlHours,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = config('app.url').'/accept-invitation?'.http_build_query(['token' => $this->token]);
        $days = intdiv($this->ttlHours, 24);

        return (new MailMessage)
            ->subject("Invitation à rejoindre {$this->organizationName} sur INNOVPOINTAGE")
            ->greeting('Bonjour,')
            ->line("{$this->inviterName} vous invite à gérer les présences de {$this->organizationName} sur INNOVPOINTAGE.")
            ->action('Activer mon compte', $url)
            ->line($days > 0 ? "Ce lien est valable {$days} jour(s)." : "Ce lien est valable {$this->ttlHours} heure(s).")
            ->line('Si vous n\'attendiez pas cette invitation, ignorez cet e-mail.')
            ->salutation('L\'équipe INNOVPOINTAGE');
    }
}
