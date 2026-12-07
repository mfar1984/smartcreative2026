# Design — Sistem Games

## Ringkasan

Modul ini membolehkan orang awam bermain game dalam pelayar, dan menukar keputusan mereka kepada papan kedudukan, mata dan pemenang hadiah.

Idea tengahnya satu sahaja: **platform tidak tahu apa-apa tentang rali.** Platform tahu tentang pemain, challenge, pusingan, percubaan, mata dan pemenang. Sesuatu game hanya menjawab tiga soalan: apa yang dimainkan dalam pusingan ini, adakah keputusan ini boleh dipercayai, dan bagaimana angka itu ditulis untuk dibaca. Game rali ialah jawapan pertama kepada tiga soalan itu. Game kedua ialah jawapan kedua, dan platform tidak berubah.

Tiga keputusan reka bentuk yang paling menentukan:

1. **"Reset" ialah pusingan baharu, bukan pemadaman.** Setiap pusingan menyimpan keputusannya. Hadiah setiap jam dan hadiah terkumpul kedua-duanya dibaca daripada rekod yang sama.
2. **Tiada apa-apa bergantung pada cron.** Pusingan semasa dikira daripada jam server; pusingan yang tamat diselesaikan oleh request pertama yang menyentuh challenge itu selepasnya.
3. **Server tidak mempercayai pelayar.** Percubaan dikira semasa bermula, masa disemak terhadap jam server, dan jejak pemanduan disemak terhadap bentuk stage.

---

## Apa yang hosting benarkan

Sistem ini berjalan di cPanel. `DEPLOY.md` mencatat tiga fakta yang membentuk reka bentuk ini:

| Fakta | Akibatnya di sini |
|-------|-------------------|
| Queue dikosongkan oleh cron sekali seminit. | Kod log masuk dihantar terus dalam request, sama seperti `CollectionVerifier` menghantar kod kutipan. Kod yang sampai seminit lewat tidak berguna di booth. |
| Scheduler perlukan baris cron kedua yang mungkin tidak wujud. | Tiada tugas berjadual. Pusingan tidak "ditutup" oleh sesiapa; ia tamat kerana jam melepasinya. |
| Tiada proses yang kekal hidup. | Tiada websocket. Papan kedudukan ditanya semula setiap beberapa saat, dan jawapannya disimpan dalam cache supaya ramai penonton tidak bermakna banyak query. |

---

## Lapisan

```
┌──────────────────────────────────────────────────────────────┐
│  PELAYAR                                                     │
│  Halaman awam · Skrin besar · Klien game (bundle sendiri)    │
└───────────────────────┬──────────────────────────────────────┘
                        │
┌───────────────────────▼──────────────────────────────────────┐
│  CONTROLLER                                                  │
│  Awam:  HubController · JoinController · PlayController      │
│         AttemptController · BoardController                  │
│  Admin: ChallengeController · LeaderboardController          │
│         WinnerController · PlayerController                  │
│         CatalogueController · GameSettingsController         │
└───────────────────────┬──────────────────────────────────────┘
                        │
┌───────────────────────▼──────────────────────────────────────┐
│  SUPPORT — di sini semua keputusan dibuat                    │
│                                                              │
│  RoundClock          jam → pusingan mana, entri buka/tutup   │
│  ChallengeReadiness  apa yang menghalang challenge dibuka    │
│  ChallengeOpener     buka → cipta pusingan dan setup         │
│  AttemptGate         boleh mula? cipta percubaan + token     │
│  ResultIntake        token + keputusan → verdict             │
│  RoundSettler        pusingan tamat → kedudukan + mata       │
│  PointsTable         kedudukan → mata                        │
│  Leaderboard         bacaan papan pusingan dan terkumpul     │
│  WinnerBook          provisional, confirm, withdraw, claim   │
│  PublicGames         apa yang menu awam perlu tahu           │
│  GameSettings        nilai lalai dan bacaannya               │
└───────────────┬───────────────────────┬──────────────────────┘
                │                       │
┌───────────────▼───────────┐ ┌─────────▼──────────────────────┐
│  GAME (app/Games)         │ │  MODEL                         │
│  GameDefinition  kontrak  │ │  Game · GameChallenge          │
│  GameRegistry    slug→kelas│ │  GameRound · GameRoundSetup    │
│  Rally\RallyGame          │ │  GamePlayer · GameLoginCode    │
│  Rally\StageCatalogue     │ │  GameEnrolment · GameAttempt   │
│  Rally\TraceValidator     │ │  GameAttemptTrace              │
└───────────────────────────┘ │  GameRoundResult · GameWinner  │
                              │                                │
                              │  guna semula: Event            │
                              │  CampaignContact · Setting     │
                              └────────────────────────────────┘
```

Semua logik duduk dalam `app/Support/Games` dan `app/Games`, bukan dalam controller dan bukan dalam model, atas sebab yang sama Tournament melakukannya: ia perlu diuji tanpa HTTP, dan `RoundSettler` dipanggil dari empat tempat berbeza.

Model dinamakan `Game…` semuanya. `PlayerMessage` dan `PlayerProfile` yang sudah ada merujuk pemain kejohanan; `GamePlayer` ialah orang lain sama sekali dan namanya mesti mengatakan begitu.

---

## Perjalanan satu percubaan

```
Pelayar                              Server
   │  POST …/attempts                   │
   │ ─────────────────────────────────► │ RoundSettler: selesaikan pusingan tertunggak
   │                                    │ AttemptGate: challenge open? pusingan hidup?
   │                                    │   entri masih buka? baki percubaan? tiada yang sedang berjalan?
   │                                    │ cipta game_attempts (status running, started_at = jam server)
   │  token, setup, stage, had masa     │
   │ ◄───────────────────────────────── │
   │                                    │
   │  … kiraan detik, memandu …         │
   │                                    │
   │  POST /games/attempts/{token}/finish
   │  masa, split, jejak                │
   │ ─────────────────────────────────► │ ResultIntake: token wujud dan masih running?
   │                                    │   masa ≤ masa server + toleransi?
   │                                    │   masa ≥ lantai stage?  pusingan belum tamat + grace?
   │                                    │ RallyGame::verify → TraceValidator
   │                                    │ simpan verdict, jejak, keputusan
   │  kedudukan semasa, baki percubaan  │
   │ ◄───────────────────────────────── │
```

Percubaan sudah dikira pada anak panah pertama. Apa pun yang berlaku selepas itu — tutup tab, hilang talian, tekan restart — tidak mengembalikannya (R6.3, R6.4).

---

## Model data

Semua jadual berawalan `game_`, kecuali katalog `games` sendiri. Semua instant dalam UTC.

### `games`

```
id
slug            string unique   "rally"
name            string          "Smart Rally"                         (D11)
description     text null
result_kind     string          time_asc | score_desc
is_active       boolean
sort_order      smallint
timestamps
```

Baris ini hanya memegang apa yang staf boleh ubah. Kelas yang menjalankan game itu **tidak** disimpan di sini; ia dipetakan dalam `config/games.php` (`'rally' => RallyGame::class`). Nama kelas dalam pangkalan data bermakna sesiapa yang boleh menulis ke jadual boleh memilih kod yang dijalankan.

### `game_challenges`

```
id
event_id                    fk events null
name                        string      "Rally Challenge — Borneo Esports Fest"
slug                        string unique
status                      string      draft | open | paused | closed
starts_at                   timestamp   UTC
ends_at                     timestamp   UTC
round_minutes               smallint    15..240                       (D2)
attempts_per_round          tinyint     1..20
entry_cutoff_seconds        smallint    lalai 180, minimum 60
prize_mode                  string      round | cumulative | both     (D3)
points_table                json        {"1":25,"2":18,…,"10":1}      (D4)
participation_points        smallint    lalai 1
round_prize_places          tinyint     lalai 1
overall_prize_places        tinyint     lalai 3
prize_labels                json        {"round":["…"],"overall":["…","…","…"]}
one_round_prize_per_player  boolean     lalai true                    (D9)
join_code                   string null                               (D7)
rules                       text
settings                    json        salinan tetapan lalai masa dicipta
opened_at, closed_at        timestamp null
created_by                  fk users
timestamps

index (status, starts_at, ends_at)
```

`event_id` boleh null. Challenge biasanya dipaut pada satu acara, tetapi promosi laman web tanpa acara mesti boleh dijalankan juga.

`starts_at` dan `ends_at` ialah instant UTC, bukan waktu dinding seperti `events.starts_at`. Sebabnya kiraan pusingan ialah aritmetik atas instant; waktu dinding akan tersasar lapan jam. Borang menerima waktu pada jam paparan (`LocalTime::zone()`) dan menukarnya sekali, semasa simpan.

`settings` disalin, bukan dirujuk — sama seperti `tournaments.settings`, dan atas sebab yang sama.

### `game_challenge_game`

```
game_challenge_id   fk
game_id             fk
sort_order          smallint
options             json    pilihan khusus game untuk challenge ini

primary (game_challenge_id, game_id)
```

`options` ialah apa sahaja yang game itu minta dalam borang challenge. Untuk rali: set waktu dan cuaca yang dibenarkan, dan gabungan yang dikunci jika ada (D13). Platform menyimpan dan menyerahkannya semula tanpa membacanya.

### `game_rounds`

```
id
game_challenge_id       fk
sequence                smallint    1..n
starts_at, ends_at      timestamp   UTC
entries_close_at        timestamp   ends_at − entry_cutoff_seconds
settled_at              timestamp null
winners_confirmed_at    timestamp null
winners_confirmed_by    fk users null

unique (game_challenge_id, sequence)
index (game_challenge_id, settled_at, ends_at)
```

Semua baris dicipta sekali gus bila challenge dibuka: tetingkap lapan jam dengan pusingan 60 minit menghasilkan lapan baris. Bila `ends_at` challenge dilanjutkan, baris ditambah di hujung.

Baris wujud lebih awal supaya staf boleh melihat jadual penuh (R4.9), tetapi **pusingan semasa tidak dibaca daripada lajur status** — tiada lajur status. Ia dikira oleh `RoundClock` daripada jam. Lajur status perlukan seseorang mengemas kininya tepat pada masanya, dan di sini tiada sesiapa.

### `game_round_setups`

```
id
game_round_id   fk
game_id         fk
setup           json    {"stage":"s07","time":"night","weather":"snow"}
floor_value     int     keputusan terpantas yang boleh diterima
limit_value     int     had masa satu larian

unique (game_round_id, game_id)
```

Apa yang dimainkan dalam satu pusingan, untuk satu game. Dicipta bersama pusingan, oleh `GameDefinition::setupFor()`. `floor_value` dan `limit_value` dikira oleh game itu sekali dan disimpan, supaya `ResultIntake` tidak perlu memahami stage.

