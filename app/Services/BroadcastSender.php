<?php

namespace App\Services;

use App\Mail\BroadcastMail;
use App\Models\Broadcast;
use App\Models\BroadcastRecipient;
use App\Support\MessageAudience;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

/** Sends the waiting emails, a few each minute. */
class BroadcastSender
{
    /** Failing this many times in a row means the mail server, not the address. */
    private const GIVE_UP = 5;

    public function run(): int
    {
        // Cut off in the middle of one (a restart): it may have gone out, so it is not sent again.
        BroadcastRecipient::where('status', 'sending')->where('updated_at', '<', now()->subMinutes(10))
            ->update(['status' => 'unsure', 'note' => 'Interrupted while sending. It may have arrived.']);

        $sent = 0;
        $left = min((int) config('broadcasts.per_minute'), self::leftToday());
        foreach (Broadcast::where('channel', 'email')->where('status', 'sending')->orderBy('id')->get() as $broadcast) {
            if ($left > 0) {
                $n = $this->send($broadcast, $left);
                $sent += $n;
                $left -= $n;
            }
            $broadcast->refresh()->finishIfDone();
        }

        return $sent;
    }

    public static function leftToday(): int
    {
        return max(0, (int) config('broadcasts.per_day') - BroadcastRecipient::where('sent_at', '>=', now()->startOfDay())
            ->whereHas('broadcast', fn ($q) => $q->where('channel', 'email'))->count());
    }

    private function send(Broadcast $broadcast, int $limit): int
    {
        $sent = $failed = 0;
        foreach ($broadcast->recipients()->where('status', 'waiting')->orderBy('id')->limit($limit)->get() as $r) {
            // Stopped by the admin in the meantime.
            if (Broadcast::whereKey($broadcast->id)->value('status') !== 'sending') {
                break;
            }
            // Taken by this run only.
            if (! BroadcastRecipient::whereKey($r->id)->where('status', 'waiting')->update(['status' => 'sending', 'updated_at' => now()])) {
                continue;
            }
            $user = MessageAudience::reachable(User::query()->whereNull('users.erased_at')->with('companies'), 'email', $broadcast->kind)->find($r->user_id);
            if (! $user) {
                $r->forceFill(['status' => 'skipped', 'note' => $broadcast->isOffer() ? 'Unsubscribed, or the account was closed.' : 'The account was closed.'])->save();

                continue;
            }
            try {
                Mail::to($user->email)->send(new BroadcastMail($broadcast, $user));
            } catch (\Throwable $e) {
                report($e);
                $r->forceFill(['status' => 'failed', 'note' => 'The mail server did not accept it.'])->save();
                if (++$failed >= self::GIVE_UP) {
                    $broadcast->forceFill(['status' => 'paused'])->save();
                    break;
                }

                continue;
            }
            // Outside the try: a slip in saving this must not count as "not sent" and send it again.
            $r->forceFill(['status' => 'sent', 'note' => null, 'sent_at' => now()])->save();
            $sent++;
            $failed = 0;
        }

        return $sent;
    }
}
