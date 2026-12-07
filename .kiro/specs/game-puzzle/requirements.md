# Requirements — Game Puzzle

## Pengenalan

Game kedua dalam modul Games: puzzle jigsaw. Staf memuat naik satu gambar (biasanya poster acara atau poster penaja), sistem memotongnya menjadi kepingan jigsaw, dan pemain menyusunnya semula melawan masa. Siapa paling cepat siap dalam pusingan itu, dialah di tempat pertama.

Dokumen ini hanya menulis apa yang **baharu**. Log masuk pemain, challenge, pusingan, percubaan, mata, papan kedudukan, pemenang, tuntutan hadiah, suis induk dan permission semuanya sudah ada dalam `game-system` dan dipakai seadanya. Rujukan seperti "Sistem Games R7.4" bermaksud requirement dalam dokumen itu.

Dua sebab game ini berbaloi ditambah:

1. **Pemain merenung poster itu sepanjang larian.** Tiada game lain yang memberi pendedahan sebegitu kepada gambar yang staf pilih.
2. **Sesiapa pun boleh bermain tanpa diajar**, dan ia ringan: tiada 3D, jadi telefon lama pun lancar.

Perkataan yang dipakai:

| Perkataan | Maksud |
|-----------|--------|
| **Gambar** | Satu imej yang dimuat naik staf ke perpustakaan gambar puzzle. |
| **Kepingan** | Satu potongan jigsaw. Setiap kepingan ada tepat satu tempat yang betul. |
| **Papan** | Kawasan tempat gambar disusun. |
| **Dulang** | Kawasan tempat kepingan yang belum disusun menunggu. |
| **Kunci** | Kepingan yang dilepaskan cukup hampir dengan tempatnya melekat di situ dan tidak boleh digerakkan lagi. |

### Di luar skop

- Memutar kepingan. Kepingan sentiasa tegak (K3).
- Mencantum kepingan sesama sendiri di luar papan. Kepingan hanya melekat pada tempatnya di papan (K2).
- Dua pemain menyusun puzzle yang sama serentak.
- Pemain memuat naik gambar sendiri.
- Zum dan seret papan. Lihat Requirement 7.4 untuk apa yang dibuat sebagai ganti.
- Memotong gambar di server. Potongan dibuat dalam pelayar daripada satu gambar dan satu benih.

### Karya asal

Jigsaw ialah genre, bukan milik sesiapa. Bentuk kepingan dijana oleh kod sendiri, dan bunyi disintesis. Tiada aset, nama atau rupa daripada mana-mana aplikasi puzzle sedia ada digunakan. Gambar yang dimuat naik ialah tanggungjawab staf (Requirement 2.9).

---

## Keputusan yang menunggu pengguna

Setiap satu ada cadangan lalai yang akan dipakai kalau tiada bantahan.