### `game_players`

```
id
email               string unique null   huruf kecil; null selepas dianonimkan
display_name        string unique null
email_verified_at   timestamp null
marketing_consent   boolean
consent_recorded_at timestamp null
consent_ip          string null
is_hidden           boolean     disembunyi dari papan awam oleh staf
banned_at           timestamp null
banned_reason       string null
banned_by           fk users null
anonymised_at       timestamp null
remember_token      string null
last_seen_at        timestamp null
last_ip             string null
timestamps
```

Jadual sendiri, bukan `users`. `users` ialah staf dengan role dan `admin.access`; mencampur orang awam ke dalamnya bermakna setiap semakan permission perlu ingat untuk mengecualikan mereka.

### `game_login_codes`

```
id
email           string      index
code_hash       string
attempts        tinyint
max_attempts    tinyint
expires_at      timestamp
sent_at         timestamp null
verified_at     timestamp null
burned_at       timestamp null
issued_by       fk users null    diisi untuk booth pass                (D6)
issued_ip       string null
timestamps

index (email, sent_at)
index (issued_ip, created_at)
```

Bentuknya mengikut `collection_verifications` dengan sengaja, kerana tiga peraturan yang sama terpakai: kod dihash sebelum menyentuh pangkalan data, terikat pada satu alamat, dan dibelanjakan bila berjaya atau bila cubaan habis.

### `game_enrolments`

```
id
game_challenge_id   fk
game_player_id      fk
rules_accepted_at   timestamp
joined_ip           string null
timestamps

unique (game_challenge_id, game_player_id)
```

Bukti bahawa pemain ini menerima peraturan challenge ini, dan — jika challenge ada `join_code` — bahawa mereka menunjukkannya. Peraturan berbeza bagi setiap challenge, jadi penerimaan tidak boleh disimpan pada pemain.

### `game_attempts`

```
id
game_challenge_id, game_round_id, game_id, game_player_id    fk
sequence            tinyint     1..attempts_per_round
token_hash          string unique       sha256 token
status              string      running | finished | abandoned | expired
started_at          datetime(3)         jam server
deadline_at         datetime(3)         started_at + had masa + elaun muat
finished_at         datetime(3) null    jam server
result_value        int null            ms untuk time_asc, mata untuk score_desc
server_elapsed_ms   int null
splits              json null
verdict             string null         accepted | flagged | rejected
verdict_reasons     json null
voided_at           timestamp null
voided_by           fk users null
void_reason         string null
ip_address          string null
user_agent          string null
timestamps

unique (game_round_id, game_id, game_player_id, sequence)
index (game_round_id, game_id, verdict, result_value)
index (game_player_id, status)
```

Unique pada `sequence` ialah yang benar-benar menguatkuasakan had percubaan. Dua request serentak untuk percubaan ketiga menghasilkan satu baris dan satu ralat kekangan, bukan dua baris.

`datetime(3)` kerana had atas masa ialah beza dua jam server, dan satu saat penuh terlalu kasar untuk perlumbaan yang dibezakan dengan perseribu.

### `game_attempt_traces`

```
game_attempt_id     fk primary
trace               mediumtext      JSON
created_at
```

Diasingkan supaya query papan kedudukan tidak pernah menarik 20 KB bagi setiap baris.

### `game_round_results`

```
id
game_challenge_id, game_round_id, game_id, game_player_id    fk
game_attempt_id     fk      percubaan terbaik
best_value          int
achieved_at         datetime(3)
rank                smallint
points              smallint

unique (game_round_id, game_id, game_player_id)
index (game_challenge_id, game_player_id)
index (game_round_id, game_id, rank)
```

Ditulis oleh `RoundSettler` sahaja. Bila keputusan dibatalkan selepas pusingan diselesaikan, baris pusingan itu **dibuang dan ditulis semula** dalam satu transaksi. Tiada lajur yang ditambah nilainya (R8.6).

### `game_winners`

```
id
game_challenge_id   fk
round_sequence      smallint    0 = keseluruhan, 1..n = pusingan
game_player_id      fk
place               tinyint
prize_label         string
display_name        string      salinan
figures             json        salinan: rank, keputusan, mata
confirmed_at        timestamp
confirmed_by        fk users
claimed_at          timestamp null
claimed_by          fk users null
claim_note          string null

unique (game_challenge_id, round_sequence, place)
```

Rekod beku, disalin bila staf menekan Confirm — sama seperti `tournament_champions`. `round_sequence` 0 untuk keseluruhan dan bukan `game_round_id` null, kerana MySQL menganggap dua null tidak sama dan kekangan unique tidak akan menahan dua baris "tempat pertama keseluruhan".

---

## RoundClock

Kelas tulen. Tiada pangkalan data, tiada `now()` tersembunyi; jam diserahkan masuk.

```php
RoundClock::at(GameChallenge $challenge, CarbonInterface $now): RoundMoment
```

`RoundMoment` membawa:

```
phase             before | live | after
sequence          nombor pusingan, bila live
round_starts_at
round_ends_at
entries_close_at
entries_open      bool
next_round_at     null pada pusingan terakhir
```

Kiraannya `floor((now − starts_at) / round_minutes) + 1`. Kerana ia tulen, sempadan pusingan diuji dengan jam palsu: satu milisaat sebelum tamat, tepat pada tamat, satu milisaat selepas.

Setiap jawapan JSON kepada pelayar membawa `server_now`. Klien mengira beza dengan jamnya sendiri sekali, dan setiap kiraan detik berjalan atas jam server (R10.5). Telefon yang jamnya lari tiga minit tetap menunjukkan baki masa yang sama dengan skrin booth.

---

## AttemptGate

```php
AttemptGate::start(GamePlayer $player, GameChallenge $challenge, Game $game, Request $request): StartedAttempt
```

Semakan, mengikut susunan, dan setiap satu ada mesej sendiri (R6.5):

1. Suis induk hidup, challenge `open`.
2. `RoundClock` berkata `live`.
3. `entries_open` benar.
4. Pemain tidak dibanned dan sudah enrol.
5. Tiada percubaan `running` milik pemain ini yang `deadline_at`-nya belum lepas. Yang sudah lepas ditanda `expired` di sini.
6. Bilangan percubaan pemain dalam pusingan dan game ini kurang daripada `attempts_per_round`.

Langkah 5 dan 6 berjalan dalam transaksi dengan `lockForUpdate` pada baris pemain. Kunci itu menghalang dua tab memulakan dua percubaan serentak; kekangan unique pada `sequence` ialah jaring kedua jika kunci terlepas.

Token ialah 64 aksara rawak. Hanya hash-nya disimpan. Ia satu-satunya perkara yang membuktikan pemilikan percubaan semasa finish.

Jawapannya membawa: token, `setup`, data stage, `limit_value`, split terbaik pemain dalam pusingan ini, dan `server_now`.

**Seperti yang dibina (Fasa 5):**

- `deadline_at` ialah `started_at` + `limit_value` + 20 saat (`AttemptGate::LOAD_ALLOWANCE_SECONDS`). Dua puluh saat itu sama dengan beza antara had larian dan cut-off entri, jadi larian yang diberi pada saat terakhir entri dibuka masih mempunyai deadline pada atau sebelum pusingan tamat.
- Penolakan ialah `AttemptRefused` dengan `reason` (perkataan tetap untuk klien dan ujian), mesej untuk pemain, dan `retryAt`: bila berbaloi mencuba lagi (pusingan seterusnya, atau deadline larian yang masih berjalan). Endpoint menjawab 409, atau 403 bagi pemain yang dibanned.
- Penolakan dilempar **di luar** transaksi. Larian yang sudah lepas deadline ditanda `expired` dalam transaksi yang sama, dan penolakan (contohnya "tiada baki") tidak boleh membatalkan kemasan itu.
- Jika kekangan unique pada `sequence` yang menangkap dua start serentak, pemain menerima penolakan `busy`, bukan halaman ralat.
- `AttemptGate::refusalFor()` bertanya soalan yang sama tanpa membelanjakan apa-apa, supaya halaman challenge dan halaman main boleh menunjukkan butang Play atau sebabnya. Ia hanya budi bahasa; `start()` bertanya semula semuanya.
- Game yang dimatikan dalam katalog, atau tiada setup bagi pusingan itu, ditolak dengan `not_played`.
- Jawapan start dan konfigurasi halaman main kedua-duanya membawa `setup_key` (`id pusingan:id setup`). Halaman membina adegan daripada konfigurasinya; jika larian yang kemudian diberi mempunyai kunci berbeza (pusingan bertukar semasa pemain menunggu di skrin mula), klien menyimpan token dalam `sessionStorage`, memuat semula halaman, dan menyambung larian itu pada stage yang betul.
- Middleware `player` menjawab JSON (401 `signed_out`, 403 `banned`) bila permintaan meminta JSON, supaya klien game tidak menerima halaman HTML hasil redirect.

---

## ResultIntake

```php
ResultIntake::finish(string $token, array $payload, CarbonInterface $now): FinishedAttempt
```

Dicapai tanpa sesi dan tanpa CSRF. Larian 90 saat ditambah masa muat boleh melepasi hayat sesi, dan 419 pada saat itu bermakna keputusan sah hilang. Token itulah pengesahannya — pola yang sama dengan endpoint wifi dan pautan kempen yang sudah ada. Laluannya ditambah pada `validateCsrfTokens(except: …)` dalam `bootstrap/app.php`.

Semakan platform, sebelum game ditanya apa-apa:

| Semakan | Gagal bermakna |
|---------|----------------|
| Token wujud dan percubaan masih `running` | Ditolak. Token dipakai sekali sahaja (R7.2). |
| `now ≤ deadline_at` | `expired`. |
| `now ≤ round.ends_at + grace` | `rejected: late` (R7.6). |
| `result ≤ server_elapsed + tolerance` | `rejected: faster_than_clock` (R7.4). Masa yang dilaporkan lebih panjang daripada masa sebenar yang berlalu bermakna jam klien diperlahankan. |
| `result ≥ floor_value` | `rejected: below_floor` (R7.5). |

Kemudian `GameDefinition::verify()` dipanggil, dan verdictnya disimpan bersama sebab.

Pemain yang ditolak hanya diberitahu larian itu tidak dapat disahkan (R7.8). Sebab sebenar hanya dilihat staf. Mesej yang tepat ialah arahan kepada penipu tentang apa yang perlu dibetulkan.

Masa rasmi ialah masa yang klien laporkan, bukan beza jam server. Jam server merangkumi masa muat dan kiraan detik, dan berbeza beberapa ratus milisaat antara telefon laju dan perlahan; menggunakannya akan menghukum peranti murah. Jam server hanya menjadi **had**: klien tidak boleh melaporkan masa lebih panjang daripada masa yang benar-benar berlalu, dan tidak boleh lebih pendek daripada lantai stage.

