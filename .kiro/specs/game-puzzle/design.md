# Design — Game Puzzle

## Ringkasan

Puzzle dipasang pada modul Games melalui kontrak `GameDefinition` yang sedia ada. Platform tidak tahu ia wujud, kecuali dua tambahan kecil yang umum (lihat "Sentuhan pada platform").

Tiga bahagian baharu:

1. **Perpustakaan gambar** — satu jadual, satu skrin admin, dan satu kelas yang membuka, mengecilkan dan menyimpan gambar.
2. **`app/Games/Puzzle`** — kelas game dan penyemak rakaman. Di sinilah server memutuskan grid, lantai, had masa, dan sama ada satu larian boleh dipercayai.
3. **`resources/js/games/puzzle`** — klien. Kanvas 2D, tanpa `three`. Ia memotong gambar, melukis, menerima seretan dan merekod larian.

Pembahagian kerja antara server dan pelayar mengikut satu prinsip: **pelayar melukis, server memutuskan**. Server memilih gambar, grid dan benih. Pelayar memotong dan memaparkan. Server tidak perlu tahu bentuk tonjolan kepingan untuk menyemak larian; ia hanya perlu tahu berapa kepingan ada.

---

## Lapisan

```
app/Games/Puzzle/
    PuzzleGame.php            GameDefinition: pilihan, setup pusingan, payload, verify
    PuzzleGrid.php            bilangan + nisbah gambar → lajur × baris; lantai dan had
    PuzzleTraceValidator.php  semakan rakaman larian
app/Models/GamePuzzlePicture.php
app/Support/Games/Puzzle/
    PictureStore.php          buka, kod semula, kecilkan, simpan, padam
    PictureFlatness.php       amaran kawasan rata
app/Http/Controllers/Admin/Game/PuzzlePictureController.php
resources/views/admin/game/pictures/index.blade.php
resources/js/games/puzzle/
    main.js                   but: luar talian (Test Drive), dalam talian, replay
    core/                     tulen, tiada pelayar, diuji dengan node --test
        grid.js               sel, kedudukan betul, jarak kunci
        cut.js                tepi berkunci daripada benih; laluan satu kepingan
        shuffle.js            susunan dulang daripada benih
        board.js              keadaan: di mana setiap kepingan, yang mana terkunci
        trace.js              rakaman angkatan dan lepasan
        rng.js                penjana rawak berbenih
    view/
        layout.js             papan dan dulang, menegak dan melintang
        pieces.js             lukis setiap kepingan sekali ke kanvas luar skrin
        render.js             bingkai: papan, panduan, kepingan, kepingan diseret
        input.js              Pointer Events: angkat, seret, lepas
        sample.js             gambar contoh untuk Test Drive
    hud.js, audio.js, replay.js, puzzle.css
```

Dikongsi dengan rali, tanpa diubah: `resources/js/games/shared/api.js` (minta larian, hantar keputusan) dan `shared/clock.js`, serta `layouts/game.blade.php`.

---

## Model data

### `game_puzzle_pictures`

```
id
name            string 80       nama yang staf beri
path            string          games/puzzle/<hash>.webp, pada disk public
thumb_path      string          games/puzzle/thumbs/<hash>.webp
width, height   smallint        selepas dikecilkan
bytes           int
flat_from       smallint null   bilangan kepingan terkecil yang mencetuskan amaran rata
rights_confirmed_by   fk users null
retired_at      timestamp null
created_by      fk users null
timestamps

unique (path)
```

Tiada jadual lain. Gambar yang dipilih pada challenge disimpan dalam `options` pada `game_challenge_game` yang sedia ada, dan apa yang dimainkan setiap pusingan dalam `game_round_setups`.

**Sama ada gambar "dipakai"** dijawab dengan mencari `id`-nya dalam `options` challenge yang memuatkan game ini. Perpustakaan itu kecil (puluhan gambar, puluhan challenge), jadi ini dibaca dalam PHP, bukan dengan query JSON yang berbeza antara MySQL dan SQLite.

### Setup pusingan

`game_round_setups.setup` untuk puzzle:

