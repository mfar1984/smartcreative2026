# Requirements — Sistem Games

## Pengenalan

Modul ini meletakkan game yang boleh dimainkan dalam pelayar di laman SmartCreative, supaya pengunjung sesuatu acara tidak sekadar lalu di hadapan booth. Mereka imbas kod QR, masuk dengan e-mel, bermain, dan nama mereka naik di papan kedudukan. Hadiah diberi mengikut pusingan (contohnya setiap jam) atau mengikut mata terkumpul sepanjang acara.

Tiga perkara daripada pengguna membentuk keseluruhan dokumen ini:

1. **Modul ini berdiri sendiri.** Ia ada kumpulan sidebar sendiri dan arah sendiri. Ia tidak bergantung pada Tournament, dan Tournament tidak bergantung padanya.
2. **Lebih daripada satu game akan ditambah kemudian.** Game pertama ialah game rali. Menambah game kedua tidak boleh memerlukan perubahan pada log masuk, pusingan, mata atau papan kedudukan.
3. **Laman awam memaparkan data game hanya apabila ia dihidupkan.** Bila dimatikan, tiada apa-apa tentang game kelihatan kepada pelawat.

Perkataan yang dipakai dalam dokumen ini:

| Perkataan | Maksud |
|-----------|--------|
| **Game** | Satu permainan dalam katalog, contohnya game rali. |
| **Challenge** | Satu pengaktifan game untuk satu tempoh, biasanya satu acara. Ia menetapkan bila dibuka, panjang pusingan, bilangan percubaan dan cara hadiah diberi. |
| **Pusingan** | Satu potongan masa dalam challenge, contohnya satu jam. Setiap pusingan ada papan kedudukan sendiri. |
| **Percubaan** | Satu kali bermain. Bilangannya terhad bagi setiap pusingan. |
| **Pemain** | Orang awam yang masuk dengan e-mel. Bukan `users` (staf admin), dan bukan peserta kejohanan. |

### Di luar skop dokumen ini

- Perlumbaan serentak antara pemain (multiplayer masa nyata). Setiap pemain berlumba melawan masa.
- Pas berbayar, pembelian dalam game, atau apa-apa bayaran.
- Membuka kereta mengikut kemajuan, dan kustomisasi kereta.
- Pasukan pemain.
- Aplikasi telefon. Game berjalan dalam pelayar sahaja.

### Game pertama mestilah karya asal

Game rali dalam dokumen ini mengambil **mekanik** yang biasa bagi genre itu: lumba melawan masa, percubaan terhad, stage yang bertukar, papan kedudukan. Nama, kereta, stage, rupa, bunyi dan logonya mesti dibuat sendiri. Tiada aset, nama, susun atur stage atau jenama daripada mana-mana game sedia ada boleh digunakan. Ini ditulis sebagai Requirement 13.9, bukan sekadar nota.

---

## Keputusan yang masih menunggu pengguna

Lima belas perkara ini belum dijawab. Setiap satu ada **cadangan lalai** yang saya akan guna kalau tiada bantahan, dan setiap satu ditandakan dalam requirement yang berkenaan.

