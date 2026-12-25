<?php

namespace App\Support;

use Illuminate\Http\Request;

/** What this device may keep, and for whom, so the app opens without internet. */
final class Offline
{
    /** Pages a browser keeps a copy of. Settings, admin and account pages are not here. */
    private const PAGES = [
        'dashboard', 'help',
        'invoices.index', 'invoices.create', 'invoices.show',
        'quotations.index', 'quotations.create', 'quotations.show',
        'customers.index', 'customers.create', 'customers.ledger',
        'vendors.index', 'vendors.ledger',
        'products.index', 'products.create', 'products.stock', 'products.search',
        'purchases.index', 'purchases.create', 'purchases.show',
        'finance.expenses', 'finance.expenses.create',
        'finance.cash-memos.index', 'finance.cash-memos.create', 'finance.cash-memos.show',
        'finance.index', 'finance.aging', 'finance.gstr1', 'finance.gstr2b', 'finance.gstr3b', 'finance.returns',
        'advances.index', 'advances.show', 'reports.index', 'reports.show', 'bank.index',
    ];

    /** Fetched ahead, so they open offline even if not visited on this device yet. */
    private const READY = [
        'dashboard', 'invoices.create', 'invoices.index', 'customers.index', 'customers.create', 'products.index', 'products.create',
        'quotations.index', 'quotations.create', 'finance.expenses', 'finance.expenses.create', 'finance.cash-memos.create', 'purchases.index', 'purchases.create',
    ];

    /** Forms that may be filled without internet and sent later. */
    public const FORMS = [
        'invoices.store', 'invoices.finalize', 'invoices.payments', 'quotations.store', 'customers.store', 'customers.quick-create',
        'products.store', 'products.quick-create', 'finance.expenses.store', 'finance.cash-memos.store', 'purchases.store',
    ];

    /** Names the person and the business, so copies and entries never cross over. */
    public static function key(Request $request): ?string
    {
        $user = Team::realUser();
        if (! $user || $request->session()->has('impersonator_id')) {
            return null;
        }

        return substr(hash_hmac('sha256', 'offline|' . $user->id . '|' . $user->active_company_id, (string) config('app.key')), 0, 32);
    }

    /** When an entry sent later was made on the device; null for anything else. */
    public static function enteredAt(Request $request): ?\Illuminate\Support\Carbon
    {
        $at = $request->header('X-Offline-At');

        return is_string($at) && preg_match('/^\d{4}-\d\d-\d\dT[\d:.]+Z$/', $at)
            ? rescue(fn () => \Illuminate\Support\Carbon::parse($at)->setTimezone(config('app.timezone')), null, false) : null;
    }

    public static function keepsCopy(Request $request): bool
    {
        return $request->isMethod('GET') && $request->routeIs(...self::PAGES)
            // Pages opened to do something once (issue, download, tour) are not kept.
            && ! $request->hasAny(['issue', 'download', 'tour', 'speak'])
            && (! $request->routeIs('products.search') || $request->boolean('all'));
    }

    /** @return list<string> */
    public static function readyPages(): array
    {
        $urls = array_map(fn ($r) => route($r, [], false), array_values(array_filter(self::READY, fn ($r) => Team::can($r))));
        if (Team::can('products.search')) {
            $urls[] = route('products.search', ['all' => 1], false);
        }

        return $urls;
    }
}
