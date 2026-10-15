<?php

namespace Datalogix\GuardianMagicLink\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class MagicLinkNotification extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $url,
        public readonly int $minutes,
    ) {
        $this->locale(app()->getLocale());
        // It expires soon, so it goes where slow jobs don't hold it up.
        $this->onConnection(config('guardian.queues.codes.connection'));
        $this->onQueue(config('guardian.queues.codes.queue'));
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('Your sign-in link'))
            ->greeting(__('Hello!'))
            ->line(__('Click the button below to sign in to your account.'))
            ->action(__('Sign in'), $this->url)
            ->line(__('This link expires in :count minutes and works only once.', ['count' => $this->minutes]))
            ->line(__("If you didn't ask for it, no action is needed: nobody can sign in without this e-mail."));
    }
}
