<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Support\AdminAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The code screen in front of the admin panel. */
class ConfirmController extends Controller
{
    public function show(Request $request): RedirectResponse|View
    {
        if (AdminAccess::isOpen($request)) {
            return redirect()->route('admin.dashboard');
        }
        $problem = AdminAccess::codeWaiting($request) ? null : AdminAccess::send($request);
        [$name, $domain] = array_pad(explode('@', (string) $request->user()->email, 2), 2, '');

        return view('admin.confirm', [
            'problem' => $problem,
            'sentTo' => mb_substr($name, 0, 2) . '***@' . $domain,
            'wait' => AdminAccess::resendIn($request),
            // Flashed on this request or the one before it.
            'devCode' => $request->session()->get('admin_dev_code'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'digits:6']], ['code.*' => 'Enter the 6 digits from the email.']);

        if ($problem = AdminAccess::confirm($request, $data['code'])) {
            AuditLog::record('admin.code_wrong', 'A wrong admin code was entered');

            return back()->withErrors(['code' => $problem]);
        }
        AuditLog::record('admin.opened', 'Admin panel opened');

        $next = $request->session()->pull('admin_next', route('admin.dashboard'));
        $typed = $request->session()->pull('admin_input');

        return $typed
            ? redirect()->to($next)->withInput($typed)->with('status', 'The panel was locked, so that was not saved. What you typed is still here. Save it again.')
            : redirect()->to($next);
    }

    public function resend(Request $request): RedirectResponse
    {
        if (AdminAccess::resendIn($request) > 0) {
            return back();
        }
        $problem = AdminAccess::send($request);

        return $problem ? back()->withErrors(['code' => $problem]) : back()->with('status', 'A new code is on its way.');
    }

    public function lock(Request $request): RedirectResponse
    {
        AdminAccess::lock($request);
        AuditLog::record('admin.locked', 'Admin panel locked');

        return redirect()->route('dashboard')->with('status', 'The admin panel is locked.');
    }
}
