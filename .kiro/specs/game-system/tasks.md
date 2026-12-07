# Tasks — Sistem Games

Setiap fasa boleh dijalankan dan diuji sendiri. Fasa 1 tidak bergantung pada apa-apa dalam Laravel, dan setiap fasa selepas itu bergantung hanya pada fasa sebelumnya. Belum ada apa-apa yang dibina: tiada sidebar, tiada permission, tiada jadual.

Fasa 1 ialah prototaip pemanduan, dan ia didahulukan dengan sengaja. Semua yang lain dalam dokumen ini ialah kerja Laravel yang biasa; satu-satunya perkara yang belum pasti ialah sama ada memandu kereta itu seronok dan lancar di telefon. Kalau jawapannya tidak, lebih baik tahu sebelum platform dibina di sekelilingnya.

---

## Fasa 1 — Prototaip pemanduan

Satu halaman, satu stage, tiada log masuk, tiada markah disimpan. Tujuannya menjawab satu soalan.

- [x] 1. Pasang `three` dan tambah entri Vite untuk game
  - `npm install three`
  - Tambah `resources/js/games/rally/main.js` pada `input` dalam `vite.config.js`
  - Sahkan `npm run build` menghasilkan bundle berasingan, dan `app.js` tidak membesar
  - _Requirements: 14.2_

- [x] 2. `sim/` — model pemanduan tulen
  - `car.js`, `surface.js`, `step.js`: langkah tetap 1/60 saat, tiada import pelayar
  - Daya membujur, had cengkaman melintang, gelongsor, brek tangan
  - Ujian `node --test`: input sama memberi keadaan akhir sama; kelajuan tidak melepasi maksimum; cengkaman 0.45 memanjangkan jarak brek berbanding 1.00
  - _Requirements: 13.1, 13.10_

- [x] 3. `sim/stage.js` — garis tengah, unjuran dan sektor
  - Unjuran kedudukan ke segmen terdekat dalam tetingkap ke hadapan
  - Kemajuan dalam meter, jarak dari garis tengah, lintasan tanda sektor
  - Ujian: titik di atas garis memberi jarak sifar; kemajuan menaik sepanjang stage
  - _Requirements: 13.2_

- [x] 4. Satu stage ditulis tangan dan `tools/build-stages.mjs`
  - Titik kawalan → garis tengah disampel setiap 5 m → `stages/s01.json` dan `stages.json`
  - Kira `length_m`, `sectors` dan `par_ms` daripada profil kelajuan mengikut kelengkungan
  - Panjang disasarkan supaya `par_ms` jatuh antara 60 dan 90 saat
  - _Requirements: 13.4_

- [x] 5. `view/` — adegan, jalan, kereta dan kamera kejar
  - Jalan dibina daripada garis tengah; kereta daripada bentuk asas; tiada fail model atau tekstur
  - Resolusi dalaman rendah dibesarkan; resolusi dinamik mengikut masa bingkai
  - _Requirements: 13.9, 13.12_

- [x] 6. Kawalan papan kekunci dan sentuh
  - Anak panah / WASD, Space, R
  - Sentuh: stereng, brek dan brek tangan sebagai butang, pendikit automatik
  - Dua susunan butang, melintang dan menegak, mengikut jadual dalam design
  - _Requirements: 13.7_

- [x] 7. `layout.js` — ikut orientasi peranti
  - Dengar perubahan saiz dan orientasi; tukar saiz pelukis, nisbah kamera dan kelas susunan
  - Medan pandang menegak dikira daripada nisbah skrin, medan pandang mendatar tidak kurang 50°
  - Kamera menegak: lebih tinggi, condong ke bawah, kereta di sepertiga bawah
  - `100dvh` dan `env(safe-area-inset-*)`; butang skrin penuh di mana disokong
  - Pusing telefon di tengah larian: jam terus berjalan, kereta tidak berganjak, butang yang ditekan dilepaskan
  - Tiada gesaan "pusingkan telefon"
  - _Requirements: 13.7, 13.15, 13.16, 13.17_

- [x] 8. Kiraan detik, jam, sektor dan HUD
  - Lampu mula, masa berjalan, lima sektor, kelajuan
  - Keluar jalan: perlahan di bahu, letak semula dan tahan dua saat melepasi 12 m
  - Had masa menamatkan larian tanpa keputusan
  - _Requirements: 13.1, 13.2, 13.3, 13.8_

- [x] 9. Halaman prototaip di belakang log masuk admin
  - Satu route sementara di bawah `auth` + `admin`, supaya ia boleh dibuka di telefon sebenar melalui laman pementasan tanpa terdedah kepada umum
  - _Requirements: 2.6_

- [x] 9a. Pas visual pertama (diminta selepas ujian prototaip: "nampak lagi real")
  - Tekstur prosedur untuk jalan, bahu jalan dan tanah; variasi rumput dua skala
  - Kereta baharu: badan bersudut bulat, cermin, lampu, roda aloi berpusing, lampu brek menyala
  - Bayang sebenar dengan pengawal kualiti; langit dengan matahari dan awan; pemetaan ton; anti-alias
  - Pokok dua jenis dan belukar
  - Belum: debu, percikan, hujan/salji yang jatuh, lampu malam — bersama varian cuaca dan waktu dalam Fasa 9
  - _Requirements: 13.9, 13.12_

- [ ] 10. **Titik keputusan: uji pada telefon sebenar**
  - Halaman: `/admin/games/catalogue/rally/test` — log masuk admin, kemudian Games → Catalogue → Test Drive (dibuka dalam tab baharu; berfungsi walaupun suis induk mati). Tambah `?weather=rain|snow|ice` untuk cengkaman rendah, `?auto=1` untuk pemandu automatik
  - Kadar bingkai dan resolusi dalaman tertera pada skrin sepanjang masa, untuk dicatat
  - Sekurang-kurangnya tiga peranti: satu Android pertengahan, satu iPhone, satu komputer riba
  - Rekod kadar bingkai dan resolusi dalaman yang dicapai pada setiap satu
  - Setiap telefon diuji menegak dan melintang, dengan kunci putaran hidup dan mati, dan dipusing sekali di tengah larian
  - Sahkan bar alamat dan takuk skrin tidak menutup masa atau butang dalam mana-mana orientasi
  - Lima orang yang belum pernah bermain mencuba; catat sama ada mereka menamatkan stage dalam tiga percubaan, dan orientasi mana yang mereka pilih sendiri
  - Catat juga sama ada baris nyahpepijat menunjukkan `shadows on` atau `shadows off` pada setiap telefon: adegan kini lebih berat daripada prototaip asal, dan itu petunjuk pertama telefon mana yang tidak mampu
  - Kalau kadar bingkai di bawah 30 atau kawalan sentuh tidak boleh digunakan, berhenti di sini dan betulkan sebelum Fasa 2
  - _Requirements: 13.7, 13.12, 13.15, 13.17_