| # | Soalan | Cadangan lalai |
|---|--------|----------------|
| D1 | "Reset setiap jam" bermaksud markah dipadam? | Tidak. Pusingan baharu bermula dengan papan kosong dan percubaan diisi semula, tetapi keputusan pusingan lama kekal sebagai rekod. |
| D2 | Panjang pusingan? | Ditetapkan pada setiap challenge, 15 hingga 240 minit. Lalai 60. |
| D3 | Hadiah ikut pusingan atau ikut mata terkumpul? | Kedua-duanya disokong serentak; challenge memilih `round`, `cumulative` atau `both`. Lalai `both`. |
| D4 | Bagaimana masa rali menjadi "markah terkumpul"? | Kedudukan dalam pusingan ditukar kepada mata: 25, 18, 15, 12, 10, 8, 6, 4, 2, 1 untuk tempat 1 hingga 10, dan 1 mata penyertaan bagi sesiapa yang menamatkan sekurang-kurangnya satu percubaan. Jadual ini boleh diubah pada setiap challenge. |
| D5 | Log masuk e-mel dengan apa? | Kod enam digit dihantar ke e-mel, tanpa kata laluan. Dihantar terus, bukan melalui queue. |
| D6 | Apa jadi kalau e-mel lambat sampai di venue? | Staf booth boleh mengeluarkan kod masuk dari skrin Players untuk e-mel yang pemain sebutkan ("booth pass"). |
| D7 | Bolehkah orang di luar acara bermain? | Challenge boleh menetapkan kod sertai yang dibawa oleh pautan QR di booth. Lalai: dihidupkan. |
| D8 | Keputusan pusingan terbit automatik? | Papan pusingan dibekukan dan dipaparkan automatik sebaik pusingan tamat, bertanda *Provisional*. Pemenang hadiah hanya rasmi selepas staf menekan Confirm. |
| D9 | Bolehkah seorang menang hadiah pusingan berkali-kali? | Tidak, secara lalai. Hadiah pusingan turun kepada pemain seterusnya; mata tetap dikira seperti biasa. Boleh dimatikan pada challenge. |
| D10 | Hall of Fame game bercampur dengan Hall of Fame kejohanan? | Tidak. `/hall-of-fame` kekal untuk juara kejohanan. Game mendapat `/games/hall-of-fame` sendiri. |
| D11 | Nama game pertama? | Nama kerja **Smart Rally**. Tukar sebelum pelancaran jika mahu; ia satu nilai dalam katalog. |
| D12 | Stage dijana semasa bermain atau disediakan awal? | Katalog 12 stage yang disediakan awal, bergilir setiap pusingan. Server perlu tahu panjang stage untuk menyemak keputusan, dan itu mustahil jika stage hanya wujud dalam pelayar. |
| D13 | Waktu dan cuaca ditetapkan oleh siapa? | Bergilir automatik setiap pusingan daripada set yang dipilih pada challenge. Staf boleh mengunci satu gabungan. |
| D14 | Role khas untuk staf booth? | Ya, role terseed **Game Marshal**: lihat papan, sahkan tuntutan hadiah, keluarkan booth pass. Tiada akses mengubah challenge. |
| D15 | Telefon menegak, melintang, atau ikut putaran? | Ikut putaran peranti. Kedua-dua orientasi disokong sepenuhnya dan game tidak memaksa mana-mana satu, kerana telefon yang putarannya dikunci tidak boleh mematuhi arahan "pusingkan telefon". |

---

## Requirement 1 — Modul berdiri sendiri dengan suis induk

**User story:** Sebagai pentadbir, saya mahu modul game ada sidebar dan suis sendiri, supaya saya boleh menghidupkannya untuk satu acara tanpa menyentuh modul lain.

### Acceptance Criteria

1. THE system SHALL present the module as its own sidebar group named `Games`, separate from `Tournament` and `Event`.
2. THE system SHALL hold one master switch for the module, and SHALL default it to off.
3. WHILE the master switch is off, THE system SHALL answer every public game address with 404 and SHALL NOT show any game link, leaderboard or winner anywhere on the public website.
4. WHILE the master switch is off, THE system SHALL still allow staff to open every admin screen of the module, so a challenge can be prepared before it is switched on.
5. THE system SHALL NOT read or write any tournament table from this module, and SHALL NOT require a tournament to exist.
6. IF the module's tables are empty, THEN THE rest of the admin and the public website SHALL behave exactly as they did before the module was installed.

---

## Requirement 2 — Katalog game

**User story:** Sebagai pentadbir, saya mahu menambah game lain kemudian, supaya modul ini tidak terhad kepada game rali.

### Acceptance Criteria

1. THE system SHALL keep a catalogue of games, each with a unique slug, a name, a description, an active flag and a result kind of `time_asc` (lower wins) or `score_desc` (higher wins).
2. THE system SHALL seed the catalogue with one game, the rally game. *(D11)*
3. WHEN a new game is added, THE system SHALL require only the game's own client code, one definition class and one catalogue row, and SHALL NOT require any change to sign-in, challenges, rounds, attempts, points, leaderboards or winners.
4. THE system SHALL allow a game to be deactivated in the catalogue, and SHALL refuse to deactivate a game that an open challenge is using, naming that challenge.
5. THE system SHALL NOT contain a condition on a particular game's slug anywhere outside that game's own definition class and client code.
6. THE system SHALL let staff with the right permission play any game from the admin without the run being recorded on any leaderboard.

---

## Requirement 3 — Challenge

**User story:** Sebagai penganjur, saya mahu menetapkan bila game dibuka, berapa lama satu pusingan dan berapa kali orang boleh mencuba, supaya setiap acara boleh dijalankan dengan caranya sendiri.

### Acceptance Criteria

