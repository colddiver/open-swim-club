<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service\Email;

use App\Test\TestCase\Controller\Admin\Season\SeasonChecksFixtureTrait;
use Cake\Core\Configure;
use Cake\Datasource\ConnectionManager;

/**
 * The seasons and people of SeasonChecksFixtureTrait, a site in two languages, and the templates and
 * triggers a test adds to it.
 */
trait EmailFixtureTrait
{
    use SeasonChecksFixtureTrait;

    /**
     * @var list<string>
     */
    private array $localesWere = [];

    protected function seedEmail(): void
    {
        $this->wipeEmail();
        $this->seedSeasons();
        $this->localesWere = (array)Configure::read('App.configuredLocales', ['en']);
        Configure::write('App.configuredLocales', ['en', 'fr']);
        ConnectionManager::get('test')->update(
            'site_settings',
            ['setting_value' => '["en","fr"]'],
            ['setting_key' => 'locales'],
        );
    }

    protected function unseedEmail(): void
    {
        Configure::write('App.configuredLocales', $this->localesWere);
        $this->wipeEmail();
    }

    private function wipeEmail(): void
    {
        $this->wipeSeasons();
        $c = ConnectionManager::get('test');
        $c->execute('SET FOREIGN_KEY_CHECKS=0');
        $c->execute('DELETE FROM email_opt_outs');
        $c->execute('DELETE FROM email_logs');
        foreach (['email_triggers', 'email_templates', 'club_news_articles', 'ai_suggestions'] as $table) {
            $c->execute("DELETE FROM $table WHERE id BETWEEN 99501 AND 99999");
        }
        $c->execute("DELETE FROM content_translations WHERE foreign_key BETWEEN '99501' AND '99599'
            AND model IN ('EmailTemplates', 'ClubNewsArticles')");
        $c->execute('SET FOREIGN_KEY_CHECKS=1');
    }

    /**
     * @param array<string, string> $body By language.
     */
    protected function template(int $id, array $body, string $subject = 'Hello', string $category = 'system'): void
    {
        $c = ConnectionManager::get('test');
        $c->insert('email_templates', [
            'id' => $id, 'slug' => 'em_' . $id, 'name' => 'Em', 'category' => $category, 'is_active' => 1,
            'subject' => $subject, 'body_html' => '<html><body>{{body}}</body></html>', 'default_body' => '',
        ]);
        foreach ($body as $locale => $text) {
            foreach (['subject' => $subject, 'default_body' => $text] as $field => $content) {
                $c->insert('content_translations', [
                    'locale' => $locale, 'model' => 'EmailTemplates', 'foreign_key' => $id,
                    'field' => $field, 'content' => $content,
                ]);
            }
        }
    }

    /**
     * @param array<string, string> $body By language.
     * @param list<string> $roles
     * @param array<string, mixed> $more Other columns of the trigger.
     */
    protected function trigger(
        int $id,
        string $event,
        array $roles,
        array $body,
        array $more = [],
        string $subject = 'Hello',
    ): void {
        $this->template($id, $body, $subject);
        ConnectionManager::get('test')->insert('email_triggers', [
            'id' => $id, 'event_key' => $event, 'email_template_id' => $id,
            'recipient_roles' => json_encode($roles), 'is_active' => 1,
        ] + $more);
    }
}
