import Concierge from '../catalog/Concierge';
import { Head } from '@inertiajs/react';
import { ArrowUpRight, Search, SlidersHorizontal, MapPin, CalendarDays, ReceiptText, MessagesSquare } from 'lucide-react';
import { Gallery, Locations } from '../catalog/Explore';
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
} from '../catalog/Guest';
import { money, Errors } from '../catalog/ui';
export default function Stay({
    site,
    units,
    properties,
    filters: f,
    today,
    options,
    errors,
}: {
    site: Site;
    units: VillaData[];
    properties: { id: string; name: string }[];
    filters: Filters;
    today: string;
    options: { code: string; name: string }[];
    errors: object;
}) {
    const g = useGuest(),
        { t, en } = g,
        root = url(site),
        dated = !!f.check_in;
    return (
        <Frame site={site} g={g} home>
            <Head title={site.name} />
            <section className="hero">
                <div className="wrap">
                    <p className="eyebrow">{site.name}</p>
                    <h1>
                        {en ? 'A moment' : 'Waktu untuk'}
                        <br />
                        <em>{en ? 'to slow down.' : 'menepi.'}</em>
                    </h1>
                    <p className="hero-copy">{t('Pilih vila, periksa harga, dan pesan langsung untuk tanggal pilihan Anda.')}</p>
                </div>
            </section>
            <main className="wrap">
                <form
                    action={root + '/search#collection'}
                    className="find"
                    id="find"
                >
                    <label>
                        <span>
                            <MapPin size={15} />
                            {t('Lokasi')}
                        </span>
                        <select name="property" defaultValue={f.property ?? ''}>
                            <option value="">{t('Semua lokasi')}</option>
                            {properties.map((p) => (
                                <option key={p.id} value={p.id}>
                                    {p.name}
                                </option>
                            ))}
                        </select>
                    </label>
                    <Dates today={today} f={f} g={g} />
                    <Hidden f={{ ...f, property: undefined }} />
                    <button className="primary">
                        <Search size={19} />
                        {t('Cari vila')}
                    </button>
                </form>
                <Errors errors={errors} />
                <Concierge
                    key={String(en) + f.property}
                    en={en}
                    slug={site.slug}
                    places={
                        f.property
                            ? properties.filter((p) => p.id === f.property)
                            : properties
                    }
                />
                <section id="collection">
                    <div className="row">
                        <h2>{t('Koleksi vila')}</h2>
                        <a href="#find" className="edit">
                            {dated ? f.check_in + ' → ' + f.check_out : ''}
                        </a>
                        <button
                            className="outline"
                            onClick={() =>
                                document.querySelector<HTMLDialogElement>('#villa-filters')?.showModal()
                            }
                        >
                            <SlidersHorizontal size={16} />
                            {t('Filter')}
                            {f.amenities.length || f.budget ? ' •' : ''}
                        </button>
                    </div>
                    <dialog id="villa-filters">
                        <form action={root + '/search#collection'}>
                            <div className="row">
                                <h2>{t('Filter')}</h2>
                                <button
                                    type="button"
                                    onClick={(e) =>
                                        e.currentTarget
                                            .closest('dialog')
                                            ?.close()
                                    }
                                >
                                    {t('Tutup')} ×
                                </button>
                            </div>
                            {(
                                [
                                    'check_in',
                                    'check_out',
                                    'guests',
                                    'property',
                                ] as const
                            ).map((k) =>
                                f[k] ? (
                                    <input
                                        type="hidden"
                                        key={k}
                                        name={k}
                                        value={f[k]}
                                    />
                                ) : null,
                            )}
                            <label>
                                {t('Harga maksimal')} ·{' '}
                                {dated ? t('Total menginap') : t('per malam')}{' '}
                                (IDR)
                                <input
                                    type="number"
                                    min="1"
                                    name="budget"
                                    defaultValue={f.budget ?? ''}
                                />
                            </label>
                            <fieldset>
                                <legend>{t('Fasilitas')}</legend>
                                {options.map((a) => (
                                    <label key={a.code}>
                                        <input
                                            type="checkbox"
                                            name="amenities[]"
                                            value={a.code}
                                            defaultChecked={f.amenities.includes(
                                                a.code,
                                            )}
                                        />
                                        {t(a.name)}
                                    </label>
                                ))}
                            </fieldset>
                            <div className="row">
                                <a
                                    href={
                                        root +
                                        '/search' +
                                        query({
                                            ...f,
                                            budget: undefined,
                                            amenities: [],
                                        }) +
                                        '#collection'
                                    }
                                >
                                    {t('Hapus filter')}
                                </a>
                                <button className="primary">
                                    {t('Terapkan')}
                                </button>
                            </div>
                        </form>
                    </dialog>
                    <div className="villas">
                        {units.map((u) => (
                            <article key={u.id}>
                                <Gallery unit={u} t={t} />
                                <a
                                    href={root + '/units/' + u.id + query(f)}
                                >
                                    <div className="row">
                                        <small>
                                            {u.property.name} · {u.max_guests}{' '}
                                            {t('tamu')}
                                        </small>
                                        <ArrowUpRight size={22} />
                                    </div>
                                    <h3>{u.name}</h3>
                                    {u.description && <p className="villa-story">{u.description}</p>}
                                    <p>{u.amenities.map(t).join(' · ')}</p>
                                    <strong>
                                        {money(u.total_idr ?? u.base_rate_idr)}
                                    </strong>{' '}
                                    <small>
                                        /{' '}
                                        {dated
                                            ? u.nights?.length + ' ' + t('malam')
                                            : t('per malam')}
                                    </small>
                                    <span className="explore-link">{t('Jelajahi vila')} <ArrowUpRight size={16}/></span>
                                </a>
                            </article>
                        ))}
                    </div>
                    {!units.length && (
                        <div className="empty">
                            <h3>{t('Vila belum tersedia')}</h3>
                            <p>{t('Coba ubah tanggal atau filter.')}</p>
                            <a className="outline" href={root + '#collection'}>
                                {t('Lihat semua vila')}
                            </a>
                        </div>
                    )}
                </section>
                <section className="guest-benefits">
                    {([
                        [CalendarDays, 'Kalender vila', 'Periksa tanggal yang masih tersedia di halaman vila.'],
                        [ReceiptText, 'Harga per malam', 'Lihat rincian biaya untuk setiap malam sebelum memesan.'],
                        [MessagesSquare, 'Villora Concierge', 'Tanyakan fasilitas, jam masuk, atau kebijakan vila.'],
                    ] as const).map(([Icon, title, text]) => (
                        <div key={title}>
                            <Icon size={28} strokeWidth={1.4} />
                            <h3>{t(title)}</h3>
                            <p>{t(text)}</p>
                        </div>
                    ))}
                </section>
                <Locations units={units} properties={properties} filters={f} root={root} t={t} />
            </main>
        </Frame>
    );
}