| # | Soalan | Cadangan lalai |
|---|--------|----------------|
| K1 | Nama game? | Nama kerja **Smart Puzzle**. Satu nilai dalam katalog. |
| K2 | Kepingan bercantum sesama sendiri, atau hanya melekat pada papan? | Hanya melekat pada tempatnya di papan. Lebih mudah di skrin sentuh, dan setiap langkah boleh disemak oleh server. |
| K3 | Kepingan boleh berpusing? | Tidak. |
| K4 | Pemain nampak bayang gambar di papan sebagai panduan? | Dipilih pada challenge: **Outline Only** (lalai), **Nothing**, atau **Faint Picture**. Diubah 7 Dis 2026 atas permintaan pengguna: bayang gambar di belakang tidak dipaparkan secara lalai; ia kekal sebagai pilihan yang lebih mudah. |
| K5 | Bilangan kepingan yang ditawarkan? | 12, 20, 30, 40, 48, 60, 80, 100. Grid sebenar dikira daripada bentuk gambar, dan bilangan sebenar dipaparkan (contoh: 40 → 5 × 8). |
| K6 | Susunan awal kepingan sama untuk semua pemain? | Ya, sama bagi semua pemain dalam satu pusingan, supaya tiada yang bernasib baik. |
| K7 | Puzzle besar perlukan larian lebih panjang daripada had sedia ada (14 minit 40 saat). | Naikkan had atas *entry cut-off* challenge daripada 900 kepada 1,800 saat, dan tambah satu semakan kesediaan yang memberitahu staf apabila cut-off terlalu pendek untuk bilangan kepingan yang dipilih. Ini satu-satunya perubahan pada platform. |
| K8 | Satu challenge satu gambar, atau beberapa? | Staf menanda satu atau lebih gambar daripada perpustakaan. Pusingan mengambilnya bergilir, tidak sama dua kali berturut-turut jika ada lebih daripada satu. |
| K9 | Siapa boleh memuat naik gambar? | Permission baharu `games.pictures.view` dan `games.pictures.manage`. Role Game Marshal tidak mendapatnya. |
| K10 | Telefon kecil dengan puzzle besar? | Game tidak menghalang. Ia memberi amaran sebelum mula apabila kepingan akan lebih kecil daripada 44 piksel, dan borang challenge menyatakan saiz mana sesuai untuk telefon. Staf yang memilih. |
| K11 | Larian yang tidak siap dalam had masa? | Tiada keputusan, dan percubaan tetap dikira, sama seperti rali (Sistem Games R6.3). |
| K12 | Pemain nampak gambar penuh sebelum mula? | Ya, sepanjang kiraan detik tiga saat. Sama bagi semua pemain. |

---

## Requirement 1 — Game kedua dalam katalog

**Sebagai** staf, **saya mahu** puzzle muncul sebagai satu lagi game dalam katalog, **supaya** ia dipilih pada challenge dengan cara yang sama seperti rali.

1. Katalog MESTI mempunyai game `puzzle` dengan jenis keputusan `time_asc`: masa terpendek menang.
2. Game ini MESTI dipasang melalui kontrak `GameDefinition` sahaja: satu kelas, satu baris dalam `config/games.php`, satu baris dalam seeder katalog, satu entri Vite.
3. TIADA `if ($game->slug === 'puzzle')` boleh wujud di luar `app/Games/Puzzle` (Sistem Games R2.5).
4. Baris katalog MESTI diseed dengan `is_active = false`, supaya game ini tidak boleh dipilih pada challenge sehingga staf menghidupkannya.
5. Satu challenge BOLEH memuatkan rali dan puzzle bersama-sama. Papan kedudukan, mata dan hadiah berjalan seperti biasa bagi kedua-duanya.
6. Semua yang dipaparkan kepada pemain dan staf untuk game ini MESTI dalam bahasa Inggeris, seperti bahagian lain modul.

## Requirement 2 — Perpustakaan gambar

**Sebagai** staf, **saya mahu** memuat naik poster dan memakainya semula pada beberapa challenge, **supaya** saya tidak memuat naik gambar yang sama setiap kali.

1. Skrin **Puzzle Pictures** MESTI menyenaraikan gambar dengan lakaran kecil, nama, ukuran, dan challenge yang memakainya.
2. Muat naik MESTI menerima JPEG, PNG dan WebP sahaja, sehingga 15 MB, dengan sisi pendek sekurang-kurangnya 480 piksel. Gambar dengan sisi pendek di bawah 800 piksel diterima dengan amaran (kabur di telefon; sesuai untuk 30 keping atau kurang).
3. Fail yang dimuat naik MESTI dibuka dan dikodkan semula oleh server sebelum disimpan. Apa yang tidak boleh dibuka sebagai gambar ditolak, dan metadata (EXIF, lokasi) tidak ikut tersimpan.
4. Gambar yang disimpan MESTI dikecilkan supaya sisi panjangnya tidak melebihi 1,600 piksel, dan satu lakaran kecil dibuat.
5. Nama fail yang disimpan MESTI datang daripada kandungan fail, bukan nama asal, supaya alamatnya tidak boleh diteka.
6. Selepas muat naik, sistem MESTI memberi **amaran** (bukan halangan) apabila sebahagian besar gambar itu rata — langit kosong, latar sewarna — kerana kepingan dari kawasan itu tidak dapat dibezakan. Amaran itu menyatakan pada bilangan kepingan berapa masalah itu bermula.
7. Gambar yang dipakai oleh mana-mana challenge yang sudah ada larian TIDAK BOLEH dipadam. Ia boleh **ditarik balik** (*retired*): tidak lagi ditawarkan pada challenge baharu, tetapi kekal untuk replay.
8. Gambar yang tidak dipakai di mana-mana BOLEH dipadam, dan failnya dibuang bersama.
9. Borang muat naik MESTI mempunyai satu kotak yang wajib ditanda: staf mengesahkan mereka berhak menggunakan gambar itu.
10. Setiap tindakan pada skrin ini MESTI disemak permissionnya dua kali, pada route dan dalam tindakan, seperti skrin Games yang lain (Sistem Games R11).

