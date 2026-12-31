<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** Vérifie la configuration des e-mails (Resend en production) en envoyant un message de test. */
class SendTestMail extends Command
{
    protected $signature = 'innov:mail:test {email : Adresse qui recevra le message}';

    protected $description = 'Envoie un e-mail de test pour vérifier la configuration (Resend)';

    public function handle(): int
    {
        $to = (string) $this->argument('email');
        if (! filter_var($to, FILTER_VALIDATE_EMAIL)) {
            $this->error('Adresse e-mail invalide.');

            return self::FAILURE;
        }
        try {
            Mail::raw("Bonjour,\n\nCe message confirme que les e-mails d'INNOVPOINTAGE partent correctement (".config('mail.default').').', function ($m) use ($to) {
                $m->to($to)->subject('INNOVPOINTAGE : test d’envoi');
            });
        } catch (Throwable $e) {
            $this->error('Échec de l’envoi : '.$e->getMessage());

            return self::FAILURE;
        }
        $this->info("Message envoyé à {$to} via « ".config('mail.default').' » depuis '.config('mail.from.address').'.');

        return self::SUCCESS;
    }
}