```json
{
  "picture": 12,
  "path": "games/puzzle/3f9c…a1.webp",
  "width": 1067, "height": 1600,
  "cols": 5, "rows": 8,
  "guide": "faint",
  "seed": 2840117733,
  "label": "Poster Raya · 5 × 8 (40 pieces)"
}
```

`path`, `width` dan `height` disalin ke sini dengan sengaja. Pusingan yang sudah ditetapkan tidak membaca perpustakaan lagi, jadi menamakan semula atau menarik balik gambar tidak mengubah apa yang dimainkan atau apa yang replay tunjukkan (R3.5, R6.4).

---

## Gambar

### `PictureStore::keep(UploadedFile $file, string $name, User $by): GamePuzzlePicture`

1. Sahkan jenis MIME sebenar (bukan sambungan fail) ialah JPEG, PNG atau WebP, dan saiz ≤ 8 MB.
2. Buka dengan GD. Gagal dibuka bermakna ia bukan gambar: ditolak.
3. Betulkan orientasi EXIF bagi JPEG, kemudian buang semua metadata dengan cara mengekod semula.
4. Tolak jika sisi pendek < 480 piksel. Di bawah 800 piksel gambar diterima dengan amaran dan tidak dibesarkan.
5. Kecilkan supaya sisi panjang ≤ 1,600 piksel. Kod sebagai WebP kualiti 82; jika hasilnya melebihi 500 KB, turunkan kualiti berperingkat sehingga 60 (R7.2).
6. Nama fail ialah hash kandungan yang dikod semula. Gambar yang sama dimuat naik dua kali memberi baris yang sama.
7. Buat lakaran kecil, sisi panjang 320 piksel.
8. Jalankan `PictureFlatness` dan simpan `flat_from`.

GD dan sokongan WebP sudah ada pada mesin pembangunan. `DEPLOY.md` akan menyenaraikannya sebagai keperluan, dan `PictureStore` memberi mesej yang jelas jika `imagewebp` tiada, kemudian jatuh kepada JPEG.

### `PictureFlatness`

Gambar dikecilkan kepada kelabu, sisi panjang 160 piksel. Bagi setiap bilangan dalam K5, grid dikira dan sisihan piawai kecerahan setiap sel diukur. Sel dengan sisihan < 6 (daripada 255) dikira rata. Amaran dicetuskan pada bilangan terkecil di mana lebih 25% sel rata, dan angka itu disimpan sebagai `flat_from`.

Skrin memaparkan: *"About a third of this picture is flat colour. From 40 pieces up, many pieces will look the same."* Ia amaran sahaja. Sesetengah poster memang begitu, dan dengan panduan *Faint Picture* ia masih boleh disusun.

### Skrin Puzzle Pictures

Di bawah kumpulan sidebar Games, selepas Catalogue. Satu halaman: borang muat naik di atas (fail, nama, kotak pengesahan hak), grid lakaran kecil di bawah. Setiap kad: nama, ukuran, amaran rata jika ada, challenge yang memakainya, dan tindakan **Try**, **Rename**, **Retire** / **Restore**, **Delete**.

- **Try** membuka Test Drive dengan `?picture=<nama fail>&pieces=40&guide=faint`. Klien hanya menerima nama fail yang sepadan dengan pola hash dan membinanya di bawah `/storage/games/puzzle/`; ia tidak menerima alamat penuh daripada query.
- **Delete** hanya ditawarkan apabila tiada challenge memakainya. Jika ada challenge draf memakainya, mesej menamakan challenge itu.
- **Retire** ditawarkan sentiasa. Gambar yang ditarik balik hilang daripada pilihan pada borang challenge, tetapi challenge yang sudah memilihnya tidak terjejas.

Route, semuanya di bawah `admin.games.pictures.*`:

| Kaedah | Laluan | Permission |
|--------|--------|------------|
| GET | `/admin/games/pictures` | `games.pictures.view` |
| POST | `/admin/games/pictures` | `games.pictures.manage` |
| PATCH | `/admin/games/pictures/{picture}` | `games.pictures.manage` |
| POST | `/admin/games/pictures/{picture}/retire` | `games.pictures.manage` |
| POST | `/admin/games/pictures/{picture}/restore` | `games.pictures.manage` |
| DELETE | `/admin/games/pictures/{picture}` | `games.pictures.manage` |

