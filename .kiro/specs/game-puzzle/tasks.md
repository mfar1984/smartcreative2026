# Tasks — Game Puzzle

Lima fasa. Setiap satu boleh dijalankan dan diuji sendiri, dan setiap satu bergantung hanya pada fasa sebelumnya. Belum ada apa-apa yang dibina.

Fasa 1 ialah prototaip dalam pelayar sahaja, dan ia didahulukan dengan sengaja, atas sebab yang sama rali bermula dengan prototaip pemanduan. Semua yang lain ialah kerja Laravel yang biasa di atas platform yang sudah ada. Satu-satunya perkara yang belum pasti ialah sama ada menyeret kepingan dengan jari terasa selesa di telefon. Kalau tidak, lebih baik tahu sebelum perpustakaan gambar dan penyemak dibina di sekelilingnya.

Rujukan `R` ialah requirement dalam dokumen ini; "SG" ialah `game-system`.

---

## Fasa 1 — Prototaip dalam pelayar

Satu halaman, satu gambar contoh, tiada server. Tujuannya menjawab satu soalan: selesakah ia di telefon.

- [x] 1. Entri Vite dan halaman pembangunan
  - Tambah `resources/js/games/puzzle/main.js` pada `input` dalam `vite.config.js`
  - Halaman `dev/index.html` dan konfigurasi `dev:puzzle` yang tidak menulis `public/hot`, mengikut pola `dev:rally`
  - Sahkan bundle puzzle tidak memuatkan `three`, dan `app.js` serta bundle rali tidak membesar
  - _Requirements: 1.2, 7.1_

- [x] 2. `core/rng.js`, `core/grid.js`, `core/shuffle.js`
  - Penjana berbenih; sel, pusat tempat yang betul, jarak kunci 35% lebar sel; susunan dulang daripada benih
  - Ujian `node --test`: benih sama memberi hasil sama; setiap kepingan ada tepat satu sel
  - _Requirements: 4.1, 4.4, 9.1_

- [x] 3. `core/cut.js` — tepi berkunci
  - Arah dan variasi tonjolan daripada benih; laluan satu kepingan sebagai arahan `M` / `L` / `C` dalam unit sel
  - Ujian: setiap tepi dalaman muncul tepat dua kali dengan arah bertentangan; tepi sempadan lurus
  - _Requirements: 4.1, 4.2, 9.1_

- [x] 4. `core/board.js` dan `core/trace.js`
  - Keadaan: kedudukan setiap kepingan dalam unit papan, terkunci atau tidak; angkat, lepas, kunci, tamat
  - Rakaman `[kepingan, angkat, lepas, jarak, sampel, terkunci]`, had 3,000 baris
  - Ujian: kunci dalam jarak; tidak kunci di luar; yang terkunci tidak boleh diangkat; larian tamat pada kunci terakhir
  - _Requirements: 4.5, 4.6, 4.7, 4.11, 5.1, 9.1_

- [x] 5. `view/` — susun atur, kepingan, bingkai
  - `sample.js`: gambar contoh dilukis oleh kod
  - `pieces.js`: setiap kepingan dilukis sekali ke kanvas luar skrin
  - `layout.js`: papan dan dulang, menegak dan melintang; putaran tidak menghilangkan kemajuan
  - `render.js`: panduan (`faint`, `outline`, `none`), kepingan terkunci di bawah, kepingan diseret di atas
  - _Requirements: 4.9, 4.14, 7.3_

- [x] 6. `view/input.js` — seretan
  - Pointer Events, satu penunjuk aktif, `touch-action: none`, tiada gulungan atau zum halaman
  - Kepingan dilukis di atas jari semasa sentuhan; dulang bergulung apabila diseret di ruang kosongnya
  - _Requirements: 4.5, 4.8, 4.15_

- [x] 7. HUD, kiraan detik dan tamat
  - Gambar penuh sepanjang kiraan tiga saat; jam, kepingan terkunci / jumlah, had masa
  - Panel tamat (masa); panel masa habis; Give Up
  - Amaran sebelum mula apabila sel di papan < 44 piksel
  - Query Test Drive: `?pieces=&guide=&picture=` (nama fail berpola hash sahaja)
  - _Requirements: 4.3, 4.10, 4.11, 4.12, 6.1, 7.4_

