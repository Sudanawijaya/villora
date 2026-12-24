import { Head } from '@inertiajs/react';
import { useEffect, useState, useRef } from 'react';
import { ArrowLeft, Clock3, Check, ChevronRight } from 'lucide-react';
import { Frame, useGuest, url, type Night, type Site } from '../catalog/Guest';
import { Layout, money, type Workspace } from '../catalog/ui';
import { states } from './Orders';
import '../../css/booking.css';
type Contact = { name: string; email: string; phone?: string };
type Payload = {
    photo?: string;
    site: Site;
    workspace?: Workspace;
    villa: string;
    unitId: string;
    property: string;
    serverTime: string;
    record: {
        id: string;
        code?: string;
        status: string;
        expires_at: string;
        check_in: string;
        check_out: string;
        guests_count: number;
        total_idr: number;
    };
    policy: {
        version: number;
        house_rules: string;
        cancellation_terms: string;
    };
    nights: Night[];
    payments?: {
        id: string;
        status: string;
        created_at: string;
        method: string;
        amount_idr: number;
        reconciliation_status: string;
    }[];
    guest?: Contact;
    estimate?: number;
    refund?: { amount_idr: number; status: string };
    simulation?: { success: string; failed: string };
};
type Change = { url: string; old_total: number; new_total: number };
export default function Booking({
    photo,
    site,
    workspace: w,
    villa,
    unitId,
    property,
    serverTime,
    record: r,
    policy,
    nights,
    payments = [],
    guest,
    estimate,
    refund,
    simulation,
}: Payload) {
    const g = useGuest(),
        [busy, setBusy] = useState(false),
        [error, setError] = useState(''),
        [change, setChange] = useState<Change | null>(null);
    const quote = r.status === 'quote',
        held = r.status === 'held',
        active = held || r.status === 'confirmed';
    const [remaining, tick] = useState(() =>
        Math.ceil((Date.parse(r.expires_at) - Date.parse(serverTime)) / 1000),
    );
    useEffect(() => {
        if (!held && !quote) return;
        const start = Date.now(),
            duration = Date.parse(r.expires_at) - Date.parse(serverTime);
        const timer = setInterval(() => {
            const left = Math.ceil((duration - (Date.now() - start)) / 1000);
            tick(left);
            if (left <= 0) {
                clearInterval(timer);
                if (held) location.reload();
            }
        }, 1000);
        return () => clearInterval(timer);
    }, [held, quote, r.expires_at, serverTime]);
    const retry = useRef({ input: '', key: '' });
    const api = w
        ? '/app/' + w.slug + '/reservations/' + r.id
        : '/api/v1/reservations/' + r.id;
    const back = quote
        ? url(site) +
          '/units/' +
          unitId +
          '?check_in=' +
          r.check_in +
          '&check_out=' +
          r.check_out +
          '&guests=' +
          r.guests_count
        : url(site) + '/bookings';
    const pending = payments.some((p) => p.status === 'pending');
    async function send(path: string, data: object = {}) {
        if (busy) return;
        setBusy(true);
        setError('');
        try {
            const input = JSON.stringify([path, data]);
            if (retry.current.input !== input)
                retry.current = { input, key: crypto.randomUUID() };
            const token =
                document.cookie
                    .split('; ')
                    .find((c) => c.startsWith('XSRF-TOKEN='))
                    ?.slice(11) ?? '';
            const response = await fetch(path, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-XSRF-TOKEN': decodeURIComponent(token),
                    'Idempotency-Key': retry.current.key,
                },
                body: JSON.stringify(data),
            });
            const result = await response.json();
            if (result.changed) {
                setChange(result);
                return;
            }
            if (!response.ok) {
                setError(
                    response.status >= 500
                        ? 'Layanan sedang bermasalah. Cek status sebelum mencoba kembali.'
                        : result.message ||
                              'Permintaan gagal. Muat ulang halaman.',
                );
                return;
            }
            if (result.url) location.assign(result.url);
            else location.reload();
        } catch {
            setError(
                'Koneksi terputus. Periksa status pesanan sebelum mencoba lagi.',
            );
        } finally {
            setBusy(false);
        }
    }
    const title = quote ? 'Tinjau pesanan' : states[r.status];
    const view = (
        <div className="booking">
            <Head title={title} />
            {!w && (
                <a className="goBack" href={back}>
                    <ArrowLeft size={15} />
                    {quote ? 'Kembali ke vila' : 'Pesanan saya'}
                </a>
            )}
            {!w && <h1>{title}</h1>}
            <div className="booking-grid">
                <section>
                    {(quote || held) && (
                        <div role="status" className="clock">
                            <Clock3 size={18} />
                            {quote ? 'Penawaran' : 'Batas pembayaran'}
                            <strong>
                                {remaining > 0
                                    ? String(
                                          Math.floor(remaining / 60),
                                      ).padStart(2, '0') +
                                      ':' +
                                      String(remaining % 60).padStart(2, '0')
                                    : 'Berakhir'}
                            </strong>
                        </div>
                    )}
                    {quote && !change && remaining > 0 && (
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                const fields = new FormData(e.currentTarget);
                                send('/api/v1/reservations', {
                                    quote_id: r.id,
                                    guest: {
                                        name: fields.get('name'),
                                        email: fields.get('email'),
                                        phone: fields.get('phone'),
                                    },
                                    accepted_policy_version: policy.version,
                                    consent: true,
                                });
                            }}
                        >
                            <h3>Kontak tamu</h3>
                            <label>
                                Nama lengkap
                                <input
                                    name="name"
                                    autoComplete="name"
                                    maxLength={120}
                                    required
                                />
                            </label>
                            <label>
                                Alamat email
                                <input
                                    type="email"
                                    name="email"
                                    autoComplete="email"
                                    maxLength={254}
                                    required
                                />
                            </label>
                            <label>
                                Nomor telepon (opsional)
                                <input
                                    type="tel"
                                    name="phone"
                                    autoComplete="tel"
                                    maxLength={32}
                                />
                            </label>
                            <h3>Kebijakan menginap</h3>
                            <p>{policy.house_rules}</p>
                            <p>{policy.cancellation_terms}</p>
                            <p>
                                Simulasi pengembalian penuh hingga 48 jam
                                sebelum check-in. Setelah itu tidak ada
                                pengembalian.
                            </p>
                            <label className="agreement">
                                <input type="checkbox" required />
                                Saya menyetujui aturan menginap dan kebijakan
                                pembatalan versi {policy.version}.
                            </label>
                            <button disabled={busy} className="primary">
                                Tahan tanggal dan lanjut bayar{' '}
                                <ChevronRight size={17} />
                            </button>
                            <small>
                                Tanggal ditahan selama 15 menit. Gunakan data
                                contoh.
                            </small>
                        </form>
                    )}
                    {quote && remaining <= 0 && (
                        <a className="outline" href={back}>
                            Periksa harga terbaru
                        </a>
                    )}
                    {change && (
                        <div>
                            <h3>Penawaran berubah</h3>
                            <p>
                                Harga atau kebijakan berubah. Tinjau kembali
                                sebelum menyetujui.
                            </p>
                            <div className="row">
                                <span>
                                    Sebelumnya
                                    <br />
                                    {money(change.old_total)}
                                </span>
                                <strong>
                                    Sekarang
                                    <br />
                                    {money(change.new_total)}
                                </strong>
                            </div>
                            <a href={change.url} className="primary">
                                Tinjau penawaran baru
                            </a>
                        </div>
                    )}
                    {!w && held && (
                        <>
                            <h3>Pembayaran simulasi</h3>
                            <p>
                                Tidak ada uang yang ditagih. Pilih metode untuk
                                mencoba alur pembayaran.
                            </p>
                            {!pending ? (
                                ['QRIS', 'Virtual Account', 'E-Wallet'].map(
                                    (m) => (
                                        <button
                                            key={m}
                                            className="outline"
                                            disabled={busy}
                                            onClick={() =>
                                                send(api + '/payments', {
                                                    method: m,
                                                })
                                            }
                                        >
                                            {m}
                                            <ChevronRight size={16} />
                                        </button>
                                    ),
                                )
                            ) : (
                                <>
                                    {simulation?.success && (
                                        <>
                                            <button
                                                className="primary"
                                                disabled={busy}
                                                onClick={() =>
                                                    send(simulation.success)
                                                }
                                            >
                                                Simulasikan berhasil
                                            </button>
                                            <button
                                                className="outline"
                                                disabled={busy}
                                                onClick={() =>
                                                    send(simulation.failed)
                                                }
                                            >
                                                Simulasikan gagal
                                            </button>
                                        </>
                                    )}
                                    <button
                                        className="outline"
                                        onClick={() => location.reload()}
                                    >
                                        Cek status pembayaran
                                    </button>
                                </>
                            )}
                        </>
                    )}
                    {r.status === 'confirmed' && (
                        <p className="clock">
                            <Check size={19} />
                            Pembayaran simulasi berhasil
                        </p>
                    )}
                    {guest && (
                        <>
                            <h3>Kontak tamu</h3>
                            <p>
                                {guest.name}
                                <br />
                                {guest.email}
                                <br />
                                {guest.phone}
                            </p>
                        </>
                    )}
                    {payments.length > 0 && (
                        <>
                            <h3>Riwayat transaksi</h3>
                            {payments.map((p) => (
                                <div key={p.id}>
                                    <div className="row">
                                        <span>
                                            {p.method} · {states[p.status]}
                                        </span>
                                        {money(p.amount_idr)}
                                    </div>
                                    <small>
                                        {new Date(p.created_at).toLocaleString(
                                            'id-ID',
                                        )}{' '}
                                        {
                                            (
                                                {
                                                    review: '· Perlu rekonsiliasi',
                                                    verified: '· Ditinjau',
                                                    returned:
                                                        '· Dana simulasi dikembalikan',
                                                } as Record<string, string>
                                            )[p.reconciliation_status]
                                        }
                                    </small>
                                    {p.reconciliation_status === 'review' &&
                                        (w?.isOwner ||
                                            w?.role === 'finance') && (
                                            <form
                                                onSubmit={(e) => {
                                                    e.preventDefault();
                                                    send(api + '/reconcile', {
                                                        payment: p.id,
                                                        resolution:
                                                            new FormData(
                                                                e.currentTarget,
                                                            ).get('resolution'),
                                                    });
                                                }}
                                            >
                                                <label>
                                                    Hasil peninjauan simulasi
                                                    <select
                                                        name="resolution"
                                                        required
                                                        defaultValue=""
                                                    >
                                                        <option
                                                            value=""
                                                            disabled
                                                        >
                                                            Pilih hasil
                                                        </option>
                                                        <option value="returned">
                                                            Dana simulasi
                                                            dikembalikan
                                                        </option>
                                                        <option value="verified">
                                                            Selisih diperiksa
                                                        </option>
                                                    </select>
                                                </label>
                                                <button
                                                    disabled={busy}
                                                    className="cat-button"
                                                >
                                                    Selesaikan peninjauan
                                                </button>
                                            </form>
                                        )}
                                </div>
                            ))}
                        </>
                    )}
                    {refund && (
                        <>
                            <h3>Refund simulasi</h3>
                            <p>
                                {money(refund.amount_idr)} ·{' '}
                                {states[refund.status]}
                            </p>
                            {w?.isOwner && refund.status === 'requested' && (
                                <button
                                    disabled={busy}
                                    className="cat-button"
                                    onClick={() =>
                                        send(api + '/refund', {
                                            action: 'approve',
                                        })
                                    }
                                >
                                    Setujui refund
                                </button>
                            )}
                            {(w?.isOwner || w?.role === 'finance') &&
                                refund.status === 'approved' && (
                                    <button
                                        disabled={busy}
                                        className="cat-button"
                                        onClick={() =>
                                            send(api + '/refund', {
                                                action: 'settle',
                                            })
                                        }
                                    >
                                        Proses refund simulasi
                                    </button>
                                )}
                        </>
                    )}
                    {active && (!w || w.canEdit) && (
                        <details>
                            <summary>Batalkan reservasi</summary>
                            <form
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    send(api + '/cancel', {
                                        reason: new FormData(
                                            e.currentTarget,
                                        ).get('reason'),
                                        confirm: true,
                                        expected_refund: estimate,
                                    });
                                }}
                            >
                                <p>
                                    Tanggal akan dilepas. Estimasi pengembalian{' '}
                                    {money(estimate ?? 0)}.
                                </p>
                                <label>
                                    Alasan pembatalan
                                    <input
                                        name="reason"
                                        required
                                        maxLength={400}
                                    />
                                </label>
                                <label className="agreement">
                                    <input required type="checkbox" />
                                    Saya setuju membatalkan pesanan ini.
                                </label>
                                <button disabled={busy} className="outline">
                                    Konfirmasi pembatalan
                                </button>
                            </form>
                        </details>
                    )}
                    {error && <p role="alert">{error}</p>}
                </section>
                <aside>
                    {photo ? (
                        <img
                            className="booking-photo"
                            src={photo}
                            alt={villa}
                        />
                    ) : (
                        <div className="booking-photo" />
                    )}
                    <div className="receipt">
                        <small>{r.code ?? property}</small>
                        <h3>{villa}</h3>
                        <p>
                            {r.check_in} → {r.check_out} · {r.guests_count} tamu
                        </p>
                        {nights.map((n) => (
                            <div className="row" key={n.date}>
                                {n.date}
                                <span>{money(n.price_idr)}</span>
                            </div>
                        ))}
                        <div className="row total">
                            <b>Total</b>
                            <b>{money(r.total_idr)}</b>
                        </div>
                        {!quote && (
                            <>
                                <p>{states[r.status]}</p>
                                <details>
                                    <summary>Kebijakan saat memesan</summary>
                                    <p>{policy.house_rules}</p>
                                    <p>{policy.cancellation_terms}</p>
                                </details>
                            </>
                        )}
                    </div>
                </aside>
            </div>
        </div>
    );
    return w ? (
        <Layout
            w={w}
            title={r.code ?? title}
            back={'/app/' + w.slug + '/reservations'}
        >
            {view}
        </Layout>
    ) : (
        <Frame site={site} g={g}>
            <main className="wrap bookings">{view}</main>
        </Frame>
    );
}