Setiap tindakan memanggil `ChecksGamePermission::need()` selain middleware route, supaya `PermissionSweepTest` lulus tanpa pengecualian.

---

## PuzzleGame

### `optionFields()`

```php
[
    ['key' => 'pictures', 'type' => 'checkboxes', 'label' => 'Pictures',
     'choices' => /* id => nama, gambar yang tidak ditarik balik */, 'default' => []],
    ['key' => 'pieces', 'type' => 'select', 'label' => 'Pieces',
     'choices' => ['12' => '12 · phones, about a minute', '20' => '20 · phones', '30' => '30 · phones',
                   '40' => '40 · large phones and tablets', '48' => '48 · tablets', '60' => '60 · tablets',
                   '80' => '80 · tablets and booth screens', '100' => '100 · tablets and booth screens'],
     'default' => '20'],
    ['key' => 'guide', 'type' => 'select', 'label' => 'Guide',
     'choices' => ['faint' => 'Faint Picture', 'outline' => 'Outline Only', 'none' => 'Nothing'],
     'default' => 'faint'],
]
```

Kedua-dua jenis medan (`checkboxes`, `select`) sudah dilukis dan disahkan oleh borang challenge. Borang itu sudah menolak `checkboxes` yang kosong, jadi R3.2 dipenuhi tanpa kod baharu; `note` pada medan Pictures menyebut skrin Puzzle Pictures apabila perpustakaan kosong.

`choices` bagi Pictures dibaca daripada pangkalan data. Itu dibenarkan: `optionFields()` tidak perlu tulen, hanya `setupFor()`.

### `PuzzleGrid`

```
cols = max(2, round( sqrt(pieces × width / height) ))
rows = max(2, round( pieces / cols ))
```

| Gambar | Dipilih | Grid | Sebenar |
|--------|---------|------|---------|
| Poster 2:3 | 20 | 4 × 5 | 20 |
| Poster 2:3 | 40 | 5 × 8 | 40 |
| Poster 2:3 | 100 | 8 × 13 | 104 |
| Segi empat sama | 30 | 5 × 6 | 30 |
| Melintang 16:9 | 30 | 7 × 4 | 28 |

Bilangan sebenar boleh berbeza sedikit daripada yang dipilih. Itu sebabnya label pusingan menulis grid dan bilangan sebenar (R3.6).

```
floorMs(n)  = n × 300          tiada tangan mengunci kepingan lebih pantas daripada 0.3 s setiap satu
limitMs(n)  = n × 12 000       dua belas saat sekeping: longgar untuk kali pertama
wantedMs(n) = n × 6 000        apa yang semakan kesediaan minta daripada challenge
```

### `setupFor()`

- Gambar: senarai yang ditanda, dikocok dengan benih daripada id challenge, diambil mengikut `sequence`. Jika hasilnya sama dengan `previousSetup['picture']` dan ada lebih daripada satu gambar, ambil yang seterusnya. Gambar yang sudah dipadam daripada perpustakaan dilangkau; jika tiada yang tinggal, pengecualian dilempar dan pembukaan challenge gagal dengan mesej (challenge tidak terbuka separuh jalan).
- Grid daripada `PuzzleGrid`.
- `seed` = hash 32-bit daripada (id challenge, sequence). Sama bagi semua pemain dalam pusingan itu (K6), berbeza antara pusingan.
- `floorValue = floorMs(n)`, `limitValue = min(limitMs(n), $challenge->runLimitMs())`.

Fungsi ini tulen: hujah yang sama memberi setup yang sama.

### `clientPayload()`

```json
{
  "picture": "/storage/games/puzzle/3f9c…a1.webp",
  "width": 1067, "height": 1600,
  "cols": 5, "rows": 8,
  "guide": "faint",
  "seed": 2840117733,
  "limit_ms": 480000
}
```

