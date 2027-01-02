<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EmailLog;
use App\Models\User;
use App\Support\AdminList;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Every email the site sent (App\Mail\Recording). */
class EmailController extends Controller
{
    public function index(Request $request): View
    {
        $emails = AdminList::period(EmailLog::query(), 'email_logs.created_at', $request)
            // The list does not need the text of each email.
            ->select(['id', 'user_id', 'kind', 'to_email', 'subject', 'status', 'error', 'attachments', 'created_at'])
            ->with('user:id,name,email')
            ->when(isset(EmailLog::KINDS[$request->query('kind')]), fn ($q) => $q->where('kind', $request->query('kind')))
            ->when($request->query('status') === 'failed', fn ($q) => $q->where('status', '!=', 'sent'))
            ->when($request->query('status') === 'sent', fn ($q) => $q->where('status', 'sent'))
            ->when($request->query('account') === 'none', fn ($q) => $q->where('kind', 'code')->whereNotIn('to_email', User::query()->select('email')))
            ->when((string) $request->query('search'), fn ($q, $s) => $q->where(fn ($w) => $w->whereLiteralLike('to_email', $s)->orWhereLiteralLike('subject', $s)
                ->orWhereHas('user', fn ($u) => $u->where(fn ($x) => $x->whereLiteralLike('name', $s)->orWhereLiteralLike('email', $s)))))
            ->orderByDesc('id')->paginate(40)->withQueryString();

        $week = EmailLog::where('created_at', '>=', now()->subDays(6)->startOfDay());
        $figures = [
            ['Today', EmailLog::where('created_at', '>=', today())->count(), 'Emails since midnight', ['period' => 'today']],
            ['Last 7 days', (clone $week)->count(), 'All kinds', ['period' => '7d']],
            ['Not sent', (clone $week)->where('status', '!=', 'sent')->count(), 'Last 7 days', ['status' => 'failed', 'period' => '7d']],
            ['Code sent, no account', (clone $week)->where('kind', 'code')->whereNotIn('to_email', User::query()->select('email'))->distinct()->count('to_email'), 'People who did not finish, 7 days', ['account' => 'none', 'period' => '7d']],
        ];

        return view('admin.emails.index', ['emails' => $emails, 'figures' => $figures, 'accounts' => $this->accounts($emails->pluck('to_email')->all())]);
    }

    public function show(EmailLog $email): View
    {
        return view('admin.emails.show', ['email' => $email, 'account' => $email->toCustomer() ? $email->user : ($this->accounts([$email->to_email])[mb_strtolower($email->to_email)] ?? $email->user)]);
    }

    /** Who these addresses belong to now. A sign-up code goes out before there is an account. @return array<string, User> */
    private function accounts(array $addresses): array
    {
        return User::whereIn('email', array_unique($addresses))->get(['id', 'name', 'email'])->keyBy(fn ($u) => mb_strtolower($u->email))->all();
    }
}