---

## Fasa 2 — Rangka modul

Selepas fasa ini kumpulan `Games` wujud dalam sidebar, dengan enam skrin kosong dan suis induk yang berfungsi.

- [x] 11. Migration `games` dan model `Game`, dengan seed game rali
  - Lajur mengikut design; `result_kind` dengan pemalar `TIME_ASC`, `SCORE_DESC`
  - Seeder menambah baris `rally` bernama `Smart Rally`
  - `GameCatalogueSeeder` berasingan dan idempoten (`firstOrCreate` pada slug); dijalankan pada setiap deployment, tersenarai dalam `DEPLOY.md`
  - _Requirements: 2.1, 2.2_

- [x] 12. `GameDefinition`, `GameRegistry` dan `config/games.php`
  - Antara muka lapan kaedah; `RoundSetup` dan `Verdict` sebagai objek nilai
  - `GameRegistry::for(Game)` membaca peta slug → kelas dari config, dan gagal dengan mesej jelas bila slug tiada kelas
  - `RallyGame` sebagai rangka: `slug`, `resultKind`, `clientEntry`, `formatResult`
  - Ujian unit: `formatResult(99243)` memberi `1:39.243`
  - _Requirements: 2.3, 2.5_

- [x] 13. `GameSettings` dan suis induk
  - `DEFAULTS` dan bacaan kumpulan `games` daripada `settings`
  - Terletak di `App\Support\Games\GameSettings` (bentuk `ShopSettings`), bukan dalam controller
  - `GameSettings::enabled()` lalai `false`
  - _Requirements: 1.2_

- [x] 14. Dua puluh permission dan role `Game Marshal`
  - Seksyen `Games` dalam `RolesAndPermissionsSeeder`, mengikut bentuk matriks sedia ada
  - Role `game-marshal` dengan tujuh permission dalam design
  - Dua puluh slug dalam `BACKFILL` untuk `administrator`, supaya role yang sudah wujud di produksi menerimanya
  - `Game Marshal` tiada `dashboard.view`: selepas log masuk ia dihantar terus ke Challenges (`LoginController`)
  - Sahkan matriks Roles Management memaparkan seksyen baharu
  - _Requirements: 11.3, 11.4, 11.5_

- [x] 15. Kumpulan sidebar `Games` dan ikon `gamepad`
  - Satu entri kumpulan dalam `AdminNavigation::definition()`, selepas `Tournament`, enam anak mengikut susunan
  - Kes `gamepad` baharu dalam `components/admin/icon.blade.php`
  - Ujian: pengguna tanpa permission game tidak melihat kumpulan itu; `Game Marshal` melihat empat item sahaja
  - _Requirements: 1.1, 11.1_

- [x] 16. Route admin dan enam skrin kosong
  - Kumpulan `admin/games` dalam `routes/admin.php`, satu `permission:` setiap route
  - Enam controller di bawah `Admin\Game`, setiap satu memapar keadaan kosong
  - Ujian: setiap skrin 200 untuk super admin, 403 tanpa permission
  - _Requirements: 11.2_

- [x] 17. Skrin Settings dengan empat tab
  - `x-admin.settings-shell`; tab `General · Sign-in · Defaults · Fair Play`
  - Pengesahan setiap tab; `AdminLogger::activity` dan `AdminLogger::audit` semasa simpan
  - _Requirements: 11.6, 11.8_

- [x] 18. `routes/games.php`, middleware `games.enabled`, dan halaman `/games` kosong
  - Muatkan fail route dalam callback `then:` di `bootstrap/app.php`
  - Alias `games.enabled` → `EnsureGamesEnabled`, 404 bila suis mati
  - Ujian: suis mati memberi 404 pada `/games`; skrin admin game masih 200
  - Ujian: dengan jadual game kosong, halaman utama awam dan dashboard admin menjawab seperti sebelum modul dipasang
  - _Requirements: 1.3, 1.4, 1.6_

- [x] 19. Skrin Catalogue
  - Senarai game, suis aktif, butang Test Drive yang membuka prototaip Fasa 1 dan menggantikan route sementara tugas 9
  - R2.4 (enggan mematikan game yang digunakan challenge terbuka) ditangguh ke tugas 25, kerana challenge belum wujud
  - _Requirements: 2.4, 2.6_

---

## Fasa 3 — Challenge dan pusingan

- [x] 20. Migration `game_challenges`, `game_challenge_game`, `game_rounds`, `game_round_setups`, dengan modelnya
  - Kekangan unique dan indeks mengikut design
  - Cast JSON; relasi ke `Event` yang sudah ada
  - Satu migration (`2026_12_07_090000_create_game_challenge_tables`); tiada langkah baharu dalam DEPLOY.md selain `migrate --force`
  - _Requirements: 3.1, 3.7_

- [x] 21. `RoundClock`
  - Ujian unit dahulu, dengan jam palsu: sebelum mula; milisaat pertama pusingan 1; milisaat terakhir pusingan 1; milisaat pertama pusingan 2; selepas tamat; cut-off entri
  - _Requirements: 4.1, 4.2, 4.5_

- [x] 22. Borang cipta dan edit challenge
  - Medan mengikut R3.1; nilai lalai disalin daripada `GameSettings` ke `settings`
  - Waktu diterima pada jam paparan dan ditukar ke UTC semasa simpan
  - Tolak tetingkap yang bukan gandaan penuh pusingan, menyatakan panjang pusingan terakhir
  - Tolak slug terpelihara
  - Cut-off entri minimum 60 saat, dengan nota di sebelah medan tentang berapa banyak pusingan yang ditutupnya
  - Medan `options` setiap game dilukis daripada `GameDefinition::optionFields()`
  - Alamat (slug) dibuat daripada nama jika dibiarkan kosong, dan tetap sebaik sahaja challenge dibuka: ia sudah dicetak pada QR
  - Borang menunjukkan nota kuning bahawa hanya Siang/Cerah dilukis buat masa ini; waktu dan cuaca lain disimpan dan digilir, dan dilukis dalam Fasa 9
  - _Requirements: 3.1, 3.2, 3.3, 3.4, 3.8, 14.4_

