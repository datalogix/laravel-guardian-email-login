<?php

namespace Datalogix\GuardianEmailLogin\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class EmailLoginNotification extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    /**
     * `url` without the link, `code` without the code: the mode of the fortress says which it sends.
     */
    public function __construct(
        public readonly ?string $url,
        public readonly int $minutes,
        public readonly ?string $code = null,
        public readonly int $codeMinutes = 10,
    ) {
        $this->locale(app()->getLocale());
        // It expires soon, so it goes where slow jobs don't hold it up.
        $this->onConnection(config('guardian.queues.codes.connection'));
        $this->onQueue(config('guardian.queues.codes.queue'));
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)
            ->subject(__(match (true) {
                $this->url === null => 'Your login code',
                $this->code === null => 'Your login link',
                default => 'Your login link and code',
            }))
            ->greeting(__('Hello!'));

        if ($this->url !== null) {
            $message
                ->line(__('Click the button below to log in to your account.'))
                ->action(__('Log in'), $this->url)
                ->line(__('This link expires in :count minutes and works only once.', ['count' => $this->minutes]));
        }

        if ($this->code !== null) {
            $message
                ->line(__($this->url === null ? 'Your login code is :code.' : 'Or enter this code where you asked for it: :code.', ['code' => $this->code]))
                ->line(__('This code expires in :count minutes and works only once, in the browser where you asked for it.', ['count' => $this->codeMinutes]))
                ->line(__('Never share this code with anyone.'));
        }

        // Whoever asked for a code waits for it in their own browser: told by the owner, it logs them in.
        return $message->line(__($this->code === null
            ? "If you didn't ask for it, no action is needed: nobody can log in without this e-mail."
            : "If you didn't ask for it, you can ignore this e-mail."));
    }
}