1. THE system SHALL allow a challenge to be created with a name, a public slug, an optional event, a start, an end, a round length in minutes, a number of attempts per round, one or more games from the catalogue, a prize mode of `round`, `cumulative` or `both`, a points table and a rules text. *(D3)*
2. THE system SHALL accept a round length between 15 and 240 minutes and an attempt count between 1 and 20. *(D2)*
3. IF the time between start and end is not a whole number of rounds, THEN THE system SHALL refuse to save and SHALL say how long the last round would be.
4. THE system SHALL give a challenge one of the statuses `draft`, `open`, `paused` or `closed`, and SHALL set a new challenge to `draft`.
5. THE system SHALL show, on the challenge screen, a checklist of what still prevents opening, in plain words. The checklist SHALL cover at least: the master switch, outgoing e-mail being configured, at least one active game chosen, the window being in the future or current, and a rules text being present.
6. THE system SHALL NOT allow a challenge to move to `open` while any checklist item is unmet.
7. THE system SHALL allow any number of challenges to be `open` at the same time, and SHALL keep their rounds, attempts, results and winners entirely separate.
8. THE system SHALL copy the module's default settings into the challenge when it is created, so a later change to the defaults does not alter a challenge already under way.
9. WHILE a challenge has recorded attempts, THE system SHALL refuse changes to its start, round length, attempts per round, games and points table, and SHALL say why.
10. WHILE a challenge is `open`, THE system SHALL allow its end to be moved later by a whole number of rounds.
11. WHEN a challenge is `paused`, THE system SHALL refuse new attempts and SHALL let attempts already started finish. The round clock SHALL keep running.
12. THE system SHALL allow an optional join code on a challenge. WHERE a join code is set, THE system SHALL refuse attempts from a player who has not presented it. *(D7)*

---

## Requirement 4 — Pusingan

**User story:** Sebagai penganjur, saya mahu papan kedudukan bermula semula setiap jam, supaya orang yang datang lewat masih ada peluang menang.

### Acceptance Criteria

1. THE system SHALL divide a challenge's window into consecutive rounds of the configured length, counted from the challenge's start.
2. THE system SHALL decide which round is current from the server clock alone, and SHALL NOT depend on a scheduled task, a queue worker or any process other than an ordinary web request.
3. WHEN a round ends, THE system SHALL start the next round with an empty leaderboard and a full allowance of attempts for every player.
4. THE system SHALL NOT delete or overwrite the attempts, results or points of a round that has ended. *(D1)*
5. THE system SHALL close entries for a round a configured number of seconds before the round ends, so that every run started in a round can finish inside it. The default SHALL be 180 seconds, and THE system SHALL refuse a value under 60.
6. THE system SHALL settle a round, meaning rank its results and award its points, the first time any request touches the challenge after the round has ended.
7. THE system SHALL make settling safe to trigger twice at the same moment: two simultaneous requests SHALL produce one set of results.
8. WHEN several rounds have ended without being settled, THE system SHALL settle all of them in order.
9. THE system SHALL show every round of a challenge to staff, with its number, its times, how many players took part and whether it has been settled.

---

## Requirement 5 — Pemain dan log masuk dengan e-mel

**User story:** Sebagai pengunjung acara, saya mahu masuk dengan e-mel sahaja, supaya saya boleh mula bermain dalam masa kurang seminit.

### Acceptance Criteria

1. THE system SHALL identify a player by e-mail address, compared without regard to letter case, and SHALL keep players in their own table, separate from `users`.
2. WHEN a visitor gives an e-mail address, THE system SHALL send a six-digit code to it and SHALL sign the visitor in when the code is entered correctly. *(D5)*
3. THE system SHALL send the code inside the request that asked for it, and SHALL NOT place it on the queue.
4. THE system SHALL store only a hash of the code, SHALL expire it after a configured number of minutes, SHALL spend it on success, and SHALL spend it after a configured number of wrong entries.
5. THE system SHALL limit how often a code may be sent to one address and from one IP address, and SHALL say when another may be requested.
6. IF outgoing e-mail fails, THEN THE system SHALL tell the visitor the code could not be sent, and SHALL NOT leave a code that blocks an immediate retry.
7. WHEN a player signs in for the first time, THE system SHALL ask for a display name of 3 to 20 characters, and SHALL refuse a name already taken.
8. THE system SHALL keep a player signed in on the same device for 30 days, so returning for the next round does not need another code.
9. THE system SHALL NOT send a visitor who is not signed in as a player to the admin sign-in screen.
10. THE system SHALL allow staff to ban a player with a reason. WHILE banned, the player SHALL NOT start attempts and SHALL NOT appear on any public board.
11. WHERE the staff member holds the permission for it, THE system SHALL allow a sign-in code to be issued from the Players screen for an address the player states, shown once on the staff screen. *(D6)*