## Requirement 3 — Pilihan pada challenge dan apa yang dimainkan setiap pusingan

**Sebagai** staf, **saya mahu** memilih gambar dan kesukaran semasa menyediakan challenge, **supaya** setiap acara ada puzzle sendiri.

1. Borang challenge MESTI memaparkan tiga medan untuk game ini: **Pictures** (tanda satu atau lebih), **Pieces** (satu pilihan daripada K5), dan **Guide** (K4).
2. Menyimpan challenge yang memuatkan game ini tanpa sebarang gambar ditanda MESTI ditolak dengan mesej yang menyebut skrin Puzzle Pictures.
3. Bagi setiap pusingan, gambar MESTI dipilih bergilir daripada yang ditanda, dalam susunan yang dikocok daripada challenge itu, dan tidak sama dua pusingan berturut-turut jika ada lebih daripada satu.
4. Grid MESTI dikira daripada bilangan yang dipilih dan nisbah gambar, supaya kepingan sehampir mungkin dengan segi empat sama. Bilangan sebenar (lajur × baris) itulah yang dipakai di mana-mana selepas itu.
5. Apa yang dimainkan dalam satu pusingan MESTI ditetapkan sekali, apabila challenge dibuka, dan disimpan: gambar, ukurannya, grid, panduan dan benih. Mengubah perpustakaan selepas itu tidak mengubah pusingan yang sudah ditetapkan.
6. Jadual pusingan MESTI memaparkan satu baris bagi setiap pusingan, contohnya `Poster Raya · 5 × 8 (40 pieces)`.
7. Keputusan terpantas yang boleh diterima (lantai) dan had masa satu larian MESTI dikira daripada bilangan kepingan dan disimpan bersama pusingan (Sistem Games R7.5).
8. Semakan kesediaan challenge MESTI gagal, dengan ayat yang menyebut angka yang diperlukan, apabila had masa larian challenge lebih pendek daripada masa yang munasabah untuk bilangan kepingan yang dipilih (K7).
9. Pilihan ini TIDAK BOLEH diubah selepas ada larian direkodkan, seperti pilihan rali.

## Requirement 4 — Bermain

**Sebagai** pemain, **saya mahu** menyusun puzzle dengan jari atau tetikus tanpa membaca arahan, **supaya** saya boleh terus bermain di booth.

