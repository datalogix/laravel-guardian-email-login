<?php

namespace Datalogix\GuardianEmailLogin\Tests\Concerns;

use Datalogix\GuardianEmailLogin\Notifications\EmailLoginNotification;
use Illuminate\Support\Facades\Notification;

/**
 * The login e-mail sent to a user, while notifications are faked.
 */
trait ReadsEmailLoginNotifications
{
    protected function notificationOf($user): EmailLoginNotification
    {
        $sent = null;

        Notification::assertSentTo($user, EmailLoginNotification::class, function (EmailLoginNotification $notification) use (&$sent): true {
            $sent = $notification;

            return true;
        });

        return $sent;
    }

    protected function codeSentTo($user): string
    {
        return $this->notificationOf($user)->code;
    }

    protected function linkSentTo($user): string
    {
        return $this->notificationOf($user)->url;
    }
}
