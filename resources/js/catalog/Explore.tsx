import { useRef, useState } from 'react';
import { ArrowUpRight, ChevronLeft, ChevronRight, Expand, X } from 'lucide-react';
import { query, type Filters, type Guest, type VillaData } from './Guest';

type Translate = Guest['t'];

export function Gallery({ unit, t }: { unit: VillaData; t: Translate }) {
    const [index, select] = useState(0);
    const viewer = useRef<HTMLDialogElement>(null);
    const count = unit.photos.length;
    if (!count) return <div className="blank">{t('Foto belum tersedia')}</div>;
    const photo = unit.photos[index % count];
    const move = (by: number) => select(i => (i + count + by) % count);
    const controls = count > 1 && (
        <div className="photo-controls">
            <button aria-label={t('Foto sebelumnya')} onClick={() => move(-1)}>
                <ChevronLeft size={18} />
            </button>
            <span aria-live="polite">{index % count + 1} / {count}</span>
            <button aria-label={t('Foto berikutnya')} onClick={() => move(1)}>
                <ChevronRight size={18} />
            </button>
        </div>
    );
    return (
        <div className="villa-gallery">
            <button className="photo-open" aria-label={t('Perbesar foto') + ' · ' + unit.name}
                onClick={() => viewer.current?.showModal()}>
                <img src={photo.url} alt={photo.alt || unit.name} loading="lazy" />
                <Expand size={18} />
            </button>
            {controls}
            <dialog ref={viewer} className="photo-view" aria-label={unit.name}
                onKeyDown={event => {
                    if (event.key === 'ArrowLeft') move(-1);
                    if (event.key === 'ArrowRight') move(1);
                }}>
                <div className="row">
                    <strong>{unit.name}</strong>
                    <button aria-label={t('Tutup')} onClick={() => viewer.current?.close()}><X /></button>
                </div>
                <img src={photo.url} alt={photo.alt || unit.name} loading="lazy" />
                {controls}
            </dialog>
        </div>
    );
}

export function Locations({ units, properties, filters, root, t }: {
    units: VillaData[];
    properties: {id: string; name: string}[];
    filters: Filters;
    root: string;
    t: Translate;
}) {
    const places = new Map(units.map(u => [u.property.id, u.property]));
    return (
        <section id="visit" className="guide-layout">
            <div>
                <p className="eyebrow">{t('Lokasi')}</p>
                <h2>{t('Rencanakan kedatangan')}</h2>
            </div>
            <div>
                {!properties.length && <p>{t('Vila belum tersedia')}</p>}
                {properties.map(({id, name}) => {
                    const place = places.get(id);
                    return (
                        <article key={id}>
                            <h3>
                                <a href={root + '/search' + query({...filters, property: id}) + '#collection'}>
                                    {name} <ArrowUpRight size={20} />
                                </a>
                            </h3>
                            {place && <>
                                {place.address && <p>{place.address} {' '}
                                    <a href={'https://www.google.com/maps/search/?api=1&query=' + encodeURIComponent(place.address)}
                                        target="_blank" rel="noreferrer">{t('Buka peta')} ↗</a>
                                </p>}
                                <small>{t('Waktu setempat')} · {place.timezone}</small>
                                <div className="visit-times">
                                    <span>Check-in <b>{place.check_in_time.slice(0, 5)}</b></span>
                                    <span>Check-out <b>{place.check_out_time.slice(0, 5)}</b></span>
                                </div>
                            </>}
                        </article>
                    );
                })}
            </div>
        </section>
    );
}