- [ ] 8. **Titik semak — pengguna menguji di telefon**
  - 20 dan 40 kepingan di telefon, 100 di tablet atau komputer; menegak dan melintang
  - Soalan: selesakah seretan? Jarak kunci terlalu longgar atau ketat? Dulang mudah dipakai?
  - Fasa 2 tidak bermula sehingga ini dijawab
  - _Requirements: 4.14, 4.15, 7.3_

---

## Fasa 2 — Perpustakaan gambar

- [x] 9. Migration dan model `GamePuzzlePicture`
  - Jadual `game_puzzle_pictures` seperti dalam design
  - Skop `available()` (tidak ditarik balik); `usedBy()` membaca `options` challenge dalam PHP
  - _Requirements: 2.1, 2.7_

- [x] 10. `PictureStore`
  - Sahkan jenis sebenar dan saiz; buka dengan GD; betulkan orientasi; kod semula tanpa metadata
  - Sisi pendek ≥ 800; kecilkan kepada sisi panjang ≤ 1,600; WebP ≤ 500 KB; lakaran kecil 320
  - Nama fail daripada hash kandungan; jatuh kepada JPEG jika WebP tiada
  - _Requirements: 2.2, 2.3, 2.4, 2.5, 7.2_

- [x] 11. `PictureFlatness`
  - Sisihan piawai kecerahan setiap sel bagi setiap bilangan yang ditawarkan; simpan `flat_from`
  - _Requirements: 2.6_

- [x] 12. Permission, sidebar dan route
  - `games.pictures.view`, `games.pictures.manage` dalam `RolesAndPermissionsSeeder`; Game Marshal tidak mendapatnya
  - Item **Puzzle Pictures** dalam kumpulan Games; route `admin.games.pictures.*` dengan middleware permission
  - _Requirements: 2.10_

- [x] 13. `PuzzlePictureController` dan skrin
  - Senarai dengan lakaran kecil, ukuran, amaran rata, challenge yang memakai
  - Muat naik dengan kotak pengesahan hak; Rename; Retire / Restore; Delete (dihalang apabila dipakai, dengan nama challenge)
  - Try: buka Test Drive dengan gambar itu
  - `need()` dalam setiap tindakan
  - _Requirements: 2.1, 2.7, 2.8, 2.9, 2.10, 6.2_

- [x] 14. Ujian Fasa 2
  - `Storage::fake('public')`: jenis ditolak, fail bukan gambar ditolak, terlalu kecil ditolak, pengecilan, hash stabil
  - Amaran rata pada gambar sewarna, tiada amaran pada gambar berbutir
  - Padam berbanding tarik balik; permission pada setiap route
  - _Requirements: 9.3, 9.5_

---

## Fasa 3 — Game di server

- [x] 15. Sentuhan pada platform
  - `entry_cutoff_seconds`: `max:900` → `max:1800`, dengan mesej dan ujian sedia ada dikemas kini
  - Antara muka `App\Games\ChecksReadiness`; `ChallengeReadiness` memanggilnya bagi game yang melaksanakannya
  - Ujian: game tanpa antara muka itu (rali) tidak terjejas
  - _Requirements: 3.8_ · _K7_

- [x] 16. `PuzzleGrid`
  - Grid daripada bilangan dan nisbah; `floorMs`, `limitMs`, `wantedMs`
  - Ujian unit: jadual grid dalam design
  - _Requirements: 3.4, 3.7_

- [x] 17. `PuzzleGame` — katalog, pilihan dan setup
  - `config/games.php`; `GameCatalogueSeeder` dengan `is_active = false`
  - `optionFields()`: Pictures, Pieces, Guide
  - `setupFor()`: gambar bergilir tanpa ulangan berturut, grid, benih, label, lantai, had
  - `clientPayload()`, `formatResult()`
  - `readinessProblems()`: cut-off terlalu pendek; gambar sudah dipadam
  - Ujian unit: tulen, bergilir, label, snapshot `path` dan ukuran
  - _Requirements: 1.1, 1.2, 1.3, 1.4, 3.1, 3.2, 3.3, 3.5, 3.6, 3.7, 3.8, 3.9_

- [x] 18. Fixture rakaman
  - `tools/build-trace-fixtures.mjs`: pemain automatik berentak manusia menjalankan `core/`; simpan rakaman sah
  - _Requirements: 9.2_