- [x] 23. `ChallengeReadiness` dan senarai semak pada halaman challenge
  - Lima item; setiap yang gagal menyatakan apa yang perlu dibuat
  - Ujian bagi setiap item ditulis sebagai ujian feature (`ChallengeRunTest`), melalui halaman dan tindakan buka: senarai dan penolakan dibaca daripada senarai yang sama, jadi kedua-duanya diuji serentak
  - _Requirements: 3.5, 3.6_

- [x] 24. `RallyGame::setupFor` dan `StageCatalogue`
  - `StageCatalogue` membaca `stages.json` dan fail stage
  - Giliran stage dikocok dengan id challenge; tiada ulangan berturut
  - `floor_value` dan `limit_value` mengikut formula dalam design
  - Giliran waktu dan cuaca daripada `options`; gabungan dikunci dihormati
  - Ujian unit bagi setiap satu (`RallySetupTest`, dengan katalog rekaan 12 stage)
  - Katalog sebenar baru ada satu stage (`s01`), jadi setiap pusingan memainkan stage itu sehingga Fasa 9 menambah yang lain; peraturan "tiada ulangan berturut" dibuktikan pada katalog rekaan
  - "Dikunci" bermaksud satu waktu dan satu cuaca sahaja ditanda (D13 pada nilai lalai)
  - _Requirements: 13.5, 13.14_

- [x] 25. `ChallengeOpener` — buka, jeda, sambung, lanjut, tutup
  - Buka mencipta semua `game_rounds` dan `game_round_setups` dalam satu transaksi
  - Lanjut menambah pusingan di hujung, gandaan penuh sahaja
  - Tutup awal menamatkan pusingan semasa dan membuang yang belum bermula, dengan pengesahan bertulis
  - Semua di bawah `games.challenges.run`, disemak pada route dan dalam controller
  - `CatalogueController::update` enggan mematikan game yang digunakan oleh challenge `open` atau `paused`, menamakan challenge itu (R2.4, ditangguh dari tugas 19)
  - Challenge `open` yang diedit sebelum sesiapa bermain ditulis semula jadualnya (`ChallengeOpener::rebuild`)
  - Tutup setakat ini hanya membetulkan jadual. Menyusun kedudukan pusingan yang sudah tamat dan memberi mata ialah `RoundSettler`, tugas 44; `close` mesti memanggilnya apabila ia wujud
  - _Requirements: 3.6, 3.10, 3.11_

- [x] 26. Kunci medan selepas ada percubaan
  - Mula, panjang pusingan, percubaan, game dan jadual mata ditolak dengan sebab
  - Cut-off entri turut dikunci: ia menentukan `limit_value` setiap pusingan. Tamat dihalakan ke Extend
  - "Ada percubaan?" dijawab oleh `App\Support\Games\AttemptLedger`, yang buat masa ini sentiasa menjawab tiada kerana jadual percubaan belum wujud. Ujian menggantikannya; tugas 35 memberinya jawapan sebenar
  - _Requirements: 3.9_

- [x] 27. Halaman challenge: jadual pusingan dan pemantau
  - Setiap pusingan dengan waktu, setup, bilangan pemain, status selesai
  - Draf menunjukkan jadual yang AKAN ada ("Timetable Once Opened"); kiraan undur dikira daripada jam server
  - Bilangan pemain datang daripada `AttemptLedger::playersByRound`, kosong sehingga tugas 35
  - _Requirements: 4.9_

- [x] 28. Ujian feature: dua challenge `open` serentak kekal berasingan
  - Dua ujian dalam `ChallengeRunTest`: jadual dan had masing-masing, dan apa yang dibuat pada satu (lanjut, jeda, tutup) tidak menyentuh yang lain
  - _Requirements: 3.7_

---

## Fasa 4 — Pemain dan log masuk

- [x] 29. Migration `game_players`, `game_login_codes`, `game_enrolments`, dengan modelnya
  - `GamePlayer` melanjutkan `Authenticatable`
  - Satu migration (`2026_12_08_090000_create_game_player_tables`); tiada langkah baharu dalam DEPLOY.md selain `migrate --force`
  - Indeks kedua pada `game_login_codes` ialah `(issued_ip, sent_at)`, bukan `created_at`: had IP dikira daripada `sent_at`
  - _Requirements: 5.1_

- [x] 30. Guard `player` dan middleware `player`
  - Guard dan provider dalam `config/auth.php`; guard `web` tidak disentuh
  - `EnsureGamePlayer` menghantar tetamu ke `games.join` dengan destinasi diingat, dan mengeluarkan pemain yang dibanned
  - Ujian: tetamu pada route pemain dihantar ke `games.join`, bukan `admin.login`
  - Middleware juga menghantar pemain yang belum ada nama paparan ke `games.me` sebelum apa-apa lain, dan mengeluarkan pemain yang dianonimkan
  - `remember` 43,200 minit (30 hari) ditetapkan pada guard itu sendiri dalam `config/auth.php`
  - _Requirements: 5.9, 5.10_

- [x] 31. `PlayerLoginCodes`
  - `issue` dan `verify` mengikut design; tiga peraturan `CollectionVerifier`
  - Mailable `GameSignInCode` tanpa `ShouldQueue`; `MailSettings::apply()` sebelum hantar
  - Ujian feature: betul; salah; tamat tempoh; habis cubaan; had hantar semula bagi alamat; had bagi IP; penghantaran gagal membakar kod dan membenarkan cubaan semula
  - Booth pass tidak tertakluk kepada dua had penghantaran, dan tidak memulakan had 60 saat bagi e-mel pemain itu sendiri
  - Kod ada dalam tajuk e-mel, supaya boleh dibaca daripada notifikasi skrin kunci
  - _Requirements: 5.2, 5.3, 5.4, 5.5, 5.6_

- [x] 32. Halaman Join, Verify dan Me
  - Join: e-mel. Verify: kod. Me: nama paparan 3 hingga 20 aksara, unik
  - Masuk dengan cookie ingat 30 hari
  - `throttle` pada kedua-dua POST: limiter bernama `games-form` (20 seminit setiap pelayar, 600 seminit setiap rangkaian), bukan `throttle:5,1` setiap IP seperti dalam design asal, kerana seluruh venue berkongsi satu alamat IP
  - Verify dibuka tanpa alamat tertunda juga, meminta e-mel dan kod sekali gus: begitulah booth pass digunakan
  - Pemain yang dibanned hanya diberitahu selepas kod betul dimasukkan, supaya skrin pertama tidak mendedahkan status sesiapa
  - Log keluar hanya menamatkan guard `player`; sesi staf dalam pelayar yang sama tidak terusik
  - _Requirements: 5.7, 5.8_

