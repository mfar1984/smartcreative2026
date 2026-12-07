<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class RolesAndPermissionsSeeder extends Seeder
{
    /**
     * Permissions declared as section => module => action => [slug, label].
     *
     * This mirrors how the Roles Management matrix is drawn: sections become
     * banded header rows, modules become the rows, and actions become the
     * columns. Slugs are kept stable so existing grants survive a re-seed.
     *
     * @var array<string, array<string, array<string, array{0: string, 1: string}>>>
     */
    private const PERMISSIONS = [
        'Dashboard' => [
            'Admin Area' => [
                'access' => ['admin.access', 'Access the admin area'],
            ],
            'Dashboard' => [
                'view' => ['dashboard.view', 'View dashboard'],
            ],
        ],

        'Event' => [
            'Registration' => [
                'view' => ['events.view', 'View registration events'],
                'create' => ['events.create', 'Create registration events'],
                'update' => ['events.update', 'Update registration events'],
                'delete' => ['events.delete', 'Delete registration events'],
            ],
            'Participants' => [
                'view' => ['participants.view', 'View participants and their payments'],
                // Separate from viewing, because this one puts mail in the
                // inbox of somebody outside the organisation.
                'notify' => ['participants.notify', 'Resend registration and payment messages'],
                // Separate again: there is no undo, and it destroys the record
                // of who entered and what they were charged.
                'delete' => ['participants.delete', 'Delete an unpaid registration'],

                // Separate from viewing for the same reason the payment one is: a
                // screen shows one entry at a time to somebody who is looking at
                // it, and an export puts every person's identity card number and
                // address into a file that leaves the building.
                'export' => ['participants.export', 'Export the participant list for an event'],

                // Separate again: it moves an entry between two events, changing the
                // seat count on both and discarding whatever belonged to the old one.
                'transfer' => ['participants.transfer', 'Move a registration to a different event'],

                // Correcting one person's details on an entry. Separate from
                // deleting the entry, and from taking somebody off it.
                'update' => ['participants.update', "Correct a person's details on a registration"],

                // Separate from update: this destroys a record rather than fixing
                // one, and takes the person's answers and their own extras with it.
                'remove' => ['participants.remove', 'Take one person off a registration'],
            ],
            'Attendance' => [
                'view' => ['attendance.view', 'View attendance'],
                'update' => ['attendance.update', 'Record attendance and swap a player'],
                // Filed under delete rather than as its own action, because that is
                // what it does: checking somebody in can be undone, whereas taking a
                // person off an entry deletes their row and cannot be.
                'delete' => ['attendance.remove-player', 'Remove a player from an entry at the counter'],
            ],
            'Event Settings' => [
                'view' => ['event.settings.view', 'View event message templates'],
                'update' => ['event.settings.update', 'Edit event message templates'],
            ],
            'Analytic Reporting' => [
                'view' => ['reports.view', 'View analytic reporting'],
            ],
        ],

        /*
        | Coupon. One module rather than one per screen, because Tracking is the same
        | batches read from the redemption end: there is nothing on it somebody with
        | the coupon list cannot already see.
        |
        | Granted to no role here, which leaves it with super admin only. That is
        | deliberate for a first release: a coupon is money off, and who may create
        | one is a decision for the owner to make in Roles Management rather than for
        | this file to assume.
        */
        'Coupon' => [
            'Coupons' => [
                'view' => ['coupons.view', 'View coupons and redemptions'],
                'create' => ['coupons.create', 'Create coupon batches'],
                'update' => ['coupons.update', 'Edit coupon batches'],
                'delete' => ['coupons.delete', 'Delete coupon batches'],
            ],
        ],

        /*
        | One module per screen in the sidebar, so a role can be given one
        | Campaign screen without the other four. A single campaigns.view covering
        | all five made the menu all or nothing: unticking anything changed
        | nothing on screen, which is the same as the permission not existing.
        */
        'Campaign' => [
            'Campaigns' => [
                'view' => ['campaigns.view', 'View campaigns'],
                'create' => ['campaigns.create', 'Create a campaign'],
                'update' => ['campaigns.update', 'Edit a draft campaign'],
                'delete' => ['campaigns.delete', 'Delete a draft campaign'],
                // Separate from creating one. This is the button that puts mail in
                // strangers' inboxes and spends money on SMS, and it cannot be
                // taken back once pressed.
                'send' => ['campaigns.send', 'Send a campaign'],
            ],
            'Audiences' => [
                'view' => ['campaigns.audiences.view', 'View audiences'],
                'update' => ['campaigns.audiences.rebuild', 'Rebuild the contact list'],
                // Separate because an export leaves the system carrying names,
                // addresses and telephone numbers in one file.
                'export' => ['campaigns.audiences.export', 'Export the audience list'],
            ],
            'Campaign Templates' => [
                'view' => ['campaigns.templates.view', 'View campaign templates'],
                'create' => ['campaigns.templates.create', 'Create a campaign template'],
                'update' => ['campaigns.templates.update', 'Edit a campaign template'],
                'delete' => ['campaigns.templates.delete', 'Delete a campaign template'],
            ],
            'Suppression' => [
                'view' => ['campaigns.suppression.view', 'View the suppression list'],
                'create' => ['campaigns.suppression.add', 'Add somebody to the suppression list'],
                // Filed as a restore because that is what it is: putting somebody
                // back on a list they were taken off.
                'restore' => ['campaigns.suppression.resubscribe', 'Resubscribe somebody'],
            ],
            'Campaign Reports' => [
                'view' => ['campaigns.reports.view', 'View campaign reports'],
                'export' => ['campaigns.reports.export', 'Export a campaign report'],
            ],
        ],

        /*
        | Running the competition itself, once the entries are in and the players
        | have been checked in at the door.
        |
        | generate is separate from create because one press writes dozens of
        | fixtures. score is separate from everything because it is the only one a
        | referee at the desk needs, and publish is separate because it is the only
        | one that changes what the public website shows.
        */
        'Tournament' => [
            'Tournaments' => [
                'view' => ['tournaments.view', 'View tournaments'],
                'create' => ['tournaments.create', 'Create a tournament'],
                'update' => ['tournaments.update', 'Edit a tournament, its entrants and stages'],
                'delete' => ['tournaments.delete', 'Delete a tournament'],
            ],
            'Matches' => [
                'view' => ['tournaments.matches.view', 'View matches'],
                // Its own permission: one press writes every fixture in a bracket,
                // and doing it twice on a live tournament would be a mess.
                'create' => ['tournaments.matches.generate', 'Generate brackets, groups and lobbies'],
                'update' => ['tournaments.matches.score', 'Enter match results'],
            ],
            'Standings' => [
                'view' => ['tournaments.standings.view', 'View standings'],
                // Separate because an export carries team and player details out of
                // the system in one file.
                'export' => ['tournaments.standings.export', 'Export standings'],
            ],
            'Point Rules' => [
                'view' => ['tournaments.rules.view', 'View point rules'],
                'create' => ['tournaments.rules.create', 'Create a point rule'],
                'update' => ['tournaments.rules.update', 'Edit a point rule'],
                'delete' => ['tournaments.rules.delete', 'Delete a point rule'],
            ],
            'Hall of Fame' => [
                'view' => ['tournaments.halloffame.view', 'View the hall of fame'],
                // The only permission in this section that changes the public site.
                'publish' => ['tournaments.halloffame.publish', 'Publish or withdraw a podium'],
            ],
            /*
            | Settings shared by every tournament, as distinct from Point Rules.
            |
            | Point Rules hold what a result is worth. These hold how the day is run:
            | the gap between matches, how long a late team is given before it
            | forfeits, whether a screenshot is required, and what the public site
            | shows. One set, used as the default by every new tournament.
            */
            'Tournament Settings' => [
                'view' => ['tournaments.settings.view', 'View tournament settings'],
                'update' => ['tournaments.settings.update', 'Update tournament settings'],
            ],
        ],

        /*
        | Browser games played at an event: challenges, rounds, leaderboards and
        | prizes. Nothing here touches a tournament.
        |
        | Split by consequence, the way the other modules are, and each of the odd
        | ones out is separate for a reason somebody would otherwise have to guess:
        |
        |   run      opening, pausing and closing change what the public sees.
        |            Editing a draft does not.
        |   void     changes who wins a prize.
        |   confirm  makes a winner official.
        |   claim    the one thing booth staff need to write.
        |   export   carries every player's e-mail address out in one file, which
        |            is a different matter from reading the list on screen.
        |   pass     lets somebody in without their e-mail being verified.
        */
        'Games' => [
            'Challenges' => [
                'view' => ['games.challenges.view', 'View challenges'],
                'create' => ['games.challenges.create', 'Create a challenge'],
                'update' => ['games.challenges.update', 'Edit a challenge'],
                'delete' => ['games.challenges.delete', 'Delete a challenge'],
                'run' => ['games.challenges.run', 'Open, pause, extend and close a challenge'],
            ],
            'Leaderboard' => [
                'view' => ['games.leaderboard.view', 'View leaderboards'],
                'export' => ['games.leaderboard.export', 'Export leaderboards'],
            ],
            'Results' => [
                'update' => ['games.results.void', 'Void or restore a result'],
            ],
            'Winners' => [
                'view' => ['games.winners.view', 'View winners'],
                'confirm' => ['games.winners.confirm', 'Confirm or withdraw a winner'],
                'claim' => ['games.winners.claim', 'Mark a prize as claimed'],
            ],
            'Players' => [
                'view' => ['games.players.view', 'View players'],
                'update' => ['games.players.update', 'Edit a player'],
                'ban' => ['games.players.ban', 'Ban, anonymise or delete a player'],
                'export' => ['games.players.export', 'Export players and their e-mail addresses'],
                'pass' => ['games.players.pass', 'Issue a booth pass'],
            ],
            'Catalogue' => [
                'view' => ['games.catalogue.view', 'View the game catalogue and test drive a game'],
                'update' => ['games.catalogue.update', 'Edit the game catalogue'],
            ],
            'Puzzle Pictures' => [
                'view' => ['games.pictures.view', 'View the pictures the puzzle game uses'],
                'manage' => ['games.pictures.manage', 'Upload, rename, retire and delete puzzle pictures'],
            ],
            'Game Settings' => [
                'view' => ['games.settings.view', 'View game settings'],
                'update' => ['games.settings.update', 'Update game settings'],
            ],
        ],

        /*
        | Split the same way and for the same reason. Somebody reconciling a bank
        | statement needs Settlements; they have no business reading every
        | participant's telephone number on the Unpaid list.
        */
        'Payments' => [
            'Payments Overview' => [
                'view' => ['payments.view', 'View the payments overview'],
            ],
            'All Transactions' => [
                'view' => ['payments.transactions.view', 'View every transaction'],
            ],
            'Unpaid & Failed' => [
                'view' => ['payments.unpaid.view', 'View unpaid and failed entries'],

                /*
                 | Recording money that arrived outside the gateway. Its own
                 | permission, and deliberately not granted to Viewer: nothing here
                 | can observe a bank transfer, so pressing it is a person asserting
                 | they saw the money. That assertion moves an entry into the takings
                 | and confirms the entrant's place.
                 |
                 | Kept apart from payments.refund for the same reason the shop keeps
                 | its two apart: being trusted to send money back out is not the same
                 | as being trusted to declare it arrived.
                 */
                'send' => ['payments.record', 'Record a payment received by hand'],

                /*
                 | Reconciling an entry against the gateway. Its own permission because
                 | it can move an entry into the takings, but kept apart from
                 | payments.record: this one only ever believes the gateway, so it
                 | asserts nothing on a person's word and is the safer of the two.
                 */
                'restore' => ['payments.tally', 'Tally an entry against the gateway'],
            ],
            'Refunds' => [
                'view' => ['payments.refunds.view', 'View refunded entries'],
                // Separate from viewing, and deliberately not granted to Viewer.
                // This one sends money out of the account through CHIP, and undoing
                // it means talking to the gateway rather than clicking anything here.
                'update' => ['payments.refund', 'Send a refund through the gateway'],
            ],
            'Settlements' => [
                'view' => ['payments.settlements.view', 'View settlements'],
            ],
            'Payment Reports' => [
                'view' => ['payments.reports.view', 'View payment reports'],
                // Separate because an export leaves the system carrying names,
                // identity card numbers and amounts in one file.
                'export' => ['payments.export', 'Export payment reports'],
            ],
        ],

        /*
        | Shop. Three screens, each with its own actions.
        |
        | Settings is separated from Products because the switch that opens the shop
        | to the public is a different responsibility from writing a product
        | description, and the person who does one is often not the person who
        | decides the other.
        */
        'Shop' => [
            'Products' => [
                'view' => ['shop.products.view', 'View products'],
                'create' => ['shop.products.create', 'Add products'],
                'update' => ['shop.products.update', 'Edit products'],
                'delete' => ['shop.products.delete', 'Delete products'],
            ],
            /*
            | Orders. Confirming payment is separate from moving an order along,
            | because cash on delivery and bank transfers settle outside this system:
            | pressing it asserts that real money was received, which is a different
            | trust level from ticking an order as packed.
            */
            'Orders' => [
                'view' => ['shop.orders.view', 'View orders'],
                'update' => ['shop.orders.update', 'Move orders along'],
                // Separate from update for the same reason participants.notify is:
                // this one puts mail in the inbox of somebody outside the
                // organisation. Asking for money is also the opposite of asserting it
                // arrived, which is what shop.orders.payment does.
                'notify' => ['shop.orders.notify', 'Send order payment links'],
                'send' => ['shop.orders.payment', 'Confirm order payment received'],
                // Kept apart from payments.refund: being trusted with the shop is not
                // the same as being trusted with registration fees.
                'restore' => ['shop.orders.refund', 'Refund shop orders'],
                // Destructive: removes the order record entirely. Not in BACKFILL —
                // an existing administrator must be granted this by hand, because
                // deleting orders is a different trust level from moving them along.
                'delete' => ['shop.orders.delete', 'Delete pending, cancelled and refunded orders'],
            ],
            'Categories' => [
                'view' => ['shop.categories.view', 'View shop categories'],
                'create' => ['shop.categories.create', 'Add shop categories'],
                'update' => ['shop.categories.update', 'Edit shop categories'],
                'delete' => ['shop.categories.delete', 'Delete shop categories'],
            ],
            'Shop Settings' => [
                'view' => ['shop.settings.view', 'View shop settings'],
                'update' => ['shop.settings.update', 'Change shop settings'],
            ],
        ],

        /*
        | Portfolio. Website content rather than operations: nothing here touches a
        | participant, a payment or a result, so the four actions are the plain set
        | with no separate publish permission. Publishing is a status on the form,
        | and anyone trusted to write the entry is trusted to say it is finished.
        */
        'Portfolio' => [
            'Projects' => [
                'view' => ['portfolio.view', 'View portfolio projects'],
                'create' => ['portfolio.create', 'Add portfolio projects'],
                'update' => ['portfolio.update', 'Edit portfolio projects'],
                'delete' => ['portfolio.delete', 'Delete portfolio projects'],
            ],
            /*
            | Its own set rather than folded into Projects. Writing up a project and
            | publishing photographs of it are different jobs, and a photographer
            | handed the gallery has no business editing the copy or the client name.
            */
            'Gallery' => [
                'view' => ['portfolio.gallery.view', 'View portfolio gallery'],
                'create' => ['portfolio.gallery.create', 'Upload gallery photographs'],
                'update' => ['portfolio.gallery.update', 'Edit gallery photographs'],
                'delete' => ['portfolio.gallery.delete', 'Delete gallery photographs'],
            ],
        ],

        'General Config' => [
            'General Settings' => [
                'view' => ['settings.general.view', 'View general config'],
                'update' => ['settings.general.update', 'Update general config'],
            ],
            /*
            | The Security tab on the General Config screen: password policy and
            | session controls. Its own view/update pair rather than folded into
            | General, because changing how passwords and sessions behave is a more
            | sensitive capability than editing the company address.
            */
            'Security' => [
                'view' => ['settings.security.view', 'View security settings'],
                'update' => ['settings.security.update', 'Update security settings'],
            ],
            /*
            | Taking a backup, fetching one and deleting one, as three separate
            | capabilities. Restoring is still not built, so there is deliberately no
            | permission for it: one that guards nothing is worse than none, because
            | a role appears to grant something it cannot do.
            |
            | download is the sensitive one, and the reason these are not a single
            | slug. An archive holds every participant's identity card number and
            | every password hash in the system in one file; being trusted to press
            | "Back up now" is not the same as being trusted to carry that off the
            | server. It is granted to no role here, which leaves it with super admin
            | only, and that is the intended answer rather than an oversight.
            |
            | update is the retention limits: how many archives are kept, how old
            | they may get, how much disk they may use. Separate from view for the
            | same reason — a number typed there decides how far back a restore can
            | reach — and granted to no role here either, so it is super admin only.
            */
            'Backup & Restore' => [
                'view' => ['settings.backup.view', 'View backup and restore'],
                'update' => ['settings.backup.update', 'Change backup retention limits'],
                'create' => ['settings.backup.create', 'Take a backup'],
                'export' => ['settings.backup.download', 'Download a backup archive'],
                'delete' => ['settings.backup.delete', 'Delete a backup archive'],
            ],
            'Maintenance' => [
                'view' => ['settings.maintenance.view', 'View maintenance mode'],
                'update' => ['settings.maintenance.update', 'Change maintenance mode'],
            ],
        ],

        'Integration' => [
            'Integration' => [
                'view' => ['settings.integration.view', 'View integrations'],
                'update' => ['settings.integration.update', 'Update integrations'],
            ],
        ],

        'Roles Management' => [
            'Roles' => [
                'view' => ['roles.view', 'View roles'],
                'create' => ['roles.create', 'Create roles'],
                'update' => ['roles.update', 'Update roles and permissions'],
                'delete' => ['roles.delete', 'Delete roles'],
            ],
        ],

        'User Management' => [
            'Users' => [
                'view' => ['users.view', 'View users'],
                'create' => ['users.create', 'Create users'],
                'update' => ['users.update', 'Update users'],
                'delete' => ['users.delete', 'Delete users'],
            ],
            /*
            | The Handler tab on the same screen: the accounts that run a
            | tournament on the day.
            |
            | Its own four slugs rather than reusing users.*, and that separation
            | is the point. Somebody trusted to open an account for the referee at
            | the desk has no business editing an administrator, and the two lists
            | are kept apart in the controller for the same reason.
            |
            | Granted to no role here, which leaves it with super admin only. A
            | handler must not manage handlers, so the handler role deliberately
            | holds none of these.
            */
            'Handler' => [
                'view' => ['handlers.view', 'View handler accounts'],
                'create' => ['handlers.create', 'Create handler accounts'],
                'update' => ['handlers.update', 'Update handler accounts'],
                'delete' => ['handlers.delete', 'Delete handler accounts'],
            ],
            /*
            | The Sponsorship tab on the same screen: the monitor-only accounts a
            | sponsor, an NGO or a chairman signs in with to watch the coupons they
            | funded.
            |
            | Its own four slugs for the same reason Handler has its own: somebody
            | trusted to open an account for a sponsor has no business editing an
            | administrator.
            |
            | Granted to no role here, which leaves it with super admin only. A
            | sponsor must not manage sponsors, so the sponsor role deliberately
            | holds none of these.
            */
            'Sponsorship' => [
                'view' => ['sponsors.view', 'View sponsorship accounts'],
                'create' => ['sponsors.create', 'Create sponsorship accounts'],
                'update' => ['sponsors.update', 'Update sponsorship accounts'],
                'delete' => ['sponsors.delete', 'Delete sponsorship accounts'],
            ],
            /*
            | The Monitoring tab on the same screen: the view-only accounts a
            | third-party organiser signs in with to watch the events they were
            | given.
            |
            | Its own four slugs for the same reason Handler and Sponsorship have
            | theirs: somebody trusted to open an account for an outside organiser
            | has no business editing an administrator.
            |
            | Granted to no role here, which leaves it with super admin only. A
            | monitor must not manage monitors — it would be the one way a view-only
            | account could widen its own sight — so the monitor role deliberately
            | holds none of these.
            */
            'Monitoring' => [
                'view' => ['monitors.view', 'View monitoring accounts'],
                'create' => ['monitors.create', 'Create monitoring accounts'],
                'update' => ['monitors.update', 'Update monitoring accounts'],
                'delete' => ['monitors.delete', 'Delete monitoring accounts'],
            ],
        ],

        /*
        | The sponsor's OWN area, which is a different thing from managing sponsors.
        |
        | One permission, held by the sponsor role and by no staff role. It guards a
        | screen that shows only the blocks the signed-in sponsorship funded, so
        | granting it to anybody else would show them an empty page rather than
        | somebody else's figures — but it is kept off the staff roles anyway,
        | because the staff answer is Coupon then Report.
        */
        'Sponsorship' => [
            'Sponsor Area' => [
                'view' => ['sponsorship.portal.view', 'See their own sponsorship area'],
            ],
        ],

        'Logging' => [
            'Activity Log' => [
                'view' => ['logs.activity.view', 'View activity log'],
            ],
            'Audit Log' => [
                'view' => ['logs.audit.view', 'View audit log'],
            ],

            /*
            | The third Logging tab, behind its own slug for the same reason the
            | audit tab is: who was refused and from which address is a different
            | matter from reading the activity list. The screen's route still asks
            | for logs.activity.view, so this grants the tab rather than the screen.
            */
            'Security Log' => [
                'view' => ['logs.security.view', 'View security log'],
            ],
        ],

        /*
        | Declared last on purpose. sort_order is assigned in the order this array
        | is walked, and the matrix renders in that order, so this section sits at
        | the bottom of the Roles screen.
        |
        | Its own permission rather than reusing payments.view. Reading the Payments
        | screen when you go looking for it is a different matter from having the
        | takings on screen at all times, in front of whoever is standing behind you.
        | A Viewer keeps the former and loses the latter.
        */
        'Sidebar' => [
            'Account Balance' => [
                'view' => ['sidebar.balance.view', 'See the account balance in the sidebar'],
            ],
        ],
    ];

    /**
     * Roles created on install. Super Admin holds every permission implicitly,
     * so it is not listed against individual slugs.
     *
     * @var array<string, array<string, mixed>>
     */
    private const ROLES = [
        Role::SUPER_ADMIN => [
            'name' => 'Super Admin',
            'description' => 'Full system access with all permissions.',
            'is_protected' => true,
            'permissions' => '*',
        ],
        'administrator' => [
            'name' => 'Administrator',
            'description' => 'Manages settings, users and content, but cannot restore backups.',
            'is_protected' => false,
            'permissions' => [
                'admin.access',
                'dashboard.view',
                'events.view',
                'events.create',
                'events.update',
                'events.delete',
                'participants.view',
                'participants.notify',
                'participants.delete',
                'participants.export',
                'participants.transfer',
                'participants.update',
                'participants.remove',
                'attendance.view',
                'attendance.update',
                'attendance.remove-player',
                'event.settings.view',
                'event.settings.update',
                'reports.view',

                'payments.view',
                'payments.transactions.view',
                'payments.unpaid.view',
                'payments.refunds.view',
                'payments.settlements.view',
                'payments.reports.view',
                'payments.export',
                'payments.refund',
                'payments.record',
                'payments.tally',

                'campaigns.view',
                'campaigns.create',
                'campaigns.update',
                'campaigns.delete',
                'campaigns.send',
                'campaigns.audiences.view',
                'campaigns.audiences.rebuild',
                'campaigns.audiences.export',
                'campaigns.templates.view',
                'campaigns.templates.create',
                'campaigns.templates.update',
                'campaigns.templates.delete',
                'campaigns.suppression.view',
                'campaigns.suppression.add',
                'campaigns.suppression.resubscribe',
                'campaigns.reports.view',
                'campaigns.reports.export',

                'tournaments.view',
                'tournaments.create',
                'tournaments.update',
                'tournaments.delete',
                'tournaments.matches.view',
                'tournaments.matches.generate',
                'tournaments.matches.score',
                'tournaments.standings.view',
                'tournaments.standings.export',
                'tournaments.rules.view',
                'tournaments.rules.create',
                'tournaments.rules.update',
                'tournaments.rules.delete',
                'tournaments.halloffame.view',
                'tournaments.halloffame.publish',
                'tournaments.settings.view',
                'tournaments.settings.update',

                'games.challenges.view',
                'games.challenges.create',
                'games.challenges.update',
                'games.challenges.delete',
                'games.challenges.run',
                'games.leaderboard.view',
                'games.leaderboard.export',
                'games.results.void',
                'games.winners.view',
                'games.winners.confirm',
                'games.winners.claim',
                'games.players.view',
                'games.players.update',
                'games.players.ban',
                'games.players.export',
                'games.players.pass',
                'games.catalogue.view',
                'games.catalogue.update',
                'games.pictures.view',
                'games.pictures.manage',
                'games.settings.view',
                'games.settings.update',

                'shop.products.view',
                'shop.products.create',
                'shop.products.update',
                'shop.products.delete',
                'shop.orders.view',
                'shop.orders.update',
                'shop.orders.notify',
                'shop.orders.payment',
                'shop.orders.refund',
                'shop.orders.delete',
                'shop.categories.view',
                'shop.categories.create',
                'shop.categories.update',
                'shop.categories.delete',
                'shop.settings.view',
                'shop.settings.update',

                'portfolio.view',
                'portfolio.create',
                'portfolio.update',
                'portfolio.delete',
                'portfolio.gallery.view',
                'portfolio.gallery.create',
                'portfolio.gallery.update',
                'portfolio.gallery.delete',

                'settings.general.view',
                'settings.general.update',
                'settings.security.view',
                'settings.security.update',
                'settings.backup.view',
                'settings.maintenance.view',
                'settings.maintenance.update',
                'settings.integration.view',
                'settings.integration.update',
                'roles.view',
                'users.view',
                'users.create',
                'users.update',
                'logs.activity.view',
                'logs.audit.view',
                'logs.security.view',
                'sidebar.balance.view',
            ],
        ],
        /*
        | A referee at the scoring desk. Can read the fixtures and enter results, and
        | nothing else: cannot create a tournament, cannot generate a draw, cannot
        | change a point rule, cannot publish a podium.
        |
        | Their sidebar shows three Tournament items rather than six, because the
        | navigation hides exactly what they cannot reach.
        */
        'referee' => [
            'name' => 'Referee',
            'description' => 'Enters match results at the scoring desk, and nothing else.',
            'is_protected' => false,
            'permissions' => [
                'admin.access',
                'tournaments.view',
                'tournaments.matches.view',
                'tournaments.matches.score',
                'tournaments.standings.view',
            ],
        ],

        /*
        | Staff at the games booth. Can see who is playing and who has won, tick a
        | prize as handed over, and let somebody in whose sign-in e-mail has not
        | arrived. Seven permissions, and one of them is the door.
        |
        | Cannot create, edit, open or close a challenge, cannot void a result,
        | cannot confirm a winner, cannot export anything and cannot reach the
        | catalogue or the settings. Their sidebar shows four Games items rather
        | than six, because the navigation hides exactly what they cannot reach.
        |
        | No dashboard.view: the dashboard totals every payment in the system,
        | which is not what somebody minding a booth for an afternoon needs.
        */
        'game-marshal' => [
            'name' => 'Game Marshal',
            'description' => 'Runs the games booth: reads the boards, marks prizes as claimed, issues booth passes.',
            'is_protected' => false,
            'permissions' => [
                'admin.access',
                'games.challenges.view',
                'games.leaderboard.view',
                'games.winners.view',
                'games.winners.claim',
                'games.players.view',
                'games.players.pass',
            ],
        ],

        /*
        | Runs the tournaments assigned to them. Logs in at the same /admin/login
        | and, once in, the navigation shows the Tournament group and nothing else.
        |
        | Wider than a referee: a handler can generate the draw and publish a
        | podium, and reads Point Rules and the Hall of Fame. Still cannot create a
        | tournament, edit a point rule, or touch tournament settings — those stay
        | with the administrator, because they are decisions that affect every
        | tournament rather than the running of one.
        |
        | A system role, so is_protected is true the same way the others are: it is
        | what the login path depends on, and it must not be deleted by accident.
        */
        'handler' => [
            'name' => 'Tournament Handler',
            'description' => 'Runs the tournaments assigned to them.',
            'is_protected' => true,
            'permissions' => [
                'admin.access',
                'dashboard.view',
                'tournaments.view',
                'tournaments.matches.view',
                'tournaments.matches.score',
                'tournaments.matches.generate',
                'tournaments.standings.view',
                'tournaments.standings.export',
                'tournaments.rules.view',
                'tournaments.halloffame.view',
                'tournaments.halloffame.publish',
            ],
        ],

        /*
        | A sponsor, an NGO or a chairman watching the coupons they paid for. Signs
        | in at the same /admin/login and, once in, the navigation shows their own
        | area and nothing else.
        |
        | MONITOR AND VIEW ONLY: two permissions, and neither of them writes
        | anything. No dashboard — the dashboard totals every tournament and every
        | payment in the system, which is none of a sponsor's business. No coupon
        | permissions either: the staff Coupon screens show every batch, every
        | sponsor's figures and participants' details, so a sponsor gets a
        | purpose-built screen instead of those with a filter bolted on.
        |
        | A system role, so is_protected is true the same way the handler's is: it is
        | what the login landing depends on, and it must not be deleted by accident.
        */
        'sponsor' => [
            'name' => 'Sponsorship',
            'description' => 'Monitors the coupon blocks they funded. Read only.',
            'is_protected' => true,
            'permissions' => [
                'admin.access',
                'sponsorship.portal.view',
            ],
        ],

        /*
        | A third-party organiser running an event THROUGH this system. Signs in at
        | the same /admin/login and, once in, the navigation shows the Event and
        | Coupon screens they were given and nothing else.
        |
        | WHAT MAKES THIS ROLE DIFFERENT FROM THE SPONSOR'S
        |
        | A sponsor got a purpose-built screen, written knowing it was scoped. A
        | monitor reads the REAL STAFF SCREENS, which were written assuming the
        | reader sees everything and can act on it. That is what the owner asked for
        | and it is the more dangerous shape, so it rests on three independent layers
        | rather than on this list alone: these permissions, ScopeEventToMonitor on
        | the route groups, and the event scope applied in each listing's own query.
        |
        | VIEW ONLY, AND THE LIST IS THE FIRST LAYER. Every slug here is a .view or
        | an export. Nothing that creates, edits, deletes, checks anybody in, hands
        | anything over, records a payment or sends a message is granted, which is
        | what removes those controls from the screens: the admin UI draws only what
        | the role holds, and each write route sits behind a permission that is
        | deliberately absent from this list.
        |
        | WHY participants.export IS HERE, which looks like the odd one out. It is
        | the owner's explicit instruction — the monitor's only actions are the three
        | exports — and it is also what the identity card route is behind, which he
        | asked for in as many words: an outside organiser checking a competitor at
        | the door needs the card number. It is the most sensitive thing this role
        | holds and it is confined to assigned events by the layers above.
        |
        | NO dashboard.view: the dashboard totals every event and every payment in
        | the system, which is none of a third party's business. No payments.* for
        | the same reason — the payment figures a monitor is meant to see are the
        | ones on their own events' screens.
        |
        | A system role, so is_protected is true the same way the handler's and the
        | sponsor's are: the login landing and the request scope depend on it, and it
        | must not be deleted by accident.
        */
        Role::MONITOR => [
            'name' => 'Monitoring',
            'description' => 'Watches the events assigned to them. View only, apart from exporting those events\' own lists.',
            'is_protected' => true,
            'permissions' => [
                'admin.access',

                // Event: the four screens the owner named, read only.
                'participants.view',
                'participants.export',
                'attendance.view',
                'reports.view',

                // Coupon, Tracking and Report, which is one slug for all three.
                'coupons.view',
            ],
        ],

        'viewer' => [
            'name' => 'Viewer',
            'description' => 'Read only access to the admin area.',
            'is_protected' => false,
            'permissions' => [
                'admin.access',
                'dashboard.view',
                'events.view',
                'participants.view',
                'attendance.view',
                'event.settings.view',
                'reports.view',

                // Read only: the money is visible, exporting it is not.
                'payments.view',
                'payments.transactions.view',
                'payments.unpaid.view',
                'payments.refunds.view',
                'payments.settlements.view',
                'payments.reports.view',

                // Can read what was sent, cannot write or send anything.
                'campaigns.view',
                'campaigns.audiences.view',
                'campaigns.templates.view',
                'campaigns.suppression.view',
                'campaigns.reports.view',

                // Can read the results, cannot enter or publish any.
                'tournaments.view',
                'tournaments.matches.view',
                'tournaments.standings.view',
                'tournaments.rules.view',
                'tournaments.halloffame.view',
                'tournaments.settings.view',

                // Can read the challenges and the boards, cannot run or change any.
                // Not games.players.view: that screen is a list of e-mail addresses.
                'games.challenges.view',
                'games.leaderboard.view',
                'games.winners.view',
                'games.catalogue.view',
                'games.settings.view',

                /*
                | Can read the catalogue, cannot price anything, publish anything or
                | open the shop.
                */
                'shop.products.view',
                'shop.orders.view',
                'shop.categories.view',
                'shop.settings.view',

                // Can read the portfolio, cannot publish anything to the website.
                'portfolio.view',
                'portfolio.gallery.view',

                'settings.general.view',
                'settings.integration.view',
                'roles.view',
                'users.view',
                'logs.activity.view',
            ],
        ],
    ];

    /**
     * Permissions a later release has to reach roles that already exist.
     *
     * run() writes a role once, at creation, and deliberately so: syncing on every run
     * used to undo every box ticked in Roles Management. The cost is that a slug added
     * with a new feature lands in the catalogue granted to nobody, and the control it
     * guards is invisible to every role but super-admin. This is the narrow exception —
     * named slugs, named roles, one release at a time.
     *
     * syncWithoutDetaching, never sync: nothing ticked by hand is removed. Leaving a
     * slug here after it has shipped is harmless; it re-grants a permission the role
     * already holds. Removing one later is also harmless, because the pivot row stays.
     *
     * @var array<string, array<int, string>>
     */
    private const BACKFILL = [
        'administrator' => [
            'shop.orders.notify',
            'logs.security.view',

            /*
            | The Games module. Without these an administrator role that predates
            | the module cannot see the Games group at all, and since Super Admin
            | reaches it regardless, nobody would be told why.
            |
            | Viewer is deliberately not backfilled. On a site already running, what
            | a read-only role may look at is somebody's decision, and a module
            | appearing in its sidebar after a deployment would be making it for them.
            */
            'games.challenges.view',
            'games.challenges.create',
            'games.challenges.update',
            'games.challenges.delete',
            'games.challenges.run',
            'games.leaderboard.view',
            'games.leaderboard.export',
            'games.results.void',
            'games.winners.view',
            'games.winners.confirm',
            'games.winners.claim',
            'games.players.view',
            'games.players.update',
            'games.players.ban',
            'games.players.export',
            'games.players.pass',
            'games.catalogue.view',
            'games.catalogue.update',
            'games.pictures.view',
            'games.pictures.manage',
            'games.settings.view',
            'games.settings.update',
        ],
    ];

    /**
     * Install the permission catalogue, and the roles that do not exist yet.
     *
     * The lists above are a starting point, not a standing instruction. This used to
     * end with sync() on every role on every run, which made a role's permissions
     * exactly what this file said each time the seeder was invoked. Since the seeder
     * runs on every deployment, every box ticked in Roles Management was undone the
     * next time the site was updated, and every box unticked came back. Somebody was
     * re-ticking the same boxes after each release and had no way to know why.
     *
     * So a role is written once, when it is created. After that its permissions
     * belong to whoever is ticking the boxes, and this file stops having an opinion.
     * Its name, its description and whether it is switched on are left alone for the
     * same reason.
     *
     * The catalogue is different and is still written every run: a permission row has
     * to exist before it can be granted, and one that has been withdrawn has to go or
     * it sits on the matrix for ever granting nothing.
     */
    public function run(): void
    {
        $permissionIds = $this->seedPermissions();
        $created = [];

        foreach (self::ROLES as $slug => $definition) {
            $role = Role::where('slug', $slug)->first();

            if ($role !== null) {
                /*
                 | Already here. One thing is still enforced: a protected role stays
                 | protected. That is not a preference somebody might reasonably hold a
                 | different view about, it is what stops the role carrying full access
                 | from being deleted by accident.
                 */
                if ($definition['is_protected'] && ! $role->is_protected) {
                    $role->forceFill(['is_protected' => true])->save();
                }

                /*
                 | A role that predates this release still needs the slugs a release
                 | adds. Only the ones named in BACKFILL, and only added, never
                 | removed — array_intersect_key against the catalogue means a slug
                 | typed in here that does not exist is skipped rather than throwing.
                 */
                $role->permissions()->syncWithoutDetaching(array_values(array_intersect_key(
                    $permissionIds,
                    array_flip(self::BACKFILL[$slug] ?? []),
                )));

                continue;
            }

            $role = Role::create([
                'slug' => $slug,
                'name' => $definition['name'],
                'description' => $definition['description'],
                'is_protected' => $definition['is_protected'],
                'is_active' => true,
            ]);

            $granted = $definition['permissions'] === '*'
                ? array_values($permissionIds)
                : array_values(array_intersect_key($permissionIds, array_flip($definition['permissions'])));

            $role->permissions()->sync($granted);

            $created[] = $slug;
        }

        if ($created !== []) {
            $this->command?->info(sprintf(
                'Created %d role(s): %s',
                count($created),
                implode(', ', $created),
            ));
        }

        $this->reportUngranted($permissionIds);
    }

    /**
     * Say which permissions are held by no role at all.
     *
     * The cost of no longer syncing: a permission added with a new feature lands in
     * the catalogue and is granted to nobody, so the button it guards is invisible to
     * every role. Super Admin is unaffected, because its access does not run through
     * this table, which is exactly why the gap could otherwise go unnoticed for weeks
     * by the one person most likely to spot it.
     *
     * Said out loud at the end of the deployment rather than left to be discovered.
     *
     * @param  array<string, int>  $permissionIds
     */
    private function reportUngranted(array $permissionIds): void
    {
        $ungranted = Permission::query()
            ->whereIn('slug', array_keys($permissionIds))
            ->whereDoesntHave('roles')
            ->orderBy('sort_order')
            ->pluck('slug');

        if ($ungranted->isEmpty()) {
            return;
        }

        $this->command?->warn(sprintf(
            '%d permission(s) are granted to no role: %s',
            $ungranted->count(),
            $ungranted->implode(', '),
        ));

        $this->command?->warn(
            'Super Admin reaches these regardless. Tick them in Roles Management for any other role that needs them.',
        );
    }

    /**
     * @return array<string, int> permission slug => id
     */
    private function seedPermissions(): array
    {
        $ids = [];
        $sortOrder = 0;

        foreach (self::PERMISSIONS as $section => $modules) {
            foreach ($modules as $module => $actions) {
                foreach ($actions as $action => [$slug, $name]) {
                    $permission = Permission::updateOrCreate(
                        ['slug' => $slug],
                        [
                            'name' => $name,
                            'group' => $section,
                            'module' => $module,
                            'action' => $action,
                            'sort_order' => $sortOrder++,
                        ],
                    );

                    $ids[$slug] = $permission->id;
                }
            }
        }

        /*
        | Drop anything no longer declared above.
        |
        | updateOrCreate never deletes, so a permission that has been split apart or
        | withdrawn would sit in the table for ever and keep appearing on the matrix
        | as a checkbox that grants nothing. The pivot rows go with it through the
        | cascade on permission_role.
        */
        $removed = Permission::whereNotIn('slug', array_keys($ids))->pluck('slug');

        if ($removed->isNotEmpty()) {
            Permission::whereIn('slug', $removed)->delete();

            $this->command?->warn(sprintf(
                'Removed %d permission(s) no longer defined: %s',
                $removed->count(),
                $removed->implode(', '),
            ));
        }

        return $ids;
    }
}