Alamat gambar hanya dihantar di sini, apabila percubaan bermula. Ia tidak muncul pada halaman challenge, papan atau skrin booth (R7.6). Ia bukan rahsia yang dilindungi — pemain yang sudah bermain mengetahuinya — tetapi ia tidak diiklankan, dan namanya tidak boleh diteka.

### `formatResult()`

Sama seperti rali: `m:ss.mmm`.

---

## Klien

### Memotong

Bagi grid `cols × rows` ada `(cols−1) × rows` tepi menegak dan `cols × (rows−1)` tepi mendatar yang dikongsi. Bagi setiap satu, penjana berbenih memutuskan arah tonjolan (ke kiri atau kanan, ke atas atau bawah) dan sedikit variasi pada kedudukan dan saiznya. Satu tepi dilukis sebagai lengkung Bézier; kepingan di sebelahnya memakai lengkung yang sama secara terbalik, jadi dua kepingan bersebelahan sentiasa padan. Tepi di sempadan gambar ialah garis lurus (R4.2).

`cut.js` memulangkan laluan sebagai senarai arahan (`M`, `L`, `C`) dalam unit sel, tanpa menyentuh kanvas, supaya ia boleh diuji dalam Node: setiap tepi dalaman muncul tepat dua kali dengan arah bertentangan; benih yang sama memberi potongan yang sama.

`view/pieces.js` melukis setiap kepingan **sekali** semasa mula: klip pada laluan itu, lukis bahagian gambar, tambah garis tepi nipis dan sedikit bayang dalam. Hasilnya disimpan sebagai kanvas luar skrin (atau `ImageBitmap`). Setiap bingkai selepas itu hanyalah `drawImage` (R7.3).

### Papan, dulang dan susun atur

- **Menegak:** papan di atas selebar skrin, dulang di bawah, bergulung mendatar.
- **Melintang:** papan di kiri setinggi skrin, dulang di kanan, bergulung menegak.

Kedudukan kepingan di papan disimpan dalam **unit papan** (lebar papan = 1000), bukan piksel. Apabila peranti diputar, `layout.js` mengira semula segi empat papan dan dulang, dan kepingan dilukis di tempat yang sama secara relatif (R4.14). Rakaman juga dalam unit papan, jadi ia bermakna sama pada telefon dan tablet.

Kepingan di dulang dilukis pada saiz yang selesa disentuh (sekurang-kurangnya 56 piksel), walaupun sel di papan lebih kecil. Ia mengecil kepada saiz sel apabila diseret ke atas papan.

### Seretan dan kunci

Pointer Events, dengan `touch-action: none` pada kanvas dan `setPointerCapture`. Hanya satu penunjuk aktif diterima pada satu masa; jari kedua diabaikan (R4.5).

- Semasa diseret dengan sentuhan, kepingan dilukis 0.6 sel di atas jari (R4.8).
- Apabila dilepaskan: jika pusat kepingan berada dalam **35% lebar sel** dari pusat tempatnya yang betul, ia meluncur ke tempat itu dan terkunci. Jika tidak, ia kekal di mana ia dilepaskan; di luar papan, ia kembali ke dulang.
- Kepingan terkunci dilukis di lapisan bawah dan tidak menerima penunjuk.

Jarak kunci 35% dipilih supaya jari tidak perlu tepat, tetapi kepingan tidak terkunci dari sel sebelah.

### Jam

Jam larian ialah `performance.now()` dari saat kiraan detik tamat. Ia tidak berhenti apabila tab disembunyikan. Keputusan ialah bacaan jam pada saat kepingan terakhir terkunci, dibundarkan kepada milisaat.

### Tiga cara but

Sama seperti rali, ditentukan oleh blok `#game-config`:

| Blok | Mod | Kelakuan |
|------|-----|----------|
| Tiada | Test Drive | Gambar contoh (`view/sample.js`: corak berwarna yang dilukis oleh kod), atau gambar daripada `?picture=`. Tiada apa dihantar. |
| Ada, `mode` biasa | Larian sebenar | Minta larian melalui `shared/api.js`, main, hantar keputusan dan rakaman. |
| Ada, `mode: "replay"` | Replay | Main semula rakaman. Tiada input diterima. |

