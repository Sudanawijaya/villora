import { Head } from '@inertiajs/react';
import { ArrowUpRight } from 'lucide-react';
import { Layout, money, type Workspace } from '../catalog/ui';
import { Frame, useGuest, type Site } from '../catalog/Guest';
import '../../css/booking.css';
export const states: Record<string, string> = {
    held: 'Menunggu pembayaran',
    confirmed: 'Terkonfirmasi',
    checked_in: 'Menginap',
    checked_out: 'Sudah keluar',
    no_show: 'Tidak hadir',
    expired: 'Kedaluwarsa',
    cancelled: 'Dibatalkan',
    review: 'Perlu rekonsiliasi',
    requested: 'Menunggu persetujuan',
    approved: 'Disetujui',
    settled: 'Selesai',
    pending: 'Menunggu',
    failed: 'Gagal',
    success: 'Berhasil',
};
type Order = {
    id: string;
    code: string;
    check_in: string;
    check_out: string;
    status: string;
    total_idr: number;
};
export default function Orders({
    site,
    workspace: w,
    orders,
    next,
    prev,
    status,
}: {
    site: Site;
    workspace?: Workspace;
    orders: Order[];
    next?: string;
    prev?: string;
    status?: string;
}) {
    const g = useGuest(),
        path = w ? '/app/' + w.slug + '/reservations' : '/booking';
    const list = (
        <div className="orders">
            <Head title="Reservasi" />
            {w && (
                <nav>
                    {[
                        '',
                        'held',
                        'confirmed',
                        'checked_in',
                        'checked_out',
                        'no_show',
                        'cancelled',
                        'expired',
                        'review',
                    ].map((s) => (
                        <a
                            key={s}
                            aria-current={
                                (status || '') === s ? 'page' : undefined
                            }
                            href={path + '?status=' + s}
                        >
                            {states[s] ?? 'Semua'}
                        </a>
                    ))}
                </nav>
            )}
            {!orders.length && (
                <p>
                    {w
                        ? 'Belum ada reservasi yang sesuai.'
                        : 'Belum ada pesanan di sesi ini. Buka tautan dari email untuk melihat pesanan sebelumnya.'}
                </p>
            )}
            {orders.map((r) => (
                <a className="order" key={r.id} href={path + '/' + r.id}>
                    <div>
                        <strong>{r.code}</strong>
                        <small>
                            {r.check_in} → {r.check_out}
                        </small>
                    </div>
                    <span>{states[r.status]}</span>
                    <b>{money(r.total_idr)}</b>
                    <ArrowUpRight size={18} />
                </a>
            ))}
            <nav>
                {prev && <a href={prev}>← Sebelumnya</a>}
                {next && <a href={next}>Berikutnya →</a>}
            </nav>
        </div>
    );
    return w ? (
        <Layout w={w} title="Reservasi">
            {list}
        </Layout>
    ) : (
        <Frame g={g} site={site}>
            <main className="wrap bookings">
                <h1>Pesanan saya</h1>
                {list}
            </main>
        </Frame>
    );
}
