import { Head, useForm } from '@inertiajs/react';
import {
    Layout,
    Panel,
    Badge,
    Field,
    Errors,
    Save,
    Publication,
    Paginator,
    Remove,
    base,
    money,
    type Workspace,
    type Property,
    type Page,
} from '../catalog/ui';
type Amenity = { id: string; name: string };
type Rate = { id: string; stay_date: string; amount_idr: number };
type Block = {
    id: string;
    start_date: string;
    end_date: string;
    reason: string;
};
type UnitData = {
    blocks: Block[];
    id: string;
    code: string;
    name: string;
    description: string | null;
    max_guests: number;
    base_rate_idr: number;
    active_from: string;
    active_until: string | null;
    published_at: string | null;
    amenity_ids: string[];
    rates: Page<Rate>;
    media: { id: string; alt: string; url: string }[];
    cleaning_status: string;
    safety_hold: boolean;
};
function UnitForm({
    url,
    unit,
    amenities,
    today,
}: {
    url: string;
    unit: UnitData | null;
    amenities: Amenity[];
    today: string;
}) {
    const f = useForm({
        code: unit?.code ?? '',
        name: unit?.name ?? '',
        description: unit?.description ?? '',
        max_guests: String(unit?.max_guests ?? 2),
        base_rate_idr: String(unit?.base_rate_idr ?? ''),
        active_from: unit?.active_from ?? today,
        active_until: unit?.active_until ?? '',
        amenity_ids: unit?.amenity_ids ?? [],
    });
    return (
        <form
            className="cat-form"
            onSubmit={(e) => {
                e.preventDefault();
                if (unit) f.patch(url, { preserveScroll: true });
                else f.post(url);
            }}
        >
            <div className="cat-fields">
                <Field label="Kode unit">
                    <input
                        required
                        pattern="[A-Z0-9_-]+"
                        value={f.data.code}
                        onChange={(e) =>
                            f.setData('code', e.target.value.toUpperCase())
                        }
                    />
                </Field>
                <Field label="Nama unit">
                    <input
                        required
                        value={f.data.name}
                        onChange={(e) => f.setData('name', e.target.value)}
                    />
                </Field>
            </div>
            <Field label="Deskripsi">
                <textarea
                    rows={3}
                    value={f.data.description}
                    onChange={(e) => f.setData('description', e.target.value)}
                />
            </Field>
            <div className="cat-fields">
                <Field label="Kapasitas tamu">
                    <input
                        required
                        type="number"
                        min="1"
                        max="50"
                        value={f.data.max_guests}
                        onChange={(e) =>
                            f.setData('max_guests', e.target.value)
                        }
                    />
                </Field>
                <Field label="Harga dasar / malam (IDR)">
                    <input
                        required
                        type="number"
                        min="1"
                        max="100000000000"
                        value={f.data.base_rate_idr}
                        onChange={(e) =>
                            f.setData('base_rate_idr', e.target.value)
                        }
                    />
                </Field>
            </div>
            <div className="cat-fields">
                <Field label="Aktif mulai">
                    <input
                        required
                        type="date"
                        value={f.data.active_from}
                        onChange={(e) =>
                            f.setData('active_from', e.target.value)
                        }
                    />
                </Field>
                <Field label="Aktif sampai (opsional)">
                    <input
                        type="date"
                        min={f.data.active_from}
                        value={f.data.active_until}
                        onChange={(e) =>
                            f.setData('active_until', e.target.value)
                        }
                    />
                </Field>
            </div>
            <fieldset>
                <legend>Fasilitas</legend>
                <div className="cat-checks">
                    {amenities.map((a) => (
                        <label key={a.id}>
                            <input
                                type="checkbox"
                                checked={f.data.amenity_ids.includes(a.id)}
                                onChange={(e) =>
                                    f.setData(
                                        'amenity_ids',
                                        e.target.checked
                                            ? [...f.data.amenity_ids, a.id]
                                            : f.data.amenity_ids.filter(
                                                  (id) => id !== a.id,
                                              ),
                                    )
                                }
                            />
                            {a.name}
                        </label>
                    ))}
                </div>
            </fieldset>
            <Errors errors={f.errors} />
            <Save busy={f.processing} saved={f.recentlySuccessful}>
                {unit ? 'Simpan perubahan' : 'Buat unit'}
            </Save>
        </form>
    );
}
function RateForm({ url, today }: { url: string; today: string }) {
    const f = useForm({ stay_date: today, amount_idr: '' });
    return (
        <form
            className="cat-form"
            onSubmit={(e) => {
                e.preventDefault();
                f.post(url, {
                    preserveScroll: true,
                    onSuccess: () => f.reset('amount_idr'),
                });
            }}
        >
            <div className="cat-fields">
                <Field label="Tanggal menginap">
                    <input
                        required
                        type="date"
                        value={f.data.stay_date}
                        onChange={(e) => f.setData('stay_date', e.target.value)}
                    />
                </Field>
                <Field label="Harga khusus (IDR)">
                    <input
                        required
                        type="number"
                        min="1"
                        value={f.data.amount_idr}
                        onChange={(e) =>
                            f.setData('amount_idr', e.target.value)
                        }
                    />
                </Field>
            </div>
            <Errors errors={f.errors} />
            <Save busy={f.processing} saved={f.recentlySuccessful}>
                Simpan harga khusus
            </Save>
        </form>
    );
}
function PhotoForm({ url }: { url: string }) {
    const f = useForm<{ photo: File | null; alt: string }>({
        photo: null,
        alt: '',
    });
    return (
        <form
            className="cat-form"
            onSubmit={(e) => {
                e.preventDefault();
                const el = e.currentTarget;
                f.post(url, {
                    preserveScroll: true,
                    forceFormData: true,
                    onSuccess: () => {
                        f.reset();
                        el.reset();
                    },
                });
            }}
        >
            <Field label="Foto (JPG, PNG, WebP; maks. 5 MB)">
                <input
                    required
                    type="file"
                    accept="image/jpeg,image/png,image/webp"
                    onChange={(e) =>
                        f.setData('photo', e.target.files?.[0] ?? null)
                    }
                />
            </Field>
            <Field label="Deskripsi foto">
                <input
                    required
                    value={f.data.alt}
                    onChange={(e) => f.setData('alt', e.target.value)}
                />
            </Field>
            <Errors errors={f.errors} />
            <Save busy={f.processing} saved={f.recentlySuccessful}>
                Unggah foto
            </Save>
        </form>
    );
}
export default function Unit({
    workspace: w,
    property: p,
    unit: u,
    amenities,
    today,
}: {
    workspace: Workspace;
    property: Property;
    unit: UnitData | null;
    amenities: Amenity[];
    today: string;
}) {
    const propertyUrl = base(w) + '/properties/' + p.id,
        url = u ? base(w) + '/units/' + u.id : propertyUrl + '/units';
    return (
        <Layout
            w={w}
            title={u?.name ?? 'Unit baru'}
            subtitle={p.name + (u ? ' · ' + u.code : '')}
            back={propertyUrl}
            action={
                u && (
                    <Badge
                        published={
                            !!u.published_at &&
                            p.publication_status === 'published'
                        }
                    />
                )
            }
        >
            <Head title={u?.name ?? 'Unit baru'} />
            <div className="cat-columns">
                <Panel title="Informasi unit">
                    {w.canEdit ? (
                        <UnitForm
                            url={url}
                            unit={u}
                            amenities={amenities}
                            today={today}
                        />
                    ) : (
                        u && (
                            <dl className="cat-details">
                                <dt>Deskripsi</dt>
                                <dd>{u.description || '—'}</dd>
                                <dt>Kapasitas</dt>
                                <dd>{u.max_guests} tamu</dd>
                                <dt>Harga dasar</dt>
                                <dd>{money(u.base_rate_idr)}</dd>
                                <dt>Periode aktif</dt>
                                <dd>
                                    {u.active_from} –{' '}
                                    {u.active_until || 'Tanpa batas'}
                                </dd>
                                <dt>Fasilitas</dt>
                                <dd>
                                    {amenities
                                        .filter((a) =>
                                            u.amenity_ids.includes(a.id),
                                        )
                                        .map((a) => a.name)
                                        .join(', ') || '—'}
                                </dd>
                            </dl>
                        )
                    )}
                    {u && w.canEdit && (
                        <>
                            <div className="cat-separator" />
                            <Publication
                                url={url + '/publication'}
                                published={!!u.published_at}
                            />
                        </>
                    )}
                </Panel>
                {u && (
                    <Panel title="Harga per malam">
                        <p className="cat-muted">
                            Harga dasar: {money(u.base_rate_idr)}. Harga tanggal
                            khusus menggantikan harga dasar.
                        </p>
                        {u.rates.data.map((r) => (
                            <div className="cat-list-row" key={r.id}>
                                <span>{r.stay_date}</span>
                                <strong>{money(r.amount_idr)}</strong>
                                {w.canEdit && (
                                    <Remove
                                        url={url + '/rates/' + r.id}
                                        label="Hapus harga"
                                    />
                                )}
                            </div>
                        ))}
                        <Paginator page={u.rates} />
                        {w.canEdit && (
                            <RateForm url={url + '/rates'} today={today} />
                        )}
                    </Panel>
                )}
            </div>
            {u && w.canEdit && (
                <Panel title="Blokir perawatan">
                    {u.blocks.map((b) => (
                        <Maintenance
                            key={b.id}
                            url={url + '/blocks/' + b.id}
                            today={today}
                            block={b}
                        />
                    ))}
                    <Maintenance url={url + '/blocks'} today={today} />
                </Panel>
            )}
            {u && (
                <Panel title="Galeri unit">
                    <div className="cat-gallery">
                        {u.media.map((m) => (
                            <figure key={m.id}>
                                <img src={m.url} alt={m.alt} />
                                <figcaption>
                                    {m.alt}
                                    {w.canEdit && (
                                        <Remove
                                            url={url + '/media/' + m.id}
                                            label="Hapus foto"
                                        />
                                    )}
                                </figcaption>
                            </figure>
                        ))}
                    </div>
                    {!u.media.length && (
                        <p className="cat-muted">Belum ada foto.</p>
                    )}
                    {w.canEdit && <PhotoForm url={url + '/media'} />}
                </Panel>
            )}
        </Layout>
    );
}
function Maintenance({
    url,
    block,
    today,
}: {
    url: string;
    block?: Block;
    today: string;
}) {
    const f = useForm({ start_date: today, end_date: '', reason: '' });
    return (
        <form
            className="cat-form"
            onSubmit={(e) => {
                e.preventDefault();
                if (block) f.delete(url, { preserveScroll: true });
                else
                    f.post(url, {
                        preserveScroll: true,
                        onSuccess: () => f.reset(),
                    });
            }}
        >
            {block ? (
                <strong>
                    {block.start_date} → {block.end_date} · {block.reason}
                </strong>
            ) : (
                <div className="cat-fields">
                    <Field label="Mulai perawatan">
                        <input
                            required
                            type="date"
                            min={today}
                            value={f.data.start_date}
                            onChange={(e) =>
                                f.setData('start_date', e.target.value)
                            }
                        />
                    </Field>
                    <Field label="Tersedia lagi pada">
                        <input
                            required
                            type="date"
                            min={f.data.start_date}
                            value={f.data.end_date}
                            onChange={(e) =>
                                f.setData('end_date', e.target.value)
                            }
                        />
                    </Field>
                </div>
            )}
            <Field label={block ? 'Alasan membuka blokir' : 'Alasan perawatan'}>
                <input
                    required
                    maxLength={300}
                    value={f.data.reason}
                    onChange={(e) => f.setData('reason', e.target.value)}
                />
            </Field>
            <Errors errors={f.errors} />
            <Save busy={f.processing}>
                {block ? 'Buka blokir' : 'Blokir tanggal'}
            </Save>
        </form>
    );
}
