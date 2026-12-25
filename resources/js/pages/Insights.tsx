import AnswerOrigin from '../catalog/AnswerOrigin';
import { Head } from '@inertiajs/react';
import { useState } from 'react';
import { ArrowUpRight, ArrowUp } from 'lucide-react';
import { Layout, base, money, type Workspace } from '../catalog/ui';
import '../../css/insights.css';

const labels = {
    occupancy: 'Okupansi',
    revenue: 'Pendapatan kamar',
    adr: 'ADR',
    revpar: 'RevPAR',
    cash: 'Kas bersih',
};
type Metric = keyof typeof labels;
type Row = {
    day: string;
    occupied: number;
    available: number;
    revenue: number;
};
type Report = Record<Metric, number | null> & {
    rows: Row[];
    occupied: number;
    available: number;
    blocked: number;
    paid: number;
    refunds: number;
};
type Place = { id: string; name: string; timezone: string };
type Props = {
    workspace: Workspace;
    properties: Place[];
    property: Place;
    from: string;
    to: string;
    before: string;
    today: string;
    current: Report;
    previous: Report;
    units: {
        id: string;
        name: string;
        occupied: number;
        prior: number;
        revenue: number;
        previous: number;
    }[];
};
const date = (s: string) =>
    new Date(s + 'T00:00:00Z').toLocaleDateString('id-ID', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
        timeZone: 'UTC',
    });
const fmt = (m: Metric, x: number | null) =>
    x === null
        ? '—'
        : m === 'occupancy'
          ? x.toLocaleString('id-ID', { maximumFractionDigits: 2 }) + '%'
          : money(x);