- [x] 33. Enrol: peraturan, privasi, persetujuan pemasaran dan kod sertai
  - Kod sertai dibaca daripada pautan QR ke dalam sesi, dan disemak semasa enrol
  - Kotak pemasaran tidak bertanda secara lalai
  - `CampaignContact::SOURCE_GAME` baharu; `CampaignContact::absorb()` dipanggil hanya bila ditanda
  - Ujian: ditanda mencipta kenalan; tidak ditanda tidak mencipta dan tidak mematikan persetujuan sedia ada
  - Halaman challenge awam (`games.challenge`) dibina sekarang dalam bentuk ringkas kerana enrol perlukan tempat: status jam, peraturan dan borang sertai. Papan kedudukan mengisinya dalam tugas 50
  - Satu kotak wajib meliputi peraturan dan polisi privasi; kotak pemasaran berasingan, tidak bertanda, dan tidak dipapar kepada yang sudah bersetuju
  - Jika pautan QR tidak membawa kod, borang meminta kod sertai ditaip (ada pada poster booth). `?code=` dibuang daripada alamat sebaik disimpan dalam sesi
  - Halaman challenge admin kini memautkan alamat awam dan memaparkan pautan untuk QR
  - _Requirements: 3.12, 12.1, 12.2, 12.3, 12.4, 12.5_

- [x] 34. Skrin Players
  - Carian, halaman pemain, tukar nama, sembunyi, ban dan unban, anonim
  - Booth pass di bawah `games.players.pass`: kod dipapar sekali, `issued_by` direkod
  - Export di bawah `games.players.export`
  - Log aktiviti dan audit bagi setiap aksi
  - Ban, unban dan anonim di bawah `games.players.ban`; tukar nama dan sembunyi di bawah `games.players.update`
  - Kod booth pass dilukis terus dalam jawapan POST dan tidak pernah disimpan dalam sesi atau log; muat semula mengeluarkan kod baharu
  - Anonim memerlukan perkataan ANONYMISE ditaip; ia juga memadam kod log masuk dan alamat IP pemain itu. Kenalan kempen disimpan berasingan dan skrin mengingatkan staf tentangnya
  - "Setiap percubaan" pada halaman pemain diisi dalam tugas 35
  - _Requirements: 5.10, 5.11, 11.4, 11.6, 12.6_

---

## Fasa 5 — Percubaan dan keputusan

- [x] 35. Migration `game_attempts` dan `game_attempt_traces`, dengan modelnya
  - `datetime(3)` pada tiga lajur masa
  - Unique `(game_round_id, game_id, game_player_id, sequence)`
  - Beri `AttemptLedger::existFor` dan `playersByRound` jawapan sebenar (Fasa 3 meninggalkannya menjawab "tiada")
  - Model `GameAttempt` menyimpan tarikh dengan milisaat (`$dateFormat` dengan `.v`); perbandingan deadline dibuat dalam PHP, bukan dalam query, kerana tarikh yang diikat ke query ditulis hingga saat sahaja
  - Kunci asing `restrictOnDelete` pada challenge, pusingan, game dan pemain: pangkalan data sendiri menolak pembuangan apa-apa yang ada larian
  - `AttemptLedger` juga menjawab `usedBy`, `nextSequence`, `bestOf` dan `placeOf`
  - Halaman pemain dalam admin kini menyenaraikan larian mereka dengan sebab verdict; anonim memadam alamat IP dan user agent pada larian
  - _Requirements: 6.1_

- [x] 36. `AttemptGate`
  - Enam semakan mengikut susunan, setiap satu dengan mesej sendiri
  - Transaksi dengan `lockForUpdate` pada pemain
  - Ujian feature: percubaan keempat ditolak; dikira walaupun tidak finish; pusingan baharu mengisi semula; dua start serentak menghasilkan satu; ditolak bila dijeda, selepas cut-off, bila dibanned
  - Penolakan ialah `AttemptRefused` dengan `reason`, mesej dan `retryAt`; dilempar di luar transaksi supaya larian tamat tempoh yang baru ditanda `expired` tidak dibatalkan
  - Kekangan unique yang menangkap dua start serentak menjadi penolakan `busy`, bukan halaman ralat
  - `refusalFor()` bertanya soalan yang sama tanpa membelanjakan apa-apa, untuk butang Play pada halaman challenge
  - Ujian tambahan: dijeda disebut sebelum kehabisan percubaan; tiada apa yang pelayar hantar menambah percubaan; game yang dimatikan dalam katalog berhenti memberi larian
  - _Requirements: 6.2, 6.3, 6.4, 6.5, 6.6, 6.8_

- [x] 37. Endpoint start dan `RallyGame::clientPayload`
  - Jawapan membawa token, setup, data stage, had masa, split terbaik pemain, `server_now`
  - `games.attempts.start` di bawah `throttle:games-form`; menjawab 201, atau 409 dengan `refusal` (403 bagi yang dibanned)
  - Jawapan juga membawa `setup_key`, supaya klien tahu jika pusingan bertukar antara halaman dibuka dan Start ditekan
  - Middleware `player` menjawab JSON 401/403 kepada permintaan JSON
  - _Requirements: 6.7, 6.9_

- [x] 38. `ResultIntake` — semakan platform
  - Lima semakan dalam design
  - Endpoint finish dan abandon di luar kumpulan `web`; laluan ditambah pada `validateCsrfTokens(except:)`
  - Ujian feature: token dipakai dua kali; lebih panjang daripada jam server; di bawah lantai; lewat; tanpa cookie sesi masih diterima
  - Limiter `games-result` (12 seminit setiap token, 1,200 seminit setiap rangkaian) menggantikan `throttle:30,1` setiap IP
  - `expired` ialah status, bukan verdict; keputusan bukan nombor ditolak `malformed`; badan melebihi 300 KB ditolak 413
  - `Verdict` kini membawa senarai sebab; `VerdictReasons` menukarnya kepada ayat untuk staf
  - Jawapan kepada pemain membawa kedudukan, terbaik, baki percubaan dan `entries_open`; tidak pernah verdict atau sebab (diuji)
  - _Requirements: 7.1, 7.2, 7.3, 7.4, 7.5, 7.6_