**Seperti yang dibina (Fasa 5):**

- Token yang tidak dikenali menjawab 404; token yang lariannya sudah tamat menjawab 409. Kedua-duanya `ResultRefused`, berbeza daripada keputusan yang diterima tetapi tidak dipercayai.
- `expired` ialah **status**, bukan verdict: tiada apa yang dituntut dalam masa untuk ditolak. Pemain diberitahu larian melepasi had masa.
- Keputusan yang bukan nombor bulat positif ditolak sebagai `malformed`. Jika semakan game sendiri melempar ralat, keputusan ditolak sebagai `check_failed` dan ralat itu dilaporkan: game yang gagal menyemak belum menjamin larian itu.
- Dua had (`faster_than_clock`, `below_floor`) hanya untuk game `time_asc`. Game bermata tidak dihadkan oleh masa; apa yang munasabah baginya ialah urusan `verify()` game itu.
- `Verdict` kini membawa **senarai** sebab. Penolakan membawa satu (yang pertama gagal); flag boleh membawa beberapa. `verdict_reasons` menyimpan senarai itu, dan `App\Support\Games\VerdictReasons` menukarnya kepada ayat untuk skrin staf sahaja.
- Jejak disimpan bagi setiap keputusan yang membawa jejak, termasuk yang ditolak.
- Throttle ialah limiter `games-result`: 12 seminit bagi setiap token (di-hash), 1,200 seminit bagi setiap rangkaian. Bukan `throttle:30,1` setiap IP seperti design asal, atas sebab yang sama dengan `games-form`: seluruh venue berkongsi satu alamat IP, dan endpoint ini tiada sesi untuk dikira.
- Badan permintaan melebihi 300 KB ditolak (413) tanpa dibaca. Jejak larian paling panjang kira-kira 40 KB.
- Jawapan finish kepada pemain membawa kedudukan semasa (mengikut keputusan terbaik mereka dalam pusingan, tidak mengira pemain yang disembunyikan atau dibanned), sama ada ini keputusan terbaik mereka, baki percubaan, dan sama ada entri masih dibuka. Ia **tidak pernah** membawa verdict atau sebab. Kedudukan itu kiraan mudah daripada `AttemptLedger`; papan sebenar dengan tie-break dan mata ialah kerja `RoundSettler` (Fasa 6).

---

## Kontrak GameDefinition

```php
interface GameDefinition
{
    public function slug(): string;

    public function resultKind(): string;              // time_asc | score_desc

    public function clientEntry(): string;             // entri Vite untuk halaman main

    /** Medan yang borang challenge papar untuk game ini. */
    public function optionFields(): array;

    /** Apa yang dimainkan dalam pusingan ini, dengan lantai dan had. */
    public function setupFor(GameChallenge $challenge, int $sequence, array $options, ?array $previousSetup): RoundSetup;

    /** Apa yang dihantar kepada klien bila percubaan bermula. */
    public function clientPayload(RoundSetup $setup): array;

    /** Adakah keputusan ini boleh dipercayai? */
    public function verify(RoundSetup $setup, array $payload, int $serverElapsedMs): Verdict;

    /** 99243 → "1:39.243" */
    public function formatResult(int $value): string;
}
```

Lapan kaedah, dan itu sempadan penuh antara platform dan game. Tiada `if ($game->slug === 'rally')` di luar `app/Games/Rally` (R2.5).

Menambah game kedua: satu kelas yang memenuhi kontrak ini, satu baris dalam `config/games.php`, satu baris dalam `games`, dan satu entri Vite untuk kliennya.

---

## RoundSettler

```php
RoundSettler::settleDue(GameChallenge $challenge, CarbonInterface $now): int   // bilangan pusingan diselesaikan
RoundSettler::resettle(GameRound $round): void                                 // selepas void atau restore
```

`settleDue` dipanggil dari: endpoint papan, halaman challenge awam, `AttemptGate::start`, dan skrin admin Challenges, Leaderboard dan Winners. Sesiapa yang sampai dahulu selepas pusingan tamat, dialah yang menyelesaikannya.

Pusingan matang untuk diselesaikan bila `ends_at + grace < now` dan `settled_at` null. Grace itu grace rangkaian yang sama `ResultIntake` benarkan, supaya tiada keputusan sah tiba selepas kedudukan dikira.

Bagi setiap pusingan matang, mengikut `sequence` (R4.8):

1. Buka transaksi; `lockForUpdate` pada baris pusingan; baca semula `settled_at`. Kalau sudah diisi, request lain sudah menang perlumbaan — keluar (R4.7).
2. Tanda percubaan `running` dalam pusingan itu sebagai `expired`.
3. Bagi setiap game: ambil keputusan terbaik setiap pemain daripada percubaan `accepted` atau `flagged` yang tidak dibatalkan. Susun mengikut `result_kind`, kemudian `finished_at` menaik (R8.2).
4. Beri `rank` 1, 2, 3 … tanpa kongsi tempat. `PointsTable` menukar rank kepada mata dan menambah mata penyertaan (R8.3).
5. Tulis `game_round_results`. Isi `settled_at`.
6. Kalau ini pusingan terakhir dan tetingkap sudah tamat, tukar status challenge kepada `closed`.

Semakan "ada pusingan matang?" ialah satu query berindeks. Ia berjalan pada setiap request yang disebut di atas, jadi ia mesti murah; kerja sebenar hanya berlaku sekali bagi setiap pusingan.

Pemain yang dibanned dikeluarkan pada langkah 3. Ban yang dikenakan selepas pusingan diselesaikan memerlukan `resettle` bagi pusingan yang mereka sertai, dan skrin Players melakukannya.

**Seperti yang dibina (Fasa 6):**

- Susunan kedudukan (terbaik setiap pemain, kemudian `finished_at`, kemudian `id`) diputuskan di satu tempat, `RoundStandings::of(round, game)`. Papan hidup membacanya terus; penyelesai membacanya sekali dan menulisnya. Dua laluan itu tidak boleh berbeza pendapat.
- Tiga pintu masuk: `settleDue` (menunggu grace), `settleDueQuietly` (sama, tetapi kegagalan hanya dilaporkan; digunakan pada laluan pemain supaya ralat pada pusingan 2 tidak menghalang larian dalam pusingan 3), dan `settleEnded` (tanpa grace; dipanggil oleh `ChallengeOpener::close`, kerana "closed" mesti bermakna muktamad serta-merta).
- Jaring kedua bagi R4.7: jika `lockForUpdate` tidak dihormati, indeks unik `(round, game, player)` membenarkan satu request sahaja menulis; yang satu lagi menangkap `UniqueConstraintViolationException`, transaksinya digulung balik, dan ia melaporkan 0.
- Penutupan automatik ditulis sebagai `UPDATE … WHERE status IN (open, paused)`, jadi dua request serentak menghasilkan satu penutupan dan satu baris log (`games.challenges.close`, pelaku `Games (automatic)`).
- **Extend selepas tetingkap tamat hanya mungkin dalam tempoh grace.** Selepas itu pusingan terakhir diselesaikan oleh request pertama yang menyentuh challenge, dan challenge ditutup. `closed` tidak boleh dibuka semula, jadi tambahan pusingan mesti dibuat sebelum pusingan terakhir tamat.
- `resettleFor(player)` mengira semula setiap pusingan yang sudah diselesaikan di mana pemain itu ada keputusan yang dikira; ban dan unban memanggilnya.
- Pemain `is_hidden` **diberi kedudukan dan mata** seperti pemain lain: sembunyi ialah soal apa yang dipaparkan kepada awam, bukan siapa yang bertanding. Halaman awam (Fasa 7) yang menapisnya.

---

## Leaderboard

Dua bacaan, dua sumber:

| Papan | Sumber | Bila |
|-------|--------|------|
| Pusingan semasa | `game_attempts`, `MIN(result_value)` setiap pemain | hidup |
| Pusingan yang sudah diselesaikan | `game_round_results` | beku |
| Terkumpul | `game_round_results`, `SUM(points)` setiap pemain | pusingan diselesaikan sahaja (R8.7) |

Papan terkumpul disusun mengikut jumlah mata, kemudian bilangan `rank = 1`, kemudian `MAX(achieved_at)` menaik — siapa yang sampai ke jumlah itu dahulu (R8.5).

Dengan lebih daripada satu game dalam challenge, jumlah pusingan seorang pemain ialah jumlah mata merentas game dalam pusingan itu, dan pemenang pusingan ialah jumlah tertinggi. Dengan satu game, itu sama dengan rank.

Setiap baris papan awam membawa nama paparan, keputusan yang sudah diformat, rank dan mata. Tiada e-mel, tiada IP, tiada id pemain yang boleh dijejak (R10.7). Pemain `is_hidden` dan yang dibanned tidak dikeluarkan.

**Seperti yang dibina (Fasa 6):**

- Jumlah dikira dalam PHP daripada satu query lima lajur ke atas `game_round_results`, bukan dengan `SUM` dalam SQL. Sebabnya dua: "pusingan dimenangi" bagi challenge berbilang game memerlukan jumlah setiap pusingan dahulu, dan `achieved_at` dibandingkan sebagai teks yang disimpan supaya milisaat tidak hilang. Pada skala booth (beberapa ribu baris) kosnya kecil; cache, jika perlu, ialah keputusan Fasa 7 bersama `board.json`.
- Susunan dalam satu pusingan berbilang game: jumlah mata, kemudian tempat terbaik pada mana-mana game, kemudian siapa sampai dahulu. Dengan satu game ia sama dengan rank.
- Papan pusingan yang belum diselesaikan tidak membawa mata (`points` null): mata hanya wujud selepas penyelesaian.
- Skrin staf menunjukkan satu baris setiap pemain (larian terbaik). Void pada baris itu menaikkan larian terbaik seterusnya; keputusan yang divoid disenaraikan di bawah papan dengan butang Restore.

---

## WinnerBook

Pemenang **provisional** bukan baris dalam pangkalan data; ia dikira daripada `game_round_results` setiap kali dibaca. Itulah yang muncul di laman awam sebaik pusingan diselesaikan (R9.2).

`confirm(GameRound)` menyalinnya ke `game_winners`:

1. Ambil kedudukan pusingan mengikut susunan.
2. Jika `one_round_prize_per_player`, langkau pemain yang sudah ada baris `game_winners` dengan `round_sequence > 0` dalam challenge ini (R9.4).
3. Salin `round_prize_places` yang pertama, dengan `display_name` dan `figures` semasa itu.
4. Isi `winners_confirmed_at` pada pusingan.

