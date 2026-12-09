<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Information du titulaire après changement du mot de passe (F-AUTH-03 étape 4). */
class PasswordChanged extends Notification
{
    use Queueable;

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('CAMPUS CONNECT — mot de passe modifié')
            ->line('Le mot de passe de votre compte vient d\'être modifié. Toutes vos sessions ont été fermées.')
            ->line('Si vous n\'êtes pas à l\'origine de ce changement, contactez le support de votre établissement.');
    }
}
