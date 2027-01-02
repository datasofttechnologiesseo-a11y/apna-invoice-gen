<?php

namespace App\Mail\Recording;

use App\Models\EmailLog;
use Illuminate\Mail\Mailer;
use Illuminate\Mail\Transport\LogTransport;
use Symfony\Component\Mime\Email;

/** The ordinary mailer, which also writes down what it sent and what failed. */
class RecordedMailer extends Mailer
{
    private ?EmailLog $log = null;

    protected function shouldSendMessage($message, $data = [])
    {
        $send = parent::shouldSendMessage($message, $data);
        $this->log = $send ? Recorder::start($message, $data) : null;

        return $send;
    }

    protected function sendSymfonyMessage(Email $message)
    {
        [$log, $this->log] = [$this->log, null];
        try {
            $sent = parent::sendSymfonyMessage($message);
        } catch (\Throwable $e) {
            Recorder::finish($log, 'failed', $e);
            throw $e;
        }
        Recorder::finish($log, $this->transport instanceof LogTransport ? 'local' : 'sent');

        return $sent;
    }
}