- [x] 39. `trace.js` — rakaman jejak dalam klien
  - 10 Hz, integer, dengan `resets` dan `splits`
  - Sampel pada 0, 100, 200 ms dan seterusnya, kemudian satu sampel terakhir dicap dengan masa tamat
  - Bebas pelayar, jadi Node boleh merakam larian; ujian dalam `sim/trace.test.js` (`npm run test:sim`, 28 ujian)
  - _Requirements: 13.11_

- [x] 40. `TraceValidator` dan `RallyGame::verify`
  - Sembilan semakan dalam design
  - Ujian unit: satu jejak sah yang lulus, dan bagi setiap semakan satu jejak yang gagal kerananya sahaja
  - Fixture jejak dijana oleh `sim/` dalam Node dan dikomit ke `tests/Fixtures`
  - Semakan kembali-ke-jalan lebih ketat daripada design: pendaratan di garis tengah pada jarak yang dicatat, dan kereta mesti diam dua saat
  - Had lompatan kemajuan 40 m, dengan sebabnya dalam design; unjuran sama tepat dengan `Stage.project`
  - `npm run build:trace-fixtures` merakam `trace-s01-clean.json` dan `trace-s01-reset.json`; 32 ujian unit
  - _Requirements: 7.7, 7.9_

- [x] 41. Halaman main dan sambungan klien ke server
  - Layout skrin penuh `layouts/game.blade.php`; konfigurasi dalam `<script type="application/json">`
  - `shared/api.js`: start, finish, abandon; `shared/clock.js`: beza jam server
  - Semakan WebGL dan kadar bingkai sebelum start dipanggil
  - Selepas finish: kedudukan semasa dan baki percubaan
  - Mesej umum bila keputusan ditolak
  - `layouts/game.blade.php` dikongsi dengan Test Drive; tanpa blok konfigurasi klien memandu tanpa server
  - Semakan kadar bingkai dibuat pada adegan sebenar selama sesaat; di bawah 15 bingkai sesaat tiada percubaan dibelanjakan
  - Larian tertunda diingat dalam `sessionStorage`: muat semula di tengah larian menamatkannya dengan betul; `pagehide` menghantar `abandon` melalui `sendBeacon`
  - Keputusan yang gagal dihantar disimpan dalam tangan dengan butang Send Again; `finish` dicuba empat kali
  - Butang Play dan baki percubaan pada halaman challenge awam
  - `?auto=1` hanya berfungsi dalam mod challenge pada binaan pembangunan; binaan sebenar tidak mengandungi cabang itu
  - _Requirements: 6.9, 7.8, 13.13_

---

## Fasa 6 — Mata dan kedudukan

- [x] 42. Migration `game_round_results` dan modelnya
  - `2026_12_10_090000_create_game_round_results_table.php`; semua FK `restrictOnDelete`; `achieved_at` ialah `datetime(3)`
  - Unique `(round, game, player)` ialah jaring kedua di bawah penyelesaian serentak
  - _Requirements: 8.6_

- [x] 43. `PointsTable`
  - Ujian unit: tempat 1 memberi 25; tempat 11 memberi 0; mata penyertaan ditambah; jadual tersuai dihormati
  - Tiada nilai dalam kelas: jadual dan mata penyertaan dibaca dari challenge
  - _Requirements: 8.3, 8.8_

- [x] 44. `RoundSettler::settleDue`
  - Enam langkah dalam design
  - `ChallengeOpener::close` memanggil `settleEnded` (tanpa menunggu grace) untuk pusingan yang ditamatkan awal
  - Susunan kedudukan diputuskan di satu tempat sahaja, `RoundStandings`, yang dibaca oleh papan hidup dan oleh penyelesai
  - Ujian feature: dipanggil dua kali menghasilkan satu set; tiga pusingan tertunggak diselesaikan mengikut susunan; seri dipecahkan oleh `finished_at`; pemain dibanned dikeluarkan; pusingan terakhir menutup challenge
  - **Kesan pada Fasa 3:** challenge kini menutup dirinya 30 saat selepas pusingan terakhir tamat, jadi Extend mesti dibuat sebelum itu. Empat ujian lama dikemas kini
  - _Requirements: 4.3, 4.4, 4.6, 4.7, 4.8, 8.1, 8.2_

- [x] 45. Panggil `settleDue` dari empat tempat
  - `AttemptGate::start`, halaman challenge awam, skrin admin (senarai dan halaman Challenge, Leaderboard dan export)
  - Laluan pemain memanggil `settleDueQuietly`: kegagalan dilaporkan dan tidak menghalang permainan; skrin staf membiarkannya kelihatan
  - Semakan "ada yang matang?" sebagai satu query berindeks
  - Endpoint papan (`board.json`) dan skrin Winners belum wujud; kedua-duanya memanggilnya bila dibina (tugasan 49 dan 57)
  - _Requirements: 4.2, 4.6_

- [x] 46. `Leaderboard`
  - Papan pusingan hidup, papan pusingan beku, papan terkumpul dengan tiga peringkat susunan
  - `roundTotals` untuk challenge dengan lebih daripada satu game (jumlah mata merentas game dalam pusingan)
  - Ujian feature: jumlah dikira daripada `game_round_results`; pusingan semasa tidak masuk papan terkumpul
  - _Requirements: 8.4, 8.5, 8.6, 8.7_

- [x] 47. Skrin Leaderboard
  - Pemilih challenge sentiasa kelihatan; tab `Round · Cumulative`; penapis `flagged`
  - Export di bawah `games.leaderboard.export`, tanpa e-mel
  - Satu challenge sahaja yang sedang berjalan dipilih secara automatik (dengan id dalam alamat); dua atau lebih mesti dipilih
  - Butang Replay menunggu tugasan 58
  - Nama fail export bertarikh ikut jam pejabat (`display_timezone`), sama seperti masa di dalam fail
  - Notis `status` dan senarai ralat dipaparkan oleh `admin.partials.flash` dalam layout sahaja; paparan Games tidak mengulanginya (dibuang daripada semua paparan Games, bukan Leaderboard sahaja)
  - _Requirements: 7.9, 11.7_

- [x] 48. Void, restore dan `RoundSettler::resettle`
  - Di bawah `games.results.void`, dengan sebab; log audit
  - Pusingan yang sudah diselesaikan dikira semula; pusingan lain tidak disentuh
  - Ban dan unban di skrin Players memanggil `resettleFor` bagi pusingan yang sudah diselesaikan
  - Larian yang divoid kekal dikira sebagai percubaan yang telah digunakan
  - _Requirements: 7.11_

