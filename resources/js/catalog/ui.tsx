import { Link, useForm, router } from '@inertiajs/react';
import {
    CalendarDays,
    ClipboardList,
    ChartColumn,
    ChartSpline,
    CalendarRange,
    Building2,
    LayoutDashboard,
    Users,
    LogOut,
    ArrowLeft,
    Moon,
    Sun,
    ChevronLeft,
    ChevronRight,
} from 'lucide-react';
import { useState, type ReactNode } from 'react';

export type Workspace = {
    name: string;
    slug: string;
    role: string;
    canView: boolean;
    canEdit: boolean;
    isOwner: boolean;
    user: { name: string; email: string };
};
export type Property = {
    id: string;
    name: string;
    slug: string;
    address: string;
    timezone: string;
    check_in_time: string;
    check_out_time: string;
    publication_status: string;
    units_count?: number;
};
export type Page<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    prev_page_url: string | null;
    next_page_url: string | null;
    total: number;
};
export const base = (w: Workspace) => '/app/' + w.slug;
export const roles: Record<string, string> = {
    owner: 'Pemilik',
    manager: 'Manajer',
    receptionist: 'Resepsionis',
    housekeeping: 'Housekeeping',
    maintenance: 'Maintenance',
    finance: 'Keuangan',
};
export const money = (value: number | string) =>
    new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    }).format(Number(value));
