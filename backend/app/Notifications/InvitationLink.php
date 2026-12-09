<?php

namespace App\Notifications;

use App\Models\Institution;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Invitation nominative à durée limitée (F-ENS-01, F-AUTH-01). Le jeton n'est conservé que haché. */
class InvitationLink extends Notification
{
    use Queueable;

    public function __construct(private readonly string $token, private readonly int $institutionId, private readonly int $days) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $institution = Institution::query()->find($this->institutionId);
        $url = rtrim((string) config('campus.frontend_url'), '/').'/invitation?institution='.$this->institutionId.'&token='.urlencode($this->token);

        return (new MailMessage)
            ->subject('CAMPUS CONNECT — invitation de '.$institution?->name)
            ->line('Vous êtes invité(e) à rejoindre '.$institution?->name.' sur CAMPUS CONNECT.')
            ->action('Accepter l\'invitation', $url)
            ->line("Cette invitation est valable {$this->days} jours.");
    }
}
