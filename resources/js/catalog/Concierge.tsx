import { useState, useRef, useEffect } from 'react';
import {
    ArrowUp,
    ArrowUpRight,
    MessagesSquare,
    ChevronDown,
    RotateCcw,
} from 'lucide-react';
import { money } from './ui';
import AnswerOrigin from './AnswerOrigin';
import type { Night } from './Guest';
import '../../css/concierge.css';
type Place = { id: string; name: string };
type Reply = {
    message: string;
    source: { title: string; text: string } | null;
    model: string;
    fallback?: string | null;
    checked?: string;
    dates?: string[];
    units: {
        photo?: string;
        name: string;
        capacity: number;
        amenities: string[];
        url: string;
        total_idr: number | null;
        nights: Night[];
    }[];
};
type Turn = { question: string; reply: Reply };
export default function Concierge({
    slug,
    places,
    unit,
    en,
}: {
    slug: string;
    places: Place[];
    unit?: string;
    en: boolean;
}) {
    const [open, toggle] = useState(false),
        [place, choose] = useState(places[0]?.id),
        [turns, setTurns] = useState<Turn[]>([]),
        [busy, wait] = useState(false),
        [error, warn] = useState(''),
        [question, type] = useState(''),
        [conversation, setId] = useState(() => crypto.randomUUID());
    const log = useRef<HTMLDivElement>(null),
        field = useRef<HTMLInputElement>(null);
    useEffect(() => {
        if (log.current) log.current.scrollTop = log.current.scrollHeight;
    }, [turns, busy, open]);
    if (!places.length) return null;
    const t = (id: string, english: string) => (en ? english : id);
    const chips = [
        t('Private pool untuk empat orang?', 'Private pool for four guests?'),
        t('Kapan bisa check-in?', 'What time is check-in?'),
        t('Bagaimana pembatalannya?', 'What is the cancellation policy?'),
    ];
    function reset() {
        setTurns([]);
        setId(crypto.randomUUID());
        warn('');
        type('');
    }
    async function ask(text: string) {
        if (busy || !text.trim()) return;
        wait(true);
        warn('');
        type('');
        try {
            const token =
                document.cookie
                    .split('; ')
                    .find((c) => c.startsWith('XSRF-TOKEN='))
                    ?.slice(11) ?? '';
            const response = await fetch('/api/v1/concierge/messages', {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-XSRF-TOKEN': decodeURIComponent(token),
                },
                body: JSON.stringify({
                    message: text,
                    property: place,
                    unit,
                    slug,
                    conversation,
                    language: en ? 'en' : 'id',
                }),
                signal: AbortSignal.timeout(10000),
            });
            if (!response.ok) {
                warn(
                    response.status === 429
                        ? t(
                              'Batas percakapan tercapai. Silakan gunakan pencarian manual.',
                              'Chat limit reached. Use the search form.',
                          )
                        : t(
                              'Belum dapat menjawab. Coba pencarian manual.',
                              'Unable to answer. Try manual search.',
                          ),
                );
                type(text);
                return;
            }
            const reply: Reply = await response.json();
            setTurns((old) => [...old.slice(-9), { question: text, reply }]);
        } catch {
            warn(
                t(
                    'Koneksi terputus. Pencarian manual tetap tersedia.',
                    'Connection lost. Manual search is still available.',
                ),
            );
            type(text);
        } finally {
            wait(false);
        }
    }
    return (
        <section className="desk">
            <button
                type="button"
                className="desk-toggle"
                aria-expanded={open}
                onClick={() => toggle(!open)}
            >
                <MessagesSquare size={26} aria-hidden="true" />
                <span className="desk-prompt">
                    {t('Butuh bantuan?', 'Need help?')}
                    <small>
                        {t(
                            'Tanyakan fasilitas, harga, atau aturan vila.',
                            'Ask about amenities, prices or villa policies.',
                        )}
                    </small>
                </span>
                <span className="desk-action">
                    {open ? t('Tutup', 'Close') : t('Tanya Villora', 'Ask Villora')}
                    <ChevronDown size={18} aria-hidden="true" />
                </span>
            </button>
            {open && (
                <div className="desk-body">
                    <div className="desk-toolbar">
                        {places.length > 1 ? (
                            <select
                                aria-label={t('Properti', 'Property')}
                                value={place}
                                disabled={busy}
                                onChange={(e) => {
                                    choose(e.target.value);
                                    reset();
                                }}
                            >
                                {places.map((p) => (
                                    <option key={p.id} value={p.id}>
                                        {p.name}
                                    </option>
                                ))}
                            </select>
                        ) : (
                            <strong>{places[0].name}</strong>
                        )}
                        <button type="button" onClick={reset} disabled={busy}>
                            <RotateCcw size={14} />
                            {t('Mulai ulang', 'Reset')}
                        </button>
                    </div>
                    <div
                        ref={log}
                        role="log"
                        className="desk-log"
                        aria-live="polite"
                    >
                        {!turns.length && !busy && (
                            <div className="desk-intro">
                                <h3>
                                    {t(
                                        'Apa yang ingin Anda ketahui?',
                                        'How can we help?',
                                    )}
                                </h3>
                                <div>
                                    {chips.map((c) => (
                                        <button key={c} onClick={() => ask(c)}>
                                            {c}
                                        </button>
                                    ))}
                                </div>
                            </div>
                        )}
                        {turns.map(({ question: q, reply: r }, i) => (
                            <div className="desk-turn" key={i}>
                                <div className="desk-said">{q}</div>
                                <div className="desk-answer">
                                    <small>
                                        <AnswerOrigin
                                            model={r.model}
                                            fallback={r.fallback}
                                            en={en}
                                        />
                                    </small>
                                    <p>{r.message}</p>
                                    {r.dates?.length === 2 && (
                                        <b>
                                            {r.dates
                                                .map((day) =>
                                                    new Date(
                                                        day + 'T12:00:00Z',
                                                    ).toLocaleDateString(
                                                        en ? 'en-GB' : 'id-ID',
                                                        {
                                                            day: 'numeric',
                                                            month: 'short',
                                                            year: 'numeric',
                                                            timeZone: 'UTC',
                                                        },
                                                    ),
                                                )
                                                .join(' → ')}
                                        </b>
                                    )}
                                    {r.units.map((u) => (
                                        <div className="desk-unit" key={u.url}>
                                            <a href={u.url}>
                                                {u.photo && (
                                                    <img
                                                        src={u.photo}
                                                        width="84"
                                                        height="66"
                                                        alt=""
                                                    />
                                                )}
                                                <span>{u.name}</span>
                                                <ArrowUpRight size={18} />
                                            </a>
                                            <small>
                                                {u.capacity}{' '}
                                                {t('tamu', 'guests')} ·{' '}
                                                {u.amenities.join(' · ')}
                                            </small>
                                            {u.total_idr !== null && (
                                                <>
                                                    <details>
                                                        <summary>
                                                            {money(u.total_idr)}{' '}
                                                            · {u.nights.length}{' '}
                                                            {t(
                                                                'malam',
                                                                'nights',
                                                            )}
                                                        </summary>
                                                        {u.nights.map((n) => (
                                                            <div key={n.date}>
                                                                {n.date} ·{' '}
                                                                {money(
                                                                    n.price_idr,
                                                                )}
                                                            </div>
                                                        ))}
                                                    </details>
                                                    <a href={u.url}>
                                                        {t(
                                                            'Lihat vila & cek ulang',
                                                            'View villa & recheck',
                                                        )}{' '}
                                                        →
                                                    </a>
                                                </>
                                            )}
                                        </div>
                                    ))}
                                    {r.checked && (
                                        <small>
                                            {t('Dicek', 'Checked')} {r.checked}
                                        </small>
                                    )}
                                    {r.source && (
                                        <details>
                                            <summary>
                                                {t('Sumber', 'Source')} ·{' '}
                                                {r.source.title}
                                            </summary>
                                            <p>{r.source.text}</p>
                                        </details>
                                    )}
                                </div>
                            </div>
                        ))}
                        {busy && (
                            <p role="status">
                                {t('Memeriksa sumber…', 'Checking sources…')}
                            </p>
                        )}
                    </div>
                    {error && (
                        <p role="alert">
                            {error}{' '}
                            <a href={'/stay/' + slug + '#find'}>
                                {t('Cari vila', 'Search')}
                            </a>
                        </p>
                    )}
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            ask(question);
                        }}
                    >
                        <input
                            ref={field}
                            maxLength={450}
                            required
                            aria-label={t('Pertanyaan', 'Question')}
                            value={question}
                            onChange={(e) => type(e.target.value)}
                            placeholder={t(
                                'Tulis pertanyaan Anda…',
                                'Ask a question…',
                            )}
                        />
                        <button
                            disabled={busy || !question.trim()}
                            aria-label={t('Kirim', 'Send')}
                        >
                            <ArrowUp size={20} />
                        </button>
                    </form>
                    <small>
                        {t(
                            'Asisten otomatis · Hindari data pribadi. Tanggal dikunci saat reservasi.',
                            'Automated assistant · No personal details. Dates are held at booking.',
                        )}
                    </small>
                </div>
            )}
        </section>
    );
}
