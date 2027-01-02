<?php

namespace App\Mail\Recording;

use Illuminate\Mail\MailManager;

class RecordedMailManager extends MailManager
{
    /** As in the framework, with our mailer. */
    public function build($config)
    {
        $mailer = new RecordedMailer($config['name'] ?? 'ondemand', $this->app['view'], $this->createSymfonyTransport($config), $this->app['events']);

        if ($this->app->bound('queue')) {
            $mailer->setQueue($this->app['queue']);
        }

        return $mailer;
    }
}