---

## Fasa 7 — Paparan awam

- [x] 49. Endpoint `board.json`
  - Di luar kumpulan `web`; cache lima saat setiap challenge; `Cache-Control: public, max-age=5`
  - Ujian: tiada cookie sesi ditetapkan; tiada e-mel, IP atau id pemain dalam jawapan; pemain `is_hidden` tiada
  - **Seperti yang dibina:** `PublicBoard` membina satu jawapan (kepala, kiraan detik, papan pusingan, terkumpul, tempat teratas pusingan lepas) yang dipakai oleh suapan, halaman challenge dan skrin besar
  - Papan dicache lima saat mengikut slug; `server_now` TIDAK dicache dan dibaca segar setiap jawapan, kerana kiraan detik setiap skrin ditetapkan olehnya
  - Route memakai `{slug}` biasa, bukan `{challenge:slug}`: binding akan mencari challenge sebelum cache sempat menjawab. Tiada throttle: pengehad menyimpan kiraannya dalam cache pangkalan data yang sama
  - Memanggil `settleDueQuietly` semasa cache kosong, jadi skrin yang ditinggalkan di booth menyelesaikan pusingan dan menutup challenge sendiri
  - Pemain tersembunyi dan dibanned tidak dihantar; yang lain mengekalkan tempat sebenar (papan dibaca 1, 3, 4). Pemain tanpa nama dipapar sebagai "Anonymous", bukan "Player 12" (itu id)
  - _Requirements: 10.4, 10.7, 10.10_

- [x] 50. Halaman challenge awam
  - Papan pusingan, papan terkumpul, pemenang pusingan lepas bertanda Provisional, kiraan detik atas jam server, butang Join
  - Tanya semula pada selang daripada tetapan
  - **Seperti yang dibina:** papan dilukis oleh `resources/js/games/board/main.js` daripada jawapan pertama yang ditulis ke dalam halaman sebagai JSON, kemudian daripada suapan. Blade hanya membekalkan `<template>`; setiap nama diletak sebagai teks
  - Halaman membina papannya sendiri (tidak daripada cache suapan), supaya pemain yang baru habis berlari nampak lariannya serta-merta
  - Jam: bacaan pelayan yang paling ke hadapan dipakai, kerana jawapan yang disimpan beberapa saat hanya boleh tiba lewat, tidak pernah awal
  - Baris pemain sendiri ditanda melalui nama paparan (unik), jadi suapan kekal sama untuk semua orang
  - Apabila pusingan bertukar, halaman menawarkan Refresh untuk bahagian di luar papan (baki larian, butang Play)
  - _Requirements: 10.3, 10.4, 10.5, 9.2_

- [x] 51. Hub `/games`
  - Setiap challenge `open` atau `paused` dalam tetingkap; challenge tamat selama bilangan hari dalam tetapan
  - **Seperti yang dibina:** menyenaraikan setiap challenge `open` atau `paused`, termasuk yang dibuka sebelum tetingkapnya bermula ("Starting soon"), dan yang ditutup dalam bilangan hari tetapan ("Recently finished")
  - Hub menyelesaikan pusingan yang matang sebelum menyenarai, jadi challenge yang tamat tanpa sesiapa melihat tidak tersangkut sebagai "being checked"
  - _Requirements: 10.1, 10.9_

- [x] 52. `PublicGames` dan pautan dalam header awam
  - Dimemoise setiap request; pautan hanya bila suis hidup dan ada sesuatu untuk ditunjuk
  - Menu desktop dan mudah alih dalam `components/header.blade.php`
  - Ujian: suis mati, tiada pautan; tiada challenge dan tiada pemenang, tiada pautan
  - **Seperti yang dibina:** pautan muncul apabila suis hidup DAN hub ada sesuatu untuk disenarai (challenge terbuka, atau yang baru tamat). Syarat "ada pemenang disahkan" ditambah bersama Hall of Fame (tugasan 59)
  - Suis mati: satu bacaan tetapan sahaja, tiada query ke jadual challenge
  - _Requirements: 1.3, 10.2_

- [x] 53. Skrin besar
  - Tanpa header dan footer; teks besar; kod QR dilukis dalam pelayar, membawa kod sertai
  - Pautan dan QR yang sama dipapar pada halaman challenge admin
  - **Seperti yang dibina:** `/games/{slug}/screen`, dokumen tersendiri, gelap, saiz teks mengikut lebar skrin, sepuluh baris setiap papan
  - QR dilukis oleh `resources/js/games/board/qr.js` (pakej npm `qrcode-generator`, MIT) sebagai SVG hitam atas putih dengan zon senyap empat modul
  - **Keputusan keselamatan:** QR hanya membawa kod sertai apabila skrin dibuka melalui pautan bertandatangan dari halaman challenge admin. Alamat skrin itu awam dan boleh diteka; tanpa tandatangan, QR membawa ke halaman challenge yang meminta kod. Tandatangan atas laluan sahaja (relatif), supaya tahan proksi yang menukar skema atau hos
  - Panel "Booth And Big Screen" pada halaman challenge admin memapar QR yang sama dan butang ke skrin
  - _Requirements: 10.6_

---

## Fasa 8 — Pemenang dan hadiah

- [x] 54. Migration `game_winners` dan modelnya
  - Unique `(game_challenge_id, round_sequence, place)`
  - **Seperti yang dibina:** `2026_12_11_090000_create_game_winners_table.php`. Selain lajur dalam design: `is_shown` (boolean, sama ada pemain boleh dinamakan di tempat awam semasa disahkan) dan `timestamps`
  - Migration yang sama menambah `overall_confirmed_at` dan `overall_confirmed_by` pada `game_challenges`, kerana "disahkan, dan tiada sesiapa layak" tidak ada baris untuk menyatakannya
  - `place` ialah tempat HADIAH, bukan tempat di papan: dengan satu hadiah seorang, kedua-duanya boleh berbeza. Tempat di papan disimpan dalam `figures.rank`
  - _Requirements: 9.3_

