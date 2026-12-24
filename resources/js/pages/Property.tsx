import { Head, Link, useForm } from '@inertiajs/react';
import { BedDouble, Users } from 'lucide-react';
import { Layout, Panel, Badge, Field, Errors, Save, Paginator, Publication, base, money, type Workspace, type Property as P, type Page } from '../catalog/ui';
import PropertyForm from '../catalog/PropertyForm';
type Policy={version:number;cancellation_terms:string;house_rules:string};
type UnitCard={id:string;name:string;code:string;max_guests:number;base_rate_idr:number;published_at:string|null;image:string|null;amenities:{id:string;name:string}[]};
function PolicyForm({url,policy}:{url:string;policy:Policy|null}) {
    const f=useForm({cancellation_terms:policy?.cancellation_terms??'',house_rules:policy?.house_rules??''});
    return <form className="cat-form" onSubmit={e=>{e.preventDefault();f.post(url,{preserveScroll:true});}}><Field label="Ketentuan pembatalan"><textarea rows={3} required value={f.data.cancellation_terms} onChange={e=>f.setData('cancellation_terms',e.target.value)}/></Field><Field label="Aturan menginap"><textarea rows={3} required value={f.data.house_rules} onChange={e=>f.setData('house_rules',e.target.value)}/></Field><Errors errors={f.errors}/><Save busy={f.processing} saved={f.recentlySuccessful}>Terbitkan versi baru</Save></form>;
}
export default function Property({workspace:w,property:p,units,policy}:{workspace:Workspace;property:P;units:Page<UnitCard>;policy:Policy|null}) {
    const url=base(w)+'/properties/'+p.id;
    return <Layout w={w} title={p.name} subtitle={p.address} back={base(w)+'/properties'} action={<Badge published={p.publication_status==='published'}/>}><Head title={p.name}/>
        {w.canEdit&&<Link className="cat-button secondary" href={url+"/knowledge"}>Kelola FAQ Concierge</Link>}
        <div className="cat-heading small"><h2>Unit vila</h2>{w.canEdit&&<Link className="cat-button" href={url+'/units/create'}>+ Unit baru</Link>}</div>
        <div className="cat-property-grid">{units.data.map(u=><Link className="cat-panel cat-unit-card" href={base(w)+'/units/'+u.id} key={u.id}>{u.image?<img src={u.image} alt={u.name}/>:<div className="cat-placeholder"><BedDouble size={36}/></div>}<div className="cat-unit-info"><div className="cat-card-icon"><small>{u.code}</small><Badge published={!!u.published_at&&p.publication_status==='published'}/></div><h2>{u.name}</h2><p className="cat-inline"><Users size={15}/> {u.max_guests} tamu · {u.amenities.map(a=>a.name).join(', ')||'Tanpa fasilitas'}</p><strong>{money(u.base_rate_idr)} <small>/ malam</small></strong></div></Link>)}</div>
        {!units.data.length&&<p className="cat-muted">Belum ada unit di properti ini.</p>}<Paginator page={units}/>
        <div className="cat-columns"><Panel title="Detail properti">{w.canEdit?<><PropertyForm url={url} property={p}/><div className="cat-separator"/><Publication url={url+'/publication'} published={p.publication_status==='published'}/></>:<dl className="cat-details"><dt>Zona waktu</dt><dd>{p.timezone}</dd><dt>Check-in / Check-out</dt><dd>{p.check_in_time.slice(0,5)} / {p.check_out_time.slice(0,5)}</dd></dl>}</Panel>
        <Panel title={'Kebijakan menginap'+(policy?' · v'+policy.version:'')}><p className="cat-muted">{policy?'Versi aktif. Perubahan membuat versi baru, tanpa menimpa riwayat.':'Belum ada kebijakan aktif.'}</p>{w.canEdit?<PolicyForm url={url+'/policy'} policy={policy}/>:policy&&<dl className="cat-details"><dt>Pembatalan</dt><dd>{policy.cancellation_terms}</dd><dt>Aturan</dt><dd>{policy.house_rules}</dd></dl>}</Panel></div>
    </Layout>;
}
