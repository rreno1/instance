<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class VerifyAccountCode extends Notification
{
    public function __construct(public readonly string $code) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject('Verify your Tabo email')
            ->line('Your verification code is '.$this->code.'.')
            ->line('Enter this code only in Tabo, and only if you requested it. It expires in 10 minutes. Never share it with anyone.');
    }
}
