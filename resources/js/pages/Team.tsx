import { Head, useForm } from '@inertiajs/react';
import { Layout, Panel, Field, Errors, Save, Paginator, base, roles as roleNames, type Workspace, type Page } from '../catalog/ui';
type Member={id:string;name:string;email:string;role:string;status:string;property_ids:string[]};
type PropertyOption={id:string;name:string};
function MemberForm({url,member,properties,roles}:{url:string;member?:Member;properties:PropertyOption[];roles:string[]}) {
    const f=useForm({email:member?.email??'',role:member?.role??'manager',status:member?.status??'active',property_ids:member?.property_ids??[]});
    return <form className="cat-form" onSubmit={e=>{e.preventDefault();if(member)f.patch(url,{preserveScroll:true});else f.post(url,{preserveScroll:true,onSuccess:()=>f.reset()});}}>
        {!member&&<Field label="Email akun"><input type="email" required value={f.data.email} onChange={e=>f.setData('email',e.target.value)}/></Field>}
        <div className="cat-fields"><Field label="Peran"><select value={f.data.role} onChange={e=>f.setData('role',e.target.value)}>{roles.map(r=><option key={r} value={r}>{roleNames[r]}</option>)}</select></Field><Field label="Status"><select value={f.data.status} onChange={e=>f.setData('status',e.target.value)}><option value="active">Aktif</option><option value="inactive">Nonaktif</option></select></Field></div>
        <fieldset><legend>Penugasan properti</legend><div className="cat-checks">{properties.map(p=><label key={p.id}><input type="checkbox" checked={f.data.property_ids.includes(p.id)} onChange={e=>f.setData('property_ids',e.target.checked?[...f.data.property_ids,p.id]:f.data.property_ids.filter(id=>id!==p.id))}/>{p.name}</label>)}</div>{!properties.length&&<p className="cat-muted">Belum ada properti.</p>}</fieldset><Errors errors={f.errors}/><Save busy={f.processing} saved={f.recentlySuccessful}>{member?'Simpan akses':'Tambahkan anggota'}</Save>
    </form>;
}
export default function Team({workspace:w,members,properties,roles}:{workspace:Workspace;members:Page<Member>;properties:PropertyOption[];roles:string[]}) {
    const url=base(w)+'/team';
    return <Layout w={w} title="Tim & akses" subtitle="Atur peran dan penugasan properti untuk setiap anggota."><Head title="Tim & akses"/>
        <Panel title="Anggota bisnis">{members.data.map(m=><div className="cat-member" key={m.id}><div className="cat-card-icon"><div><strong>{m.name}</strong><small>{m.email}</small></div><span className={'cat-badge '+(m.status==='active'?'live':'')}>{roleNames[m.role]} · {m.status==='active'?'Aktif':'Nonaktif'}</span></div>{m.role==='owner'?<p className="cat-muted">Pemilik memiliki akses ke semua properti.</p>:<details><summary>Atur akses</summary><MemberForm url={url+'/'+m.id} member={m} properties={properties} roles={roles}/></details>}</div>)}<Paginator page={members}/></Panel>
        <Panel title="Tambahkan anggota"><p className="cat-muted">Gunakan email pengguna yang sudah memiliki akun Villora. Anggota tanpa penugasan tidak dapat mengakses properti.</p><MemberForm url={url} properties={properties} roles={roles}/></Panel>
    </Layout>;
}
