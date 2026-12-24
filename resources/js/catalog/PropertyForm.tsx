import { useForm } from '@inertiajs/react';
import { Field, Errors, Save, type Property } from './ui';

export default function PropertyForm({url,property}:{url:string;property?:Property}) {
    const f=useForm({name:property?.name??'',slug:property?.slug??'',address:property?.address??'',timezone:property?.timezone??'Asia/Makassar',check_in_time:property?.check_in_time.slice(0,5)??'14:00',check_out_time:property?.check_out_time.slice(0,5)??'11:00'});
    return <form className="cat-form" onSubmit={e=>{e.preventDefault();if(property) f.patch(url,{preserveScroll:true});else f.post(url);}}>
        <div className="cat-fields"><Field label="Nama properti"><input required value={f.data.name} onChange={e=>f.setData('name',e.target.value)}/></Field><Field label="Slug (contoh taman-ubud)"><input required pattern="[a-z0-9]+(-[a-z0-9]+)*" value={f.data.slug} onChange={e=>f.setData('slug',e.target.value)}/></Field></div>
        <Field label="Alamat"><textarea required value={f.data.address} onChange={e=>f.setData('address',e.target.value)}/></Field>
        <Field label="Zona waktu (IANA)"><input required value={f.data.timezone} onChange={e=>f.setData('timezone',e.target.value)}/></Field>
        <div className="cat-fields"><Field label="Check-in"><input required type="time" value={f.data.check_in_time} onChange={e=>f.setData('check_in_time',e.target.value)}/></Field><Field label="Check-out"><input required type="time" value={f.data.check_out_time} onChange={e=>f.setData('check_out_time',e.target.value)}/></Field></div>
        <Errors errors={f.errors}/><Save busy={f.processing} saved={f.recentlySuccessful}>{property?'Simpan perubahan':'Buat properti'}</Save>
    </form>;
}