- [x] 55. `WinnerBook`
  - Provisional dikira; confirm menyalin; withdraw membuang; claim menanda
  - Peraturan satu hadiah pusingan seorang
  - Ujian feature: pemenang berulang dilangkau dan matanya tidak berubah; withdraw ditolak selepas claim; claim kedua ditolak; rekod beku tidak berubah selepas nama paparan ditukar
  - **Seperti yang dibina:** dengan satu hadiah seorang, pusingan MESTI disahkan mengikut susunan dan ditarik balik secara terbalik, kerana siapa yang dilangkau dalam pusingan 3 bergantung pada pemenang pusingan 1 dan 2. Tanpa peraturan itu, sebarang susunan
  - Pemenang provisional sesuatu pusingan mengambil kira pemenang provisional pusingan sebelumnya yang belum disahkan, supaya halaman awam menunjukkan keputusan yang sama seperti selepas disahkan mengikut susunan
  - Claim ialah satu `UPDATE … WHERE claimed_at IS NULL`: dua marshal menekan serentak, seorang sahaja berjaya; yang kedua diberitahu siapa dan bila
  - Pemain tersembunyi tetap menang (sembunyi ialah soal paparan); barisnya ditanda `is_shown = false` dan tidak dipapar di hall of fame atau papan awam
  - `PublicBoard` kini membaca pemenang pusingan lepas melalui `WinnerBook`: provisional dengan peraturan satu hadiah, dan rekod beku selepas disahkan
  - _Requirements: 9.3, 9.4, 9.6, 9.8, 9.9_

- [x] 56. Kunci void semasa pemenang disahkan
  - **Seperti yang dibina:** `ResultVoider` mengunci baris pusingan dan baris challenge, dan menolak void serta restore selagi pemenang pusingan itu ATAU pemenang keseluruhan challenge disahkan. Skrin Leaderboard menyembunyikan butang Void/Restore dan menerangkan sebabnya, dengan pautan ke Winners
  - Ban dan unban TIDAK dikunci: ia masih mengira semula pusingan, tetapi rekod beku tidak berubah (R9.9)
  - _Requirements: 9.7_

- [x] 57. Skrin Winners
  - Setiap pusingan dengan Confirm dan Withdraw di bawah `games.winners.confirm`; Claim di bawah `games.winners.claim`
  - Blok Overall terbuka hanya selepas `closed` dan semua pusingan diselesaikan
  - Tetapan tempat hadiah dan label pada borang challenge (sudah dibina dalam Fasa 3)
  - **Seperti yang dibina:** pemilih challenge yang sama seperti Leaderboard, kini satu partial (`partials/challenge-picker`) dan satu trait (`PicksChallenge`)
  - Withdraw memerlukan sebab bertulis, seperti void; setiap aksi ditulis ke log aktiviti dan audit
  - Pemain yang dilangkau dipaparkan dalam senarai provisional dengan sebabnya ("Already won round 1")
  - Tiada "undo claim". Claim yang tersilap mengunci Withdraw; jika ini berlaku di lapangan, ia perlu dibetulkan terus dalam pangkalan data
  - _Requirements: 9.1, 9.5, 9.6_

- [x] 58. Replay
  - Mod tayang dalam klien: kereta digerakkan sepanjang sampel, tanpa fizik
  - Butang pada skrin Leaderboard, di bawah `games.leaderboard.view`
  - **Seperti yang dibina:** `admin/games/results/{attempt}/replay` memapar klien game itu dengan `mode: replay`, stage pusingan dan rakaman. `playback.js` (tulen, diuji dalam Node) membaca rakaman; `replay.js` melukisnya
  - Lompatan "back on the road" dipaparkan sebagai lompatan, bukan gelongsor merentas rumput. Kelajuan dan sudut stereng dikira daripada jarak dan pusingan antara sampel, untuk gambar sahaja
  - Space atau ketik untuk jeda; 1, 2, 4 untuk kelajuan; R untuk mula semula
  - Larian yang divoid juga boleh ditayang (disenarai di bawah papan)
  - _Requirements: 7.10_

- [x] 59. Halaman `/games/hall-of-fame`
  - `game_winners` mengikut challenge; nama paparan beku sahaja
  - **Seperti yang dibina:** terbaharu dahulu, sepuluh challenge setiap halaman; Overall kemudian pemenang setiap pusingan
  - `PublicGames::hasHallOfFame()` melengkapkan syarat pautan header (tugasan 52): pautan Games kekal selagi ada pemenang yang disahkan, walaupun challenge-nya sudah tidak disenarai. Hub memaparkan kad ke hall of fame
  - _Requirements: 10.8_

---

## Fasa 9 — Rali penuh

- [x] 60. Sebelas stage lagi
  - Dua belas kesemuanya, campuran tarmac dan kerikil, setiap satu `par_ms` antara 60 dan 90 saat
  - Nama stage rekaan sendiri
  - Jana semula `stages.json`; komit hasilnya
  - **Seperti yang dibina:** s02–s12, enam tarmac dan enam kerikil, par 76.3–82.9 s. s01 tidak berubah (dibandingkan bait demi bait selepas jana semula). Builder menyemak selekoh, jarak jalan dengan dirinya, dan masa dalam setiap cuaca; logiknya dalam `tools/stage-lib.mjs`
  - Ujian Node baharu `sim/stages.test.js` menyemak katalog yang dikomit; ujian feature PHP kini menggunakan katalog satu-stage (s01) yang dibina daripada fail sebenar dalam `GamesTestCase`, kerana jejak ujian dipandu di atas s01
  - _Requirements: 13.4, 13.9, 13.14_

- [x] 61. Waktu: siang, senja, malam
  - Langit dan arah cahaya; lampu kereta; penanda selekoh memantul pada waktu malam
  - **Seperti yang dibina:** `view/conditions.js`; bintang pada malam cerah; lampu kereta pada senja (separuh kuat) dan malam
  - _Requirements: 13.5, 13.6_

- [x] 62. Cuaca: cerah, hujan, kabus, salji
  - Partikel, jarak kabus, warna jalan; pengganda cengkaman dalam `surface.js`
  - Ujian Node: jarak brek di salji lebih panjang daripada di kering
  - **Seperti yang dibina:** `fog` menggantikan `ice` dalam `surface.js` (klien sebelum ini tidak mengenali kabus). Ujian brek merangkumi tarmac dan kerikil. Ais pada sektor tertentu tidak dibina
  - _Requirements: 13.5, 13.6_

- [x] 63. Pemandangan daripada benih stage
  - Pokok, batu, penghadang, penonton, gerbang mula dan tamat — semua bentuk asas
  - **Seperti yang dibina:** pokok, semak, batu, tiang dan gerbang sudah ada sejak Fasa 2; ditambah bal jerami dan penonton. Penghadang ialah bal jerami, diletak di luar bahu jalan supaya kereta dikembalikan ke jalan sebelum sampai kepadanya
  - _Requirements: 13.9_

