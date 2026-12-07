# Deploying to cPanel

## Where the files go

Laravel serves from `public/`. Everything else must sit outside the web root,
because `.env` holds the `APP_KEY` and the database password and a web server will
happily hand it over as plain text.

There are two ways to arrange that. The first is cleaner; use it if cPanel lets you.

### Option 1: point the document root at `public/`

cPanel, **Domains**, find the domain, set **Document Root** to `public_html/public`.

Nothing else to do. `.env` is then above the document root and unreachable.

### Option 2: move the application above the web root

For the cases where the primary domain's document root cannot be changed.

```bash
cd ~
mkdir -p smartcreative
mv public_html/* public_html/.[!.]* smartcreative/ 2>/dev/null
mv smartcreative/public/* smartcreative/public/.htaccess public_html/
```

Then edit `public_html/index.php` and repoint the two requires:

```php
require __DIR__.'/../smartcreative/vendor/autoload.php';
$app = require_once __DIR__.'/../smartcreative/bootstrap/app.php';
```

### If the clone is already sitting in `public_html`

The `.htaccess` in the root of this repository rewrites everything into `public/`
and denies the sensitive files, so a wrong layout is safe rather than exposed. It
is a guard, not the fix. Do Option 1 or 2 when you can, then delete it.

## First run

```bash
composer install --no-dev --optimize-autoloader

cp .env.example .env
php artisan key:generate
```

Then edit `.env`. The settings that matter on cPanel:

```
APP_ENV=production
APP_DEBUG=false          # true here prints the database password on any error page
APP_URL=https://your-domain

DB_HOST=localhost        # NOT 127.0.0.1
DB_DATABASE=...
DB_USERNAME=...
DB_PASSWORD=...
```

`DB_HOST` is the one that catches people. With `127.0.0.1` PHP opens a TCP socket to
port 3306, and cPanel usually has nothing listening there, which surfaces as
`SQLSTATE[HY000] [2002] Connection refused`. With `localhost` PHP uses the unix
socket instead. If it still refuses, find the socket and name it directly:

```bash
mysql_config --socket        # or: mysqladmin variables | grep socket
```

```
DB_SOCKET=/var/lib/mysql/mysql.sock
```

`APP_URL` has to be the canonical host exactly, with no `www.` and no trailing slash:

```
APP_URL=https://smartcreative.my
```

It is not cosmetic. Signed links carry a signature computed over the whole URL
including the host, so if `APP_URL` says `www.` and the visitor is on the bare
domain, or the other way round, the signature will not validate and the link
answers 403. The order confirmation, the cash on delivery receipt and the
registration payment links are all signed. CHIP is also registered against the bare
domain, and it refuses a callback on any port other than 80 or 443.

`public/.htaccess` sends `www.smartcreative.my` to the bare domain with a 301 so a
visitor who types www still lands somewhere the signatures hold.

Forcing plain HTTP to HTTPS is deliberately not in `.htaccess`. Use the **Force HTTPS
Redirect** toggle in cPanel's Domains screen instead. Doing it with a
`RewriteCond %{HTTPS} off` rule loops forever behind a proxy that terminates TLS,
such as Cloudflare, because `%{HTTPS}` reads `off` on a connection the visitor sees
as secure, and this application does not configure trusted proxies.

## Schema and the first account

```bash
php artisan migrate --force
php artisan db:seed --class=RolesAndPermissionsSeeder --force
php artisan db:seed --class=AdminUserSeeder --force
php artisan db:seed --class=PointRuleSeeder --force
php artisan db:seed --class=GameCatalogueSeeder --force
```

The admin account is taken from `ADMIN_USERNAME` and `ADMIN_PASSWORD` in `.env`.
Change the password after the first sign in, and take those two lines out.

## Storage

```bash
php artisan storage:link
```

