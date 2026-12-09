<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Réponse à une demande de création de compte pour une adresse déjà active : l'API répond de façon
 * neutre (pas de divulgation de l'existence du compte) et le titulaire est prévenu par e-mail.
 */
class AccountAlreadyExists extends Notification
{
    use Queueable;

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $base = rtrim((string) config('campus.frontend_url'), '/');

        return (new MailMessage)
            ->subject('CAMPUS CONNECT — votre compte existe déjà')
            ->line('Une création de compte a été demandée avec votre adresse, qui possède déjà un compte.')
            ->action('Se connecter', $base.'/connexion')
            ->line('Mot de passe oublié ? Demandez un nouveau lien depuis l\'écran de connexion. Si vous n\'êtes pas à l\'origine de cette demande, ignorez ce message.');
    }
}
