<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Welcome email with a link to choose a password (valid 7 days).
 */
class InviteUser extends Notification
{
    public function __construct(private string $token) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = route('invitation.show', ['token' => $this->token, 'email' => $notifiable->email]);

        return (new MailMessage)
            ->subject(__('mail.invite.subject'))
            ->greeting(__('mail.invite.greeting', ['name' => $notifiable->name]))
            ->line(__('mail.invite.line1'))
            ->action(__('mail.invite.action'), $url)
            ->line(__('mail.invite.line2'))
            ->salutation(__('mail.invite.salutation'));
    }
}
