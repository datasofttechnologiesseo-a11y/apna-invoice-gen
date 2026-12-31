<?php

namespace App\Console\Commands;

use App\Services\BroadcastSender;
use Illuminate\Console\Command;

class SendBroadcasts extends Command
{
    protected $signature = 'messages:send';

    protected $description = 'Send the next few emails of the messages an admin has started';

    public function handle(BroadcastSender $sender): int
    {
        $this->info($sender->run() . ' sent.');

        return self::SUCCESS;
    }
}