`public/storage` is a symlink, so it cannot be committed and has to be recreated on
every deployment. Uploaded posters, team logos, branding images and match proofs are
served through it; without this they all 404.

## Caches

```bash
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

Run these last, and run `php artisan config:clear` **before** editing `.env` again.
A cached config ignores `.env` entirely, which is why a corrected database password
sometimes appears to change nothing.

## Assets

`public/build` is committed, so there is nothing to compile on the server. If you
change any CSS or JavaScript, run `npm run build` locally and commit the result.

## Queue

`QUEUE_CONNECTION=database`, and a worker is required. Without one, every
registration confirmation, payment reminder and text message is written to the
`jobs` table and sits there. The registration itself is saved and correct; only the
messages are stranded, which is a failure nobody notices until a participant says
they were never told.

What needs the worker:

| Sent by | Queued | Needs a worker |
| --- | --- | --- |
| Participant and manager email | `Mail::to()->queue()` in `EventNotifier::queue()` | Yes |
| Participant and manager SMS | `SendTemplateSms::dispatch()` | Yes |
| Campaign messages | `SendCampaignMessage::dispatch()` | Yes, unless Send Now |
| Telegram staff alerts | not queued, `TelegramNotifier::post()` calls the API inline | No |

Scoring, draw generation and publishing all run inside the request that asked for
them, so those are unaffected. Campaign Send Now uses `dispatchSync` and also does
not need a worker.

The message log on a registration reports **Queued** until the worker runs. Status
becomes `sent` in `EventTemplateMail::build()` for email and
`SendTemplateSms::handle()` for SMS, both of which only execute inside the worker.
A row stuck on Queued therefore means the worker is not running, not that the
message was refused.

### Running the worker on cPanel

Shared cPanel hosting has no Supervisor, and a `queue:work` started over SSH dies
with the session. Use a cron job that drains the table and exits.

Resolve the PHP binary first. Do not assume a version:

```bash
readlink -f $(command -v php)     # the real binary, symlinks followed
command -v flock                  # confirm flock exists
```

`readlink -f` matters because `/usr/local/bin/php` on cPanel is often a wrapper that
picks a MultiPHP version from the working directory, and cron does not run in the
same directory or with the same `PATH` as your shell. Resolve it once and put the
absolute path in the cron line.

cPanel, **Advanced**, **Cron Jobs**, **Once Per Minute** (`* * * * *`):

```bash
<FLOCK> -n <HOME>/queue.lock <PHP> <HOME>/public_html/artisan queue:work --stop-when-empty --tries=3 --timeout=60 >> <HOME>/public_html/storage/logs/queue.log 2>&1
```

Substitute the paths the two commands above printed. Use absolute paths throughout
rather than `~`: cPanel's cron does not reliably expand a tilde, and a cron line that
fails on path expansion fails silently.

- `--stop-when-empty` drains the table then exits, so no process is left hanging.
- `flock -n` makes a run exit immediately if the previous one is still going.
  Without it a slow batch stacks a new PHP process every minute until the host
  suspends the account. `flock` creates the lock file itself; it does not need to
  exist beforehand.
- `--tries=3` matches `$tries` on `EventTemplateMail` and `SendTemplateSms`. After
  three failures the job lands in `failed_jobs` and the notification row turns
  **Failed** carrying the reason, written by the `failed()` method on each class.
- Redirecting output is not optional. Without it cPanel emails the cron output every
  minute.

On the current deployment those two commands resolved to `/usr/local/bin/php`
(PHP 8.3.33) and `/bin/flock`, with the home directory at `/home/smartcre`, giving:

```bash
/bin/flock -n /home/smartcre/queue.lock /usr/local/bin/php /home/smartcre/public_html/artisan queue:work --stop-when-empty --tries=3 --timeout=60 >> /home/smartcre/public_html/storage/logs/queue.log 2>&1
```

Note `/bin/flock`, not `/usr/bin/flock`. Resolve both again on any other host instead
of copying these.

Run that line by hand once before saving it as a cron job. `/usr/local/bin/php` is a
regular file rather than a symlink on cPanel, which means it can be a wrapper that
selects a MultiPHP version from the working directory. `cd / && /usr/local/bin/php -v`
proves which version cron will actually get.

If `flock` is missing, drop it and bound the run by time instead, which prevents
pile-up in a different way:

```bash
<PHP> <HOME>/public_html/artisan queue:work --max-time=50 --tries=3 --timeout=60 >> <HOME>/public_html/storage/logs/queue.log 2>&1
```

Check it took:

```bash
cd ~/public_html
php artisan queue:work --once -v            # force one job, watch what happens
php artisan tinker --execute="echo DB::table('jobs')->count();"
tail -20 storage/logs/queue.log
```

Jobs in the table do not expire, so messages stranded before the cron existed go out
on its first run without anyone pressing Send Again.

## Backups

One archive holds the whole database and everything uploaded:

```
backup-2026-10-09-030000-auto.zip
  database.sql.gz   the database, dumped consistently and gzipped
  files/public/     storage/app/public
  files/private/    storage/app/private, minus the backups folder itself
  manifest.json     what this archive is: when, which database, row counts per table
