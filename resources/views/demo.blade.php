<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>Tur Taman Ubud · Villora</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#f8f6ef;color:#173e35;font:15px/1.55 system-ui,sans-serif}button{font:inherit;color:inherit;cursor:pointer;border:0;background:none;padding:0}button:focus-visible,summary:focus-visible{outline:3px solid #b47d36;outline-offset:4px}
main{display:grid;grid-template-columns:43% 1fr}.scene{height:100svh;position:sticky;top:0;background:linear-gradient(180deg,#102e2985,transparent 35%,#102e29db),url(/images/stay.webp) center/cover;color:#fffdf5;display:flex;flex-direction:column;justify-content:space-between;padding:clamp(26px,4vw,72px)}
.brand,h1,h2,strong{font:normal 34px/1.1 Georgia,serif;letter-spacing:-.035em}h1{font-size:clamp(54px,5.9vw,106px);margin:16px 0}h2{font-size:clamp(38px,4vw,72px);margin:14px 0 20px}small{font-size:11px;letter-spacing:.17em;font-weight:600;text-transform:uppercase}.scene p{max-width:340px;color:#f9f4e7}
section{margin:auto;width:min(100%,850px);padding:clamp(26px,4.8vw,90px)}p{margin:8px 0 20px;color:#53645d}nav{border-top:1px solid #c9cfc4;margin:26px 0}.role{display:grid;grid-template-columns:32px 1fr 30px;gap:12px;align-items:center;width:100%;text-align:left;border-bottom:1px solid #c9cfc4;padding:19px 0}.role:hover{background:#e9ede3}.role span:first-child{color:#886537;font:italic 17px Georgia}.role span:last-child{font-size:23px}.role strong{font-size:26px;display:block;margin-bottom:5px}.role span:nth-child(2){font-size:14px}
.primary{display:flex;justify-content:space-between;align-items:center;background:#154436;color:white;width:100%;border-radius:4px;padding:16px 21px;font-weight:600}.primary:hover{background:#235848}.actions{display:flex;align-items:center;gap:12px 22px;flex-wrap:wrap;margin:18px 0;font-size:14px}.actions button,summary{text-decoration:underline;text-underline-offset:4px;cursor:pointer}summary{color:#86432e;font-size:14px}.note{font-size:13px}.notice{color:#255e45;font-size:14px}dialog{background:#fffdf7;border:1px solid #cccec5;color:inherit;padding:30px;max-width:min(420px,90vw)}dialog::backdrop{background:#142c26a0}
@media(max-width:820px){main{display:block}.scene{position:relative;height:34svh;min-height:230px;padding:24px}.scene p{display:none}.brand{font-size:29px}h1{font-size:48px;margin:6px 0}section{padding:30px 23px}.role{grid-template-columns:23px 1fr 22px;gap:9px}.role strong{font-size:23px}}
</style></head>
<body><main>
<header class="scene">
<div class="brand">Villora</div>
<div><small>Gianyar &nbsp; / &nbsp; Bali</small><h1>Taman Ubud</h1>
<p>Dua vila di Ubud. Ikuti perjalanan satu reservasi dari pilihan tanggal hingga kamar siap menyambut tamu berikutnya.</p></div>
</header>
<section>
<small>Tur interaktif &nbsp; / &nbsp; {{ $day }} Juli 2027 · WITA</small>
@if($active)
<h2>Pilih peranmu</h2>
@if(session('notice'))<p role="status" class="notice">{{ session('notice') }}</p>@endif
<p>{{ $stays }} reservasi terkonfirmasi · {{ $tasks }} tugas belum selesai</p>
<nav aria-label="Peran demo">
@foreach(['guest'=>['Tamu','Cari Teratai Pool Villa untuk 10–13 Juli. Coba pembayaran simulasi.'],'desk'=>['Resepsionis','Lihat kedatangan, verifikasi identitas dan catat check-in.'],'clean'=>['Housekeeping','Bersihkan Teratai dan ubah status kamar menjadi siap.'],'owner'=>['Pemilik','Telusuri okupansi 28–30 Juni bersama asisten pemilik.']] as $key=>$role)
<form action="/demo/{{ $key }}" method="post">@csrf
<button class="role"><span>0{{ $loop->iteration }}</span><span><strong>{{ $role[0] }}</strong>{{ $key==='guest' && $day>1 ? 'Buka katalog dan cek ketersediaan vila.' : $role[1] }}</span><span aria-hidden="true"><svg viewBox="0 0 24 24" width="20" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M4 20 20 4M5 4h15v15"/></svg></span></button>
</form>
@endforeach
</nav>
<small>Jam simulasi</small>
<p class="note">{{ [1=>'Selesaikan tugas Teratai dan pembayaran sebelum maju ke tanggal check-in.',10=>'Check-in di meja resepsionis sebelum maju ke tanggal check-out.',13=>'Catat check-out lalu buka daftar tugas sebagai pemilik untuk menugaskan staf.'][$day] }}</p>
<div class="actions">
@if($day<13)
<form action="/demo/clock" method="post">@csrf<button name="day" value="{{ $day===1?10:13 }}">Maju ke {{ $day===1?'10 Juli · 14.00':'13 Juli · 11.00' }}</button></form>
@endif
<form action="/demo/toggle" method="post">@csrf<button>{{ $offline?'Sambungkan kembali asisten':'Putuskan layanan AI' }}</button></form>
<button style="color:#89412b" onclick="document.querySelector('dialog').showModal()">Reset demo</button>
</div>
<dialog aria-labelledby="reset"><strong id="reset">Ulangi tur?</strong><p>Semua perubahan di ruang demo ini akan dihapus. Jam kembali ke 1 Juli.</p>
<form action="/demo/reset" method="post">@csrf<button class="primary" name="confirm" value="1">Ya, reset demo</button></form>
<form method="dialog" class="actions"><button>Batal</button></form></dialog>
@else
<h2>Satu reservasi,<br>empat sudut pandang.</h2>
<p>Pesan vila sebagai tamu, sambut kedatangan di resepsionis, lalu lihat bagaimana satu malam menginap mengubah laporan pemilik.</p>
<nav aria-label="Isi tur">
@foreach(['Reservasi & pembayaran simulasi','Check-in & kebersihan kamar','Laporan & asisten pemilik'] as $title)
<div class="role"><span>0{{ $loop->iteration }}</span><strong>{{ $title }}</strong></div>
@endforeach
</nav>
<form action="/demo/start" method="post" onsubmit="this.querySelector('button').disabled=true">@csrf<button class="primary">Mulai tur <span>→</span></button></form>
@endif
<p class="note">Gunakan data fiktif saja. Ruang ini khusus sesi browser kamu dan dibersihkan otomatis setelah sekitar dua jam.</p>
</section></main></body></html>
