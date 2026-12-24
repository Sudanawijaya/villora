import { Head, Link } from '@inertiajs/react';
import { LogOut } from 'lucide-react';
import { useEffect, useState } from 'react';
import Portal from '../layouts/Portal';
import { copy } from '../locales/id';

const localTime = new Intl.DateTimeFormat('id-ID', {
    timeZone: 'Asia/Makassar', dateStyle: 'long', timeStyle: 'short',
});

export default function Dashboard({ user }: { user: { name: string; email: string } }) {
    const [now, setNow] = useState(() => new Date());
    useEffect(() => {
        const timer = window.setInterval(() => setNow(new Date()), 1000);
        return () => window.clearInterval(timer);
    }, []);

    return (
        <Portal>
            <Head title={copy.dashboard} />
            <h1 className="font-display text-4xl wrap-anywhere text-pine">{copy.hello}{user.name}</h1>
            <dl className="my-8 divide-y divide-black/15 border-y border-black/15">
                {[[copy.account, user.email], [copy.time, localTime.format(now)]].map(([title, value]) => (
                    <div key={title} className="py-5">
                        <dt className="mb-1 text-sm text-neutral-600">{title}</dt>
                        <dd className="font-semibold wrap-anywhere">{value}</dd>
                    </div>
                ))}
            </dl>
            <Link as="button" method="post" href="/logout" className="flex h-12 items-center gap-3 rounded-xl bg-pine px-6 text-sm font-semibold text-white">
                <LogOut size={17} />{copy.signOut}
            </Link>
        </Portal>
    );
}
