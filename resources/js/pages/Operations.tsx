import { Head } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { Layout, base, money, type Workspace } from '../catalog/ui';
import { states } from './Orders';
import '../../css/operations.css';

const titles = {
    today: 'Hari ini',
    tasks: 'Tugas tim',
    calendar: 'Kalender unit',
    reports: 'Kinerja properti',
};
const labels: Record<string, string> = {
    dirty: 'Belum dibersihkan',
    cleaning: 'Sedang dibersihkan',
    ready: 'Siap',
    open: 'Menunggu',
    in_progress: 'Dikerjakan',
    review: 'Perlu diperiksa',
    done: 'Selesai',
    repair: 'Perbaikan',
    turnover: 'Kebersihan',
};
type Place = {
    id: string;
    name: string;
    timezone: string;
    check_out_time: string;
};
type Job = {
    id: string;
    unit_id: string;
    kind: string;
    instructions: string;
    due_at: string;
    version: number;
    assigned_membership_id: string;
    status: string;
};
type Props = {
    workspace: Workspace;
    section: keyof typeof titles;
    properties: Place[];
    property?: Place;
    today: string;
    from: string;
    to: string;
    units: {
        id: string;
        code: string;
        name: string;
        cleaning_status: string;
        safety_hold: boolean;
        active_from: string;
        active_until: string | null;
    }[];
    visits: {
        id: string;
        unit_id: string;
        code: string;
        check_in: string;
        check_out: string;
        arrival_at: string;
        status: string;
        late_note: string;
    }[];
    tasks: Job[];
    pending: Job[];
    team: { id: string; role: string; name: string }[];
    days: string[];
    slots: {
        unit_id: string;
        stay_date: string;
        id: string | null;
        status: string;
        code: string;
    }[];
    report: {
        rows: {
            day: string;
            available: number;
            occupied: number;
            revenue: number;
            booked: number;
            blocked: number;
        }[];
        capacity: number;
        available: number;
        occupied: number;
        blocked: number;
        revenue: number;
        cash: number;
        paid: number;
        refunds: number;
        review: number;
        retained: number;
        occupancy: number | null;
        future: number | null;
        adr: number | null;
        revpar: number | null;
    };
};
const date = (s: string) =>
    new Date(s + 'T12:00:00Z').toLocaleDateString('id-ID', {
        day: 'numeric',
        month: 'short',
        timeZone: 'UTC',
    });
const pct = (x: number | null) =>
    x === null ? '—' : x.toLocaleString('id-ID') + '%';
