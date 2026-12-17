<?php
declare(strict_types=1);

namespace App\Command;

use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\ORM\Locator\LocatorAwareTrait;

/**
 * Installs the email-trigger feature's default templates + triggers on an
 * existing deployment (there is no seeder for email_triggers). Idempotent —
 * safe to re-run; per-row upsert by slug / (event_key + template).
 *
 * NOTE: EmailTemplatesSeed used to bail out entirely once the table held any
 * row, which is why this command existed to fill the gap. That guard is gone —
 * the seed is per-slug idempotent now — so `bin/cake seeds run EmailTemplatesSeed`
 * will also land new templates on an existing install.
 *
 *   bin/cake install_email_trigger_defaults            # create everything, all INACTIVE (safe for dev)
 *   bin/cake install_email_trigger_defaults --activate  # create everything at its production default
 *   bin/cake install_email_trigger_defaults --reset-activation  # force EVERY trigger back to default
 *
 * `--activate` decides what a trigger is created as, and nothing more. A trigger that already
 * exists is never touched, whichever way it is set. This is the prod deploy step, and the
 * distinction is the whole point of it:
 *
 * `--activate` used to reconcile existing rows too, and the deploy runs on every container start,
 * so every deploy quietly overwrote what an administrator had chosen in the admin screen with the
 * table below. One trigger defaults to off -- the executives' "new user" notice -- so that one was
 * turned off on every single deploy. It looked for months like somebody else kept switching it off,
 * and nothing in the change history said otherwise, because a command-line write is not audited.
 *
 * Reconciling is still available, by name, as `--reset-activation`: a deliberate thing somebody
 * asks for, rather than a side effect of shipping a release.
 */
class InstallEmailTriggerDefaultsCommand extends Command
{
    use LocatorAwareTrait;

    public function buildOptionParser(\Cake\Console\ConsoleOptionParser $parser): \Cake\Console\ConsoleOptionParser
    {
        $parser->addOption('activate', [
            'help' => 'Create new triggers at their production-default active state (default: create INACTIVE). '
                . 'Never changes a trigger that already exists.',
            'boolean' => true,
        ]);

        $parser->addOption('reset-activation', [
            'help' => 'Force every trigger, including ones already installed, back to its default active state. '
                . 'This discards choices made in the admin screen, so it is never part of a deploy.',
            'boolean' => true,
        ]);

        return $parser;
    }

