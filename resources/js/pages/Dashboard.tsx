import { Head, Link } from '@inertiajs/react';
import { ArrowUpRight, Building2, LogOut } from 'lucide-react';
import Portal from '../layouts/Portal';
import { roles } from '../catalog/ui';

export default function Dashboard({user,businesses}:{user:{name:string;email:string};businesses:{name:string;slug:string;role:string}[]}) {
    return <Portal><Head title="Pilih bisnis"/><h1 className="font-display text-4xl wrap-anywhere text-pine">Halo, {user.name}</h1>
        <p className="mt-3 text-sm text-neutral-600">{user.email}</p>
        <h2 className="mt-8 mb-3 font-semibold text-pine">Pilih bisnis</h2>
        <div className="space-y-3">{businesses.map(b=><Link key={b.slug} href={'/app/'+b.slug} className="flex items-center gap-4 rounded-xl border border-black/10 bg-white p-4 hover:border-pine"><Building2 className="text-pine" size={22}/><span className="flex-1"><strong className="block text-sm">{b.name}</strong><span className="text-xs text-neutral-600">{roles[b.role]}</span></span><ArrowUpRight size={18}/></Link>)}</div>
        {!businesses.length&&<p className="text-sm text-neutral-600">Belum ada bisnis yang dapat diakses. Hubungi pemilik bisnis untuk mendapatkan keanggotaan.</p>}
        <Link as="button" method="post" href="/logout" className="mt-8 flex items-center gap-3 text-sm font-semibold text-pine"><LogOut size={17}/>Keluar</Link>
    </Portal>;
}
