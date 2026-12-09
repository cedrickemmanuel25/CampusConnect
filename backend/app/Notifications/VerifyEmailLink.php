<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Lien de confirmation de l'adresse e-mail (F-AUTH-01). */
class VerifyEmailLink extends Notification
{
    use Queueable;

    public function __construct(private readonly string $token) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = rtrim((string) config('campus.frontend_url'), '/').'/confirmer-email?token='.urlencode($this->token);

        return (new MailMessage)
            ->subject('CAMPUS CONNECT — confirmez votre adresse e-mail')
            ->line('Confirmez votre adresse pour pouvoir demander votre rattachement à un établissement.')
            ->action('Confirmer mon adresse', $url)
            ->line('Ce lien est valable 24 heures.');
    }
}