1. Pelayar MESTI memotong gambar menjadi kepingan jigsaw berkunci (tonjolan dan lekuk) daripada grid dan benih yang dihantar server. Pelayar tidak memilih grid atau gambar sendiri.
2. Sisi kepingan di tepi gambar MESTI rata.
3. Sebelum mula, gambar penuh MESTI dipaparkan sepanjang kiraan detik tiga saat (K12). Jam bermula apabila kiraan tamat.
4. Kepingan MESTI bermula di dulang, dalam susunan yang sama bagi semua pemain dalam pusingan itu (K6).
5. Pemain MESTI boleh menyeret satu kepingan pada satu masa dari dulang ke papan, dan dari papan kembali ke mana-mana.
6. Kepingan yang dilepaskan cukup hampir dengan tempatnya MESTI melekat dan terkunci, dengan tanda yang jelas (gerakan kecil dan bunyi). Kepingan terkunci tidak boleh diangkat lagi.
7. Kepingan yang dilepaskan di tempat lain MESTI kekal di mana ia dilepaskan, di papan atau di dulang.
8. Semasa diseret dengan jari, kepingan MESTI dilukis sedikit di atas jari supaya ia tidak terlindung.
9. Panduan di papan MESTI mengikut pilihan challenge: bayang gambar, garis kepingan sahaja, atau tiada.
10. Paparan MESTI menunjukkan jam berjalan, bilangan kepingan terkunci daripada jumlah, dan had masa.
11. Larian MESTI tamat sebaik kepingan terakhir terkunci. Masa pada saat itu ialah keputusan.
12. Larian yang melepasi had masa MESTI dihentikan, dan pemain diberitahu masa sudah tamat (K11).
13. Menutup tab, memuat semula halaman atau menekan *Give Up* TIDAK memulangkan percubaan (Sistem Games R6.3).
14. Game MESTI berfungsi dalam orientasi menegak dan melintang, dan menyusun semula papan dan dulang apabila peranti diputar tanpa kehilangan kemajuan (Sistem Games D15).
15. Game MESTI boleh dimainkan dengan sentuhan, tetikus dan pen. Halaman tidak boleh bergulung atau dizum semasa seretan.
16. Bunyi MESTI boleh dimatikan, dan pilihan itu diingati pada peranti tersebut.
17. Selepas tamat, pemain MESTI nampak masa mereka, kedudukan semasa, baki percubaan, dan jalan kembali ke halaman challenge, seperti rali.

## Requirement 5 — Keputusan dan semakannya

**Sebagai** penganjur, **saya mahu** server menolak larian yang tidak mungkin dibuat oleh manusia, **supaya** hadiah tidak pergi kepada skrip.

1. Bersama keputusan, pelayar MESTI menghantar rakaman larian: setiap angkatan dan lepasan kepingan, dengan masa, jarak seretan, dan sama ada ia terkunci.
2. Server MESTI **menolak** larian apabila mana-mana satu benar:
   1. rakaman tiada, rosak, atau terlalu panjang;
   2. kepingan yang terkunci bukan tepat setiap kepingan sekali;
   3. masa dalam rakaman tidak tersusun, melepasi masa yang dituntut, atau kepingan terakhir tidak terkunci pada masa yang dituntut;
   4. dua seretan bertindih dalam masa;
   5. satu kepingan terkunci tanpa seretan sebenar (terlalu singkat, tiada jarak, atau tiada gerakan direkodkan);
   6. penunjuk bergerak lebih laju daripada yang tangan mampu.
3. Semakan platform yang sedia ada kekal: masa tidak boleh lebih panjang daripada masa server yang berlalu, tidak lebih pendek daripada lantai, dan tidak selepas pusingan tamat (Sistem Games R7.4 hingga R7.6).
4. Server MESTI **menanda** (keputusan dikira, staf patut melihat) apabila:
   1. purata masa bagi setiap kepingan lebih pantas daripada yang biasa bagi manusia;
   2. selang antara kunci terlalu sekata;
   3. kepingan dikunci tepat mengikut susunan grid dari awal hingga akhir;
   4. keputusan sangat hampir dengan lantai, atau dilaporkan lama selepas larian sepatutnya tamat (tetapan Fair Play sedia ada).
5. Pemain yang lariannya ditolak hanya diberitahu ia tidak dapat disahkan. Sebab sebenar hanya untuk staf, dalam ayat yang boleh dibaca (Sistem Games R7.8).
6. Rakaman MESTI disimpan bagi setiap keputusan yang membawanya, termasuk yang ditolak.
7. Dokumen design MESTI menyatakan dengan jujur apa yang semakan ini **tidak** dapat halang.

## Requirement 6 — Test Drive dan Replay

**Sebagai** staf, **saya mahu** mencuba puzzle dan menonton semula larian yang ditanda, **supaya** saya boleh menilai gambar dan larian sebelum membuat keputusan.

