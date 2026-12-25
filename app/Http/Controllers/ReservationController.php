<?php

namespace App\Http\Controllers;

use App\Domain\Booking\Reservations;
use App\Domain\Booking\Simulator;
use App\Domain\Identity\TenantAccess;
use App\Models\Tenant;
use App\Models\Unit;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class ReservationController extends Controller
{
    private function fingerprint(Request $request): string
    {
        return hash('sha256', $request->session()->getId());
    }

    private function quote(Request $request, string $id): object
    {
        return DB::table('quotes')->where('id', $id)->where('session_hash', $this->fingerprint($request))->firstOrFail();
    }

    private function once(Request $request, string $tenant, string $operation, callable $run, int $status = 200)
    {
        $key = $request->header('Idempotency-Key');
        abort_unless(is_string($key) && preg_match('/^[a-zA-Z0-9_-]{8,100}$/D', $key), 422, 'Kunci permintaan diperlukan.');
        $scope = hash('sha256', json_encode([$tenant, $this->fingerprint($request), $request->user()?->id, $operation, $key]));
        $body = $request->all();
        ksort($body);
        $hash = hash('sha256', json_encode($body));
        $result = DB::transaction(function () use ($scope, $hash, $tenant, $run) {
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?,0))', [$scope]);
            $old = DB::table('idempotency_keys')->where('scope', $scope)->first();
            if ($old) {
                abort_if($old->request_hash !== $hash, 409, 'Kunci sudah dipakai untuk data berbeda.');

                return json_decode($old->result, true);
            }
            $result = $run();
            DB::table('idempotency_keys')->insert(['scope' => $scope, 'tenant_id' => $tenant, 'request_hash' => $hash, 'result' => json_encode($result), 'created_at' => now()]);

            return $result;
        }, 3);

        return response()->json($result, isset($result['changed']) ? 409 : $status);
    }

    private function meta(object $r): array
    {
        $t = Tenant::whereKey($r->tenant_id)->where('status', 'active')->firstOrFail();
        $unit = Unit::where('tenant_id', $t->id)->findOrFail($r->unit_id);
        $media = $unit->media()->orderBy('sort_order')->first();
        $photo = $media && $unit->published_at && ! $unit->safety_hold && $unit->property->publication_status === 'published' ? "/stay/$t->slug/units/$unit->id/photos/$media->id" : null;

        return ['photo' => $photo, 'site' => $t->only('slug', 'name'), 'villa' => $unit->name, 'unitId' => $unit->id, 'property' => $unit->property->name, 'serverTime' => now()->toISOString()];
    }

    public function checkout(Request $request, string $id)
    {
        $q = $this->quote($request, $id);
        $p = DB::table('policies')->where('tenant_id', $q->tenant_id)->where('id', $q->policy_id)->firstOrFail();

        return Inertia::render('Booking', [...$this->meta($q), 'record' => [...array_intersect_key((array) $q, array_flip(['id', 'check_in', 'check_out', 'guests_count', 'total_idr', 'expires_at'])), 'expires_at' => Carbon::parse($q->expires_at)->toISOString(), 'status' => 'quote'], 'policy' => ['version' => $p->version, 'house_rules' => $p->house_rules, 'cancellation_terms' => $p->cancellation_terms], 'nights' => json_decode($q->nightly_rates)]);
    }

    public function create(Request $request)
    {
        $data = $request->validate(['quote_id' => 'required|uuid', 'guest' => 'required|array:name,email,phone', 'guest.name' => 'required|string|max:120', 'guest.email' => 'required|email|max:254', 'guest.phone' => 'nullable|string|max:32', 'accepted_policy_version' => 'required|integer', 'consent' => 'accepted']);
        $q = $this->quote($request, $data['quote_id']);

        return $this->once($request, $q->tenant_id, 'hold', fn () => Reservations::hold($q, $data), 201);
    }

    private function guest(Request $request, string $id): object
    {
        $r = DB::table('reservations')->where('id', $id)->firstOrFail();
        abort_unless(hash_equals($r->session_hash, $this->fingerprint($request)) || $request->session()->get('guest_access.'.$id, 0) > time(), 404);

        return $r;
    }

    public function history(Request $request, string $slug)
    {
        $t = Tenant::where('slug', $slug)->where('status', 'active')->firstOrFail();
        Reservations::expire();
        $ids = array_keys(array_filter($request->session()->get('guest_access', []), fn ($until) => $until > time()));
        $list = DB::table('reservations')->where('tenant_id', $t->id)->where(fn ($q) => $q->where('session_hash', $this->fingerprint($request))->orWhereIn('id', $ids))->latest()->limit(100)->get(['id', 'code', 'check_in', 'check_out', 'status', 'total_idr']);

        return Inertia::render('Orders', ['site' => $t->only('name', 'slug'), 'orders' => $list]);
    }

    private function staff(Request $request)
    {
        $a = $request->attributes->get(TenantAccess::class);
        abort_unless($a->readsCatalog() || $a->membership->role === 'finance', 403);

        return DB::table('reservations')->where('tenant_id', $a->tenant->id)->whereIn('property_id', $a->properties()->select('id'));
    }

    public function index(Request $request, string $tenant)
    {
        $a = $request->attributes->get(TenantAccess::class);
        $status = $request->validate(['status' => 'nullable|in:held,expired,confirmed,cancelled,review,checked_in,checked_out,no_show'])['status'] ?? null;
        $query = $this->staff($request);
        Reservations::expire();
        if ($status === 'review') {
            $query->whereIn('id', DB::table('payments')->where('tenant_id', $a->tenant->id)->where('reconciliation_status', 'review')->select('reservation_id'));
        } elseif ($status) {
            $query->where('status', $status);
        }
        $list = $query->latest()->paginate(25, ['id', 'code', 'check_in', 'check_out', 'status', 'total_idr'])->withQueryString();

        return Inertia::render('Orders', ['workspace' => $this->workspace($request), 'orders' => $list->items(), 'next' => $list->nextPageUrl(), 'prev' => $list->previousPageUrl(), 'status' => $status]);
    }

    private function workspace(Request $request): array
    {
        $a = $request->attributes->get(TenantAccess::class);

        return ['name' => $a->tenant->name, 'slug' => $a->tenant->slug, 'role' => $a->membership->role, 'canView' => $a->readsCatalog(), 'canEdit' => $a->editsCatalog(), 'isOwner' => $a->owner(), 'user' => $request->user()->only('name', 'email')];
    }

    public function show(Request $request, string $id)
    {
        return $this->details($request, $this->guest($request, $id), false);
    }

    public function manage(Request $request, string $tenant, string $id)
    {
        return $this->details($request, $this->staff($request)->where('id', $id)->firstOrFail(), true);
    }

    private function details(Request $request, object $r, bool $staff)
    {
        $r = DB::transaction(fn () => Reservations::locked($r->id));
        $payments = DB::table('payments')->where('reservation_id', $r->id)->latest()->get(['id', 'method', 'amount_idr', 'status', 'created_at', 'reconciliation_status']);
        $pending = $payments->firstWhere('status', 'pending');
        $refund = DB::table('refunds')->whereIn('payment_id', $payments->pluck('id'))->first(['status', 'amount_idr']);
        $ws = $staff ? $this->workspace($request) : null;
        $r->expires_at = Carbon::parse($r->expires_at)->toISOString();
        $props = [...$this->meta($r), 'workspace' => $ws, 'record' => array_intersect_key((array) $r, array_flip(['id', 'code', 'check_in', 'check_out', 'guests_count', 'status', 'expires_at', 'total_idr'])), 'policy' => json_decode($r->policy_snapshot), 'nights' => DB::table('stay_nights')->where('reservation_id', $r->id)->orderBy('stay_date')->get(['stay_date as date', 'price_idr']), 'refund' => $refund, 'estimate' => Reservations::refundAmount($r), 'payments' => $payments, 'simulation' => ! $staff && $pending ? Simulator::actions($pending) : null, 'guest' => ($ws['role'] ?? '') === 'finance' ? null : DB::table('guests')->where('tenant_id', $r->tenant_id)->where('id', $r->guest_id)->first(['name', 'email', 'phone'])];

        return $request->is('api/*') ? response()->json($props) : Inertia::render('Booking', $props);
    }

    public function payment(Request $request, string $id)
    {
        $r = $this->guest($request, $id);
        $method = $request->validate(['method' => 'required|in:QRIS,Virtual Account,E-Wallet'])['method'];

        return $this->once($request, $r->tenant_id, 'pay'.$id, fn () => Simulator::start(Reservations::locked($id), $method), 201);
    }

    public function webhook(Request $request, string $payment)
    {
        abort_unless(app()->environment('local', 'testing', 'demo'), 403);
        $p = DB::table('payments')->where('id', $payment)->firstOrFail();
        $this->guest($request, $p->reservation_id);
        $event = $request->query();
        $event['payment'] = $payment;
        unset($event['signature'],$event['expires']);

        return DB::transaction(function () use ($p, $event) {
            $r = Reservations::locked($p->reservation_id);

            return response()->json(Simulator::receive($r, DB::table('payments')->where('id', $p->id)->firstOrFail(), $event));
        });
    }

    public function cancel(Request $request, string $id)
    {
        return $this->cancelFor($request, $this->guest($request, $id), null);
    }

    public function staffCancel(Request $request, string $tenant, string $id)
    {
        abort_unless($request->attributes->get(TenantAccess::class)->editsCatalog(), 403);

        return $this->cancelFor($request, $this->staff($request)->where('id', $id)->firstOrFail(), $request->user()->id);
    }

    private function cancelFor(Request $request, object $r, ?string $actor)
    {
        $data = $request->validate(['reason' => 'required|string|max:400', 'confirm' => 'accepted', 'expected_refund' => 'required|integer|min:0']);

        return $this->once($request, $r->tenant_id, 'cancel'.$r->id, fn () => Reservations::cancel(Reservations::locked($r->id), $data, $actor));
    }

    public function refund(Request $request, string $tenant, string $id)
    {
        $a = $request->attributes->get(TenantAccess::class);
        $r = $this->staff($request)->where('id', $id)->firstOrFail();
        $approve = $request->validate(['action' => 'required|in:approve,settle'])['action'] === 'approve';
        abort_unless($a->owner() || (! $approve && $a->membership->role === 'finance'), 403);

        return $this->once($request, $r->tenant_id, 'refund'.$id, function () use ($request, $r, $approve) {
            $locked = Reservations::locked($r->id);
            abort_unless($locked->status === 'cancelled', 409);
            $p = DB::table('payments')->where('reservation_id', $r->id)->where('status', 'success')->firstOrFail();
            $refund = DB::table('refunds')->where('payment_id', $p->id)->lockForUpdate()->firstOrFail();
            abort_unless($refund->status === ($approve ? 'requested' : 'approved') && $refund->amount_idr <= $p->amount_idr, 409);
            $user = $request->user()->id;
            $status = $approve ? 'approved' : 'settled';
            DB::table('refunds')->where('id', $refund->id)->update(['status' => $status, ...($approve ? ['approved_by' => $user] : ['settled_by' => $user, 'settled_at' => now()])]);
            Reservations::log($r, 'refund_'.$status, $user, true);

            return ['status' => $status];
        });
    }

    public function reconcile(Request $request, string $tenant, string $id)
    {
        $a = $request->attributes->get(TenantAccess::class);
        abort_unless($a->owner() || $a->membership->role === 'finance', 403);
        $r = $this->staff($request)->where('id', $id)->firstOrFail();
        $data = $request->validate(['payment' => 'required|uuid', 'resolution' => 'required|in:returned,verified']);

        return $this->once($request, $r->tenant_id, 'reconcile'.$id, function () use ($request, $r, $data) {
            Reservations::locked($r->id);
            $p = DB::table('payments')->where('reservation_id', $r->id)->where('id', $data['payment'])->lockForUpdate()->firstOrFail();
            abort_unless($p->reconciliation_status === 'review', 409);
            DB::table('payments')->where('id', $p->id)->update(['reconciliation_status' => $data['resolution']]);
            Reservations::log($r, 'review_'.$data['resolution'], $request->user()->id);

            return ['status' => $data['resolution']];
        });
    }

    public function redeem(Request $request)
    {
        $token = $request->validate(['token' => 'required|string|size:64'])['token'];
        $id = DB::transaction(function () use ($token) {
            $link = DB::table('guest_links')->where('token_hash', hash('sha256', $token))->whereNull('used_at')->where('expires_at', '>', now())->lockForUpdate()->firstOrFail();
            DB::table('guest_links')->where('token_hash', $link->token_hash)->update(['used_at' => now()]);

            return $link->reservation_id;
        });
        $request->session()->regenerate(true);
        $request->session()->put('guest_access.'.$id, time() + 3600);

        return redirect('/booking/'.$id);
    }
}
