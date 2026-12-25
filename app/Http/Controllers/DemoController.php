<?php

namespace App\Http\Controllers;

use App\Domain\Demo\Sandbox;
use App\Domain\Demo\Scenario;
use App\Http\Middleware\DemoSession;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class DemoController
{
    public function show(Request $request)
    {
        $active = $request->session()->has('tour');

        return response()->view('demo', [
            'active' => $active, 'day' => session('day', 1), 'offline' => session('offline', false),
            'stays' => $active ? DB::table('reservations')->where('status', 'confirmed')->count() : 0,
            'tasks' => $active ? DB::table('tasks')->where('status', '!=', 'done')->count() : 0,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function control(Request $request, string $action)
    {
        $session = $request->session();
        $old = $session->get('tour');
        if ($action === 'start' || $action === 'reset') {
            abort_unless($action === 'start' ? ! $old : ($old && $request->boolean('confirm')), 409);
            $key = Sandbox::fresh($old);
            Carbon::setTestNow();
            $session->invalidate();
            $session->regenerateToken();
            $session->put('tour', $key);
            $this->clock($request, 1);

            return redirect('/demo')->with('notice', $old ? 'Demo kembali ke kondisi awal.' : 'Ruang demo siap. Pilih peran untuk mulai.');
        }
        abort_unless($old, 403);
        if ($action === 'clock') {
            $day = $request->integer('day');
            abort_unless(in_array($day, Scenario::DAYS, true) && $day > $session->get('day'), 422);
            $this->clock($request, $day);

            return redirect('/demo');
        }
        if ($action === 'toggle') {
            $session->put('offline', ! $session->get('offline'));

            return redirect('/demo');
        }
        abort_unless(array_key_exists($action, DemoSession::ROLES), 404);
        $session->put('persona', $action);

        return redirect(match ($action) {
            'guest' => '/stay/aruna-demo'.($session->get('day') === 1 ? '?check_in=2027-07-10&check_out=2027-07-13&guests=2' : ''),
            'desk' => '/app/aruna-demo/today',
            'clean' => '/app/aruna-demo/tasks',
            'owner' => '/app/aruna-demo/insights?from=2027-06-28&to=2027-07-01',
        });
    }

    private function clock(Request $request, int $day): void
    {
        $request->session()->put(['day' => $day, 'offset' => Carbon::create(2027, 7, $day, $day === 13 ? 11 : 14, 0, 0, 'Asia/Makassar')->timestamp - time()]);
    }
}
