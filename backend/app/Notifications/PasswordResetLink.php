<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Lien de réinitialisation à durée limitée (F-AUTH-03). Le jeton n'est jamais journalisé. */
class PasswordResetLink extends Notification
{
    use Queueable;

    public function __construct(private readonly string $token, private readonly int $ttlMinutes) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = rtrim((string) config('campus.frontend_url'), '/').'/mot-de-passe/reinitialiser?token='.urlencode($this->token);

        return (new MailMessage)
            ->subject('CAMPUS CONNECT — réinitialisation du mot de passe')
            ->line('Une réinitialisation du mot de passe de votre compte a été demandée.')
            ->action('Choisir un nouveau mot de passe', $url)
            ->line("Ce lien est valable {$this->ttlMinutes} minutes et ne peut être utilisé qu'une fois.")
            ->line("Si vous n'êtes pas à l'origine de cette demande, ignorez ce message.");
    }
}