`withdraw` membuang baris itu dan mengosongkan `winners_confirmed_at`. Ia ditolak jika mana-mana hadiah sudah `claimed_at` (R9.8).

Void dan restore ditolak selagi `winners_confirmed_at` diisi (R9.7). Susunannya sentiasa: tarik pengesahan, betulkan, sahkan semula. Sama seperti podium kejohanan.

**Seperti yang dibina (Fasa 8):**

- `game_winners.place` ialah tempat hadiah. Tempat di papan, keputusan dan mata disalin ke `figures` (`rank`, `points`, dan `result` + `value` bila challenge ada satu game; `won` untuk keseluruhan).
- Dengan `one_round_prize_per_player`, pengesahan mengikut susunan pusingan dan penarikan balik secara terbalik dikuatkuasakan. Sebabnya: siapa yang dilangkau bergantung pada pusingan sebelumnya, dan menarik balik pusingan 1 selepas pusingan 2 disahkan akan meninggalkan pusingan 2 dengan pemenang yang dikira atas asas yang sudah tiada.
- Provisional dikira berantai: pusingan yang sudah disahkan dikira daripada rekodnya, yang belum disahkan daripada pemenang provisionalnya. Halaman awam jadi menunjukkan pusingan 3 seperti yang akan disahkan.
- Pengesahan keseluruhan disimpan pada challenge (`overall_confirmed_at`, `overall_confirmed_by`), dan turut mengunci void bagi seluruh challenge.
- Dua jaring di bawah pengesahan serentak: `lockForUpdate` pada baris pusingan (atau challenge), dan indeks unik `(challenge, round_sequence, place)`.
- Rekod beku menyimpan `display_name` semasa disahkan; pemain tanpa nama disimpan sebagai "Anonymous". Pemain tersembunyi disimpan dengan `is_shown = false`.
- Hall of fame, papan awam selepas disahkan, dan skrin Winners semuanya mencetak salinan itu, bukan nama pemain hari ini.

---

## Mesin keadaan

### Challenge

```
draft ──open──► open ◄──resume── paused
                 │  ──pause───►    │
                 │                 │
                 └────close────────┴──► closed
```

| Peralihan | Syarat |
|-----------|--------|
| `draft → open` | Semua item `ChallengeReadiness` lulus. `ChallengeOpener` mencipta pusingan dan setup. |
| `open ⇄ paused` | Bila-bila. Jam pusingan terus berjalan (R3.11). |
| `→ closed` (automatik) | `RoundSettler` menyelesaikan pusingan terakhir selepas tetingkap tamat. |
| `→ closed` (staf) | Pusingan semasa ditamatkan serta-merta dan diselesaikan; pusingan yang belum bermula dibuang. Perlukan pengesahan bertulis. |

`closed` tidak boleh dibuka semula. Keputusannya sudah menjadi asas hadiah.

Mengedit challenge yang sedang `open` atau `paused` bergantung pada satu soalan: sudah ada percubaan direkod?

- **Belum.** Apa-apa boleh diubah kecuali alamat (slug), yang tetap sejak dibuka kerana ia sudah dicetak pada QR. Jika perubahan itu menyentuh jadual (mula, tamat, panjang pusingan, cut-off, game atau pilihannya), `ChallengeOpener::rebuild` membuang semua pusingan dan menulisnya semula.
- **Sudah.** Mula, panjang pusingan, bilangan percubaan, cut-off entri, game dan pilihannya, serta jadual mata ditolak, setiap satu dengan sebabnya. Cut-off termasuk kerana ia menentukan `limit_value`. Tamat hanya boleh bergerak ke hadapan, melalui Extend, dalam gandaan penuh pusingan.

### Percubaan

```
running ──finish──► finished   (verdict accepted | flagged | rejected)
   │
   ├──quit / restart──► abandoned
   └──deadline lepas──► expired
```

Keempat-empat keadaan akhir sama dari sudut had: percubaan sudah dibelanjakan.

---

## Log masuk pemain

Guard kedua, `player`, dalam `config/auth.php`: driver `session`, provider `game_players` atas model `GamePlayer`. Guard `web` yang sedia ada tidak disentuh.

Middleware sendiri, alias `player`, dan **bukan** `auth:player`. `bootstrap/app.php` menghantar setiap tetamu `auth` ke `admin.login`; orang awam yang cuba bermain tidak boleh mendarat di skrin log masuk staf (R5.9). `EnsureGamePlayer` menghantar mereka ke `games.join` dan mengingat ke mana mereka hendak pergi.

`PlayerLoginCodes`, dalam `app/Services/Games`:

```php
issue(string $email, ?User $issuedBy = null): IssuedLoginCode
verify(string $email, string $code): LoginCodeCheck      // verified | wrong | expired | burned | none
```

Ia sengaja saudara kepada `CollectionVerifier` dan bukan lanjutannya. `CollectionVerifier` terikat pada nombor telefon dan `InfobipGateway`; peraturannya sama, pengangkutannya tidak.

- Kod enam digit daripada `random_int`.
- `Hash::make` sebelum disimpan (R5.4).
- Kod lama untuk alamat yang sama dibakar bila kod baharu dikeluarkan.
- Had: satu kod setiap 60 saat bagi satu alamat, dan had letusan bagi satu IP (R5.5). Kedua-duanya dikira daripada `sent_at`, jadi penghantaran yang gagal boleh dicuba semula serta-merta (R5.6).
- Dihantar dengan `MailSettings::apply()` kemudian `Mail::to(...)->send(...)`. Mailable `GameSignInCode` **tidak** melaksanakan `ShouldQueue` (R5.3).

Booth pass (D6): `issue($email, $staff)` tidak menghantar e-mel. Kod dipaparkan sekali pada skrin staf, dan `issued_by` merekod siapa yang mengeluarkannya.

Pemain kekal masuk 30 hari melalui cookie ingat pada guard `player` (R5.8).

Empat perkara yang berbeza daripada lakaran asal, dan sebabnya:

- **Had kadar mengikut pelayar, bukan IP.** Borang games memakai limiter bernama `games-form`: 20 seminit bagi setiap sesi pelayar, dengan siling 600 seminit bagi setiap rangkaian. `throttle:5,1` setiap IP akan membenarkan lima orang masuk dan menolak yang keenam, kerana seluruh venue berkongsi satu alamat. Yang sebenarnya melindungi kod ialah `PlayerLoginCodes`: lima cubaan setiap kod, satu kod seminit setiap alamat.
- **Booth pass tidak tertakluk kepada had penghantaran.** Had itu wujud supaya orang asing tidak boleh menyuruh laman ini menghantar e-mel; booth pass tidak menghantar apa-apa. Ia juga tidak memulakan had 60 saat, supaya e-mel pemain itu sendiri tetap boleh diminta.
- **Skrin Verify menerima e-mel dan kod sekali gus** apabila tiada alamat tertunda dalam sesi. Tanpanya, pemain yang memegang booth pass terpaksa menekan "Send Me A Code" dahulu, dan itu membakar pass tersebut.
- **Status dibanned diberitahu selepas kod betul**, bukan pada skrin pertama, supaya sesiapa yang menaip alamat orang lain tidak dapat tahu pemiliknya dibanned.

Persetujuan pemasaran memanggil `CampaignContact::absorb()` yang sudah ada, dengan sumber baharu `CampaignContact::SOURCE_GAME`. Kaedah itu sudah hanya menghidupkan persetujuan dan tidak pernah mematikannya, iaitu tepat R12.5.

---

## Route

### Awam — `routes/games.php`

Fail sendiri, dimuatkan dalam callback `then:` di `bootstrap/app.php` seperti `routes/admin.php`. Semuanya di belakang middleware `games.enabled`, yang menjawab 404 bila suis induk mati (R1.3).

```
GET   /games                                    games                hub
GET   /games/hall-of-fame                       games.hall-of-fame
GET   /games/join                               games.join           borang e-mel
POST  /games/join                               games.join.send      throttle:games-form
GET   /games/verify                             games.verify         borang kod
POST  /games/verify                             games.verify.check   throttle:games-form
GET   /games/me                                 games.me             [player]
PUT   /games/me                                 games.me.update      [player]
POST  /games/logout                             games.logout         [player]

POST  /games/attempts/{token}/finish            games.attempts.finish    tanpa sesi, tanpa CSRF, throttle:games-result
POST  /games/attempts/{token}/abandon           games.attempts.abandon   sama

GET   /games/{challenge:slug}                   games.challenge
GET   /games/{challenge:slug}/screen            games.screen         skrin besar
GET   /games/{challenge:slug}/board.json        games.board          tanpa sesi
POST  /games/{challenge:slug}/enrol             games.enrol          [player]
GET   /games/{challenge:slug}/play/{game:slug}  games.play           [player]
POST  /games/{challenge:slug}/play/{game:slug}/attempts
                                                games.attempts.start [player] throttle:games-form
```

Nama literal diisytihar sebelum `{challenge:slug}`, dan borang challenge menolak slug `hall-of-fame`, `join`, `verify`, `me`, `logout` dan `attempts`.

`board.json` dan dua endpoint token didaftar di luar kumpulan `web`. Sesi di sini disimpan dalam pangkalan data, jadi papan yang ditanya setiap sepuluh saat oleh seratus telefon akan menulis seratus baris sesi setiap sepuluh saat tanpa sebab (R10.10).

Pautan QR ialah `/games/{slug}?code=…`. Kod itu disimpan dalam sesi dan dipakai semasa enrol; pemain tidak pernah menaipnya.

### Admin — `routes/admin.php`

Kumpulan `admin/games`, nama `admin.games.*`, di dalam `auth` + `admin` yang sedia ada, satu `permission:` setiap route.

```
challenges              index · create · store · show · edit · update · destroy
challenges/{c}/…        open · pause · resume · close · extend
leaderboard             index · export
results/{attempt}/…     replay · void · restore
winners                 index
winners/rounds/{round}/…   confirm · withdraw
winners/overall/{c}/…      confirm · withdraw
winners/{winner}/claim
players                 index · show · update · export
players/{player}/…      ban · unban · anonymise
players/pass            keluarkan booth pass
catalogue               index · update · {game}/test
settings                index · update/{tab}
```

---

## Skrin admin

Kumpulan sidebar `Games` dalam seksyen `Modules`, selepas `Tournament`, dalam `AdminNavigation::definition()`. Ikon baharu `gamepad` ditambah pada `components/admin/icon.blade.php`; tiada ikon sedia ada yang sesuai.

### Challenges

Senarai dengan tab `Open · Draft · Closed`. Halaman satu challenge menunjukkan:

