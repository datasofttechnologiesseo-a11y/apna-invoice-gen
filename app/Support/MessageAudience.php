<?php

namespace App\Support;

use App\Models\Invoice;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who an admin message goes to, and who of them may get it. Offers go only to
 * people who agreed to them (DPDP Act); messages about the account may go to all.
 */
class MessageAudience
{
    public const GROUPS = [
        'no_invoice' => 'No invoice issued yet',
        'quiet' => 'No invoice in the last 30 days',
        'used_up' => 'Used the included invoices, not subscribed',
        'active' => 'Subscribed',
        'ending' => 'Subscription ending within 7 days',
        'ended' => 'Subscription ended, not renewed',
        'early' => 'Early access',
    ];

    /** @param array{who?: string, group?: ?string, state?: int|string|null, users?: list<int>} $a */
    public static function pick(array $a): Builder
    {
        if (($a['who'] ?? 'all') === 'users') {
            return User::query()->whereNull('users.erased_at')->whereIn('users.id', $a['users'] ?? []);
        }
        // Account owners. Staff logins can be picked by hand.
        $query = SubscriptionList::accounts();
        if (($a['who'] ?? 'all') === 'group') {
            $query = self::group($query, (string) ($a['group'] ?? ''));
        }

        return $query->when((int) ($a['state'] ?? 0), fn ($q, $id) => $q->whereHas('companies', fn ($c) => $c->where('state_id', $id)));
    }

    private static function group(Builder $query, string $group): Builder
    {
        $issued = fn ($q) => $q->whereNotNull('finalized_at')->when(Invoice::documentTypesReady(), fn ($w) => $w->where('document_type', 'invoice'));

        return match ($group) {
            'no_invoice' => $query->whereDoesntHave('invoices', $issued),
            'quiet' => $query->whereHas('invoices', $issued)->whereDoesntHave('invoices', fn ($q) => $issued($q)->where('finalized_at', '>=', now()->subDays(30))),
            'used_up' => SubscriptionList::inGroup($query, 'included')->whereHas('invoices', $issued, '>=', (int) config('billing.included_invoices')),
            'active', 'ending', 'ended', 'early' => SubscriptionList::inGroup($query, $group),
            default => $query->whereRaw('1 = 0'),
        };
    }

    public static function reachable(Builder $query, string $channel, string $kind): Builder
    {
        $channel === 'whatsapp'
            ? $query->whereNotNull('users.phone')->where('users.phone', '!=', '')
            : $query->whereNotNull('users.email_verified_at');

        return $kind === 'offer' ? self::agreed($query, $channel) : $query;
    }

    /** The latest answer counts: a yes that was taken back is a no. */
    private static function agreed(Builder $query, string $channel): Builder
    {
        $type = User::consentType($channel);

        return $query->whereIn('users.id', fn ($q) => $q->select('user_id')->from('user_consents')->where('given', true)
            ->whereIn('id', fn ($w) => $w->selectRaw('max(id)')->from('user_consents')->where('consent_type', $type)->whereNotNull('user_id')->groupBy('user_id')));
    }

    /** @return array{chosen: int, reached: int, no_contact: int, not_agreed: int} */
    public static function counts(array $a, string $channel, string $kind): array
    {
        $chosen = self::pick($a)->count();
        // A number that is too short to be one cannot be opened in WhatsApp.
        $count = fn (string $kind) => $channel === 'whatsapp'
            ? self::reachable(self::pick($a), $channel, $kind)->pluck('users.phone')->filter(fn ($p) => Invoice::whatsAppNumber($p))->count()
            : self::reachable(self::pick($a), $channel, $kind)->count();
        $contact = $count('account');
        $reached = $count($kind);

        return ['chosen' => $chosen, 'reached' => $reached, 'no_contact' => $chosen - $contact, 'not_agreed' => $contact - $reached];
    }

    /** In words, for the list of messages. */
    public static function describe(array $a): string
    {
        $n = count($a['users'] ?? []);
        $who = match ($a['who'] ?? 'all') {
            'users' => $n . ' chosen ' . ($n === 1 ? 'user' : 'users'),
            'group' => self::GROUPS[$a['group'] ?? ''] ?? 'A group',
            default => 'Everyone',
        };
        $state = ($a['who'] ?? 'all') !== 'users' && ! empty($a['state']) ? \App\Models\State::find($a['state'])?->name : null;

        return $who . ($state ? ', ' . $state : '');
    }
}
