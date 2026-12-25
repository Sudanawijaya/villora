import { useState, type ReactNode } from 'react';
import { Moon, Sun, Globe2, ArrowUpRight } from 'lucide-react';
import { translations } from '../locales/stay';
import '../../css/stay.css';
export type Site = { slug: string; name: string };
export type Filters = {
    check_in?: string;
    check_out?: string;
    guests: number;
    property?: string;
    budget?: number;
    amenities: string[];
    month?: string;
};
export type Night = { date: string; price_idr: number };
export type VillaData = {
    id: string;
    name: string;
    description?: string;
    max_guests: number;
    active_from: string;
    active_until?: string;
    property: {
        id: string;
        name: string;
        address: string;
        timezone: string;
        check_in_time: string;
        check_out_time: string;
    };
    photos: { url: string; alt: string }[];
    amenities: string[];
    base_rate_idr: number;
    total_idr: number | null;
    nights: Night[] | null;
};
export const url = (site: Site) => '/stay/' + site.slug;
export function query(f: Filters) {
    const params = new URLSearchParams();
    for (const [key, val] of Object.entries(f))
        if (key !== 'month' && val) {
            if (Array.isArray(val))
                val.forEach((v) => params.append(key + '[]', v));
            else params.set(key, String(val));
        }
    return '?' + params.toString();
}
export function useGuest() {
    const [en, setEn] = useState(
        () => localStorage.getItem('stay-lang') === 'en',
    );
    const [dark, setDark] = useState(
        () => localStorage.getItem('stay-dark') === 'yes',
    );
    return {
        en,
        dark,
        t: (s: string) => (en ? (translations[s] ?? s) : s),
        lang: () => {
            localStorage.setItem('stay-lang', en ? 'id' : 'en');
            setEn(!en);
        },
        theme: () => {
            localStorage.setItem('stay-dark', dark ? 'no' : 'yes');
            setDark(!dark);
        },
    };
}
export type Guest = ReturnType<typeof useGuest>;
export function Frame({
    site,
    g,
    children,
    home = false,
}: {
    site: Site;
    g: Guest;
    children: ReactNode;
    home?: boolean;
}) {
    const { t } = g;
    return (
        <div
            lang={g.en ? 'en' : 'id'}
            className={
                'stay ' + (g.dark ? 'night ' : '') + (home ? 'homepage' : '')
            }
        >
            <header>
                <nav className="wrap">
                    <a className="word" href={url(site)}>
                        Villora
                    </a>
                    <div className="middle">
                        <a
                            href={
                                home ? '#collection' : url(site) + '#collection'
                            }
                        >
                            {t('Koleksi vila')}
                        </a>
                        <a href={(home ? '' : url(site)) + '#visit'}>{t('Lokasi')}</a>
                        <a href="#guide">{t('Panduan')}</a>
                    </div>
                    <div className="tools">
                        <button onClick={g.lang} aria-label={t('Ganti bahasa')}>
                            <Globe2 size={16} />
                            {g.en ? 'EN' : 'ID'}
                        </button>
                        <button onClick={g.theme} aria-label={t('Ganti tema')}>
                            {g.dark ? <Sun size={18} /> : <Moon size={18} />}
                        </button>
                        <a href={url(site) + '/bookings'}>
                            {t('Pesanan saya')} <ArrowUpRight size={15} />
                        </a>
                    </div>
                </nav>
            </header>
            {children}
            <footer className="wrap" id="guide">
                <div className="guide-layout">
                    <h2>{t('Panduan menginap')}</h2>
                    <div>
                        {[
                            [
                                'Kapan saya bisa check-in?',
                                'Jam check-in dan check-out tertera di halaman setiap vila, sesuai waktu setempat.',
                            ],
                            [
                                'Bagaimana harga dihitung?',
                                'Harga mengikuti tarif tiap malam. Tanggal check-out tidak dikenakan biaya.',
                            ],
                            [
                                'Di mana saya bisa melihat fasilitas vila?',
                                'Pilih vila di koleksi untuk melihat fasilitas, foto, dan aturan menginap.',
                            ],
                            [
                                'Bagaimana cara melihat pesanan saya?',
                                'Buka Pesanan saya dari menu di bagian atas halaman.',
                            ],
                            [
                                'Apakah tanggal sudah dipesan?',
                                'Penawaran berlaku lima menit. Kalender tetap terbuka untuk tamu lain.',
                            ],
                        ].map(([q, a]) => (
                            <details key={q}>
                                <summary>{t(q)}</summary>
                                <p>{t(a)}</p>
                            </details>
                        ))}
                    </div>
                </div>
                {home && <div className="stay-invite">
                    <h2>{t('Kapan Anda ingin datang?')}</h2>
                    <a className="primary" href="#find">{t('Pilih tanggal menginap')} <ArrowUpRight size={18}/></a>
                </div>}
                <div className="foot">
                    <a className="word" href={url(site)}>
                        Villora
                    </a>
                    <span>{site.name}</span>
                    <a href={url(site) + '/bookings'}>
                        {g.en ? 'My stays' : 'Pesanan saya'}
                    </a>
                    <a href={(home ? '' : url(site)) + '#collection'}>{t('Koleksi vila')} ↗</a>
                </div>
            </footer>
        </div>
    );
}
export function Dates({
    today,
    f,
    g,
}: {
    today: string;
    f: Filters;
    g: Guest;
}) {
    const [start, setStart] = useState(f.check_in ?? '');
    const max =
        start && start.length === 10
            ? new Date(Date.parse(start) + 30 * 86400000)
                  .toISOString()
                  .slice(0, 10)
            : undefined;
    return (
        <>
            <label>
                Check-in
                <input
                    required
                    name="check_in"
                    type="date"
                    min={today}
                    value={start}
                    onChange={(e) => setStart(e.target.value)}
                />
            </label>
            <label>
                Check-out
                <input
                    required
                    name="check_out"
                    type="date"
                    min={
                        start
                            ? new Date(Date.parse(start) + 86400000)
                                  .toISOString()
                                  .slice(0, 10)
                            : today
                    }
                    max={max}
                    defaultValue={f.check_out ?? ''}
                />
            </label>
            <label>
                {g.t('Tamu')}
                <select name="guests" defaultValue={f.guests}>
                    {Array.from({ length: 50 }, (_, i) => (
                        <option key={i} value={i + 1}>
                            {i + 1} {g.en && i === 0 ? 'guest' : g.t('tamu')}
                        </option>
                    ))}
                </select>
            </label>
        </>
    );
}
export function Hidden({ f }: { f: Filters }) {
    return (
        <>
            {f.property && (
                <input type="hidden" name="property" value={f.property} />
            )}
            {f.budget && <input type="hidden" name="budget" value={f.budget} />}
            {f.amenities.map((a) => (
                <input type="hidden" key={a} name="amenities[]" value={a} />
            ))}
        </>
    );
}