### Rakaman

```json
{
  "v": 1,
  "pieces": 40,
  "moves": [
    [17, 412, 1180, 512, 23, 1],
    [ 3, 1410, 2075, 388, 19, 0]
  ]
}
```

Setiap baris: `[kepingan, masa angkat, masa lepas, jarak seretan, bilangan sampel penunjuk, terkunci]`. Masa dalam milisaat dari mula larian; jarak dalam unit papan. Lepasan yang tidak mengunci direkodkan juga, kerana manusia tersilap dan itu sebahagian daripada tandatangan larian sebenar.

Rakaman dihadkan kepada 3,000 baris. Seratus kepingan dengan sepuluh cubaan setiap satu masih di bawah had itu, dan saiznya kira-kira 60 KB, jauh di bawah had 300 KB endpoint keputusan.

Untuk replay, kedudukan lepas tidak perlu disimpan bagi kepingan yang terkunci (tempatnya diketahui). Bagi lepasan yang tidak mengunci, replay memaparkan kepingan itu terangkat dan kembali ke dulang; ia cukup untuk staf melihat rentak larian tanpa menggandakan saiz rakaman.

---

## PuzzleTraceValidator

Platform sudah menyemak token, jam server, lantai dan tamat pusingan sebelum ini dipanggil.

### Penolakan (yang pertama gagal)

| Sebab | Syarat |
|-------|--------|
| `puzzle_malformed` | Bukan versi 1; `moves` bukan senarai; lebih 3,000 baris; baris bukan enam nombor bulat tidak negatif; `pieces` tidak sama dengan `cols × rows` pusingan. |
| `puzzle_pieces` | Set kepingan yang terkunci bukan tepat `0 … n−1`, atau satu kepingan terkunci dua kali, atau kepingan digerakkan selepas terkunci. |
| `puzzle_timing` | Masa lepas lebih awal daripada masa angkat; mana-mana masa melebihi keputusan; kunci terakhir berbeza lebih 150 ms daripada keputusan. |
| `puzzle_overlap` | Satu angkatan bermula sebelum lepasan sebelumnya. Klien hanya membenarkan satu seretan pada satu masa. |
| `puzzle_drag` | Dikira atas JUMLAH setiap keping, bukan gerakan terakhirnya: jumlah jarak kurang 20 unit, atau jumlah masa di tangan kurang 60 ms, atau jumlah sampel penunjuk kurang 2. Dulang berada di luar papan, jadi setiap keping ada perjalanan. Dikira atas jumlah supaya keping yang tersasar lalu ditolak sedikit ke tempatnya tidak ditolak. |
| `puzzle_speed` | Satu gerakan lebih 200 unit yang lajunya melebihi 40 unit semilisaat (40,000 unit sesaat, iaitu lebar papan dalam 25 ms). Gerakan pendek tidak dihadkan: jentikan pendek memang laju. |

### Tanda (semua yang berkenaan)

| Sebab | Syarat |
|-------|--------|
| `puzzle_pace` | Keputusan ÷ bilangan kepingan < 700 ms. |
| `puzzle_regular` | Dengan sekurang-kurangnya 12 kepingan: pekali variasi selang antara kunci < 0.15. Manusia mencari, teragak-agak dan memecut; skrip berdetik sekata. |
| `puzzle_order` | Dengan sekurang-kurangnya 12 kepingan: kunci berlaku tepat mengikut indeks grid 0, 1, 2 … tanpa satu pun lepasan yang gagal. |
| `near_floor`, `clock_gap` | Tetapan Fair Play sedia ada, dengan maksud yang sama seperti rali. |

Semua angka di atas ialah pemalar dalam kelas, dengan ulasan yang menyatakan dari mana ia datang. Ia akan ditala selepas larian sebenar oleh orang sebenar dikumpul semasa raptai.

Ayat untuk staf ditambah pada `VerdictReasons::LABELS`, contohnya `puzzle_drag` → *"A piece reached its place without being carried there"*.

---

## Sentuhan pada platform

