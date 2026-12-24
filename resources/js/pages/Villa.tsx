import Concierge from '../catalog/Concierge';
import { Head } from '@inertiajs/react';
import { useState, useEffect } from 'react';
import { ArrowLeft, ChevronLeft, ChevronRight } from 'lucide-react';
import {
    Frame,
    Dates,
    Hidden,
    useGuest,
    url,
    query,
    type Site,
    type Filters,
    type VillaData,
    type Night,
} from '../catalog/Guest';
import { money, Errors } from '../catalog/ui';
type Quote = {
    quote_id: string;
    total_idr: number;
    nights: Night[];
    expires_at: string;
};
export default function Villa({
    site,
    villa: u,
    filters: f,
    today,
    month,
    blocked,
    policy,
    errors,
}: {
    site: Site;
    villa: VillaData;
    filters: Filters;
    today: string;
    month: string;
    blocked: string[];
    policy: { house_rules: string; cancellation_terms: string };
    errors: object;
}) {
    const g = useGuest(),
        { t, en } = g,
        root = url(site),
        path = root + '/units/' + u.id,
        locale = en ? 'en-US' : 'id-ID';
    const [photo, select] = useState(0),
        [quote, setQuote] = useState<Quote | null>(null),
        [busy, wait] = useState(false),
        [error, fail] = useState(''),
        [expired, expire] = useState(false);
    useEffect(() => {
        if (!quote) return;
        const timer = setTimeout(
            () => expire(true),
            Math.max(0, Date.parse(quote.expires_at) - Date.now()),
        );
        return () => clearTimeout(timer);
    }, [quote]);
    const first = new Date(month + '-01T00:00:00Z'),
        offset = (first.getUTCDay() + 6) % 7;
    function shift(n: number) {
        return new Date(
            Date.UTC(first.getUTCFullYear(), first.getUTCMonth() + n, 1),
        )
            .toISOString()
            .slice(0, 7);
    }
    const days = new Date(
        Date.UTC(first.getUTCFullYear(), first.getUTCMonth() + 1, 0),
    ).getUTCDate();
    const total = quote?.total_idr ?? u.total_idr;
    async function requestQuote() {
        wait(true);
        fail('');
        setQuote(null);
        try {
            const token =
                document.cookie
                    .split('; ')
                    .find((c) => c.startsWith('XSRF-TOKEN='))
                    ?.slice(11) ?? '';
            const response = await fetch('/api/v1/quotes', {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-XSRF-TOKEN': decodeURIComponent(token),
                },
                body: JSON.stringify({
                    slug: site.slug,
                    unit_id: u.id,
                    guests: f.guests,
                    check_in: f.check_in,
                    check_out: f.check_out,
                }),
            });
            if (!response.ok) {
                fail(
                    response.status === 409
                        ? 'Tidak tersedia untuk pilihan ini.'
                        : 'Harga belum dapat diperiksa. Coba lagi.',
                );
                return;
            }
            setQuote(await response.json());
            expire(false);
        } catch {
            fail('Harga belum dapat diperiksa. Coba lagi.');
        } finally {
            wait(false);
        }
    }
    return (
        <Frame site={site} g={g}>
            <Head title={u.name} />
            <main className="wrap detail">
                <a className="back" href={root + query(f) + '#collection'}>
                    <ArrowLeft size={16} />
                    {t('Kembali ke koleksi')}
                </a>
                <h1>{u.name}</h1>
                <p>
                    {u.property.name} · {u.property.address}
                </p>
                <div className="split">
                    <article>
                        {u.photos.length > 0 ? (
                            <>
                                <img
                                    className="large"
                                    src={u.photos[photo].url}
                                    alt={u.photos[photo].alt}
                                />
                                {u.photos.length > 1 && (
                                    <div className="thumbs">
                                        {u.photos.map((img, i) => (
                                            <button
                                                key={img.url}
                                                onClick={() => select(i)}
                                                aria-pressed={photo === i}
                                            >
                                                <img
                                                    src={img.url}
                                                    alt={img.alt}
                                                />
                                            </button>
                                        ))}
                                    </div>
                                )}
                            </>
                        ) : (
                            <div className="blank">
                                {t('Foto belum tersedia')}
                            </div>
                        )}
                        <Concierge
                            key={String(en) + u.id}
                            en={en}
                            slug={site.slug}
                            places={[u.property]}
                            unit={u.id}
                        />
                        <h3>{t('Detail vila')}</h3>
                        <p>{u.description}</p>
                        <p>
                            {t('Kapasitas')} · {u.max_guests} {t('tamu')}
                        </p>
                        <p>
                            Check-in {u.property.check_in_time.slice(0, 5)} ·
                            Check-out {u.property.check_out_time.slice(0, 5)} (
                            {u.property.timezone})
                        </p>
                        <h3>{t('Fasilitas')}</h3>
                        <p>{u.amenities.map(t).join(' · ') || '—'}</p>
                        <section id="calendar">
                            <h3>{t('Ketersediaan')}</h3>
                            <div className="row">
                                {month > today.slice(0, 7) ? (
                                    <a
                                        aria-label={t('Bulan lalu')}
                                        href={
                                            path +
                                            query(f) +
                                            '&month=' +
                                            shift(-1) +
                                            '#calendar'
                                        }
                                    >
                                        <ChevronLeft />
                                    </a>
                                ) : (
                                    <span />
                                )}
                                <strong>
                                    {first.toLocaleDateString(locale, {
                                        month: 'long',
                                        year: 'numeric',
                                        timeZone: 'UTC',
                                    })}
                                </strong>
                                <a
                                    aria-label={t('Bulan depan')}
                                    href={
                                        path +
                                        query(f) +
                                        '&month=' +
                                        shift(1) +
                                        '#calendar'
                                    }
                                >
                                    <ChevronRight />
                                </a>
                            </div>
                            <div className="month">
                                {(en
                                    ? 'Mo Tu We Th Fr Sa Su'
                                    : 'Sen Sel Rab Kam Jum Sab Min'
                                )
                                    .split(' ')
                                    .map((d) => (
                                        <small key={d}>{d}</small>
                                    ))}
                                {Array.from({ length: days }, (_, i) => {
                                    const d =
                                            month +
                                            '-' +
                                            String(i + 1).padStart(2, '0'),
                                        closed =
                                            d < today ||
                                            blocked.includes(d) ||
                                            d < u.active_from ||
                                            !!(
                                                u.active_until &&
                                                d > u.active_until
                                            );
                                    return (
                                        <span
                                            key={d}
                                            aria-label={
                                                d +
                                                ' ' +
                                                t(
                                                    closed
                                                        ? 'Malam penuh'
                                                        : 'Tersedia',
                                                )
                                            }
                                            style={
                                                i === 0
                                                    ? {
                                                          gridColumnStart:
                                                              offset + 1,
                                                      }
                                                    : undefined
                                            }
                                            className={
                                                closed
                                                    ? 'closed'
                                                    : f.check_in &&
                                                        f.check_out &&
                                                        d >= f.check_in &&
                                                        d < f.check_out
                                                      ? 'picked'
                                                      : ''
                                            }
                                        >
                                            {i + 1}
                                        </span>
                                    );
                                })}
                            </div>
                            <small>
                                {t(
                                    'Tanggal yang dicoret tidak tersedia untuk menginap, tetapi dapat menjadi tanggal check-out.',
                                )}
                            </small>
                        </section>
                        <h3>{t('Aturan menginap')}</h3>
                        <p>{policy.house_rules}</p>
                        <h3>{t('Kebijakan pembatalan')}</h3>
                        <p>{policy.cancellation_terms}</p>
                    </article>
                    <aside id="price">
                        <h3>
                            {money(u.base_rate_idr)}{' '}
                            <small>/ {t('per malam')}</small>
                        </h3>
                        <form action={path + '#price'}>
                            <Hidden f={f} />
                            <Dates today={today} f={f} g={g} />
                            <button className="outline">
                                {t('Periksa harga')}
                            </button>
                        </form>
                        <Errors errors={errors} />
                        {u.nights === null ? (
                            <p role="alert">
                                {t('Tidak tersedia untuk pilihan ini.')}
                            </p>
                        ) : !total ? (
                            <p>{t('Pilih tanggal menginap')}</p>
                        ) : (
                            <section aria-live="polite">
                                <p>
                                    {f.check_in} → {f.check_out} · {f.guests}{' '}
                                    {t('tamu')}
                                </p>
                                {(quote?.nights ?? u.nights).map((n) => (
                                    <div className="row" key={n.date}>
                                        <span>{n.date}</span>
                                        {money(n.price_idr)}
                                    </div>
                                ))}
                                <div className="row sum">
                                    <strong>{t('Total menginap')}</strong>
                                    <strong>{money(total)}</strong>
                                </div>
                                <button
                                    className="primary"
                                    disabled={busy}
                                    onClick={requestQuote}
                                >
                                    {busy
                                        ? '…'
                                        : t(
                                              quote
                                                  ? 'Perbarui harga'
                                                  : 'Buat penawaran',
                                          )}
                                </button>
                                {error && <p role="alert">{t(error)}</p>}
                                {quote && !expired && (
                                    <a
                                        className="outline"
                                        href={'/checkout/' + quote.quote_id}
                                    >
                                        {g.en
                                            ? 'Continue to checkout'
                                            : 'Lanjut ke pemesanan'}{' '}
                                        →
                                    </a>
                                )}
                                {quote && (
                                    <p>
                                        {expired
                                            ? t('Penawaran telah berakhir.')
                                            : t('Berlaku hingga') +
                                              ' ' +
                                              new Date(
                                                  quote.expires_at,
                                              ).toLocaleTimeString(locale, {
                                                  timeZone: u.property.timezone,
                                              }) +
                                              ' ' +
                                              u.property.timezone}
                                    </p>
                                )}
                                <small>{t('Tanggal belum ditahan.')}</small>
                            </section>
                        )}
                    </aside>
                </div>
                <a className="mobile-price" href="#price">
                    {total ? money(total) : t('Pilih tanggal menginap')}{' '}
                    <strong>{t('Lihat rincian')} ↑</strong>
                </a>
            </main>
        </Frame>
    );
}