export function Badge({ published }: { published: boolean }) {
    return (
        <span className={'cat-badge ' + (published ? 'live' : '')}>
            {published ? 'Terbit' : 'Draf'}
        </span>
    );
}
export function Layout({
    w,
    title,
    subtitle,
    children,
    back,
    action,
}: {
    w: Workspace;
    title: string;
    subtitle?: string;
    children: ReactNode;
    back?: string;
    action?: ReactNode;
}) {
    const [dark, setDark] = useState(
        () => localStorage.getItem('villora-catalog-theme') === 'dark',
    );
    const root = base(w);
    return (
        <div className={'cat-shell ' + (dark ? 'cat-dark' : '')}>
            <aside className="cat-sidebar">
                <Link href={root} className="cat-brand">
                    <span>V</span> Villora
                </Link>
                <div className="cat-business">
                    <small>Bisnis aktif</small>
                    <strong>{w.name}</strong>
                    <span>{roles[w.role]}</span>
                </div>
                <nav aria-label="Menu bisnis">
                    <Link
                        className={location.pathname === root ? 'selected' : ''}
                        href={root}
                    >
                        <LayoutDashboard size={19} /> Ringkasan
                    </Link>
                    {w.canView && (
                        <Link
                            className={
                                location.pathname.includes('/properties') ||
                                location.pathname.includes('/units')
                                    ? 'selected'
                                    : ''
                            }
                            href={root + '/properties'}
                        >
                            <Building2 size={19} /> Properti
                        </Link>
                    )}
                    {w.isOwner && (
                        <Link
                            className={
                                location.pathname.endsWith('/team')
                                    ? 'selected'
                                    : ''
                            }
                            href={root + '/team'}
                        >
                            <Users size={19} /> Tim & akses
                        </Link>
                    )}
                    {(w.canView || w.role === 'finance') && (
                        <Link
                            className={
                                location.pathname.includes('/reservations')
                                    ? 'selected'
                                    : ''
                            }
                            href={root + '/reservations'}
                        >
                            <CalendarDays size={19} /> Reservasi
                        </Link>
                    )}
                    {[
                        {
                            path: 'today',
                            title: 'Hari ini',
                            Icon: Sun,
                            show: w.canView,
                        },
                        {
                            path: 'calendar',
                            title: 'Kalender',
                            Icon: CalendarRange,
                            show: w.canView,
                        },
                        {
                            path: 'tasks',
                            title: 'Tugas',
                            Icon: ClipboardList,
                            show: w.role !== 'finance',
                        },
                        {
                            path: 'reports',
                            title: 'Laporan',
                            Icon: ChartColumn,
                            show: w.canEdit || w.role === 'finance',
                        },
                        {
                            path: 'insights',
                            title: 'Asisten pemilik',
                            Icon: ChartSpline,
                            show: w.isOwner,
                        },
                    ].map(({ path, title, Icon, show }) => {
                        const href = root + '/' + path;
                        const property = new URLSearchParams(
                            location.search,
                        ).get('property');
                        return (
                            show && (
                                <Link
                                    key={path}
                                    href={
                                        href +
                                        (property
                                            ? '?property=' +
                                              encodeURIComponent(property)
                                            : '')
                                    }
                                    className={
                                        location.pathname === href
                                            ? 'selected'
                                            : ''
                                    }
                                >
                                    <Icon size={19} />
                                    {title}
                                </Link>
                            )
                        );
                    })}
                </nav>
                <div className="cat-account">
                    <strong>{w.user.name}</strong>
                    <small>{w.user.email}</small>
                    <Link href="/dashboard">
                        <ArrowLeft size={16} /> Ganti bisnis
                    </Link>
                    <Link href="/logout" method="post" as="button">
                        <LogOut size={16} /> Keluar
                    </Link>
                </div>
            </aside>
            <main className="cat-main">
                <header className="cat-top">
                    <span>
                        {w.name}{' '}
                        <span className="cat-muted">/ {roles[w.role]}</span>
                    </span>
                    <button
                        aria-label={dark ? 'Mode terang' : 'Mode gelap'}
                        className="cat-icon"
                        onClick={() => {
                            localStorage.setItem(
                                'villora-catalog-theme',
                                dark ? 'light' : 'dark',
                            );
                            setDark(!dark);
                        }}
                    >
                        {dark ? <Sun size={20} /> : <Moon size={20} />}
                    </button>
                </header>
                {back && (
                    <Link className="cat-back" href={back}>
                        <ArrowLeft size={16} /> Kembali
                    </Link>
                )}
                <div className="cat-heading">
                    <div>
                        <h1>{title}</h1>
                        {subtitle && <p>{subtitle}</p>}
                    </div>
                    {action}
                </div>
                {children}
            </main>
        </div>
    );
}
export function Panel({
    title,
    children,
}: {
    title: string;
    children: ReactNode;
}) {
    return (
        <section className="cat-panel">
            <h2>{title}</h2>
            {children}
        </section>
    );
}
export function Field({
    label,
    children,
}: {
    label: string;
    children: ReactNode;
}) {
    return (
        <label className="cat-field">
            <span>{label}</span>
            {children}
        </label>
    );
}
export function Errors({ errors }: { errors: object }) {
    const list = Object.values(errors).flat().filter(Boolean);
    return list.length > 0 ? (
        <div role="alert" className="cat-errors">
            {list.map((msg, i) => (
                <p key={i}>{String(msg)}</p>
            ))}
        </div>
    ) : null;
}
export function Save({
    busy,
    saved,
    children = 'Simpan perubahan',
}: {
    busy: boolean;
    saved?: boolean;
    children?: ReactNode;
}) {
    return (
        <div className="cat-actions">
            <button type="submit" disabled={busy} className="cat-button">
                {busy ? 'Menyimpan…' : children}
            </button>
            {saved && <span role="status">Tersimpan.</span>}
        </div>
    );
}
export function Paginator<T>({ page }: { page: Page<T> }) {
    return page.last_page > 1 ? (
        <div className="cat-pages">
            <span>
                Halaman {page.current_page} dari {page.last_page}
            </span>
            {page.prev_page_url && (
                <Link
                    href={page.prev_page_url}
                    preserveScroll
                    aria-label="Sebelumnya"
                >
                    <ChevronLeft size={20} />
                </Link>
            )}
            {page.next_page_url && (
                <Link
                    href={page.next_page_url}
                    preserveScroll
                    aria-label="Berikutnya"
                >
                    <ChevronRight size={20} />
                </Link>
            )}
        </div>
    ) : null;
}
export function Publication({
    url,
    published,
}: {
    url: string;
    published: boolean;
}) {
    const form = useForm({ published: !published });
    return (
        <div>
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    form.transform(() => ({ published: !published }));
                    form.post(url, { preserveScroll: true });
                }}
            >
                <button
                    className="cat-button secondary"
                    disabled={form.processing}
                    type="submit"
                >
                    {published ? 'Tarik publikasi' : 'Terbitkan'}
                </button>
            </form>
            <Errors errors={form.errors} />
        </div>
    );
}
export function Remove({ url, label }: { url: string; label: string }) {
    return (
        <button
            type="button"
            className="cat-danger"
            onClick={() => {
                if (window.confirm(label + '?'))
                    router.delete(url, { preserveScroll: true });
            }}
        >
            {label}
        </button>
    );
}