- **Senarai semak** dari `ChallengeReadiness` semasa `draft`: suis induk, e-mel keluar dikonfigurasi (`MailSettings::isConfigured()`), game aktif dipilih, tetingkap sah, peraturan diisi. Setiap item yang gagal menyatakan apa yang perlu dibuat (R3.5).
- **Pemantau** semasa `open`: pusingan ke berapa, kiraan detik, pemain dalam pusingan ini, percubaan dimulakan, keputusan ditandai.
- **Jadual pusingan**: setiap pusingan dengan waktu, stage dan cuaca, bilangan pemain, dan sama ada diselesaikan (R4.9).
- **Pautan dan QR** untuk booth dan skrin besar.

### Leaderboard

Pemilih challenge di atas, sentiasa kelihatan (R11.7). Tab `Round · Cumulative`. Pada tab Round: pemilih pusingan, lajur rank, pemain, keputusan, split, verdict, dan butang Replay dan Void. Baris `flagged` ditanda dan boleh ditapis.

### Winners

Setiap pusingan yang diselesaikan dengan pemenang provisionalnya dan butang Confirm; pemenang yang disahkan dengan butang Claim; dan blok Overall yang terbuka selepas challenge `closed` (R9.5).

### Players

Carian mengikut e-mel atau nama paparan. Halaman pemain: challenge yang disertai, setiap percubaan, tukar nama paparan, sembunyi, ban, anonim. Butang Booth Pass dan Export di bawah permission masing-masing.

### Catalogue

Senarai game dengan suis aktif dan butang Test Drive, yang membuka klien dalam mod latihan tanpa merekod apa-apa (R2.6).

### Settings

`x-admin.settings-shell` dengan empat tab:

| Tab | Isi |
|-----|-----|
| General | Suis induk, selang tanya papan (saat), berapa hari challenge tamat kekal disenaraikan |
| Sign-in | Tempoh sah kod, cubaan salah dibenarkan, selang hantar semula, had setiap IP |
| Defaults | Panjang pusingan, percubaan, cut-off entri, jadual mata, mata penyertaan, tempat hadiah, satu hadiah seorang |
| Fair Play | Toleransi masa (ms), grace rangkaian (saat), ambang tanda |

Disimpan dalam `settings` di bawah kumpulan `games`, dengan `DEFAULTS` dalam `App\Support\Games\GameSettings` — bentuk yang sama dengan `ShopSettings`, kerana nilai ini dibaca oleh banyak kelas (middleware, borang challenge, semakan keputusan) dan bukan oleh skrin Settings sahaja.

---

## Halaman awam

```
/games                     challenge yang sedang berjalan
/games/{slug}              papan hidup, terkumpul, pemenang pusingan lepas, kiraan detik, Join
/games/{slug}/screen       skrin besar: papan, kiraan detik, QR
/games/hall-of-fame        game_winners, mengikut challenge
```

`PublicGames`, dalam `app/Support/Games`, menjawab soalan header: adakah pautan Games patut wujud? Ia dimemoise setiap request dan mengikut peraturan `PublicResults`: item menu hanya ditawarkan bila ada sesuatu di belakangnya (R10.2). Syaratnya suis induk hidup, dan sama ada ada challenge dalam tetingkap atau ada pemenang yang disahkan.

`board.json` ialah satu-satunya perkara yang halaman challenge dan skrin besar tanya berulang kali. Jawapannya — papan pusingan, papan terkumpul, pemenang pusingan lepas, `RoundMoment`, `server_now` — dibina sekali dan disimpan dalam cache lima saat bagi setiap challenge. Ia dihantar dengan `Cache-Control: public, max-age=5`.

Papan peribadi ("anda di tempat ke-14, dua percubaan lagi") datang daripada jawapan start dan finish, bukan daripada `board.json`, supaya `board.json` kekal sama untuk semua orang dan boleh dicache.

Kod QR dilukis dalam pelayar oleh satu pustaka JavaScript kecil dalam bundle skrin besar. Sistem ini belum ada penjana QR, dan menambah pakej Composer untuk satu gambar tidak berbaloi.

**Seperti yang dibina (Fasa 7):**

- `PublicBoard` ialah satu-satunya tempat jawapan awam dibina. Suapan, halaman challenge dan skrin besar semuanya melukis jawapan yang sama, termasuk ayat kepala ("Round 2 of 3, until 11:00 am"), jadi ketiganya tidak boleh bercanggah.
- Yang dicache lima saat ialah papan, bukan jam. `server_now` dibaca segar bagi setiap jawapan. Kiraan detik dihantar sebagai detik sasaran pada jam pelayan (`countdown.to`), bukan baki saat, jadi jawapan yang berumur beberapa saat masih mengira ke detik yang betul.
- Klien mengambil bacaan jam pelayan yang paling ke hadapan yang pernah dilihat. Jawapan hanya boleh tiba lewat (perjalanan, cache), tidak pernah awal; mengambil yang terbaharu akan membuat kiraan detik melompat ke belakang setiap kali jawapan yang disimpan diterima.
- Suapan didaftar dengan `{slug}` biasa dan mencari challenge di dalam cache-miss. Tanya yang kena cache ialah satu bacaan tetapan (suis induk) dan satu bacaan cache.
- Suapan berada di luar kumpulan `web`, jadi mod penyelenggaraan awam tidak menutupnya. Halaman yang menanyanya ditutup, dan kandungannya awam.
- Pemain tersembunyi tidak dihantar ke mana-mana paparan awam tetapi mengekalkan tempat dan mata; nombor tempat orang lain tidak dirapatkan. Merapatkannya akan menamakan pemenang yang berbeza daripada yang staf lihat.
- Tempat teratas pusingan lepas: `round_prize_places` yang pertama dengan label hadiah bila challenge memberi hadiah pusingan; tiga teratas tanpa label bila tidak. `provisional` dibaca daripada `winners_confirmed_at`, yang diisi oleh Fasa 8.
- Hub menyenarai semua challenge `open`/`paused` (termasuk sebelum tetingkap) dan yang ditutup dalam `closed_listing_days`. Pautan header mengikut syarat yang sama.
- QR skrin besar hanya membawa kod sertai melalui pautan bertandatangan dari halaman admin (`GameChallenge::screenUrl()`); lihat tugasan 53.

---

## Permission

Dua puluh permission baharu dalam seksyen `Games` pada `RolesAndPermissionsSeeder`, mengikut bentuk matriks yang sedia ada:

```
games.challenges.view / create / update / delete / run
games.leaderboard.view / export
games.results.void
games.winners.view / confirm / claim
games.players.view / update / ban / export / pass
games.catalogue.view / update
games.settings.view / update
```

Pemisahan dibuat mengikut **akibat**, seperti modul lain:

| Permission | Mengapa ia berasingan |
|------------|-----------------------|
| `games.challenges.run` | Membuka, menjeda dan menutup mengubah laman awam. Menyunting draf tidak. |
| `games.results.void` | Mengubah siapa yang menang hadiah. |
| `games.winners.confirm` | Menjadikan pemenang rasmi. |
| `games.winners.claim` | Satu-satunya perkara yang staf booth perlu tulis. |
| `games.players.export` | Membawa keluar e-mel semua pemain dalam satu fail (R11.4). |
| `games.players.pass` | Memasukkan seseorang tanpa e-mel mereka disahkan. |

Role terseed `Game Marshal` (D14): `admin.access`, `games.challenges.view`, `games.leaderboard.view`, `games.winners.view`, `games.winners.claim`, `games.players.view`, `games.players.pass`.

Setiap aksi disemak dua kali, pada route dan dalam controller, mengikut peraturan yang Tournament tetapkan selepas lubang dalam Campaign.

Setiap aksi yang menulis memanggil `AdminLogger::activity()` dan `AdminLogger::audit()` (R11.6).

---

## Game rali

### Susunan klien

```
resources/js/games/shared/
    api.js          start, finish, abandon, board
    clock.js        beza jam server
    qr.js           pembungkus pustaka QR

resources/js/games/rally/
    main.js         entri Vite
    sim/            TULEN — tiada three.js, tiada DOM
        car.js          model pemanduan
        surface.js      cengkaman mengikut permukaan dan cuaca
        stage.js        garis tengah, unjuran kedudukan, sektor
        step.js         satu langkah tetap 1/60 saat
    view/           three.js
        scene.js        kamera, kabus, resolusi dinamik
        road.js         jalan daripada garis tengah
        scenery.js      pokok, batu, penghadang, penonton — daripada benih stage
        car-model.js    kereta: profil sisi ditolak keluar, tepi bulat, roda berpusing
        textures.js     tekstur prosedur (jalan, tanah, daun, awan), dilukis pada kanvas
        sky.js          kubah langit, matahari, awan, dan pantulan untuk cat kereta
        weather.js      hujan, salji, langit, lampu
    input/
        keyboard.js
        touch.js
    audio/
        engine.js       enjin dan tayar disintesis dengan WebAudio
    hud.js
    layout.js       orientasi, kawasan selamat, susunan HUD dan butang
    trace.js        rakaman jejak
    tools/
        build-stages.mjs            menjana katalog stage (dijalankan semasa pembangunan)
        build-trace-fixtures.mjs    merakam dua larian sebenar untuk ujian server
resources/js/games/shared/
    api.js          start, finish, abandon; membaca blok konfigurasi halaman; larian tertunda dalam sessionStorage
    clock.js        beza jam server, dan kiraan detik atasnya
```

**Dua mod klien (Fasa 5).** Halaman main (`layouts/game.blade.php`) membawa blok `<script type="application/json" id="game-config">`. Dengan blok itu klien berada dalam mod challenge: stage, cuaca dan had masa datang daripada server, `?weather`, `?limit` dan `?auto` diabaikan, dan Start meminta larian daripada server. Tanpa blok itu (Test Drive dalam admin, halaman dev) klien memandu tanpa server dan tiada apa direkod. Sebelum larian diminta, klien mengira bingkai yang benar-benar dilukis selama sesaat **pada adegan sebenar** (bukan adegan kosong seperti rancangan asal: adegan sebenar ialah ukuran yang jujur); di bawah 15 bingkai sesaat pemain diberitahu dan tiada percubaan dibelanjakan. Menutup atau memuat semula halaman semasa larian menghantar `abandon` melalui `sendBeacon`, supaya pemain tidak perlu menunggu larian itu tamat tempoh sebelum memulakan yang seterusnya.

`sim/` tidak mengimport apa-apa daripada pelayar. Ia diuji dengan `node --test` tanpa kebergantungan tambahan, dan `tools/build-stages.mjs` menggunakannya untuk mengira masa par setiap stage.

`three` ditambah sebagai kebergantungan npm. Entri `resources/js/games/rally/main.js` ditambah pada `input` dalam `vite.config.js`, jadi Vite membinanya sebagai bundle sendiri dan halaman lain laman web tidak memuatkannya (R14.2).

