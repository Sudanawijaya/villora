<?php

namespace App\Http\Middleware;

use App\Domain\Booking\Reservations;
use App\Domain\Demo\Sandbox;
use App\Domain\Operations\Visits;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class DemoSession
{
    public const ROLES = ['guest' => null, 'desk' => 'reception@example.test', 'clean' => 'housekeeping@example.test', 'owner' => 'demo@example.test'];

    public function handle(Request $request, Closure $next)
    {
        if (! app()->environment('demo')) {
            return $next($request);
        }
        Sandbox::guard();
        $session = $request->session();
        $key = $session->get('tour');
        if (! $key) {
            if ($request->is('demo', 'demo/start')) {
                return $next($request);
            }

            return redirect('/demo');
        }
        abort_unless(Sandbox::valid($key), 403);
        DB::select('select pg_advisory_lock(hashtext(?))', [$key]);
        try {
            if (! DB::table('pg_namespace')->where('nspname', $key)->exists()) {
                $session->invalidate();

                return redirect('/demo');
            }
            Sandbox::activate($key);
            if ($request->is('login', 'logout')) {
                return redirect('/demo');
            }
            if (! $request->is('demo', 'demo/*')) {
                $email = self::ROLES[$session->get('persona', 'guest')];
                if ($email) {
                    Auth::setUser(User::where('email', $email)->firstOrFail());
                }
                Carbon::setTestNow(Carbon::createFromTimestampUTC(time() + $session->get('offset')));
                Reservations::expire();
                Visits::nightly();
                if ($session->get('offline')) {
                    config(['concierge.token' => null]);
                }
            }

            return $next($request);
        } finally {
            Carbon::setTestNow();
            DB::select('select pg_advisory_unlock(hashtext(?))', [$key]);
        }
    }
}