```

They are written to `storage/app/private/backups`, which is outside `public/` and has
no route serving it, so an archive is never fetchable over HTTP. The folder is
git-ignored, so one can never be committed. Download them from General Config,
**Backup & Restore**, which records who did it: an archive carries every
participant's identity card number and every password hash in the system.

Taking a backup works. **Restoring from one is not built yet**, deliberately.

```bash
cd ~/public_html
php artisan backup:run                  # a manual archive, kept until you delete it
php artisan backup:run --type=auto      # what the scheduler runs, pruned to the last 7
```

Both print the file name, its size and which method dumped it. Over SSH this needs
no browser and no sign in, which is the way to take an archive before doing anything
you are nervous about.

### mysqldump

The dump is taken by `mysqldump`, and the password is never put on its command line:
on shared hosting every other account can read the process list. It goes into a
temporary option file at 0600, named with `--defaults-extra-file`, deleted as soon as
the dump ends.

Cron does not run with the same `PATH` as your shell, so resolve the binary and name
it absolutely, the same way the queue worker's PHP binary is:

```bash
command -v mysqldump
```

On the current deployment that resolved to `/bin/mysqldump`, giving:

```
BACKUP_MYSQLDUMP=/bin/mysqldump
```

Run `php artisan config:clear` before editing `.env` and `php artisan config:cache`
after, for the reason the Caches section above gives: a cached config ignores `.env`
entirely, so an added line appears to do nothing.

If `mysqldump` cannot be found or cannot run, the backup fails loudly, says why in
`storage/logs` and in the activity log, and leaves no file behind. A half-written
archive is worse than none, because it looks like a backup.

### The nightly backup

An automatic backup at 03:00 Malaysian time needs a **second** cron job. The queue
worker's line does not run the scheduler, and without this line the nightly backup
never happens — no error, no empty file, nothing to suggest it was expected.

cPanel, **Advanced**, **Cron Jobs**, **Once Per Minute** (`* * * * *`):

```bash
* * * * * /usr/local/bin/php /home/smartcre/public_html/artisan schedule:run >> /home/smartcre/public_html/storage/logs/schedule.log 2>&1
```

Once a minute is correct and is not a typo: `schedule:run` wakes up, sees nothing is
due and exits. Redirecting the output is not optional, for the same reason the queue
line redirects its own.

Check it took:

```bash
php artisan schedule:list      # shows backup:run --type=auto and its next run time
tail -20 storage/logs/backup.log
```

The hour is read on the display clock from General Config, Timezone, not UTC.
`config/app.php` is hardcoded to UTC, so a schedule without that conversion would
fire at 11:00 in Malaysia, in the middle of the working day, with a long read running
against a live database while people are registering.

The newest 7 automatic archives are kept and older ones are pruned by the same run.
Archives you take by hand are never pruned.

### A backup on the same server is not a backup

It is on the same disk, in the same account, under the same quota. A host failure, a
suspension or a mistaken `rm` takes the archives with the site. Download a copy
regularly and keep it somewhere else. Seven full archives also add up, and the tab
shows the running total for exactly that reason.

## Upgrading

```bash
cd /path/to/the/application
php artisan down
git pull
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan db:seed --class=RolesAndPermissionsSeeder --force
php artisan db:seed --class=GameCatalogueSeeder --force
php artisan route:clear && php artisan view:clear && php artisan config:clear
php artisan config:cache && php artisan route:cache && php artisan view:cache
php artisan queue:restart
php artisan up
```

The clear line comes before the cache line, and skipping it is how a deployment
half-lands. A cached route table survives `git pull`, so a release that adds a route
serves the old table and the new view referencing the new route throws
`Route [...] not defined` on a screen that worked a minute ago. Caching on top of a
stale cache does not replace it.

`queue:restart` tells running workers to exit after their current job so the next one
starts on the new code. A worker holds the application in memory and will otherwise
keep running the version it booted with.

The seeder line is not optional, and leaving it out fails in a way that looks like
missing work rather than a missing step.

A release that adds a screen also adds the permission that screen is gated on. The
sidebar hides any item whose permission does not exist, so without re-seeding the
new screens are simply absent: no error, no empty page, nothing to suggest the code
arrived.

It expects to be run on every deployment. Two things it does are worth knowing:

- It writes a role's permissions **when it creates that role**. A role that already
  exists keeps the permissions it has, including anything granted by hand on the roles
  matrix. A release that adds a permission an existing role needs names it in the
  seeder's `BACKFILL`, which adds that one slug and removes nothing. Roles you created
  yourself are never touched.
- It deletes permissions no longer declared in the seeder, so a withdrawn permission
  stops appearing on the matrix as a checkbox that grants nothing.

Accounts, passwords and role assignments are left alone.

`GameCatalogueSeeder` lists the games the code ships with on Games, Catalogue. It adds
a game that is not there yet and never changes one that is, so a name edited or a game
switched off by staff stays as they left it. Until it has run the catalogue is empty
and says so, naming this command.

## Games module

The games (Games in the sidebar, `/games` in public) arrive switched **off**. Nothing
public appears until the master switch on Games, Settings is turned on, and it should
stay off on the live site until the checks at the end of this section are done.

### What a deployment brings

Seven migrations, all run by the ordinary `php artisan migrate --force`:

```
2026_12_06_090000_create_games_table
2026_12_07_090000_create_game_challenge_tables
2026_12_08_090000_create_game_player_tables
2026_12_09_090000_create_game_attempt_tables
2026_12_10_090000_create_game_round_results_table
2026_12_11_090000_create_game_winners_table
2026_12_12_090000_create_game_puzzle_pictures_table
```

`php artisan migrate:status` lists any still pending. The Winners screen and the public
boards need the last one; the module is broken without it, not merely missing a feature.

Two seeders, both already in the commands above and both safe to run on every
deployment: `RolesAndPermissionsSeeder` adds the twenty-two `games.*` permissions and the
**Game Marshal** role, and `GameCatalogueSeeder` adds the rally game and the puzzle game
to the catalogue. Both arrive switched on in the Catalogue; nothing is public until the master switch is on.

Files that must travel with the code: `public/build` (the game is built there, with one
small file per stage) and `resources/games/rally` (`stages.json` and the twelve stage
files). The server reads the stages to check every result; a missing stage file makes
the round that uses it unplayable.

### The puzzle game

The challenge form and Games, Puzzle Pictures both read the table from the last
migration above. Run the migration before anybody opens either screen.

- **Pictures** are uploaded on the challenge form itself (tick Smart Puzzle, choose the
  files, save) and kept on the public disk under
  `storage/app/public/games/puzzle` (thumbnails in `games/puzzle/thumbs`). They are
  served through the same `public/storage` link the event posters use; if posters show,
  puzzle pictures will. These files are data, not code: they are not in the repository
  and must be in the backup.
- **PHP needs GD** with JPEG and PNG, and WebP if it has it (`php -r "print_r(gd_info());"`).
  Without WebP the pictures are stored as JPEG, a little larger, and everything works.
  The `exif` extension is used when present to turn phone photos the right way up.
- **Upload size.** The form accepts up to 15 MB. PHP's `upload_max_filesize` and
  `post_max_size` have to allow that, or a large poster is refused with "The file did
  not arrive". 16M and 20M are enough.
- **Memory.** Opening a large poster takes memory for a moment: a 20 megapixel picture,
  the largest accepted, needs about 100 MB. `memory_limit` of 256M is comfortable.
- **The picture library** (rename, retire, delete, Try) has no sidebar item. It is opened
  from the link under the pictures on the challenge form, or from the foot of Games,
  Catalogue.
- **Before a challenge uses it:** press Try on a picture's card in the library and put the
  puzzle together on a phone. Saving a challenge sets its entry cut-off for the
  puzzle by itself: twenty seconds a piece where the rounds have room, never more
  than half a round, and a run is then allowed as long as that cut-off gives. A
  challenge that already has runs keeps the cut-off it had.

### No cron, no queue, no websocket

The module adds **no cron line** and does not use the queue. That is deliberate:

- A round is settled the first time any page of its challenge, the public board, or
  the admin asks after the round has ended. There is nothing to schedule.
- Sign-in codes are e-mailed inside the request that asks for one, so a mail failure
  is on the player's screen at once instead of in a queue nobody watches. Sign-in
  codes older than thirty days are deleted whenever a new one is issued.
- The public boards ask `board.json` every few seconds (Games, Settings, "board poll
  seconds"). The feed has no session, and each challenge's boards are built at most
  once every five seconds and handed to everybody who asks in between.

The only cron jobs remain the two above, for the queue and the nightly backup.

### Before switching it on for the public

1. The privacy policy and the cookie policy carry the games paragraphs (they do from
   this release; `/privacy-policy#games`).