### Model pemanduan

Model arked, bukan simulasi. Langkah tetap 1/60 saat, dengan penumpuk masa supaya kadar bingkai tidak mengubah fizik (R13.10).

Keadaan kereta: kedudukan, arah, halaju membujur dan melintang, kadar pusing. Daya membujur daripada pendikit dan brek dengan seretan; daya melintang dihadkan oleh cengkaman, dan bila had itu dilepasi kereta menggelongsor. Brek tangan mengurangkan cengkaman belakang untuk selekoh tajam.

Cengkaman ialah hasil darab permukaan stage dan cuaca:

| | kering | hujan | salji | ais |
|---|---|---|---|---|
| tarmac | 1.00 | 0.75 | 0.50 | 0.30 |
| kerikil | 0.70 | 0.60 | 0.45 | 0.30 |

Angka ini titik mula untuk prototaip, bukan nilai akhir. Ia duduk dalam `surface.js` dan ditala dengan tangan.

Keluar jalan: melepasi bahu jalan memperlahankan kereta. Melepasi 12 meter dari garis tengah, kereta diletak semula di tengah jalan dalam keadaan berhenti dan ditahan dua saat. Jam tidak berhenti; masa yang hilang itulah penaltinya (R13.8).

Tiada jeda. Menu boleh dibuka semasa larian, tetapi jam terus berjalan — larian melawan masa yang boleh dijeda bukan lagi melawan masa.

### Stage

Dua belas stage dalam katalog (D12), setiap satu fail JSON:

```json
{
  "id": "s07",
  "name": "Lembah Kabus",
  "surface": "gravel",
  "length_m": 2180,
  "width_m": 7,
  "step_m": 5,
  "centreline": [[0,0,12.4],[5.0,0.1,12.5],[10.0,0.4,12.7]],
  "sectors": [436, 872, 1308, 1744, 2180],
  "par_ms": 78400,
  "scenery_seed": 90417
}
```

Disimpan dalam `resources/games/rally/stages/`, dengan manifes `resources/games/rally/stages.json` yang membawa `top_speed_mps` dan senarai ringkas stage. Dijana oleh `tools/build-stages.mjs` daripada titik kawalan yang ditulis tangan, dan **hasilnya dikomit**. Server tidak menjalankan JavaScript; ia hanya membaca JSON.

Garis tengah disampel setiap lima meter. Stage 2.2 km ialah kira-kira 440 titik, sembilan kilobait. Setiap titik ialah `[x, z, y]`: kedudukan di atas peta, kemudian ketinggian jalan di situ. Ketinggian dibawa dalam fail supaya klien dan server tidak perlu bersetuju tentang fungsi rupa bumi; server tidak menggunakannya langsung.

Koordinat model pemanduan: kereta yang menghala ke `+z` mempunyai `+x` di sebelah **kanan**, dan `lateral` positif bermaksud di kanan garis tengah. three.js meletakkan `+x` di sebelah kiri. Dunia dibina dalam koordinat model dan dicerminkan sekali sahaja dalam `view/scene.js`; tiada fail lain membawa tanda negatif. `TraceValidator` bekerja dalam koordinat model, sama seperti fail stage.

Fail yang sama dibaca oleh dua pihak, dan itulah sebab katalog dipilih berbanding penjanaan semasa bermain:

- `RallyGame::clientPayload()` menghantarnya kepada klien dalam jawapan start.
- `TraceValidator` menyemak jejak terhadapnya.

Kalau stage dijana dalam pelayar daripada benih, server hanya tahu benihnya. Ia tidak akan tahu panjang stage, jadi tiada lantai masa; dan tidak tahu bentuknya, jadi tiada semakan jejak.

`setupFor()` memilih stage bagi setiap pusingan secara bergilir daripada katalog, dikocok dengan id challenge supaya dua challenge tidak berjalan dalam susunan yang sama, dan tidak mengulang stage pusingan sebelumnya (R13.14). Waktu dan cuaca bergilir daripada set dalam `options`, atau tetap jika dikunci (D13).

```
floor_value = length_m ÷ top_speed_mps × 1000
limit_value = min(2 × par_ms, (entry_cutoff_seconds − 20) × 1000)
```

Lantai itu had fizikal: tiada kereta boleh menamatkan stage lebih pantas daripada memandu keseluruhannya pada kelajuan maksimum.

Had masa sentiasa dua puluh saat lebih pendek daripada cut-off entri. Dua puluh saat itu elaun untuk memuat adegan dan kiraan detik, dan itulah yang menjamin larian yang bermula pada saat terakhir entri dibuka masih tamat sebelum pusingan tamat (R4.5). Dengan cut-off lalai 180 saat, had masa ialah 160 saat — kira-kira dua kali masa par, cukup untuk orang yang bermain kali pertama.

Harganya: tiga minit terakhir setiap pusingan tidak boleh dimulakan larian baharu. Dalam pusingan 60 minit itu lima peratus; dalam pusingan 15 minit ia dua puluh peratus. Staf yang memilih pusingan pendek patut tahu ini, dan borang challenge menyatakannya di sebelah medan itu.

### Waktu dan cuaca

| | Penglihatan | Cengkaman |
|---|---|---|
| Siang cerah | penuh | permukaan sahaja |
| Senja | cahaya rendah, bayang panjang | permukaan sahaja |
| Malam | lampu kereta sahaja; penanda selekoh memantul | permukaan sahaja |
| Hujan | jarak pandang sederhana, partikel | lajur hujan |
| Kabus | jarak pandang pendek | permukaan sahaja |
| Salji | partikel, jalan putih | lajur salji; ais pada sektor tertentu |

Waktu dan cuaca bebas antara satu sama lain, jadi malam bersalji dan senja berkabus kedua-duanya gabungan yang sah.

**Seperti yang dibina (Fasa 9):**

- Dua belas stage, enam tarmac dan enam kerikil, par 76–83 saat. s01 kekal seperti yang ditulis tangan (jejak ujian di `tests/Fixtures/rally` dipandu di atasnya); sebelas lagi bermula sebagai jalan rawak berbenih dan titiknya ditulis penuh dalam `build-stages.mjs` supaya boleh dialih dengan tangan. Kerikil lebih pendek (1.35–1.85 km) kerana lebih perlahan.
- Logik membina dan menyemak stage dipindah ke `tools/stage-lib.mjs`. Builder kini menolak stage yang (a) selekoh lebih ketat daripada 14 m, (b) jalannya lalu dalam 40 m daripada dirinya sendiri, atau (c) tidak dapat ditamatkan oleh pemandu automatik dalam SETIAP cuaca dengan masa di bawah 1.7 × par (had masa pusingan ialah 2 × par).
- Cengkaman: `ice` dibuang, `fog` ditambah (tarmac 0.90, kerikil 0.66) supaya klien mengenali keempat-empat cuaca yang server gilirkan. Sebelum ini cuaca kabus jatuh kepada "clear" di klien. Baris "ais pada sektor tertentu" dalam jadual di atas TIDAK dibina.
- Rupa: `view/conditions.js` mengira satu objek daripada (waktu, cuaca) yang dibaca oleh langit, cahaya, kabus, tanah, jalan, pemandangan dan kereta. Waktu menetapkan cahaya; cuaca menyelubunginya dengan kelabu, merapatkan kabus dan menambah partikel. Jalan basah menggunakan bahan berkilat yang memantulkan langit; salji memutihkan tanah, jalan dan batu, dan menyembunyikan semak.
- Lampu kereta: satu SpotLight dan satu PointLight dekat, dibuat hanya pada senja dan malam (menambah lampu kemudian akan membina semula semua bahan di tengah larian). Pemantul pada tiang selekoh dilukis tanpa cahaya, jadi paling terang dalam gelap.
- Partikel hujan dan salji: satu draw call; titik diletak sekali dan dialih oleh shader, dibalut dalam kotak di sekeliling kamera. Saiz emping dihadkan supaya yang dekat lensa tidak menjadi besar.
- Pemandangan baharu: bal jerami di luar selekoh di bawah 45 m, dan kumpulan penonton (selepas gerbang mula, di sekitar penamat, dan hingga tujuh kumpulan di sisi dalam selekoh). Penonton menggunakan penjana rawak sendiri supaya pokok sedia ada tidak beralih.
- Bunyi (`audio.js`): enjin dua osilator mengikut kelajuan dan gear, tayar menggelongsor, bunyi jalan (kerikil lebih kuat), hujan di bumbung, bip lampu mula. Butang bunyi di sebelah butang skrin penuh (bertindan dalam mod menegak), dan kekunci M; pilihan disimpan dalam `localStorage`. Tiada bunyi dalam Replay.
- Test Drive kini memilih stage, waktu dan cuaca dari panel mula (atau `?stage=&time=&weather=`). Setiap stage menjadi fail kecil yang dimuat apabila dipilih; pemain challenge tidak memuat turun satu pun.

### Kawalan dan paparan

- **Papan kekunci:** anak panah atau WASD, Space brek tangan, R letak semula.
- **Sentuh:** stereng, brek dan brek tangan sebagai butang pada skrin; susunannya bergantung pada orientasi (lihat di bawah). Pendikit automatik secara lalai pada sentuh, kerana tiga jari serentak pada telefon terlalu banyak untuk orang yang bermain kali pertama.
- **HUD:** masa, lima sektor dengan delta berbanding larian terbaik pemain dalam pusingan ini, kelajuan, nombor percubaan.

### Orientasi telefon

Game mengikut orientasi yang peranti laporkan (D15). Menegak dan melintang kedua-duanya disokong sepenuhnya; tiada satu pun dipaksa dan tiada skrin "pusingkan telefon anda".

Memaksa melintang kelihatan lebih mudah, dan ia cadangan pertama saya. Ia salah atas dua sebab. Pelayar tidak membenarkan halaman web mengunci orientasi kecuali dalam skrin penuh, dan Safari pada iPhone tidak membenarkannya langsung. Dan telefon yang putarannya dikunci oleh pemiliknya kekal menegak walaupun dipusing, jadi gesaan itu tidak akan pernah hilang — pengunjung booth itu tersekat sebelum bermain.

Orientasi hanya menyentuh `view/`, `input/touch.js` dan `hud.js`. `sim/` tidak tahu telefon itu menegak atau melintang, jadi fizik, cengkaman, jejak dan semakan server sama dalam kedua-duanya (R13.16).

