import { useForm } from '@inertiajs/react';
import Portal from '../layouts/Portal';
export default function GuestAccess() {
    const f = useForm({ token: location.hash.slice(1) });
    return (
        <Portal>
            <h1 className="font-display text-4xl">Akses reservasi</h1>
            <p className="my-6">
                Tautan ini hanya bisa digunakan sekali. Akses berlaku satu jam
                di browser ini.
            </p>
            <button
                className="cat-button"
                disabled={f.processing || !f.data.token}
                onClick={() => f.post('/guest-access')}
            >
                Buka pesanan saya
            </button>
        </Portal>
    );
}