1. **Test Drive** dari katalog MESTI berjalan tanpa server: tiada percubaan dipakai dan tiada keputusan dihantar. Ia memakai gambar contoh yang dilukis oleh game itu sendiri.
2. Dari skrin Puzzle Pictures, staf MESTI boleh membuka Test Drive dengan gambar tertentu dan memilih bilangan kepingan dan panduan, untuk melihat rupa potongannya.
3. **Replay** dari papan admin MESTI memainkan semula rakaman satu larian: kepingan bergerak dan terkunci mengikut masa yang direkodkan, dengan kawalan main, jeda dan kelajuan.
4. Replay MESTI memaparkan gambar dan grid pusingan itu, walaupun gambarnya sudah ditarik balik.

## Requirement 7 — Peranti dan prestasi

1. Klien puzzle MESTI satu bundle sendiri yang tidak memuatkan `three`. `app.js` dan bundle rali tidak membesar kerananya.
2. Gambar yang dihantar kepada pemain TIDAK BOLEH melebihi kira-kira 500 KB.
3. Seretan MESTI kekal lancar dengan 100 kepingan pada telefon kelas pertengahan: kepingan dilukis sekali semasa mula, bukan dipotong semula setiap bingkai.
4. Apabila kepingan di papan akan lebih kecil daripada 44 piksel pada skrin itu, game MESTI memberitahu pemain sebelum mula bahawa puzzle ini lebih selesa pada skrin yang lebih besar, dan membenarkan mereka meneruskan (K10).
5. Game TIDAK BOLEH memerlukan cron, queue atau websocket (Sistem Games R14).
6. Gambar TIDAK BOLEH dipaparkan pada mana-mana halaman awam sebelum pemain memulakan larian dalam pusingan yang memakainya.

## Requirement 8 — Privasi dan polisi

1. Game ini TIDAK mengumpul apa-apa tentang pemain selain yang sudah dikumpul oleh modul: tiada data baharu untuk ditambah pada polisi privasi.
2. Polisi kuki MESTI disemak: jika game ini menyimpan pilihan bunyi dalam storan pelayar, perenggan storan pelayar yang sedia ada mesti merangkuminya.

## Requirement 9 — Ujian

1. Logik tulen klien (grid, potongan, kocokan, keadaan papan, rakaman) MESTI diuji dengan `node --test`, tanpa pelayar.
2. Semakan rakaman di server MESTI diuji dengan rakaman yang sah dan satu rakaman bagi setiap sebab penolakan dan setiap tanda.
3. Muat naik gambar MESTI diuji: jenis ditolak, fail bukan gambar ditolak, pengecilan, amaran kawasan rata, padam berbanding tarik balik.
4. Satu ujian MESTI menjalankan challenge yang memuatkan puzzle dari mula hingga keputusan, melalui endpoint yang sama dengan pemain.
5. Sapuan permission sedia ada MESTI merangkumi route baharu tanpa pengecualian.

---

## Perubahan selepas ujian pengguna (7 Dis 2026)

- **Muat naik di borang challenge.** Gambar dimuat naik dalam borang New Challenge / Edit, di bahagian Smart Puzzle, dan terus ditanda untuk challenge itu apabila disimpan. Gambar yang sudah ada dalam pustaka hanya ditanda semula (dan dipulihkan jika telah disarakan).
- **Tiada item sidebar "Puzzle Pictures".** Pustaka gambar (nama semula, sarakan, padam, Try) dibuka daripada pautan di bawah senarai gambar pada borang challenge, atau dari kaki halaman Catalogue.
- **Smart Puzzle dihantar dalam keadaan hidup** dalam Catalogue supaya ia muncul dalam senarai game borang challenge. Ia tidak boleh disimpan pada challenge tanpa sekurang-kurangnya satu gambar.
- **Platform:** antara muka pilihan `App\Games\TakesUploads` dan jenis medan `upload` pada `optionFields()`; medan `checkboxes` boleh membawa `images` (lakaran kecil) dan `link`.

