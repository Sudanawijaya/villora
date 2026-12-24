import { Head, Link } from '@inertiajs/react';
import { Building2, ArrowUpRight } from 'lucide-react';
import { useState } from 'react';
import { Layout, Panel, Badge, Paginator, base, type Workspace, type Property, type Page } from '../catalog/ui';
import PropertyForm from '../catalog/PropertyForm';
export default function Properties({workspace:w,properties}:{workspace:Workspace;properties:Page<Property>}) {
    const [adding,setAdding]=useState(false); const url=base(w)+'/properties';
    return <Layout w={w} title="Properti" subtitle="Kelola lokasi, unit vila, dan kebijakan menginap." action={w.isOwner&&<button className="cat-button" onClick={()=>setAdding(!adding)}>{adding?'Tutup formulir':'+ Properti baru'}</button>}><Head title="Properti"/>
        {adding&&<Panel title="Properti baru"><PropertyForm url={url}/></Panel>}
        <div className="cat-property-grid">{properties.data.map(p=><Link className="cat-panel cat-property-card" key={p.id} href={url+'/'+p.id}><div className="cat-card-icon"><Building2 size={26}/><Badge published={p.publication_status==='published'}/></div><h2>{p.name}</h2><p>{p.address}</p><div className="cat-card-footer"><span>{p.units_count} unit</span><ArrowUpRight size={20}/></div></Link>)}</div>
        {!properties.data.length&&<Panel title="Belum ada properti"><p>{w.isOwner?'Tambahkan properti pertama Anda.':'Hubungi pemilik untuk penugasan properti.'}</p></Panel>}
        <Paginator page={properties}/>
    </Layout>;
}