---

## Requirement 6 — Percubaan

**User story:** Sebagai penganjur, saya mahu setiap orang hanya boleh mencuba tiga kali dalam satu pusingan, supaya papan kedudukan tidak dikuasai oleh orang yang bermain tanpa henti.

### Acceptance Criteria

1. THE system SHALL count attempts per player, per round and per game.
2. THE system SHALL refuse to start an attempt when the player has used the allowance for the current round, and SHALL say when the next round begins.
3. THE system SHALL spend an attempt at the moment it starts, not at the moment it finishes.
4. WHEN a player restarts, quits, closes the page or loses connection during a run, THE attempt SHALL remain spent.
5. THE system SHALL refuse to start an attempt when the challenge is not `open`, when the window has not started or has ended, when entries for the round have closed, or when the player is banned, and SHALL state which of these applies.
6. THE system SHALL decide every one of these conditions on the server. Nothing the browser sends SHALL be able to add an attempt.
7. WHEN an attempt starts, THE system SHALL return a single-use token, the stage and conditions for the round, the time limit, and the player's own best result in the round.
8. THE system SHALL NOT allow two attempts of the same player to be running at once.
9. THE system SHALL show the player how many attempts remain before each run and after each run.

---

## Requirement 7 — Keputusan dan pengesahan

**User story:** Sebagai penganjur, saya mahu masa yang dihantar disemak oleh server, supaya papan kedudukan yang menentukan hadiah tidak boleh ditipu dengan mudah.

### Acceptance Criteria

1. WHEN a run finishes, THE client SHALL send the attempt's token, the result, the sector splits and a trace of the run.
2. THE system SHALL accept a result for a token once only.
3. THE system SHALL accept a finish by the token alone, so a browser session that expired during the run does not lose the result.
4. THE system SHALL reject a result whose reported time is longer than the time the server measured between start and finish, allowing a small configured tolerance.
5. THE system SHALL reject a result faster than the shortest time physically possible for the stage, which THE system SHALL derive from the stage's length and the game's top speed.
6. THE system SHALL reject a result that arrives after the round has ended plus a short network grace.
7. THE system SHALL hand the trace to the game's own definition for checking, and SHALL record its verdict as `accepted`, `flagged` or `rejected` with the reasons.
8. WHERE a result is `rejected`, THE system SHALL exclude it from every board, SHALL keep the attempt spent, and SHALL tell the player only that the run could not be verified.
9. WHERE a result is `flagged`, THE system SHALL count it and SHALL mark it for staff on the Leaderboard screen.
10. THE system SHALL keep the trace of every finished attempt so staff can watch the run again.
11. THE system SHALL allow staff to void a result and to restore a voided result, each with a reason, and SHALL recalculate the affected round.

---

## Requirement 8 — Mata dan kedudukan

**User story:** Sebagai penganjur, saya mahu markah terkumpul merentas semua pusingan dan semua game, supaya ada pemenang keseluruhan pada penghujung acara.

### Acceptance Criteria

1. THE system SHALL rank each game in each round by every player's best accepted result in that round.
2. WHERE two players have the same best result, THE system SHALL rank the one who achieved it first above the other.
3. WHEN a round is settled, THE system SHALL award points by rank from the challenge's points table, plus the participation points to every player with at least one accepted result. *(D4)*
4. THE system SHALL compute a player's round total as the sum of their points across the games in that round, and a player's cumulative total as the sum of their round totals in the challenge.
5. THE system SHALL order the cumulative board by total points, then by number of rounds won, then by who reached their total first.
6. THE system SHALL always compute totals from the stored round results, and SHALL NOT keep a running counter that is added to.
7. WHILE a round is still being played, THE system SHALL show its board as live, and SHALL show the cumulative board with settled rounds only, stating that the current round is not yet included.
8. THE system SHALL NOT hardcode any points value in application code.

---

## Requirement 9 — Pemenang dan hadiah

**User story:** Sebagai penganjur, saya mahu mengumumkan pemenang setiap jam dan merekod siapa yang sudah menuntut hadiah, supaya tiada hadiah diberi dua kali atau kepada orang yang salah.