| | Melintang | Menegak |
|---|---|---|
| Kamera | Di belakang kereta, medan pandang lebar | Lebih tinggi dan condong ke bawah; kereta di sepertiga bawah skrin, jalan di hadapan mengisi bahagian atas |
| Medan pandang | Menegak 60° | Menegak dikira supaya medan pandang mendatar tidak kurang daripada 50° |
| Stereng | Kiri dan kanan, di sebelah kiri skrin | Kiri di sudut bawah kiri, kanan di sudut bawah kanan — satu ibu jari setiap satu |
| Brek dan brek tangan | Sebelah kanan skrin | Di tengah bawah, antara dua butang stereng |
| HUD | Masa di kanan atas, sektor di tengah atas, kelajuan di tengah bawah | Masa dan sektor disusun di atas; kelajuan di atas butang |

Kamera three.js mengambil medan pandang **menegak**. Pada skrin menegak yang sempit, nilai yang sama memberi pandangan mendatar yang terlalu sempit untuk nampak selekoh, jadi medan pandang menegak dikira semula daripada nisbah skrin setiap kali saiz berubah. Hasil sampingannya baik untuk rali: skrin menegak menunjukkan lebih jauh ke hadapan.

`layout.js` mendengar perubahan saiz dan orientasi, kemudian melakukan tiga perkara: menukar saiz pelukis dan nisbah kamera, menukar kelas susunan pada HUD dan butang, dan mengira semula medan pandang. Semasa larian, itu sahaja yang berlaku. Jam, kereta dan percubaan tidak disentuh (R13.15), dan butang yang sedang ditekan dilepaskan supaya stereng tidak tersangkut ke satu arah selepas susunan bertukar.

Halaman main menggunakan `100dvh` dan `env(safe-area-inset-*)`, supaya bar alamat pelayar dan takuk skrin tidak menutup masa atau butang (R13.17). Butang skrin penuh ditawarkan di mana pelayar menyokongnya; game tidak bergantung padanya, kerana Safari pada iPhone tidak menyokongnya.

Bilangan piksel yang dilukis sama dalam kedua-dua orientasi, jadi resolusi dinamik berkelakuan sama.

### Rupa dan prestasi

Realistik bergaya, bukan foto-realistik. Tiada satu pun fail model atau gambar: kereta, pokok, belukar dan batu dibina daripada bentuk dalam kod, dan setiap tekstur (tar, kerikil, bahu jalan, rumput, daun, awan) dilukis pada kanvas daripada penjana berbenih semasa halaman dibuka, jadi tiada apa-apa milik pihak ketiga untuk dilesenkan (R13.9) dan tiada apa-apa untuk dimuat turun sebelum larian pertama. Bunyi disintesis; tiada fail audio.

Lapisan rupa, mengikut kos:

| Lapisan | Cara | Bila dimatikan |
|---|---|---|
| Tekstur permukaan | kanvas 256 px berjubin, mipmap, anisotropi hingga 4 | tidak pernah |
| Langit | kubah mengikut kamera; kecerunan, matahari dan awan dalam shader; warna ufuk sama dengan kabus | tidak pernah |
| Cat dan cermin kereta | bahan PBR dengan pantulan langit yang dirakam sekali semasa mula | tidak pernah (satu objek sahaja) |
| Pemetaan ton | ACES, supaya putih di bawah matahari tidak terpotong | tidak pernah |
| Bayang sebenar | satu peta bayang (2048 px; 1024 px pada peranti sentuh) meliputi 110 m di sekitar jalan di hadapan kereta, digerakkan sepiksel demi sepiksel supaya tidak berkelip | yang pertama dikorbankan |

Resolusi dalaman kekal sebagai tuil prestasi utama: bila masa bingkai melebihi sasaran, ia diturunkan satu tingkat; bila ada ruang, ia naik semula (R13.12). Tetapi sebelum ia dibenarkan turun melepasi 740 px, bayang dimatikan dahulu. Bayang dimatikan tanpa menyusun semula mana-mana shader (peta bayang berhenti dikemas kini dan diberi berat sifar), kerana penyusunan semula di tengah larian ialah jeda yang boleh menamatkan larian itu. Tompok gelap di bawah kereta mengambil alih. `?quality=low|high` memaksa satu keadaan untuk ujian.

Kabus menyembunyikan had jarak lukis.

Sebelum percubaan dibelanjakan, klien menyemak WebGL tersedia dan menjalankan adegan kosong selama sesaat untuk mengukur kadar bingkai. Kalau gagal, pemain diberitahu dan `attempts` tidak dipanggil (R13.13).

### Jejak dan semakannya

Klien merakam pada 10 Hz:

```json
{
  "v": 1,
  "samples": [[0, 0, 0, 0], [100, 12, 3, 4]],
  "resets": [[41200, 412]],
  "splits": [15210, 31480, 46902, 62377, 78655],
  "total": 78655
}
```

Setiap sampel ialah `[ms, x_cm, z_cm, arah_persepuluh_darjah]`, integer. Larian 90 saat ialah 900 sampel, kira-kira 20 KB.

Jejak **kedudukan**, bukan rakaman input. Rakaman input lebih kecil dan boleh dimainkan semula dengan tepat, tetapi hanya jika fizik memberi hasil bit-demi-bit yang sama pada setiap enjin JavaScript, dan `Math.sin` tidak menjanjikan itu merentas Chrome dan Safari. Jejak kedudukan boleh ditayang semula pada mana-mana peranti dan boleh disemak oleh PHP.

`TraceValidator` menyemak, dalam PHP, tanpa menjalankan fizik:

| Semakan | Gagal |
|---------|-------|
| Masa sampel menaik, selang kira-kira 100 ms, bilangan sepadan dengan `total` | rejected |
| Sampel pertama di garis mula; sampel terakhir melepasi garis tamat | rejected |
| Jarak antara dua sampel berturut ÷ masa ≤ kelajuan maksimum × 1.15 | rejected |
| Kemajuan sepanjang garis tengah tidak melompat ke hadapan | rejected |
| Setiap sampel dalam 12 m + margin dari garis tengah | rejected |
| Lompatan kedudukan hanya pada `resets`, dan mendarat di garis tengah tanpa maju | rejected |
| Masa melintasi setiap tanda sektor sepadan dengan `splits` | rejected |
| Pecutan antara sampel melebihi kemampuan kereta | flagged |
| Purata kelajuan dalam ambang yang ditetapkan dari lantai | flagged |
| `server_elapsed` melebihi masa yang dilaporkan lebih daripada elaun muat dan kiraan detik (cadangan 20 saat) | flagged |

Baris terakhir menutup satu lubang yang ditemui semasa prototaip: **gerak perlahan**. Jam larian ialah kiraan langkah, bukan bacaan jam dinding. Kalau klien hanya menjalankan satu langkah setiap bingkai, telefon yang dilambatkan dengan sengaja (atau tab yang dicekik) memberi pemain lebih masa sebenar untuk setiap saat game, dan masa yang dilaporkan tetap kelihatan sah. Dua pertahanan:

- **Klien** menjalankan sebanyak langkah yang masa sebenar telah berlalu pada setiap bingkai, jadi telefon perlahan mendapat gambar yang tersentak, bukan jam yang perlahan. Jurang antara dua bingkai yang melebihi satu saat menamatkan larian (`interrupted`): tiada siapa memegang stereng sepanjang jurang itu. Bertukar ke aplikasi lain ialah punca biasa, dan percubaan itu hangus, selaras dengan peraturan tiada jeda.
- **Server** tidak mempercayai klien tentang perkara di atas. Ia membandingkan masa yang dilaporkan dengan `server_elapsed`. Larian yang jujur berbeza hanya sebanyak masa muat dan kiraan detik tiga saat; jurang yang lebih besar ditanda untuk dilihat staf, bukan ditolak, kerana rangkaian yang perlahan semasa menghantar keputusan menghasilkan corak yang sama.

Kemajuan dikira dengan mengunjurkan setiap sampel ke segmen garis tengah terdekat dalam tetingkap kecil di hadapan kedudukan sebelumnya: 900 sampel kali kira-kira dua puluh segmen. Itu beberapa milisaat dalam PHP.

**Seperti yang dibina (Fasa 5)** — `resources/js/games/rally/trace.js` dan `App\Games\Rally\TraceValidator`:

- **Masa sampel disemak tepat, bukan "kira-kira".** Perakam ialah kiraan langkah, jadi sampel jatuh pada 0, 100, 200 ms dan seterusnya, kemudian satu sampel terakhir yang dicap dengan masa tamat (`total`). Jurang terakhir antara 1 dan 100 ms. Dengan masa yang tetap, bilangan sampel ditentukan oleh `total`, dan itulah yang menangkap rakaman yang dipotong di tengah. `total` mesti sama dengan keputusan yang dituntut.
- **Sampel terakhir** diambil pada hujung langkah ia jatuh, jadi semakan kelajuan memberinya satu langkah (17 ms) tambahan.
- **Unjuran sama dengan `Stage.project`** dalam `sim/stage.js`, termasuk tetingkapnya (4 segmen ke belakang, 14 ke hadapan). Menyemak dengan cara berbeza daripada game akan memanggil larian jujur "keluar jalan".
- **Lompatan kemajuan** dihadkan pada 40 m bagi setiap sampel. Itu jauh lebih daripada 5 m yang kereta bergerak, dengan sengaja: kemajuan diukur pada garis tengah, dan kereta di sebelah dalam selekoh paling ketat (jejari 14 m) mendapat beberapa meter garis tengah bagi setiap meter yang dilaluinya. Semakan kelajuan yang mengehadkan jarak sebenar; semakan ini hanya menolak rakaman yang melompat sepanjang jalan.
- **Kembali ke jalan** disemak lebih ketat daripada jadual di atas: pendaratan mesti di garis tengah (1 m), pada jarak yang dicatat (±3 m), tanpa maju; dan kereta mesti **diam dua saat** selepasnya. Tanpa semakan terakhir itu, klien yang diubah boleh melangkau penalti. Dua kembali-ke-jalan tidak boleh lebih rapat daripada dua saat.
- **Split** mesti sama antara badan permintaan dan jejak, menaik, berakhir pada `total`, dan setiap satu jatuh antara dua sampel yang mengapit tanda sektornya (toleransi 150 ms).
- **Flag pecutan:** kelajuan bertambah lebih 1.6 m/s antara dua persepuluh saat (enjin memberi 0.85 paling banyak).
- Sebab penolakan: `trace_malformed`, `trace_timing`, `trace_start`, `trace_finish`, `trace_speed`, `trace_progress`, `trace_off_road`, `trace_reset`, `trace_splits`. Flag: `acceleration`, `near_floor`, `clock_gap`.
- **Apa yang tidak ditangkap:** rakaman yang cukup perlahan, cukup licin dan di atas jalan akan lulus, tidak kira siapa atau apa yang menghasilkannya. Lantai, kelajuan maksimum dan flag menjadikan masa mustahil tidak boleh dihantar dan masa yang tidak munasabah kelihatan kepada staf. Ia tidak membuktikan seseorang memegang stereng.
- Fixture ujian (`tests/Fixtures/rally`) dirakam oleh model pemanduan sendiri dalam Node: `npm run build:trace-fixtures`. Jalankan semula selepas mengubah `sim/` atau membina semula stage.