- [x] 64. Bunyi disintesis
  - Enjin mengikut kelajuan, tayar semasa menggelongsor, bip kiraan detik; suis senyap
  - **Seperti yang dibina:** `audio.js`, Web Audio; juga bunyi jalan dan hujan. Butang dan kekunci M; diingati dalam `localStorage`. Hanya dimulakan selepas pemain menekan sesuatu (syarat pelayar)
  - _Requirements: 13.9_

- [x] 65. Delta sektor berbanding larian terbaik pemain
  - Daripada split dalam jawapan start
  - **Seperti yang dibina:** sudah dibina dalam Fasa 5 (`hud.sector` dengan `best.splits` daripada jawapan start dan halaman); tiada perubahan dalam fasa ini
  - _Requirements: 13.2_

- [ ] 66. Tala pemanduan dan kawalan sentuh
  - Ulang ujian tugas 10 dengan dua belas stage dan semua gabungan cuaca
  - **Setakat ini:** pemandu automatik menamatkan kesemua 48 gabungan stage × cuaca di bawah had masa (dalam builder dan ujian Node); 11 daripada 12 gabungan waktu × cuaca diperiksa dalam pelayar, mendatar dan menegak (malam berhujan belum dilihat). Belum dibuat: ujian dengan orang sebenar pada telefon sebenar (seperti tugas 10), dan penalaan cengkaman/kawalan sentuh berdasarkan ujian itu
  - _Requirements: 13.7, 13.12_

---

## Fasa 10 — Raptai dan pelancaran

- [x] 67. Perenggan games dalam polisi privasi
  - Apa yang dikumpul, mengapa, berapa lama, dan cara meminta pemadaman
  - **Seperti yang dibina:** bahagian "Games at our booths" (`/privacy-policy#games`): apa yang dikumpul, mengapa, apa yang awam, pemasaran, berapa lama, dan cara meminta dibuang (anonimkan). Polisi cookie juga dikemas kini: cookie `remember_player_…` (30 hari) yang game tetapkan semasa log masuk, dan dua catatan dalam storan pelayar, belum pernah disebut. Tarikh berkuat kuasa dialih ke 7 December 2026
  - Kod log masuk kini dipadam selepas 30 hari (`PlayerLoginCodes::KEEP_DAYS`), dibersihkan setiap kali kod baharu dikeluarkan kerana tiada cron. Sebelum ini ia disimpan selama-lamanya
  - Ujian: `PrivacyNoticeTest` (angka dalam halaman dibaca daripada kod)
  - _Requirements: 12.7_

- [x] 68. Sapuan permission
  - Setiap route admin game ditolak untuk pengguna tanpa permissionnya, pada route dan dalam controller
  - `Game Marshal` boleh claim dan mengeluarkan booth pass, dan tidak boleh apa-apa yang lain
  - Sahkan tiada fail di bawah `app/Games`, `app/Support/Games`, `app/Services/Games` atau controller game merujuk model `Tournament…`
  - **Seperti yang dibina:** `PermissionSweepTest` berjalan atas route yang benar-benar didaftarkan (36 route `admin.games.*`), jadi route baharu tanpa permission akan gagal ujian. Satu temuan dibetulkan: `extend` mengesahkan borang sebelum menyemak permission dalam controller. Marshal boleh membaca skrin yang permissionnya ada, dan hanya boleh mengubah dua perkara: claim dan booth pass
  - _Requirements: 1.5, 11.2, 11.5_

- [ ] 69. Raptai beban pada hosting sebenar
  - Seratus klien menanya `board.json` setiap sepuluh saat selama sepuluh minit, serentak dengan tiga puluh larian
  - Rekod masa jawapan dan apa-apa ralat; laras selang tanya jika perlu
  - **Setakat ini:** alatnya siap: `npm run games:load -- --url https://<site>/games/<challenge>/board.json` (`resources/js/games/tools/load-rehearsal.mjs`). Dicuba secara tempatan sahaja (10 klien, satu minit, 300 permintaan, 0 gagal). Larian sebenar pada hosting, bersama tiga puluh larian oleh orang sebenar, belum dibuat
  - _Requirements: 10.4, 14.1_

- [ ] 70. Raptai penuh dengan challenge sebenar
  - Challenge dua jam dengan pusingan 30 minit, lima orang, telefon mereka sendiri
  - Sahkan: kod e-mel tiba dalam masa yang boleh diterima; booth pass berfungsi; pusingan bertukar tanpa sesiapa menekan apa-apa; pemenang pusingan muncul; confirm dan claim; pemenang keseluruhan selepas tutup
  - **Belum dibuat:** memerlukan orang sebenar dan hosting sebenar. Senarai semaknya juga ada dalam `DEPLOY.md`
  - _Requirements: 4.2, 4.6, 5.3, 9.2_

- [x] 71. Bina, komit dan kemas kini `DEPLOY.md`
  - `npm run build`; komit `public/build`
  - `DEPLOY.md`: migration baharu, seeder permission, dan pengesahan bahawa modul ini tidak menambah baris cron
  - **Siap:** `DEPLOY.md` mempunyai bahagian "Games module" (enam migration, dua seeder, fail yang mesti ikut dihantar, tiada cron, dan semakan sebelum suis dihidupkan). `npm run build` dijalankan, folder kerja diselaraskan ke `smartcreative-production` dengan `sync-to-production.ps1`, dan dikomit sebagai `035ae77` lalu di-push ke `main` dan `feature/grouping-registration-radio`. Migration dan seeder di server dijalankan oleh pemilik
  - _Requirements: 14.1, 14.3, 14.5_

- [ ] 72. Hidupkan suis induk di produksi
  - Selepas tugas 67 hingga 71 lulus, dan bukan sebelumnya
  - **Belum:** keputusan dan tindakan staf, selepas tugas 69 dan 70
  - _Requirements: 1.2, 12.7_

- Changed after user testing: a challenge that has been opened can now be
  deleted, with every run, replay, result and winner on it. Before, only a
  draft could be. It needs `games.challenges.delete` and the challenge's
  address typed on its page; the audit log keeps what was deleted. Players
  themselves are kept.

- Changed after user testing: a player can now be deleted outright from their
  page, with their runs, replays, results, prize records and sign-in codes.
  Before, a player could only be banned or anonymised. It uses
  `games.players.ban`, wants DELETE typed, and works out again the settled
  rounds the player was ranked in.