    /**
     * Default trigger config. Each entry: event key, template slug (from the
     * email_templates seed), recipient roles, optional condition, bilingual label.
     */
    private const DEFAULTS = [
        [
            'event' => 'season_registration.completed', 'slug' => 'season_registration_completed',
            'roles' => ['subject'], 'cond' => ['is_complete' => true], 'active' => true,
            'name_en' => 'Season registration — confirmation to swimmer',
            'name_fr' => 'Inscription saison — confirmation au nageur',
        ],
        [
            // The same event as the line above, with a second trigger row and a different audience.
            // Ships on, unlike the executives' new-user notice: a registration is an event the club
            // acts on -- somebody has to be assigned a group and chased for a waiver -- whereas an
            // account being created is not, which is why that one ships off and this one does not.
            'event' => 'season_registration.completed', 'slug' => 'season_registration_completed_admin',
            'roles' => ['executives'], 'cond' => ['is_complete' => true], 'active' => true,
            'name_en' => 'Season registration — notify executives',
            'name_fr' => 'Inscription saison — aviser les dirigeants',
        ],
        [
            'event' => 'season_registration.saved', 'slug' => 'season_registration_saved',
            'roles' => ['subject'], 'cond' => null, 'active' => true,
            'name_en' => 'Season registration — saved-for-later reminder',
            'name_fr' => 'Inscription saison — rappel pour terminer plus tard',
        ],
        [
            // A confirmation the member is owed the moment they commit to paying
            // offline, so it ships active like the other transactional mail.
            'event' => 'season_registration.payment_pending', 'slug' => 'season_registration_payment_pending',
            'roles' => ['subject'], 'cond' => null, 'active' => true,
            'name_en' => 'Season registration — awaiting cheque / e-transfer',
            'name_fr' => 'Inscription saison — en attente du chèque / virement',
        ],
        [
            // Money off that nobody is told about changes nobody's behaviour.
            'event' => 'season_membership.rebate_applied', 'slug' => 'season_membership_rebate_applied',
            'roles' => ['subject'], 'cond' => null, 'active' => true,
            'name_en' => 'Membership — rebate applied',
            'name_fr' => 'Adhésion — rabais appliqué',
        ],
        [
            'event' => 'user.registered', 'slug' => 'user_welcome',
            'roles' => ['subject'], 'cond' => null, 'active' => true,
            'name_en' => 'New user — welcome email', 'name_fr' => 'Nouvel utilisateur — courriel de bienvenue',
        ],
        [
            // Notifies all season executives on every new registration — opt-in.
            'event' => 'user.registered', 'slug' => 'user_registered_admin',
            'roles' => ['executives'], 'cond' => null, 'active' => false,
            'name_en' => 'New user — notify executives', 'name_fr' => 'Nouvel utilisateur — aviser les dirigeants',
        ],
        [
            // Never fires on its own. A registrar sends it from the card on the admin screens, so
            // `active` here only decides whether that button does anything -- and a button that
            // silently does nothing is worse than no button. See Admin\UsersController::sendProfileNudge.
            'event' => 'user.profile_stalled', 'slug' => 'user_profile_stalled',
            'roles' => ['subject'], 'cond' => null, 'active' => true,
            'name_en' => 'Registration left unfinished — nudge the member',
            'name_fr' => 'Inscription inachevée — relancer le membre',
        ],
        [
            'event' => 'meet_registration.confirmed', 'slug' => 'meet_registration_confirmed',
            'roles' => ['subject'], 'cond' => null, 'active' => true,
            'name_en' => 'Meet registration — confirmation to swimmer',
            'name_fr' => 'Inscription compétition — confirmation au nageur',
        ],
        [
            // Sent only by ClubEntryPayments, when the club enters a member who has not paid.
            'event' => 'meet_registration.payment_requested', 'slug' => 'meet_registration_payment_requested',
            'roles' => ['subject'], 'cond' => null, 'active' => true,
            'name_en' => 'Meet entry by the club — payment link to swimmer',
            'name_fr' => 'Inscription par le club — lien de paiement au nageur',
        ],
        [
            'event' => 'meet_volunteer.signed_up', 'slug' => 'meet_volunteer_signed_up',
            'roles' => ['subject'], 'cond' => null, 'active' => true,
            'name_en' => 'Volunteer sign-up — confirmation', 'name_fr' => 'Inscription bénévole — confirmation',
        ],
        [
            'event' => 'coach_membership.invited', 'slug' => 'coach_membership_invited',
            'roles' => ['subject'], 'cond' => null, 'active' => true,
            'name_en' => 'Coach membership — invitation', 'name_fr' => 'Adhésion entraîneur — invitation',
        ],
        [
            'event' => 'membership.admin_created', 'slug' => 'membership_admin_created',
            'roles' => ['subject'], 'cond' => null, 'active' => true,
            'name_en' => 'Registration created by admin — invitation to complete',
            'name_fr' => 'Inscription créée par l\'administration — invitation à compléter',
        ],
        [
            'event' => 'season_membership.cancelled', 'slug' => 'season_membership_cancelled',
            'roles' => ['subject'], 'cond' => null, 'active' => true,
            'name_en' => 'Membership cancelled — notify member', 'name_fr' => 'Adhésion annulée — aviser le membre',
        ],
        [
            'event' => 'payment.refund_issued', 'slug' => 'payment_refund_issued',
            'roles' => ['subject'], 'cond' => null, 'active' => true,
            'name_en' => 'Refund issued — notify payer', 'name_fr' => 'Remboursement émis — aviser le payeur',
        ],
        [
            'event' => 'store_order.cancelled', 'slug' => 'store_order_cancelled',
            'roles' => ['subject'], 'cond' => null, 'active' => true,
            'name_en' => 'Store order cancelled — notify buyer', 'name_fr' => 'Commande annulée — aviser l\'acheteur',
        ],
        [
            'event' => 'store_order.refunded', 'slug' => 'store_order_refunded',
            'roles' => ['subject'], 'cond' => null, 'active' => true,
            'name_en' => 'Store order refunded — notify buyer', 'name_fr' => 'Commande remboursée — aviser l\'acheteur',
        ],
        [
            'event' => 'store_order.fulfilled', 'slug' => 'store_order_fulfilled',
            'roles' => ['subject'], 'cond' => null, 'active' => true,
            'name_en' => 'Store order fulfilled — notify buyer', 'name_fr' => 'Commande honorée — aviser l\'acheteur',
        ],
        [
            'event' => 'group_order.pickup_ready', 'slug' => 'group_order_pickup_ready',
            'roles' => ['subject'], 'cond' => null, 'active' => true,
            'name_en' => 'Group order pickup ready — notify member', 'name_fr' => 'Commande groupée prête — aviser le membre',
        ],
        [
            'event' => 'store_order.purchased', 'slug' => 'store_order_purchased',
            'roles' => ['subject'], 'cond' => null, 'active' => true,
            'name_en' => 'Store purchase — confirmation to buyer', 'name_fr' => 'Achat boutique — confirmation à l\'acheteur',
        ],
        [
            'event' => 'store_order.purchased', 'slug' => 'store_order_purchased_admin',
            'roles' => ['executives'], 'cond' => null, 'active' => true,
            'name_en' => 'Store purchase — notify executives', 'name_fr' => 'Achat boutique — aviser les dirigeants',
        ],
        [
            'event' => 'group_order.purchased', 'slug' => 'group_order_purchased',
            'roles' => ['subject'], 'cond' => null, 'active' => true,
            'name_en' => 'Group order purchase — confirmation to buyer', 'name_fr' => 'Achat commande groupée — confirmation à l\'acheteur',
        ],
        [
            'event' => 'group_order.purchased', 'slug' => 'group_order_purchased_admin',
            'roles' => ['executives'], 'cond' => null, 'active' => true,
            'name_en' => 'Group order purchase — notify executives', 'name_fr' => 'Achat commande groupée — aviser les dirigeants',
        ],
        [
            'event' => 'club_executive.assigned', 'slug' => 'club_executive_assigned',
            'roles' => ['subject'], 'cond' => null, 'active' => true,
            'name_en' => 'Executive assigned — notify the person', 'name_fr' => 'Dirigeant nommé — aviser la personne',
        ],
        [
            'event' => 'club_coach.assigned', 'slug' => 'club_coach_assigned',
            'roles' => ['subject'], 'cond' => null, 'active' => true,
            'name_en' => 'Coach assigned — notify the person', 'name_fr' => 'Entraîneur affecté — aviser la personne',
        ],
        [
            // Sent only when somebody presses Invite on the payout screen.
            'event' => 'coach_payouts.invited', 'slug' => 'coach_payouts_invited',
            'roles' => ['subject'], 'cond' => null, 'active' => true,
            'name_en' => 'Coach payouts — invitation to set them up',
            'name_fr' => 'Paiement des entraîneurs — invitation à le configurer',
        ],
        [
            // Both are on: somebody waits for the answer, and the superusers are the only ones who can give it.
            'event' => 'club_executive.requested', 'slug' => 'club_executive_requested',
            'roles' => ['superusers'], 'cond' => null, 'active' => true,
            'name_en' => 'Executives — change asked for, to superusers',
            'name_fr' => 'Dirigeants — changement demandé, aux superutilisateurs',
        ],
        [
            'event' => 'club_executive.decided', 'slug' => 'club_executive_decided',
            'roles' => ['subject'], 'cond' => null, 'active' => true,
            'name_en' => 'Executives — change decided, to who asked',
            'name_fr' => 'Dirigeants — changement décidé, à la personne qui l\'a demandé',
        ],
    ];