Butang Replay pada skrin Leaderboard memuatkan klien yang sama dalam mod tayang, yang menggerakkan kereta sepanjang sampel dan tidak menjalankan fizik.

---

## Pengendalian ralat

| Keadaan | Kelakuan |
|---------|----------|
| Suis induk mati | Setiap alamat awam game 404. Skrin admin terus berfungsi. |
| Buka challenge dengan senarai semak belum lulus | Ditolak, dengan item yang gagal. |
| Tetingkap bukan gandaan penuh pusingan | Ditolak, menyatakan panjang pusingan terakhir. |
| Ubah pusingan atau percubaan selepas ada percubaan direkod | Ditolak, dengan sebab. |
| Nyahaktif game yang challenge terbuka gunakan | Ditolak, menamakan challenge itu. |
| E-mel kod gagal dihantar | Pemain diberitahu; kod dibakar supaya cubaan semula tidak ditahan. |
| Kod salah melebihi had | Kod dibakar; minta yang baharu. |
| Mula percubaan dengan baki sifar | Ditolak, menyatakan bila pusingan seterusnya bermula. |
| Mula percubaan selepas entri ditutup | Ditolak, menyatakan bila pusingan seterusnya bermula. |
| Mula percubaan sedang satu lagi berjalan | Ditolak. |
| Finish dengan token yang sudah dipakai | Ditolak. |
| Finish selepas pusingan tamat + grace | `rejected: late`. Percubaan kekal dibelanjakan. |
| Keputusan gagal semakan | Pemain diberitahu larian tidak dapat disahkan. Sebab hanya untuk staf. |
| Void sedang pemenang pusingan disahkan | Ditolak sehingga pengesahan ditarik. |
| Tarik pengesahan sedang hadiah sudah dituntut | Ditolak. |
| Claim hadiah yang sudah dituntut | Ditolak, menyatakan siapa dan bila. |
| Pelayar tanpa WebGL atau terlalu perlahan | Diberitahu sebelum percubaan dibelanjakan. |

Semua penolakan kembali dengan sebab dalam perkataan biasa. Tiada satu pun meninggalkan baris separuh siap.

---

## Prestasi

Satu booth dengan tiga ratus pengunjung sehari bermakna beberapa puluh pemain serentak pada kemuncaknya. Itu beban yang kecil, dan reka bentuk ini disasarkan untuknya.

- **Papan:** satu bacaan cache setiap tanya; query sebenar paling kerap sekali setiap lima saat bagi setiap challenge. Seratus telefon bertanya setiap sepuluh saat ialah sepuluh request sesaat, setiap satu tanpa sesi.
- **Start dan finish:** satu transaksi pendek setiap satu. Semakan jejak beberapa milisaat.
- **Settle:** sekali bagi setiap pusingan. Seratus pemain dengan tiga percubaan ialah tiga ratus baris dibaca dan seratus ditulis.
- **Klien:** bundle game dimuat sekali dan dicache oleh pelayar; stage tiba dalam jawapan start.

Cache di sini `database`, jadi bacaan cache itu sendiri satu query. Ia masih jauh lebih murah daripada membina papan, dan tidak memerlukan apa-apa perkhidmatan baharu.

Selang tanya papan ialah tetapan. Kalau challenge dibuka kepada orang ramai di luar acara dan beban naik, itu tuil pertama.

---

## Had yang diketahui

Ini perlu dinyatakan sebelum hadiah dijanjikan atas papan kedudukan ini:

- **Penipuan tidak boleh dihalang sepenuhnya.** Game berjalan dalam pelayar pemain. Semakan di sini menolak masa yang mustahil dan jejak yang tidak munasabah, dan itu menghentikan penipuan yang mudah. Seseorang yang menulis program untuk memandu dengan sempurna akan menghasilkan jejak yang sah. Pertahanan terhadapnya ialah tanda `flagged`, butang Replay, dan peraturan bahawa hadiah dituntut sendiri di booth.
- **Satu orang boleh ada banyak e-mel.** Kod sertai di booth dan tuntutan sendiri mengehadkan ini; tiada apa yang menghapuskannya.
- **Kod log masuk bergantung pada e-mel sampai dengan cepat.** Booth pass wujud kerana itu.
- **Keupayaan hosting kongsi tidak diukur.** Angka dalam bahagian Prestasi ialah anggaran. Raptai dengan beban sebenar ialah tugas dalam fasa terakhir, bukan andaian.
- **Telefon lama mungkin tidak mampu.** Sasaran ialah telefon Android pertengahan. Di bawah itu, pemain diberitahu sebelum percubaan dibelanjakan.

---

## Strategi ujian

**Unit, tanpa HTTP dan tanpa pangkalan data di mana boleh:**

- `RoundClock` — sebelum, semasa, selepas; sempadan pusingan pada milisaat; cut-off entri; pusingan terakhir.
- `PointsTable` — setiap tempat; di luar jadual; mata penyertaan.
- `TraceValidator` — jejak sah lulus; setiap baris jadual semakan ada jejak yang gagal kerananya dan hanya kerananya.
- `RallyGame::setupFor` — tiada stage berulang berturut; lantai dan had dikira betul; gabungan dikunci dihormati.
- `sim/` dalam Node — input sama memberi larian sama; kereta tidak melepasi kelajuan maksimum; cengkaman rendah memanjangkan jarak brek.

**Feature, dengan pangkalan data:**

- Had percubaan: yang keempat ditolak; percubaan dikira walaupun tidak pernah finish; pusingan baharu mengisi semula.
- Dua start serentak untuk percubaan terakhir menghasilkan satu percubaan.
- Finish: token dipakai dua kali; masa lebih panjang daripada jam server; di bawah lantai; lewat.
- `RoundSettler`: dipanggil dua kali menghasilkan satu set keputusan; beberapa pusingan tertunggak diselesaikan mengikut susunan; seri dipecahkan oleh siapa dahulu.
- Void selepas settle mengira semula pusingan itu dan tidak menyentuh pusingan lain.
- Dua challenge `open` serentak: keputusan satu tidak muncul dalam yang satu lagi.
- Kod log masuk: betul, salah, tamat tempoh, habis cubaan, had hantar semula, penghantaran gagal boleh dicuba semula.
- Pemain yang tidak masuk dihantar ke `games.join`, bukan `admin.login`.
- Suis induk mati: setiap route awam 404; pautan header tiada.
- Setiap permission menolak pengguna yang tidak memilikinya, pada route dan dalam controller.
- Tiada e-mel dalam mana-mana jawapan `board.json`.
- Persetujuan pemasaran: ditanda mencipta `campaign_contacts` dengan sumber game; tidak ditanda tidak mencipta apa-apa dan tidak mematikan persetujuan sedia ada.
- Pemenang yang disahkan tidak berubah selepas pemain menukar nama paparan.

---

## Keputusan dan sebabnya

**Pusingan, bukan reset.** Memadam markah setiap jam bermakna hadiah terkumpul mustahil dan pertikaian tentang siapa menang pukul tiga tidak boleh dijawab. Pusingan memberi kedua-dua mod hadiah daripada satu rekod.

**Kedudukan ditukar kepada mata.** Masa rali 1:39.243 dan markah game lain tidak boleh dijumlahkan. Rank boleh. Itu juga yang membolehkan game kedua menyertai papan terkumpul tanpa formula penukaran.

**Jam, bukan cron.** `DEPLOY.md` sendiri mencatat scheduler memerlukan baris cron yang mungkin tiada. Pusingan yang bergantung padanya akan berhenti bertukar tanpa sebarang ralat.

**Diselesaikan oleh request pertama.** Papan awam ditanya setiap beberapa saat selagi ada seorang penonton, jadi "request pertama selepas pusingan tamat" tiba dalam beberapa saat. Kalau tiada sesiapa menonton, tiada sesiapa menunggu keputusan itu.

**Percubaan dibelanjakan semasa mula.** Kalau ia dibelanjakan semasa tamat, menutup tab pada selekoh yang teruk ialah percubaan percuma.

**Finish dengan token, tanpa sesi.** Sesi yang tamat di tengah larian tidak boleh menelan keputusan yang sah.

**Masa rasmi daripada klien, dihadkan oleh server.** Jam server merangkumi masa muat. Menggunakannya terus menghukum telefon perlahan.

**Katalog stage, bukan penjanaan dalam pelayar.** Server mesti tahu panjang dan bentuk stage untuk menyemak apa-apa.

**Jejak kedudukan, bukan rakaman input.** Tayangan semula tepat memerlukan fizik yang deterministik merentas enjin JavaScript, dan itu tidak dijamin.

**`GamePlayer` berasingan daripada `User`.** Staf dan orang awam ialah dua populasi dengan dua set peraturan. Satu jadual bermakna setiap semakan permission perlu ingat perbezaannya.

**Middleware `player` sendiri.** `auth` menghantar tetamu ke log masuk admin, dan itu ditetapkan sekali untuk seluruh aplikasi.

**Kelas game dalam config, bukan dalam jadual.** Nama kelas dalam pangkalan data ialah cara memilih kod yang dijalankan dengan satu `UPDATE`.

**Pemenang provisional dikira, pemenang disahkan disalin.** Yang pertama mesti berubah bila keputusan dibatalkan. Yang kedua mesti tidak berubah langsung.

**Hall of Fame game di alamat sendiri.** `/hall-of-fame` memaparkan juara yang staf terbitkan selepas kejohanan. Papan yang dikira sendiri daripada game pelayar ialah perkara lain, dan pelawat tidak patut perlu meneka yang mana satu.

**Tiada jeda dalam larian.** Jeda dalam perlumbaan melawan masa ialah masa berfikir percuma.

**Ikut putaran peranti, tidak memaksa orientasi.** Halaman web tidak boleh mengunci orientasi pada iPhone, dan telefon yang putarannya dikunci tidak boleh mematuhi gesaan untuk dipusing. Menyokong kedua-duanya ialah satu-satunya pilihan yang tidak menyekat sesiapa.

**Orientasi bukan tetapan challenge.** Tetapan "menegak sahaja" atau "melintang sahaja" akan mengembalikan masalah yang sama untuk separuh pemain. Tetapan yang hanya boleh menyusahkan tidak patut wujud.

**Permission disemak dua kali.** Route dan controller, seperti Tournament.
