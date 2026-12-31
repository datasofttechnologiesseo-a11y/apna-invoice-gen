<?php

namespace App\Reports;

use App\Models\Company;
use App\Support\SubscriptionList;
use Illuminate\Http\Request;

/** Super-admin download of the subscriptions list, narrowed the way the page is. */
class AdminSubscriptionList extends Report
{
    public function __construct(Request $request)
    {
        parent::__construct((new Company())->forceFill(['name' => 'Apna Invoice', 'gstin' => null]), $request);
    }

    public function title(): string
    {
        return 'Subscriptions';
    }

    public function subtitle(): string
    {
        return SubscriptionList::GROUPS[(string) $this->request->query('group')] ?? 'All accounts';
    }

    public function filename(): string
    {
        return 'apna-invoice-subscriptions-' . now()->format('Y-m-d');
    }

    public function usesDates(): bool
    {
        return false;
    }

    public function landscape(): bool
    {
        return true;
    }

    public function columns(): array
    {
        return [
            ['key' => 'name', 'label' => 'Name', 'width' => 24],
            ['key' => 'email', 'label' => 'Email', 'width' => 30],
            ['key' => 'phone', 'label' => 'Mobile', 'width' => 16],
            ['key' => 'status', 'label' => 'Status', 'width' => 22],
            ['key' => 'start', 'label' => 'Started', 'type' => 'datetime'],
            ['key' => 'end', 'label' => 'Ends', 'type' => 'datetime'],
            ['key' => 'note', 'label' => 'Time left', 'width' => 20],
            ['key' => 'paid', 'label' => 'Total paid', 'type' => 'money', 'total' => true],
            ['key' => 'last_paid', 'label' => 'Last payment confirmed', 'type' => 'datetime'],
            ['key' => 'last_reminder', 'label' => 'Last reminder', 'type' => 'datetime'],
            ['key' => 'next_reminder', 'label' => 'Next reminder', 'type' => 'datetime'],
            ['key' => 'registered', 'label' => 'Registered on', 'type' => 'datetime'],
        ];
    }

    public function rows(): iterable
    {
        foreach (SubscriptionList::query($this->request)->lazy(500) as $u) {
            $s = SubscriptionList::describe($u);

            yield [
                'name' => $u->name, 'email' => $u->email, 'phone' => $u->phone,
                'status' => $s['label'] . ($s['pending'] ? ', payment to check' : ''),
                'start' => $s['start'], 'end' => $s['end'], 'note' => $s['note'], 'paid' => $s['paid'],
                'last_paid' => $s['last']?->reviewed_at, 'last_reminder' => $s['last_reminder']?->created_at,
                'next_reminder' => $s['next_reminder'], 'registered' => $u->created_at,
            ];
        }
    }
}