2. A load rehearsal on the live hosting, with a challenge open and people playing:

   ```bash
   npm run games:load -- --url https://<site>/games/<challenge-address>/board.json
   ```

   Run it from a computer off the hosting. Defaults: a hundred clients asking every ten
   seconds for ten minutes. Keep the summary. If answers slow past two seconds at the
   95th percentile or anything fails, raise "board poll seconds" and run it again.
3. A full rehearsal: a two-hour challenge with 30-minute rounds and five people on their
   own phones. Check that the e-mailed codes arrive in reasonable time, a booth pass
   works, rounds change over without anybody pressing anything, round winners appear,
   winners can be confirmed and prizes marked as handed over, and the overall winners
   appear after the challenge closes.

Then turn on the master switch.

## Locked out of the admin

Repeated failed sign ins ban the IP address they came from, for as long as General
Config, Security says. A ban, the sign-in rate limit and the IP allowlist cover the
admin only; the public site, registration and the CHIP webhook are never blocked.

None of the ways back in waits for the ban to run out:

- `GET /admin/login` is never blocked. A banned address still gets the sign-in form,
  with a notice saying until when.
- A super admin can sign in from a banned address. That sign in lifts the ban and is
  recorded in the activity log as a warning. A super admin is never held to the IP
  allowlist either.
- From SSH or the cPanel Terminal, with no web access at all:

```bash
php artisan security:unban 203.0.113.10   # one address, and its failure count
php artisan security:unban --all          # every ban
```

Each prints exactly what it lifted.