export default function Operations({
    workspace: w,
    section,
    property: p,
    properties,
    today,
    from,
    to,
    units,
    visits,
    tasks,
    team,
    days,
    slots,
    report: r,
    pending,
}: Props) {
    const [focusDay, setFocusDay] = useState('');
    const shownDays = days?.includes(focusDay) ? [focusDay] : days;
    const [busy, setBusy] = useState(false),
        [error, setError] = useState('');
    const root = base(w),
        title = titles[section],
        report = section === 'reports',
        calendar = section === 'calendar';
    if (!p)
        return (
            <Layout w={w} title={title}>
                Belum ada properti yang ditugaskan.
            </Layout>
        );
    const time = (s: string) =>
        new Date(s).toLocaleString('id-ID', {
            timeZone: p.timezone,
            day: 'numeric',
            month: 'short',
            hour: '2-digit',
            minute: '2-digit',
        });
    const unit = (id: string) => units.find((u) => u.id === id)!;
    const issues = (id: string) =>
        unit(id).safety_hold
            ? 'Perlu perbaikan'
            : labels[unit(id).cleaning_status];
    const waiting = (id: string) =>
        visits.some((v) => v.unit_id === id && v.status === 'checked_in');
    const taskUrl = root + '/tasks?property=' + p.id;
    async function send(
        e: FormEvent<HTMLFormElement>,
        path: string,
        values: Record<string, unknown> = {},
    ) {
        e.preventDefault();
        if (busy) return;
        const data = Object.fromEntries(new FormData(e.currentTarget));
        if (
            path.endsWith('check-out') &&
            !confirm(
                'Konfirmasi tamu sudah keluar dan semua tagihan sudah lunas?',
            )
        )
            return;
        if (
            path.endsWith('no-show') &&
            !confirm('Tetapkan tidak hadir dan lepaskan alokasi reservasi?')
        )
            return;
        setBusy(true);
        setError('');
        try {
            const token =
                document.cookie
                    .split('; ')
                    .find((x) => x.startsWith('XSRF-TOKEN='))
                    ?.slice(11) ?? '';
            const res = await fetch(root + path, {
                method: path.startsWith('/tasks/') ? 'PATCH' : 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-XSRF-TOKEN': decodeURIComponent(token),
                },
                body: JSON.stringify({ ...data, ...values }),
            });
            const result = await res.json();
            if (!res.ok || !result.ok) {
                setError(
                    result.message || 'Periksa data dan muat ulang halaman.',
                );
                setBusy(false);
                return;
            }
            location.reload();
        } catch {
            setError(
                'Cek koneksi dan muat ulang untuk memastikan status terbaru.',
            );
            setBusy(false);
        }
    }
    const slotIndex = new Map(slots?.map((s) => [s.unit_id + s.stay_date, s]));
    const peak = Math.max(1, ...(r?.rows.map((row) => row.revenue) ?? []));
    const arrivals = visits?.filter((v) => v.status === 'confirmed');
    const departures = visits?.filter(
        (v) => v.status === 'checked_in' && v.check_out <= today,
    );
    const rank = (v: Props['visits'][number]) =>
        v.status === 'confirmed'
            ? issues(v.unit_id) !== 'Siap' || waiting(v.unit_id)
                ? 0
                : 2
            : v.status === 'checked_out'
              ? 4
              : v.check_out <= today
                ? 1
                : 3;
    return (
        <Layout
            w={w}
            title={title}
            subtitle={
                p.name +
                '  ·  ' +
                date(today) +
                ' ' +
                today.slice(0, 4) +
                '  ·  ' +
                p.timezone
            }
        >
            <Head title={title} />
            <div className="ops">
                <form
                    onSubmit={(e) => {
                        if (!report) return;
                        const data = new FormData(e.currentTarget);
                        const nights =
                            (Date.parse(String(data.get('to'))) -
                                Date.parse(String(data.get('from')))) /
                            86400000;
                        if (nights < 1 || nights > 366) {
                            e.preventDefault();
                            setError(
                                'Pilih periode laporan sepanjang 1 hingga 366 malam.',
                            );
                        }
                    }}
                    className="op-tools"
                    key={location.search}
                    method="get"
                >
                    <label>
                        Properti
                        <select name="property" defaultValue={p.id}>
                            {properties.map((x) => (
                                <option key={x.id} value={x.id}>
                                    {x.name}
                                </option>
                            ))}
                        </select>
                    </label>
                    {(report || calendar) && (
                        <label>
                            Mulai
                            <input
                                type="date"
                                name="from"
                                defaultValue={from}
                                required
                            />
                        </label>
                    )}
                    {report && (
                        <label>
                            Sampai (eksklusif)
                            <input
                                type="date"
                                name="to"
                                required
                                defaultValue={to}
                            />
                        </label>
                    )}
                    {calendar && (
                        <label>
                            Rentang
                            <select name="span" defaultValue={days.length}>
                                <option value="7">7 malam</option>
                                <option value="14">14 malam</option>
                            </select>
                        </label>
                    )}
                    <button>Tampilkan</button>
                </form>
                {error && (
                    <div className="op-error" role="alert">
                        {error}
                    </div>
                )}
                <fieldset disabled={busy}>
                    {section === 'today' && (
                        <>
                            <div className="op-strip">
                                {[
                                    ['Kedatangan', arrivals.length],
                                    ['Jadwal keluar', departures.length],
                                    [
                                        'Belum siap',
                                        units.filter(
                                            (u) => issues(u.id) !== 'Siap',
                                        ).length,
                                    ],
                                ].map(([label, n]) => (
                                    <div key={label}>
                                        <small>{label}</small>
                                        <strong>{n}</strong>
                                    </div>
                                ))}
                            </div>
                            <h2>Kunjungan</h2>
                            {!visits.length && (
                                <p>
                                    Belum ada kedatangan atau tamu menginap hari
                                    ini.
                                </p>
                            )}
                            {[...visits]
                                .sort((a, b) => rank(a) - rank(b))
                                .map((v) => {
                                    const id = v.unit_id,
                                        u = unit(id),
                                        path = '/reservations/' + v.id,
                                        arrival = v.status === 'confirmed',
                                        blocked = rank(v) === 0;
                                    const swap =
                                        arrivals.some(
                                            (a) =>
                                                a.unit_id === id &&
                                                a.check_in === today,
                                        ) &&
                                        visits.some(
                                            (a) =>
                                                a.unit_id === id &&
                                                a.status !== 'confirmed' &&
                                                a.check_out === today,
                                        );
                                    return (
                                        <article key={v.id}>
                                            <div>
                                                <small>
                                                    {swap
                                                        ? 'Pergantian hari ini · '
                                                        : ''}
                                                    {arrival
                                                        ? 'Masuk ' +
                                                          time(v.arrival_at)
                                                        : v.status ===
                                                            'checked_out'
                                                          ? 'Sudah keluar'
                                                          : 'Keluar ' +
                                                            date(v.check_out) +
                                                            ' · ' +
                                                            p.check_out_time.slice(
                                                                0,
                                                                5,
                                                            )}
                                                </small>
                                                <h3>{u.name}</h3>
                                                <a href={root + path}>
                                                    {v.code}
                                                </a>{' '}
                                                · {u.code}
                                                {v.late_note && (
                                                    <p>{v.late_note}</p>
                                                )}
                                                {blocked && (
                                                    <p className="op-warn">
                                                        {waiting(id)
                                                            ? 'Tamu sebelumnya masih menginap'
                                                            : issues(id)}{' '}
                                                        ·{' '}
                                                        <a href={taskUrl}>
                                                            Lihat tugas
                                                        </a>
                                                    </p>
                                                )}
                                            </div>
                                            {arrival ? (
                                                <div>
                                                    <form
                                                        onSubmit={(e) =>
                                                            send(
                                                                e,
                                                                path +
                                                                    '/check-in',
                                                            )
                                                        }
                                                    >
                                                        <label>
                                                            <input
                                                                type="checkbox"
                                                                name="identity"
                                                                required
                                                            />{' '}
                                                            Identitas diperiksa
                                                        </label>
                                                        <button
                                                            disabled={blocked}
                                                        >
                                                            Check-in
                                                        </button>
                                                    </form>
                                                    <details>
                                                        <summary>
                                                            Terlambat atau tidak
                                                            hadir
                                                        </summary>
                                                        <form
                                                            onSubmit={(e) =>
                                                                send(
                                                                    e,
                                                                    path +
                                                                        '/late',
                                                                )
                                                            }
                                                        >
                                                            <input
                                                                name="note"
                                                                aria-label="Catatan terlambat"
                                                                placeholder="Perkiraan tiba"
                                                                required
                                                                maxLength={300}
                                                            />
                                                            <button>
                                                                Simpan catatan
                                                            </button>
                                                        </form>
                                                        {w.isOwner &&
                                                            today >
                                                                v.check_in && (
                                                                <form
                                                                    onSubmit={(
                                                                        e,
                                                                    ) =>
                                                                        send(
                                                                            e,
                                                                            path +
                                                                                '/no-show',
                                                                        )
                                                                    }
                                                                >
                                                                    <label>
                                                                        <input
                                                                            name="absence_verified"
                                                                            required
                                                                            type="checkbox"
                                                                        />{' '}
                                                                        Catatan
                                                                        dan
                                                                        ketidakhadiran
                                                                        sudah
                                                                        diperiksa
                                                                    </label>
                                                                    <input
                                                                        name="note"
                                                                        required
                                                                        maxLength={
                                                                            300
                                                                        }
                                                                        placeholder="Alasan"
                                                                        aria-label="Alasan tidak hadir"
                                                                    />
                                                                    <button>
                                                                        Tetapkan
                                                                        tidak
                                                                        hadir
                                                                    </button>
                                                                </form>
                                                            )}
                                                    </details>
                                                </div>
                                            ) : (
                                                v.status === 'checked_in' && (
                                                    <form
                                                        onSubmit={(e) =>
                                                            send(
                                                                e,
                                                                path +
                                                                    '/check-out',
                                                            )
                                                        }
                                                    >
                                                        <button>
                                                            Check-out
                                                        </button>
                                                    </form>
                                                )
                                            )}
                                        </article>
                                    );
                                })}
                            <h2>Prioritas tugas</h2>
                            {!pending.length && (
                                <p>Semua tugas sudah selesai.</p>
                            )}
                            {pending.map((t) => (
                                <article key={t.id}>
                                    <a href={taskUrl}>
                                        {unit(t.unit_id).code} ·{' '}
                                        {labels[t.kind]}
                                    </a>
                                    <span>
                                        {labels[t.status]} · {time(t.due_at)}
                                    </span>
                                </article>
                            ))}
                            <h2>Kondisi unit</h2>
                            {units.map((u) => (
                                <article key={u.id}>
                                    <a href={root + '/units/' + u.id}>
                                        {u.code} · {u.name}
                                    </a>
                                    <span>
                                        {issues(u.id)}
                                        {waiting(u.id) ? ' · Dihuni' : ''}
                                    </span>
                                </article>
                            ))}
                        </>
                    )}
                    {section === 'tasks' && (
                        <>
                            <details className="op-box">
                                <summary>Laporkan kerusakan</summary>
                                <p>
                                    Check-in dan penjualan unit akan ditahan
                                    sampai hasil perbaikan disetujui. Atur
                                    blokir tanggal di kalender.
                                </p>
                                <form
                                    onSubmit={(e) =>
                                        send(
                                            e,
                                            '/units/' +
                                                new FormData(
                                                    e.currentTarget,
                                                ).get('unit') +
                                                '/repair',
                                        )
                                    }
                                >
                                    <select
                                        name="unit"
                                        aria-label="Kode unit"
                                        required
                                    >
                                        <option value="">Pilih unit</option>
                                        {units.map((u) => (
                                            <option key={u.id} value={u.id}>
                                                {u.code}
                                            </option>
                                        ))}
                                    </select>
                                    <input
                                        name="instructions"
                                        maxLength={300}
                                        placeholder="Kendala tanpa data tamu"
                                        aria-label="Kendala"
                                        required
                                    />
                                    <button>Laporkan</button>
                                </form>
                            </details>
                            <h2>
                                {w.canView ? 'Antrean tugas' : 'Tugas saya'}
                            </h2>
                            {!tasks.length && (
                                <p>
                                    Tidak ada tugas aktif atau selesai dalam 24
                                    jam terakhir.
                                </p>
                            )}
                            {tasks.map((t) => {
                                const path = '/tasks/' + t.id,
                                    done = t.status === 'done',
                                    next =
                                        t.status === 'open'
                                            ? 'start'
                                            : t.status === 'review'
                                              ? 'review'
                                              : 'finish';
                                return (
                                    <article key={t.id}>
                                        <div>
                                            <small
                                                className={
                                                    !done &&
                                                    Date.parse(t.due_at) <
                                                        Date.now()
                                                        ? 'op-warn'
                                                        : ''
                                                }
                                            >
                                                {labels[t.status]} · Tenggat{' '}
                                                {time(t.due_at)}
                                            </small>
                                            <h3>
                                                {unit(t.unit_id).code} ·{' '}
                                                {labels[t.kind]}
                                            </h3>
                                            <p>{t.instructions}</p>
                                            {w.canEdit &&
                                                t.kind === 'repair' && (
                                                    <a
                                                        href={
                                                            root +
                                                            '/units/' +
                                                            t.unit_id
                                                        }
                                                    >
                                                        Periksa blokir tanggal
                                                    </a>
                                                )}
                                        </div>
                                        <div>
                                            {w.canEdit &&
                                                !done &&
                                                next !== 'review' && (
                                                    <form
                                                        onSubmit={(e) =>
                                                            send(e, path, {
                                                                version:
                                                                    t.version,
                                                                action: 'assign',
                                                            })
                                                        }
                                                    >
                                                        <select
                                                            key={t.version}
                                                            name="member"
                                                            defaultValue={
                                                                t.assigned_membership_id ??
                                                                ''
                                                            }
                                                            required
                                                            aria-label="Petugas"
                                                        >
                                                            <option value="">
                                                                Pilih petugas
                                                            </option>
                                                            {team
                                                                .filter(
                                                                    (m) =>
                                                                        m.role ===
                                                                        (t.kind ===
                                                                        'repair'
                                                                            ? 'maintenance'
                                                                            : 'housekeeping'),
                                                                )
                                                                .map((m) => (
                                                                    <option
                                                                        value={
                                                                            m.id
                                                                        }
                                                                        key={
                                                                            m.id
                                                                        }
                                                                    >
                                                                        {m.name}
                                                                    </option>
                                                                ))}
                                                        </select>
                                                        <button className="op-alt">
                                                            Tugaskan
                                                        </button>
                                                    </form>
                                                )}
                                            {!done &&
                                                (w.canEdit ||
                                                    (!w.canView &&
                                                        next !== 'review')) && (
                                                    <form
                                                        onSubmit={(e) =>
                                                            send(e, path, {
                                                                version:
                                                                    t.version,
                                                                action: next,
                                                            })
                                                        }
                                                    >
                                                        <button>
                                                            {next === 'start'
                                                                ? 'Mulai tugas'
                                                                : next ===
                                                                    'review'
                                                                  ? 'Setujui hasil'
                                                                  : 'Selesaikan'}
                                                        </button>
                                                    </form>
                                                )}
                                        </div>
                                    </article>
                                );
                            })}
                        </>
                    )}
                    {calendar && (
                        <>
                            <h2>Malam per unit</h2>
                            <label>
                                Tampilan kalender
                                <select
                                    value={focusDay}
                                    onChange={(e) =>
                                        setFocusDay(e.target.value)
                                    }
                                >
                                    <option value="">Seluruh rentang</option>
                                    {days.map((d) => (
                                        <option key={d} value={d}>
                                            {date(d)}
                                        </option>
                                    ))}
                                </select>
                            </label>
                            <p>
                                Pilih reservasi untuk melihat rincian atau kode
                                unit untuk mengatur blokir. Geser tabel untuk
                                melihat tanggal berikutnya.
                            </p>
                            <div className="op-scroll">
                                <table>
                                    <thead>
                                        <tr>
                                            <th>Unit</th>
                                            {shownDays.map((d) => (
                                                <th key={d}>{date(d)}</th>
                                            ))}
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {units.map((u) => (
                                            <tr key={u.id}>
                                                <th>
                                                    <a
                                                        href={
                                                            root +
                                                            '/units/' +
                                                            u.id
                                                        }
                                                    >
                                                        {u.code}
                                                    </a>
                                                </th>
                                                {shownDays.map((d) => {
                                                    const s = slotIndex.get(
                                                        u.id + d,
                                                    );
                                                    return (
                                                        <td key={d}>
                                                            {s?.id ? (
                                                                <a
                                                                    className={
                                                                        'op-slot ' +
                                                                        s.status
                                                                    }
                                                                    href={
                                                                        root +
                                                                        '/reservations/' +
                                                                        s.id
                                                                    }
                                                                >
                                                                    {
                                                                        states[
                                                                            s
                                                                                .status
                                                                        ]
                                                                    }
                                                                    <small>
                                                                        {s.code}
                                                                    </small>
                                                                </a>
                                                            ) : s ? (
                                                                'Diblokir'
                                                            ) : u.safety_hold ? (
                                                                'Perbaikan'
                                                            ) : d <
                                                                  u.active_from ||
                                                              (u.active_until &&
                                                                  d >
                                                                      u.active_until) ? (
                                                                'Nonaktif'
                                                            ) : (
                                                                'Kosong'
                                                            )}
                                                        </td>
                                                    );
                                                })}
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </>
                    )}
                    {report && (
                        <>
                            {w.isOwner && from < today && (
                                <a
                                    className="cat-button secondary mb-4"
                                    href={
                                        root +
                                        '/insights?property=' +
                                        p.id +
                                        '&from=' +
                                        from +
                                        '&to=' +
                                        (to > today ? today : to)
                                    }
                                >
                                    Bandingkan malam yang sudah selesai →
                                </a>
                            )}
                            <div className="op-strip">
                                <div>
                                    <small>Okupansi aktual</small>
                                    <strong>{pct(r.occupancy)}</strong>
                                </div>
                                <div>
                                    <small>Pendapatan kamar</small>
                                    <strong>{money(r.revenue)}</strong>
                                </div>
                                <div>
                                    <small>Kas bersih</small>
                                    <strong>{money(r.cash)}</strong>
                                </div>
                            </div>
                            <div className="op-cols">
                                <section>
                                    <h2>Malam layanan</h2>
                                    <p>
                                        {r.capacity} malam aktif − {r.blocked}{' '}
                                        diblokir = {r.available} siap jual.
                                        Terisi {r.occupied} malam hingga
                                        kemarin.
                                    </p>
                                    {[
                                        [
                                            'ADR · per malam dihuni',
                                            r.adr === null ? '—' : money(r.adr),
                                        ],
                                        [
                                            'RevPAR · per malam siap jual',
                                            r.revpar === null
                                                ? '—'
                                                : money(r.revpar),
                                        ],
                                        [
                                            'Hunian mulai hari ini',
                                            pct(r.future),
                                        ],
                                    ].map(([k, v]) => (
                                        <article key={k}>
                                            {k}
                                            <b>{v}</b>
                                        </article>
                                    ))}
                                    <small>
                                        — berarti tidak ada malam yang menjadi
                                        pembagi pada periode tersebut.
                                    </small>
                                </section>
                                <section>
                                    <h2>Arus kas</h2>
                                    <p>
                                        Pembayaran sukses dikurangi refund
                                        selesai, sesuai tanggal masing-masing
                                        transaksi.
                                    </p>
                                    {Object.entries({
                                        Pembayaran: r.paid,
                                        Refund: r.refunds,
                                        'Perlu rekonsiliasi (di luar kas)':
                                            r.review,
                                        'Termasuk biaya tidak hadir':
                                            r.retained,
                                    }).map(([k, v]) => (
                                        <article key={k}>
                                            {k}
                                            <b>{money(v)}</b>
                                        </article>
                                    ))}
                                </section>
                            </div>
                            <h2>Rincian harian</h2>
                            <p>
                                Pendapatan mengikuti tarif malam yang telah
                                dihuni setelah koreksi. Pesanan mendatang belum
                                menghasilkan pendapatan kamar.
                            </p>
                            <div className="op-scroll">
                                <table>
                                    <thead>
                                        <tr>
                                            {[
                                                'Malam',
                                                'Blokir',
                                                'Siap jual',
                                                'Okupansi',
                                                'Dihuni',
                                                'Dipesan',
                                                'Pendapatan kamar',
                                            ].map((k) => (
                                                <th key={k}>{k}</th>
                                            ))}
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {r.rows.map((row) => (
                                            <tr key={row.day}>
                                                <th>
                                                    {w.canView ? (
                                                        <a
                                                            href={
                                                                root +
                                                                '/calendar?property=' +
                                                                p.id +
                                                                '&from=' +
                                                                row.day
                                                            }
                                                        >
                                                            {date(row.day)}
                                                        </a>
                                                    ) : (
                                                        date(row.day)
                                                    )}
                                                </th>
                                                <td>{row.blocked}</td>
                                                <td>{row.available}</td>
                                                <td>
                                                    {row.day < today &&
                                                    row.available ? (
                                                        <>
                                                            {pct(
                                                                Math.round(
                                                                    (10000 *
                                                                        row.occupied) /
                                                                        row.available,
                                                                ) / 100,
                                                            )}
                                                            <div
                                                                className="op-bar"
                                                                style={{
                                                                    width:
                                                                        (100 *
                                                                            row.occupied) /
                                                                            row.available +
                                                                        '%',
                                                                }}
                                                            />
                                                        </>
                                                    ) : (
                                                        '—'
                                                    )}
                                                </td>
                                                <td>
                                                    {row.day < today
                                                        ? row.occupied
                                                        : '—'}
                                                </td>
                                                <td>
                                                    {row.day >= today
                                                        ? row.booked
                                                        : '—'}
                                                </td>
                                                <td>
                                                    {row.day < today
                                                        ? money(row.revenue)
                                                        : '—'}
                                                    <div
                                                        className="op-bar"
                                                        style={{
                                                            width:
                                                                (row.revenue *
                                                                    100) /
                                                                    peak +
                                                                '%',
                                                        }}
                                                    />
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </>
                    )}
                </fieldset>
            </div>
        </Layout>
    );
}
