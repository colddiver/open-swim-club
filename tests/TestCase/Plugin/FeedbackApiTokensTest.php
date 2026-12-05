<?php
declare(strict_types=1);

namespace App\Test\TestCase\Plugin;

use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\I18n\DateTime;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use Feedback\Model\Table\FeedbackApiTokensTable;
use Feedback\Service\ApiScopes;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * Issuing and withdrawing the credentials machines authenticate with.
 *
 * The property worth defending is not that the page works — it is that the secret exists in a
 * readable form exactly once, and that the store cannot give it back. Everything else about a token
 * is recoverable; that is not, and the whole design rests on it.
 */
class FeedbackApiTokensTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const ADMIN = '9bf00000-0000-4000-8000-0000000000a2';
    private const GROUP = 9993;

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();

        $conn = ConnectionManager::get('test');
        $conn->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        $conn->insert('groups', ['id' => self::GROUP, 'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00']);
        $conn->insert('users', [
            'id' => self::ADMIN, 'username' => 'token-admin', 'email' => 'token@example.test',
            'password' => 'x', 'role' => 'admin', 'is_superuser' => 1, 'active' => 1,
            'group_id' => self::GROUP, 'first_name' => 'To', 'last_name' => 'Ken',
            'date_of_birth' => '1980-01-01', 'info_confirmed_at' => '2026-01-01 00:00:00',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);

        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::ADMIN)]);
        $this->enableCsrfToken();
        $this->enableRetainFlashMessages();
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->execute("DELETE FROM feedback_api_tokens WHERE name IN ('triage-bot (test)', 'triage-bot', 'reader')");
        $conn->execute("DELETE FROM users WHERE id = '" . self::ADMIN . "'");
        $conn->execute('DELETE FROM groups WHERE id = ' . self::GROUP);
        $conn->execute("DELETE FROM site_settings WHERE setting_key = 'locales'");
    }

    private function tokens(): FeedbackApiTokensTable
    {
        /** @var \Feedback\Model\Table\FeedbackApiTokensTable $table */
        $table = TableRegistry::getTableLocator()->get('Feedback.FeedbackApiTokens');

        return $table;
    }

    private function issue(array $data = []): void
    {
        $this->post('/feedback/triage/tokens/add', $data + [
            'name' => 'triage-bot (test)',
            'scopes' => [ApiScopes::REPORTS_STATUS, ApiScopes::REPORTS_NOTE],
        ]);
    }

    /**
     * Issuing writes a row that holds a fingerprint, and hands the secret on out of band.
     *
     * What is *not* asserted: that the secret reached the session. `IntegrationTestTrait` rebuilds
     * `$_SESSION` for every request, so anything written during one is unreadable afterwards —
     * `$this->_requestSession->read()` answers null whatever happened, which is why the trait has a
     * special case for retaining flash messages. Asserting on it would pass without testing
     * anything.
     */
    #[WithoutErrorHandler]
    public function testIssuingWritesARowThatHoldsOnlyAFingerprint(): void
    {
        $before = $this->tokens()->find()->count();
        $this->issue();
        $this->assertRedirectContains('/feedback/triage/tokens');
        $this->assertSame($before + 1, $this->tokens()->find()->count());

        $row = $this->tokens()->find()->orderByDesc('id')->firstOrFail();
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', (string)$row->get('token_hash'));
        $this->assertSame([ApiScopes::REPORTS_STATUS, ApiScopes::REPORTS_NOTE], $row->get('scope_list'));
        $this->assertNull($row->get('revoked_at'));
    }

    /**
     * The page shows a pending secret, and shows nothing secret-shaped when there is none.
     *
     * The one-shot property — a reload does not show it again — rests on `Session::consume()` in
     * the controller and cannot be observed here for the reason above: the trait re-seeds the
     * session per request, so a second GET would be handed the same pending value however the
     * controller read the first one.
     */
    #[WithoutErrorHandler]
    public function testThePageShowsAPendingSecretAndOtherwiseShowsNone(): void
    {
        $secret = 'fbk_aTestSecretLongEnoughToLookReal123456789';
        $this->session(['Feedback' => ['newToken' => ['name' => 'triage-bot', 'secret' => $secret]]]);

        $this->get('/feedback/triage/tokens');
        $this->assertResponseOk();
        $this->assertResponseContains($secret, 'the one time it is shown');

        $this->session(['Feedback' => null]);
        $this->get('/feedback/triage/tokens');
        $this->assertResponseOk();
        $this->assertDoesNotMatchRegularExpression(
            '/fbk_[A-Za-z0-9_-]{20,}/',
            (string)$this->_getBodyAsString(),
            'with nothing pending the list names no secrets, only hints',
        );
    }

    /** What is stored is a fingerprint, and the secret cannot be recovered from the row. */
    public function testOnlyAFingerprintIsStored(): void
    {
        [$token, $secret] = $this->tokens()->mint('triage-bot', [ApiScopes::REPORTS_STATUS]);
        $this->tokens()->saveOrFail($token);

        $row = $this->tokens()->get($token->id);
        $this->assertSame(hash('sha256', $secret), $row->get('token_hash'));
        $this->assertStringNotContainsString($secret, json_encode($row->toArray()) ?: '');
        $this->assertArrayNotHasKey('token_hash', $row->toArray(), 'hidden from serialisation');
        $this->assertStringStartsWith('fbk_', $secret);
        $this->assertStringStartsWith($row->get('token_hint'), $secret, 'the hint is the opening of it');
        $this->assertLessThan(strlen($secret), strlen($row->get('token_hint')), 'and only the opening');
    }

    /** A presented secret finds its row; a wrong one finds nothing. */
    public function testASecretFindsItsOwnRowAndNothingElse(): void
    {
        [$token, $secret] = $this->tokens()->mint('triage-bot', [ApiScopes::REPORTS_STATUS]);
        $this->tokens()->saveOrFail($token);

        $this->assertSame($token->id, $this->tokens()->findBySecret($secret)?->id);
        $this->assertNull($this->tokens()->findBySecret($secret . 'x'));
        $this->assertNull($this->tokens()->findBySecret(''));
    }

    /** A token that may do nothing is not a token, and the form says so rather than making one. */
    #[WithoutErrorHandler]
    public function testATokenMustBeAllowedToDoSomething(): void
    {
        $before = $this->tokens()->find()->count();
        $this->issue(['scopes' => []]);

        $this->assertSame($before, $this->tokens()->find()->count(), 'nothing was created');
    }

    /** Unknown scopes are dropped rather than stored, so a renamed scope cannot grant itself. */
    public function testUnknownScopesAreDropped(): void
    {
        [$token] = $this->tokens()->mint('triage-bot', [ApiScopes::REPORTS_STATUS, 'reports:everything']);

        $this->assertSame([ApiScopes::REPORTS_STATUS], $token->get('scope_list'));
        $this->assertTrue($token->allows(ApiScopes::REPORTS_STATUS));
        $this->assertFalse($token->allows('reports:everything'));
    }

    /** Withdrawing is immediate and permanent. */
    #[WithoutErrorHandler]
    public function testWithdrawingATokenStopsIt(): void
    {
        [$token, $secret] = $this->tokens()->mint('triage-bot', [ApiScopes::REPORTS_STATUS]);
        $this->tokens()->saveOrFail($token);
        $this->assertTrue($this->tokens()->get($token->id)->get('is_usable'));

        $this->post('/feedback/triage/tokens/revoke/' . $token->id);
        $this->assertRedirectContains('/feedback/triage/tokens');

        // Still findable — the trail on a report names it — but no longer usable.
        $found = $this->tokens()->findBySecret($secret);
        $this->assertNotNull($found);
        $this->assertFalse($found->get('is_usable'));
    }

    /** An expiry in the past is not usable, without anything having to run to notice. */
    public function testAnExpiredTokenIsNotUsable(): void
    {
        [$token] = $this->tokens()->mint('triage-bot', [ApiScopes::REPORTS_STATUS], new DateTime('-1 day'));
        $this->tokens()->saveOrFail($token);

        $this->assertFalse($this->tokens()->get($token->id)->get('is_usable'));
    }
}
