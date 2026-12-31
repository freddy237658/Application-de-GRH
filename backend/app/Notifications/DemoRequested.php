<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Nouvelle demande de démonstration, envoyée en file d'attente (reprise si l'e-mail échoue). */
class DemoRequested extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [30, 120, 600, 3600];

    /** @param array<string, mixed> $details */
    public function __construct(public readonly array $details) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Demande de démonstration : '.$this->value('organization'))
            ->view(['text' => 'mail.demo-requested'], ['rows' => [
                'Nom' => $this->value('name'),
                'Téléphone' => $this->value('phone'),
                'Organisation' => $this->value('organization'),
                'Ville' => $this->value('city'),
                'Secteur' => $this->value('sector'),
                'Nombre d\'employés' => $this->value('headcount'),
            ], 'messageText' => $this->value('message')]);
    }

    private function value(string $key): string
    {
        $value = $this->details[$key] ?? null;

        return is_string($value) && trim($value) !== '' ? trim($value) : 'Non précisé';
    }
}
