<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Lien d'activation d'un compte créé depuis ACC-07 étape 1 (F-AUTH-01 : « confirmer l'adresse e-mail »).
 * Le lien ouvre ACC-05 « Nouveau mot de passe » : confirmer l'adresse et choisir le mot de passe ne font
 * qu'une étape (décision du porteur, 2026-12-08, KNOWN_ISSUES §G1).
 */
class AccountActivationLink extends Notification
{
    use Queueable;

    public function __construct(private readonly string $token) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = rtrim((string) config('campus.frontend_url'), '/').'/activer-compte?token='.urlencode($this->token);

        return (new MailMessage)
            ->subject('CAMPUS CONNECT — confirmez votre adresse e-mail')
            ->line('Confirmez votre adresse et choisissez votre mot de passe pour activer votre compte.')
            ->action('Confirmer mon adresse', $url)
            ->line('Ce lien est valable 24 heures. Si vous n\'avez pas demandé de compte, ignorez ce message.');
    }
}