### Acceptance Criteria

1. THE system SHALL let a challenge set how many prize places a round has and how many the overall standing has, and a label for each.
2. WHEN a round is settled, THE system SHALL show its top places on the public page automatically, marked as provisional. *(D8)*
3. WHEN staff confirm a round's winners, THE system SHALL copy the winners' display names, ranks, results and points into a frozen record, and SHALL remove the provisional mark.
4. WHERE the challenge allows one round prize per player, THE system SHALL pass over a player who already holds a confirmed round prize in that challenge and SHALL give the place to the next player. The passed-over player's points SHALL be unaffected. *(D9)*
5. THE system SHALL allow overall winners to be confirmed only after the challenge is `closed` and every round is settled.
6. THE system SHALL allow staff to mark a confirmed prize as claimed, recording who handed it over and when, and SHALL refuse to mark the same prize claimed twice.
7. WHILE a round's winners are confirmed, THE system SHALL refuse to void or restore a result in that round until the confirmation is withdrawn.
8. THE system SHALL refuse to withdraw a confirmation while any of its prizes is marked claimed.
9. THE frozen winner record SHALL NOT change when a player later changes display name, is banned or is anonymised.

---

## Requirement 10 — Paparan awam

**User story:** Sebagai pengunjung, saya mahu melihat papan kedudukan dan kiraan detik di skrin booth, supaya saya tahu ada pertandingan sedang berjalan dan bagaimana mahu menyertainya.

### Acceptance Criteria

1. THE system SHALL offer a public games page listing every challenge that is `open` or `paused` and within its window.
2. THE public header SHALL show a link to the games page only while the master switch is on and there is something to show, following the rule the results menu already follows.
3. THE challenge page SHALL show the current round's live board, the cumulative board, the last settled round's top places, a countdown to the end of the round, and how to join.
4. THE system SHALL refresh the boards without a page reload, by asking the server at a configured interval. It SHALL NOT require a websocket or any long-lived connection.
5. THE system SHALL run every countdown from the server's clock, so a device with a wrong clock shows the same remaining time as every other device.
6. THE system SHALL offer a big-screen view of a challenge with no site header or footer, a QR code that leads to joining, and text sized to be read from a distance.
7. THE system SHALL show a player on public pages by display name only, and SHALL NOT show an e-mail address, a telephone number or an IP address on any public page or in any public response.
8. THE system SHALL offer a games hall of fame page listing confirmed winners by challenge, separate from the tournament hall of fame. *(D10)*
9. WHEN a challenge has ended, THE system SHALL keep its final boards viewable for a configured number of days, then stop listing it. Its confirmed winners SHALL remain in the hall of fame.
10. THE board data endpoint SHALL answer without starting a session, and its answer SHALL be reusable for a few seconds across visitors.

---

## Requirement 11 — Skrin admin dan permission

**User story:** Sebagai pentadbir, saya mahu menentukan siapa boleh membuka challenge, siapa boleh membatalkan keputusan dan siapa hanya boleh mengesahkan tuntutan hadiah, supaya staf booth tidak boleh mengubah perkara yang bukan tugas mereka.

### Acceptance Criteria

1. THE `Games` sidebar group SHALL contain six items in this order: Challenges, Leaderboard, Winners, Players, Catalogue, Settings.
2. THE system SHALL guard every admin route of the module with a permission, and SHALL check the same permission again inside the controller action.
3. THE system SHALL hold separate permissions for: viewing challenges; creating, editing and deleting them; opening, pausing and closing them; viewing boards; exporting boards; voiding results; viewing winners; confirming winners; marking claims; viewing players; editing players; banning players; exporting players; issuing a booth pass; viewing and editing the catalogue; viewing and editing settings.
4. THE permission to export players SHALL be separate from the permission to view them, because the export carries every player's e-mail address out of the system.
5. THE system SHALL seed a role named `Game Marshal` holding admin access, viewing challenges, viewing boards, viewing winners, marking claims, viewing players and issuing a booth pass, and nothing else. *(D14)*
6. THE system SHALL write an activity log entry and an audit log entry, through the logger the other modules use, for every action that changes a challenge, a result, a winner, a player or a setting.
7. WHEN staff open Leaderboard or Winners, THE system SHALL require a challenge to be chosen and SHALL show which challenge is being viewed at all times.
8. THE Settings screen SHALL follow the tabbed shell the other modules' settings screens use.

---

## Requirement 12 — Privasi dan persetujuan

