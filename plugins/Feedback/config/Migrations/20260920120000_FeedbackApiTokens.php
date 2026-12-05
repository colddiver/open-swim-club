<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Credentials for the machines that close the loop.
 *
 * A fix lands, a deployment runs, and somebody still has to go and tell the person who reported it.
 * That last step is the one that gets skipped, which is how a tool that asks for feedback stops
 * being worth using. These are the tokens that let the deployment do it.
 *
 * ## Why a table and not a setting
 *
 * The obvious cheap version is one shared secret in `app_settings`. It is cheap right up to the
 * first rotation: one secret shared by CI, a local script and whatever comes next cannot be
 * withdrawn from one of them, so nobody ever rotates it. A row per bot makes revocation a decision
 * about one caller instead of an outage for all of them.
 *
 * ## Why only a hash is stored
 *
 * The application never needs the token back — it only ever needs to decide whether the one being
 * presented matches. Storing the hash means a database read, a backup, or a careless query yields
 * nothing usable. `app_settings` encrypts its secrets at rest, which is the right answer when the
 * plaintext has to be *used* (BITS has to send its password); it is the weaker answer here, because
 * anything reversible with the salt is reversible by anyone holding the salt.
 *
 * The consequence is that a token is shown exactly once, at creation. There is no "show me it
 * again", and that is the feature.
 *
 * ## Why revocation is not a toggle
 *
 * `revoked_at` and no `is_active`. A credential that leaked is not re-enabled once the fuss dies
 * down — a new one is issued. Offering an on/off switch invites the other answer.
 */
class FeedbackApiTokens extends BaseMigration
{
    public function up(): void
    {
        if ($this->hasTable('feedback_api_tokens')) {
            return;
        }

        $this->table('feedback_api_tokens')
            ->addColumn('name', 'string', [
                'limit' => 100,
                'null' => false,
                'comment' => 'Which caller this is — "triage bot (production)". Shown in the trail.',
            ])
            ->addColumn('token_hash', 'char', [
                'limit' => 64,
                'null' => false,
                'comment' => 'SHA-256 of the presented token, hex. The token itself is never stored.',
            ])
            ->addColumn('token_hint', 'string', [
                'limit' => 16,
                'null' => false,
                'comment' => 'Opening characters, so a list can say which token is which without revealing one',
            ])
            ->addColumn('scopes', 'string', [
                'limit' => 255,
                'null' => false,
                'default' => '',
                'comment' => 'Space-separated; see Feedback\Service\ApiScopes',
            ])
            ->addColumn('expires_at', 'datetime', [
                'null' => true,
                'comment' => 'Null means it does not expire on its own',
            ])
            ->addColumn('revoked_at', 'datetime', ['null' => true])
            ->addColumn('last_used_at', 'datetime', [
                'null' => true,
                'comment' => 'So an unused token can be spotted and withdrawn',
            ])
            ->addColumn('last_used_ip', 'string', ['limit' => 45, 'null' => true])
            ->addColumn('created', 'datetime', ['null' => true])
            ->addColumn('modified', 'datetime', ['null' => true])
            ->addColumn('created_by', 'string', ['limit' => 36, 'null' => true])
            ->addColumn('modified_by', 'string', ['limit' => 36, 'null' => true])
            // Unique because it is the lookup: a presented token is hashed and matched, and two
            // rows answering to one secret is a state with no correct resolution.
            ->addIndex(['token_hash'], ['unique' => true])
            ->create();
    }

    public function down(): void
    {
        if ($this->hasTable('feedback_api_tokens')) {
            $this->table('feedback_api_tokens')->drop()->update();
        }
    }
}