Tiga, dan tiada satu pun bertanya game mana ia sedang layan.

1. **Had atas entry cut-off: 900 → 1,800 saat.** `ChallengeController` mengesahkan `entry_cutoff_seconds` dengan `max:900`. Had masa larian ialah cut-off tolak 20 saat, jadi hari ini tiada larian boleh melebihi 14:40. Puzzle 100 kepingan perlukan sehingga 20 minit. Peraturan sedia ada bahawa cut-off mesti lebih pendek daripada pusingan kekal.
2. **Semakan kesediaan daripada game.** Antara muka pilihan baharu `App\Games\ChecksReadiness` dengan satu kaedah, `readinessProblems(GameChallenge $challenge, array $options): array`. `ChallengeReadiness` memanggilnya bagi setiap game pada challenge yang melaksanakannya dan memaparkan ayat yang dipulangkan. `GameDefinition` tidak berubah, dan `RallyGame` tidak perlu disentuh. `PuzzleGame` memulangkan, apabila `runLimitMs() < wantedMs(n)`: *"40 pieces need about 4 minutes a run. Raise the entry cut-off to at least 260 seconds, or choose fewer pieces."* Ia juga memulangkan masalah apabila gambar yang ditanda sudah dipadam.
3. **Ayat sebab** dalam `VerdictReasons`, yang memang direka untuk ditambah oleh game baharu.

Selain itu, perkara biasa bagi game baharu: satu baris dalam `config/games.php`, satu baris dalam `GameCatalogueSeeder` (`is_active = false`), satu entri dalam `vite.config.js`, dua permission dan satu item sidebar.

**Cut-off dikongsi.** Challenge yang memuatkan rali dan puzzle bersama memakai satu cut-off untuk kedua-duanya. Menaikkannya untuk puzzle bermakna entri rali juga ditutup lebih awal dalam setiap pusingan. `note` pada medan Pieces menyatakan ini.

---

## Permission

| Slug | Untuk |
|------|-------|
| `games.pictures.view` | Melihat perpustakaan gambar |
| `games.pictures.manage` | Muat naik, namakan semula, tarik balik, padam |

Ditambah pada `RolesAndPermissionsSeeder` dalam kumpulan Games. Super Admin mendapatnya seperti biasa. Game Marshal tidak (K9). Memilih gambar pada challenge memerlukan `games.challenges.update` sahaja, seperti pilihan rali.

---

## Pengendalian ralat

| Keadaan | Kelakuan |
|---------|----------|
| Gambar gagal dimuat dalam pelayar | Mesej "The picture could not be loaded" dengan butang cuba semula. Jam belum bermula, tetapi percubaan sudah dikira (Sistem Games R6.3). Cuba semula tidak meminta larian baharu. |
| Talian putus semasa menghantar keputusan | `shared/api.js` sudah mencuba semula dalam tempoh grace; kelakuan sama seperti rali. |
| Fail gambar hilang dari disk selepas challenge dibuka | `clientPayload()` tetap menghantar alamat; pelayar memaparkan mesej di atas. Semakan kesediaan menangkap ini sebelum pembukaan, dan Delete dihalang selepas ada larian. |
| GD tiada sokongan WebP | Simpan sebagai JPEG; mesej pada skrin Pictures sekali. |
| Muat naik melebihi `upload_max_filesize` PHP | Mesej pengesahan Laravel yang biasa, dengan had sebenar server disebut. |

---

## Had yang diketahui

Ditulis supaya tiada sesiapa menyangka semakan ini lebih kuat daripada yang sebenar (R5.7).