    public function execute(Arguments $args, ConsoleIo $io): int
    {
        $seedRows = require CONFIG . 'Seeds/data/email_templates_seed.php';
        $bySlug = [];
        foreach ($seedRows as $r) {
            if (!empty($r['slug'])) {
                $bySlug[$r['slug']] = $r;
            }
        }

        $templates = $this->fetchTable('EmailTemplates');
        $triggers  = $this->fetchTable('EmailTriggers');
        $activate  = (bool)$args->getOption('activate');
        $reset     = (bool)$args->getOption('reset-activation');
        $leftAlone = 0;

        foreach (self::DEFAULTS as $d) {
            $row = $bySlug[$d['slug']] ?? null;
            if ($row === null) {
                $io->warning("Seed row '{$d['slug']}' missing — skipped.");
                continue;
            }

            // 1) Upsert template by slug.
            $tpl = $templates->find()->where(['slug' => $d['slug']])->first();
            if ($tpl === null) {
                $tpl = $templates->newEntity([
                    'slug'         => $d['slug'],
                    'name'         => $row['name'],
                    'category'     => $row['category'],
                    'description'  => $row['description'] ?? null,
                    'body_html'    => $row['body_html'],
                    'subject'      => $row['en_subject'] ?? '',
                    'default_body' => $row['en_default_body'] ?? '',
                    'is_active'    => true,
                    '_translations' => [
                        'en' => ['subject' => $row['en_subject'] ?? '', 'default_body' => $row['en_default_body'] ?? ''],
                        'fr' => ['subject' => $row['fr_subject'] ?? '', 'default_body' => $row['fr_default_body'] ?? ''],
                    ],
                ], ['accessibleFields' => ['*' => true], 'validate' => false]);
                $templates->save($tpl, ['checkRules' => false]);
                $io->out("Created template '{$d['slug']}' (id={$tpl->id}).");
            } else {
                $io->out("Template '{$d['slug']}' exists (id={$tpl->id}).");
            }

            // 2) Upsert trigger by (event_key + template). Allows multiple triggers
            //    per event (e.g. user.registered → welcome + admin notice).
            $existing = $triggers->find()
                ->where(['event_key' => $d['event'], 'email_template_id' => $tpl->id])->first();
            if ($existing !== null) {
                $state = (bool)$existing->get('is_active');
                $where = "  Trigger {$d['event']} → {$d['slug']} (id=" . $existing->get('id') . ')';
                // An installed trigger belongs to whoever administers this club, not to the table
                // above. Only somebody asking for it by name may overwrite that.
                if ($reset && $state !== $d['active']) {
                    $existing->set('is_active', $d['active']);
                    $triggers->save($existing);
                    $io->out($where . ' reset to ' . ($d['active'] ? 'ACTIVE.' : 'INACTIVE.'));
                } elseif ($state !== $d['active']) {
                    // Said out loud, so a deploy log shows the difference rather than hiding it.
                    $leftAlone++;
                    $io->out($where . ' is ' . ($state ? 'active' : 'inactive')
                        . ' — left as set here, not as this command defaults it.');
                } else {
                    $io->out($where . ' exists, ' . ($state ? 'active' : 'inactive') . '.');
                }
                continue;
            }
            $isActive = $activate || $reset ? $d['active'] : false;
            $trigger = $triggers->newEntity([
                'event_key'         => $d['event'],
                'email_template_id' => $tpl->id,
                'recipient_roles'   => json_encode($d['roles']),
                'conditions'        => $d['cond'] !== null ? json_encode($d['cond']) : null,
                'is_active'         => $isActive,
                '_translations'     => [
                    'en' => ['name' => $d['name_en']],
                    'fr' => ['name' => $d['name_fr']],
                ],
            ]);
            if ($triggers->save($trigger)) {
                $io->out("  Created trigger {$d['event']} → {$d['slug']} (id={$trigger->id}, " . ($isActive ? 'ACTIVE' : 'INACTIVE') . ').');
            } else {
                $io->error('  Trigger save failed: ' . json_encode($trigger->getErrors()));
            }
        }

        if ($leftAlone > 0) {
            $io->out(sprintf(
                '%d trigger(s) differ from this command\'s defaults and were left as they are. '
                . 'Use --reset-activation to overwrite them.',
                $leftAlone,
            ));
        }

        $io->success(match (true) {
            $reset => 'Email-trigger defaults installed; every trigger reset to its default state.',
            $activate => 'Email-trigger defaults installed. New triggers took their production default; '
                . 'existing ones were left as they were set.',
            default => 'Email-trigger defaults installed (new triggers INACTIVE — re-run with --activate to enable).',
        });

        return self::CODE_SUCCESS;
    }
}
