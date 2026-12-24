import { Head, router, useForm } from '@inertiajs/react';
import {
    Layout,
    Panel,
    Field,
    Save,
    Errors,
    base,
    type Workspace,
} from '../catalog/ui';
type Entry = {
    id: string;
    title: string;
    body: string;
    version: number;
    language: string;
    effective_at: string;
    expires_at: string | null;
    archived_at: string | null;
};
export default function Knowledge({
    workspace: w,
    property: p,
    entries,
}: {
    workspace: Workspace;
    property: { id: string; name: string; timezone: string };
    entries: Entry[];
}) {
    const path = base(w) + '/properties/' + p.id,
        url = path + '/knowledge';
    const f = useForm({
        title: '',
        body: '',
        language: 'id',
        effective_at: '',
        expires_at: '',
    });
    const date = (s: string) =>
        new Date(s).toLocaleString('id-ID', { timeZone: p.timezone });
    return (
        <Layout
            w={w}
            title="FAQ Concierge"
            subtitle={p.name + ' · ' + p.timezone}
            back={path}
        >
            <Head title="FAQ Concierge" />
            <div className="cat-columns">
                <Panel title="Terbitkan informasi">
                    <p className="cat-muted">
                        Gunakan informasi publik tanpa data pribadi. Judul dan
                        bahasa yang sama membuat versi baru. Versi lama berhenti
                        berlaku saat versi baru aktif.
                    </p>
                    <form
                        className="cat-form"
                        onSubmit={(e) => {
                            e.preventDefault();
                            f.post(url, { onSuccess: () => f.reset() });
                        }}
                    >
                        <Field label="Judul">
                            <input
                                required
                                maxLength={120}
                                placeholder="Antar jemput bandara"
                                value={f.data.title}
                                onChange={(e) =>
                                    f.setData('title', e.target.value)
                                }
                            />
                        </Field>
                        <Field label="Bahasa">
                            <select
                                value={f.data.language}
                                onChange={(e) =>
                                    f.setData('language', e.target.value)
                                }
                            >
                                <option value="id">Indonesia</option>
                                <option value="en">English</option>
                            </select>
                        </Field>
                        <Field label="Jawaban publik">
                            <textarea
                                required
                                rows={6}
                                maxLength={12000}
                                value={f.data.body}
                                onChange={(e) =>
                                    f.setData('body', e.target.value)
                                }
                            />
                        </Field>
                        <Field label="Mulai berlaku · kosong untuk sekarang">
                            <input
                                type="datetime-local"
                                value={f.data.effective_at}
                                onChange={(e) =>
                                    f.setData('effective_at', e.target.value)
                                }
                            />
                        </Field>
                        <Field label="Berakhir · opsional">
                            <input
                                type="datetime-local"
                                value={f.data.expires_at}
                                onChange={(e) =>
                                    f.setData('expires_at', e.target.value)
                                }
                            />
                        </Field>
                        <Errors errors={f.errors} />
                        <Save busy={f.processing} saved={f.recentlySuccessful}>
                            Terbitkan FAQ
                        </Save>
                    </form>
                </Panel>
                <Panel title="Riwayat versi">
                    {!entries.length && (
                        <p>
                            Belum ada FAQ. Jam masuk dan aturan menginap
                            mengikuti kebijakan properti.
                        </p>
                    )}
                    {entries.map((x) => (
                        <article key={x.id} className="border-b py-4">
                            <strong>
                                {x.title} · {x.language.toUpperCase()} · v
                                {x.version}
                            </strong>
                            <p className="cat-muted">
                                {date(x.effective_at)}{' '}
                                {x.expires_at && ' — ' + date(x.expires_at)}
                            </p>
                            <p className="my-3 whitespace-pre-line wrap-anywhere">
                                {x.body}
                            </p>
                            <div className="flex flex-wrap gap-2">
                                <button
                                    className="cat-button secondary"
                                    onClick={() => {
                                        f.setData({
                                            title: x.title,
                                            body: x.body,
                                            language: x.language,
                                            effective_at: '',
                                            expires_at: '',
                                        });
                                        window.scrollTo(0, 0);
                                    }}
                                >
                                    Salin ke versi baru
                                </button>
                                {x.archived_at ? (
                                    'Diarsipkan'
                                ) : (
                                    <button
                                        className="cat-button secondary"
                                        onClick={() => {
                                            if (
                                                confirm(
                                                    'Arsipkan versi ini? Versi sebelumnya tidak diaktifkan kembali.',
                                                )
                                            )
                                                router.delete(url + '/' + x.id);
                                        }}
                                    >
                                        Arsipkan
                                    </button>
                                )}
                            </div>
                        </article>
                    ))}
                </Panel>
            </div>
        </Layout>
    );
}
