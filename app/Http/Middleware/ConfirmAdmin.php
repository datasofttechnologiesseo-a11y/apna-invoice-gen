<?php

namespace App\Http\Middleware;

use App\Support\AdminAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Asks for the emailed code before any admin page, and again after a break. */
class ConfirmAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        if (AdminAccess::isOpen($request)) {
            AdminAccess::seen($request);

            return $next($request);
        }
        if ($request->expectsJson() || $request->ajax()) {
            return response()->json(['message' => 'The admin panel is locked. Open it in another tab, enter the code, then try again.'], 423);
        }
        if ($request->isMethod('GET')) {
            // A download would leave them on this screen: open its list instead.
            $request->session()->put('admin_next', str_ends_with($request->path(), '/export') ? url(substr($request->path(), 0, -7)) : $request->fullUrl());
        } else {
            // Something was being saved: bring the page back with what was typed.
            $before = url()->previous();
            $request->session()->put('admin_next', str_starts_with($before, url('/admin')) ? $before : route('admin.dashboard'));
            $request->session()->put('admin_input', $request->except(['_token', '_method', 'password', 'password_confirmation', ...array_keys($request->allFiles())]));
        }

        return redirect()->route('admin.confirm');
    }
}