function daily(m: Metric, r: Row) {
    if (m === 'revenue') return r.revenue;
    const n = m === 'adr' ? r.occupied : r.available;
    return n ? (m === 'occupancy' ? r.occupied * 100 : r.revenue) / n : null;
}
export default function Insights(props: Props) {
    const {
        workspace: w,
        properties,
        property: p,
        from,
        to,
        before,
        today,
    } = props;
    const [data, setData] = useState(props),
        [metric, select] = useState<Metric>('occupancy'),
        [day, focus] = useState(0),
        [en, language] = useState(false),
        [q, type] = useState(''),
        [answer, setAnswer] = useState(''),
        [mode, setMode] = useState(''),
        [version, setVersion] = useState<string | null>(null),
        [fallback, setFallback] = useState<string | null>(null),
        [busy, setBusy] = useState(false),
        [error, warn] = useState('');
    if (!p)
        return (
            <Layout w={w} title="Asisten pemilik">
                Buat properti pertama untuk membandingkan kinerjanya.
            </Layout>
        );
    const { current: c, previous: b, units } = data;
    const root = base(w);
    const report = (start: string, end: string) =>
        root + '/reports?property=' + p.id + '&from=' + start + '&to=' + end;
    const t = (id: string, english: string) => (en ? english : id);
    async function ask(message: string) {
        if (!message.trim() || busy) return;
        setBusy(true);
        setAnswer('');
        setMode('');
        setVersion(null);
        setFallback(null);
        type(message);
        try {
            const res = await fetch(
                '/api/v1/sites/' + w.slug + '/insights/messages',
                {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-XSRF-TOKEN': decodeURIComponent(
                            document.cookie
                                .split('; ')
                                .find((x) => x.startsWith('XSRF-TOKEN='))
                                ?.slice(11) ?? '',
                        ),
                    },
                    body: JSON.stringify({
                        message,
                        property: p.id,
                        from,
                        to,
                        language: en ? 'en' : 'id',
                    }),
                    signal: AbortSignal.timeout(10000),
                },
            );
            if (!res.ok) throw Error();
            const result = await res.json();
            if (!result.clarify) {
                setData(result);
                select(result.metric);
                setMode(result.model);
                setVersion(result.model_version ?? null);
                setFallback(result.fallback ?? null);
            }
            setAnswer(result.answer);
        } catch {
            setAnswer(
                t(
                    'Jawaban belum tersedia. Coba lagi atau buka laporan di bawah.',
                    'Answer unavailable. Retry or open the reports below.',
                ),
            );
        } finally {
            setBusy(false);
        }
    }
    const high =
        metric === 'occupancy'
            ? 100
            : Math.max(
                  1,
                  ...[...c.rows, ...b.rows].map((r) => daily(metric, r) ?? 0),
              );
    const prompts = en
        ? [
              'Why did occupancy change?',
              'Compare room revenue',
              'Explain net cash',
          ]
        : [
              'Kenapa okupansi berubah?',
              'Bandingkan pendapatan kamar',
              'Jelaskan kas bersih',
          ];
    return (
        <Layout
            w={w}
            title="Asisten pemilik"
            subtitle={
                p.name +
                ' · ' +
                p.timezone +
                ' · ' +
                c.rows.length +
                ' malam per periode'
            }
        >
            <Head title="Asisten pemilik" />
            <div className="owner">
                <form
                    className="i-filter"
                    key={location.search}
                    onSubmit={(e) => {
                        const f = new FormData(e.currentTarget);
                        const n =
                            (Date.parse(String(f.get('to'))) -
                                Date.parse(String(f.get('from')))) /
                            86400000;
                        if (n < 1 || n > 366) {
                            e.preventDefault();
                            warn('Pilih rentang 1 hingga 366 malam.');
                        }
                    }}
                >
                    <label>
                        Properti
                        <select name="property" defaultValue={p.id}>
                            {properties.map((o) => (
                                <option key={o.id} value={o.id}>
                                    {o.name}
                                </option>
                            ))}
                        </select>
                    </label>
                    <label>
                        Mulai
                        <input
                            type="date"
                            name="from"
                            defaultValue={from}
                            max={today}
                            required
                        />
                    </label>
                    <label>
                        Akhir (eksklusif)
                        <input
                            type="date"
                            name="to"
                            defaultValue={to}
                            max={today}
                            required
                        />
                    </label>
                    <button>Bandingkan</button>
                </form>
                {error && <p role="alert">{error}</p>}
                <section className="i-ask">
                    <div className="i-line">
                        <h2>
                            {t(
                                'Apa yang ingin kamu telusuri?',
                                'What would you like to explore?',
                            )}
                        </h2>
                        <button
                            disabled={busy}
                            onClick={() => {
                                language(!en);
                                setAnswer('');
                                type('');
                            }}
                        >
                            {en ? 'ID' : 'EN'}
                        </button>
                    </div>
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            ask(q);
                        }}
                    >
                        <input
                            aria-label="Pertanyaan pemilik"
                            value={q}
                            required
                            maxLength={350}
                            onChange={(e) => type(e.target.value)}
                            placeholder={t(
                                'Tanyakan kinerja pada periode terpilih…',
                                'Ask about the selected period…',
                            )}
                        />
                        <button aria-label="Kirim" disabled={busy}>
                            <ArrowUp size={20} />
                        </button>
                    </form>
                    <div className="i-prompts">
                        {prompts.map((s) => (
                            <button
                                disabled={busy}
                                key={s}
                                onClick={() => ask(s)}
                            >
                                {s}
                            </button>
                        ))}
                    </div>
                    <div aria-live="polite">
                        {busy
                            ? t('Menghitung perubahan…', 'Comparing periods…')
                            : answer && (
                                  <div className="i-answer">
                                      {mode && (
                                          <small>
                                              <AnswerOrigin
                                                  model={mode}
                                                  version={version}
                                                  fallback={fallback}
                                                  en={en}
                                              />{' '}
                                              · {date(from)} – {date(to)} (
                                              {t(
                                                  'akhir eksklusif',
                                                  'end excluded',
                                              )}
                                              )
                                          </small>
                                      )}
                                      <p>{answer}</p>
                                      {mode && (
                                          <small>
                                              {t(
                                                  'Angka dihitung Laravel. Data ini belum menjelaskan penyebab di luar catatan vila.',
                                                  'Laravel calculates the figures. External causes remain unverified.',
                                              )}
                                          </small>
                                      )}
                                  </div>
                              )}
                    </div>
                </section>
                <div className="i-links">
                    {[
                        [from, to, 'Periode pilihan'],
                        [before, from, 'Pembanding'],
                    ].map(([x, y, k]) => (
                        <a key={x} href={report(x, y)}>
                            <small>
                                {k} · Buka laporan <ArrowUpRight size={14} />
                            </small>
                            {date(x)} – {date(y)}
                        </a>
                    ))}
                </div>
                <div className="i-tabs">
                    {(Object.keys(labels) as Metric[]).map((m) => (
                        <button
                            key={m}
                            aria-pressed={metric === m}
                            onClick={() => select(m)}
                        >
                            {labels[m]}
                            <strong>{fmt(m, c[m])}</strong>
                            <small>Sebelumnya {fmt(m, b[m])}</small>
                        </button>
                    ))}
                </div>
                <section className="i-panel">
                    <h2>{labels[metric]}</h2>
                    {metric === 'cash' ? (
                        <>
                            {[b, c].map((r, i) => (
                                <p key={i}>
                                    {i ? 'Pilihan' : 'Pembanding'} ·{' '}
                                    {money(r.paid)} masuk − {money(r.refunds)}{' '}
                                    refund = {money(r.cash ?? 0)}
                                </p>
                            ))}
                        </>
                    ) : (
                        <>
                            <p>
                                {c.occupied} dari {c.available} malam siap jual
                                dihuni · {c.blocked} diblokir. Tanda — berarti
                                pembagi nol.
                            </p>
                            <div className="i-bars" aria-hidden="true">
                                {c.rows.map((row, i) => (
                                    <div
                                        key={row.day}
                                        onMouseEnter={() => focus(i)}
                                        onClick={() => focus(i)}
                                        className={day === i ? 'active' : ''}
                                    >
                                        {[row, b.rows[i]].map((r, j) => (
                                            <span
                                                key={j}
                                                style={{
                                                    height:
                                                        (100 *
                                                            (daily(metric, r) ??
                                                                0)) /
                                                            high +
                                                        '%',
                                                }}
                                            />
                                        ))}
                                    </div>
                                ))}
                            </div>
                            <input
                                aria-label="Pilih malam pembanding"
                                type="range"
                                min={0}
                                max={c.rows.length - 1}
                                value={day}
                                onChange={(e) => focus(Number(e.target.value))}
                            />
                            <div className="i-line">
                                {[c, b].map((r, i) => (
                                    <span key={i}>
                                        <i className={i ? 'old' : ''} />
                                        {date(r.rows[day].day)} ·{' '}
                                        <b>
                                            {fmt(
                                                metric,
                                                daily(metric, r.rows[day]),
                                            )}
                                        </b>
                                    </span>
                                ))}
                            </div>
                        </>
                    )}
                </section>
                <section className="i-panel">
                    <h2>Kontribusi per unit</h2>
                    <p>
                        Perbandingan malam dihuni dan pendapatan kamar dari
                        periode sebelumnya ke periode pilihan.
                    </p>
                    {units.map((u) => (
                        <div key={u.id} className="i-unit">
                            <strong>{u.name}</strong>
                            <span>
                                {u.prior} → {u.occupied} malam
                            </span>
                            <span>
                                {money(u.previous)} → {money(u.revenue)}
                            </span>
                        </div>
                    ))}
                    {!units.length && <p>Belum ada unit.</p>}
                </section>
            </div>
        </Layout>
    );
}