**User story:** Sebagai syarikat, saya mahu mengumpul e-mel pemain secara sah, supaya senarai itu boleh digunakan untuk kempen kemudian tanpa melanggar persetujuan mereka.

### Acceptance Criteria

1. WHEN a visitor signs in for the first time, THE system SHALL require them to accept the challenge rules and acknowledge the privacy policy before the first attempt.
2. THE system SHALL offer a separate, unticked box for agreeing to receive marketing messages.
3. WHERE the box is ticked, THE system SHALL record the consent, its time and its IP address, and SHALL add or update the person in the existing campaign contacts with a source that identifies it as coming from games.
4. WHERE the box is not ticked, THE system SHALL NOT add the person to campaign contacts.
5. THE system SHALL NOT withdraw a marketing consent already given by another route when a player leaves the box unticked.
6. THE system SHALL allow staff to anonymise a player on request: the e-mail address and display name SHALL be removed, and the player's results SHALL remain under a neutral label.
7. THE privacy policy page SHALL describe what the games module collects and why, before the module is switched on for the public.

---

## Requirement 13 — Game pertama: rali

**User story:** Sebagai pemain, saya mahu memandu kereta rali melawan masa di telefon saya, supaya saya boleh mencuba dalam beberapa minit sambil berdiri di booth.

### Acceptance Criteria

1. THE game SHALL be a single-car time trial over one stage, from a standing start behind a countdown to a finish line.
2. THE game SHALL divide each stage into five sectors and SHALL show the split at each sector against the player's best run in the round.
3. THE game SHALL show the elapsed time, the current speed, the attempt number and the sector progress during a run.
4. A stage SHALL be designed so a competent run takes between 60 and 90 seconds.
5. THE game SHALL apply a time of day and a weather to each run. The set SHALL include at least day, dusk and night, and at least clear, rain, fog and snow. *(D13)*
6. THE time of day and weather SHALL change both what the player can see and how much grip the car has. Night SHALL depend on the car's headlights; rain, snow and ice SHALL reduce grip; fog SHALL shorten the visible distance.
7. THE game SHALL be playable with a keyboard, and with touch controls on a phone held upright or on its side. THE game SHALL follow the orientation the device reports and SHALL NOT require the player to turn the phone. *(D15)*
8. WHEN the car leaves the road beyond a set distance, THE game SHALL return it to the road with a time penalty. WHEN the time limit is reached, THE game SHALL end the run without a result.
9. THE game's name, cars, stages, visual style, sounds and logo SHALL be original to SmartCreative. THE game SHALL NOT use any asset, name, stage layout or branding taken from an existing game.
10. THE game SHALL run its driving model on a fixed time step, so the same inputs give the same run on every device.
11. THE game SHALL record a trace of each run: the car's position and heading at a fixed rate, the sector splits and any returns to the road.
12. THE game SHALL hold at least 30 frames a second on a mid-range Android phone, lowering its own rendering resolution when needed to do so.
13. IF the browser cannot run the game, THEN THE game SHALL say so plainly before an attempt is spent.
14. THE stages SHALL come from a prepared catalogue of at least 12, each with a known length, and THE system SHALL choose the stage for each round so that consecutive rounds do not repeat one. *(D12)*
15. WHEN the device is turned during a run, THE game SHALL rearrange the view and the controls for the new orientation without stopping the clock, moving the car or ending the run.
16. THE orientation SHALL change only what is drawn and where the controls sit. It SHALL NOT change the driving model, the grip, the stage or how a result is checked.
17. In either orientation, THE game SHALL keep the road ahead, the elapsed time and every control inside the visible area, clear of the browser's own bars and of any screen notch.

---

## Requirement 14 — Batasan hosting

**User story:** Sebagai orang yang menjaga server, saya mahu modul ini berjalan di hosting cPanel yang sedia ada, supaya tiada perkhidmatan baharu perlu dipasang.

### Acceptance Criteria

1. THE module SHALL NOT require a queue worker, the scheduler, a websocket server or a Node process on the server for any part of playing, scoring, settling or displaying.
2. THE game's client code SHALL be built as its own bundle, loaded only on the page where the game is played, and SHALL NOT be added to the bundle every page of the website loads.
3. THE built assets SHALL be committed with the rest of `public/build`, the way the project already deploys.
4. THE module SHALL store every instant in UTC and SHALL show every time on the display clock chosen in General Config.
5. THE deployment document SHALL be updated with anything the module adds to a deployment.
