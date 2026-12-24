import { Head, Link } from '@inertiajs/react';
import { Building2, BedDouble, CheckCircle, ArrowUpRight } from 'lucide-react';
import { Layout, Panel, Badge, base, type Workspace as W, type Property } from '../catalog/ui';
export default function Workspace({workspace:w,counts,properties}:{workspace:W;counts:{properties:number;units:number;published:number}|null;properties:Property[]}) {
    return <Layout w={w} title={'Halo, '+w.user.name.split(' ')[0]} subtitle="Ringkasan pengelolaan bisnis Anda."><Head title="Ringkasan"/><a className="cat-button secondary mb-5" href={'/stay/'+w.slug}>Lihat situs tamu ↗</a>
        {counts?<><div className="cat-stats">{([{label:'Properti',n:counts.properties,Icon:Building2},{label:'Unit',n:counts.units,Icon:BedDouble},{label:'Unit terbit',n:counts.published,Icon:CheckCircle}]).map(({label,n,Icon})=><div className="cat-panel cat-stat" key={label}><Icon size={22}/><span>{label}</span><strong>{n}</strong></div>)}</div>
        <Panel title="Properti Anda">{properties.length?properties.map(p=><Link className="cat-list-row" href={base(w)+'/properties/'+p.id} key={p.id}><div><strong>{p.name}</strong><small>{p.address} · {p.units_count} unit</small></div><Badge published={p.publication_status==='published'}/><ArrowUpRight size={19}/></Link>):<p className="cat-muted">Belum ada properti yang dapat Anda akses.</p>}<Link className="cat-button secondary" href={base(w)+'/properties'}>Lihat katalog</Link></Panel></>:<Panel title="Akses staf"><p>Keanggotaan Anda aktif. Modul operasional untuk peran ini belum tersedia; katalog hanya dapat diakses oleh pemilik, manajer, dan resepsionis sesuai penugasan.</p></Panel>}
    </Layout>;
}