1. **Skrip yang meniru manusia akan lulus.** Pelayar mesti tahu di mana setiap kepingan patut berada, jadi penyelesaian sentiasa ada di tangan pemain. Skrip yang menyeret dengan tempoh, jarak dan rentak yang direka supaya kelihatan seperti manusia tidak dapat dibezakan daripada rakaman sahaja. Semakan ini menghentikan penipuan malas (panggil endpoint terus, kunci semua serta-merta, perlahankan jam), dan menjadikan penipuan teliti lebih mahal daripada hadiah booth.
2. **Pertahanan sebenar ialah manusia.** Pemenang tidak rasmi sehingga staf menekan Confirm, larian yang ditanda boleh ditonton semula, dan di booth marshal nampak siapa yang bermain.
3. **Skrin besar ada kelebihan.** Tablet lebih mudah daripada telefon untuk puzzle yang sama. Challenge yang hadiahnya penting patut dimainkan pada peranti booth, atau memakai bilangan kepingan yang selesa di telefon.
4. **Cubaan kedua lebih pantas.** Pemain sudah kenal gambar. Had percubaan setiap pusingan mengawalnya, dan gambar berlainan setiap pusingan mengurangkannya.
5. **Bilangan sebenar tidak selalu tepat seperti yang dipilih** (100 boleh menjadi 104), kerana grid mesti padan dengan bentuk gambar.
6. **Larian yang tidak siap tiada keputusan.** Pemain perlahan pada puzzle besar boleh kehabisan masa. Had dua belas saat sekeping longgar, dan staf memilih bilangan mengikut pengunjung.

---

## Strategi ujian

| Lapisan | Ujian |
|---------|-------|
| `core/*.js` | `node --test`: grid dan kedudukan betul; potongan padan antara jiran dan rata di tepi; kocokan berbenih stabil; keadaan papan (kunci dalam jarak, tidak kunci di luar, tidak boleh angkat yang terkunci); rakaman yang dihasilkan lulus bentuk yang server jangka. |
| `PuzzleGrid` | Unit: jadual grid di atas; lantai dan had. |
| `PuzzleTraceValidator` | Unit: satu rakaman sah, dan satu bagi setiap sebab penolakan dan tanda. Rakaman sah dijana oleh skrip Node yang menjalankan `core/` dengan pemain automatik berentak manusia, disimpan sebagai fixture — pola yang sama dengan fixture jejak rali. |
| `PictureStore`, `PictureFlatness` | Feature dengan `Storage::fake('public')`: jenis ditolak, fail bukan gambar ditolak, pengecilan, hash stabil, amaran rata pada gambar sewarna. |
| Skrin Pictures | Feature: senarai, muat naik, padam dihalang apabila dipakai, tarik balik, permission. |
| Hujung ke hujung | Feature: challenge dengan puzzle dibuka, larian diminta, fixture dihantar, keputusan muncul di papan. |
| `PermissionSweepTest` | Sedia ada; route baharu masuk dengan sendiri. |
| Pelayar | Test Drive pada telefon sebenar, menegak dan melintang, 20 dan 100 kepingan. |

---

## Keputusan dan sebabnya

| Keputusan | Sebab |
|-----------|-------|
| Potong dalam pelayar, bukan di server | Server tidak perlu bentuk kepingan untuk menyemak. Memotong di server bermakna 100 fail bagi setiap gambar dan setiap grid, pada hosting kongsi. |
| Kanvas 2D, bukan elemen DOM bagi setiap kepingan | Seratus elemen berklip yang diseret tersekat pada telefon lama; `drawImage` daripada kanvas luar skrin tidak. |
| Kepingan hanya melekat pada papan | Satu keadaan yang mudah (`terkunci` atau tidak) boleh disemak oleh server. Cantuman bebas memerlukan server memahami kumpulan kepingan. |
| Perpustakaan gambar, bukan medan muat naik pada borang challenge | Borang challenge melukis medan daripada `optionFields()` dan tidak tahu tentang fail. Medan fail bermakna mengubah platform untuk satu game. Perpustakaan juga membolehkan gambar dipakai semula. |
| Rakaman merekod lepasan, bukan setiap gerakan penunjuk | Laluan penuh penunjuk menggandakan saiz berpuluh kali dan tidak menambah banyak: skrip boleh memalsukan laluan semudah memalsukan tempoh. |
| Setup menyalin `path` dan ukuran | Pusingan yang sudah ditetapkan mesti kekal sama walaupun perpustakaan berubah. |
| Baris katalog diseed tidak aktif | Game ini sampai ke produksi bersama deploy sebelum ia siap diraptai. |