- [x] 19. `PuzzleTraceValidator`
  - Enam penolakan, tiga tanda sendiri, dan `near_floor` / `clock_gap` daripada tetapan Fair Play
  - Ayat dalam `VerdictReasons`
  - Ujian unit: fixture sah diterima; satu rakaman bagi setiap sebab
  - _Requirements: 5.2, 5.3, 5.4, 5.5, 9.2_

---

## Fasa 4 — Sambung klien ke server

- [ ] 20. Mod dalam talian
  - _Status 7 Dis 2026: kod ditulis (`main.js`); laluan server lulus ujian PHP. Belum diuji dalam pelayar dengan challenge sebenar._
  - Baca `#game-config`; minta larian dan hantar keputusan melalui `shared/api.js`
  - Muat gambar daripada payload, dengan cuba semula yang tidak meminta larian baharu
  - Panel tamat: masa, kedudukan, baki percubaan, kembali ke challenge; mesej "tidak dapat disahkan" tanpa sebab
  - _Requirements: 4.13, 4.17, 5.5, 5.6_

- [ ] 21. Mod replay
  - _Status 7 Dis 2026: kod ditulis (`replay.js`); halaman replay dibuka dalam ujian PHP. Main semula belum ditonton dalam pelayar._
  - Main semula rakaman dengan main, jeda dan kelajuan; tiada input
  - Papan admin memaparkan Replay untuk larian puzzle tanpa perubahan pada controller
  - _Requirements: 6.3, 6.4_

- [ ] 22. Bunyi
  - _Status 7 Dis 2026: kod ditulis (`audio.js`). Belum didengar pada telefon._
  - Disintesis: angkat, kunci, tamat; butang dan kekunci senyap; pilihan disimpan sebagai `puzzle-sound`
  - _Requirements: 4.6, 4.16_

- [x] 23. Ujian hujung ke hujung
  - Challenge dengan puzzle dibuka; larian diminta; fixture dihantar; keputusan di papan; rakaman tersimpan
  - Challenge dengan rali dan puzzle bersama: kedua-duanya ada papan sendiri
  - Halaman awam tidak membawa alamat gambar sebelum larian dimulakan
  - _Requirements: 1.5, 5.6, 7.6, 9.4_

---

## Fasa 5 — Raptai dan pelancaran

- [x] 24. Polisi dan dokumen
  - Semak polisi kuki merangkumi `puzzle-sound`; polisi privasi tidak perlu berubah
  - `DEPLOY.md`: migration baharu, seeder permission dan katalog, GD dengan WebP, `storage:link`, had muat naik PHP
  - _Requirements: 8.1, 8.2_

- [x] 25. Suite penuh dan bina
  - _Status 7 Dis 2026: `npm run test:sim` 54 lulus; `npm run build` berjaya; suite PHP penuh 2302 lulus. Dua ujian luar modul games (CouponLegibleCodeTest, MaintenancePageTest) gagal semasa `npm run dev` pengguna sedang berjalan (fail `public/hot` wujud); belum diulang tanpa pelayan dev._
  - PHPUnit penuh, `npm run test:sim` (termasuk ujian puzzle), `npm run build`
  - Sync ke `smartcreative-production`; komit apabila pengguna meminta
  - _Requirements: 9.1, 9.2, 9.3, 9.4, 9.5_

- [ ] 26. **Raptai dengan orang sebenar** (pengguna)
  - Sepuluh orang, telefon sendiri, satu poster sebenar, 20 dan 40 kepingan
  - Kumpul rakaman; tala pemalar `puzzle_pace`, `puzzle_regular` dan jarak kunci daripada data itu
  - Sahkan tiada larian jujur yang ditolak
  - _Requirements: 5.2, 5.4_

- [ ] 27. Hidupkan game dalam katalog (pengguna)
  - Selepas 24 hingga 26: tanda **Active** pada Smart Puzzle di skrin Catalogue
  - _Requirements: 1.4_

- The time limit was loosened. The limit does not decide who wins (the quickest
  time does); it only makes every run end before its round. A run is now given
  as long as the challenge allows (entry cut-off less 20 seconds), with no cap
  per piece. On save the cut-off is raised to 20 seconds a piece plus 20, never
  beyond half a round or 1800 seconds, and never below what the puzzle needs
  (6 seconds a piece plus 20). A challenge that already has runs keeps its
  cut-off.
