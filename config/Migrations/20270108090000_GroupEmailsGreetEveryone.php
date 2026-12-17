<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * The group and newsletter templates were installed with a greeting to one person, which a group email
 * cannot fill in and refuses to send. Those that still have it word for word greet everyone; any other
 * wording is the club's own and stays.
 */
class GroupEmailsGreetEveryone extends BaseMigration
{
    private const GREETINGS = [
        'Hello {{user.first_name}},' => 'Hello everyone,',
        'Bonjour {{user.first_name}},' => 'Bonjour à tous,',
    ];

    public function up(): void
    {
        $templates = $this->getSelectBuilder()
            ->select(['id'])
            ->from('email_templates')
            ->where(['category IN' => ['group', 'newsletter']])
            ->execute()
            ->fetchAll('assoc');
        if ($templates === []) {
            return;
        }

        $rows = $this->getSelectBuilder()
            ->select(['id', 'content'])
            ->from('content_translations')
            ->where([
                'model' => 'EmailTemplates',
                'field' => 'default_body',
                'foreign_key IN' => array_column($templates, 'id'),
            ])
            ->execute()
            ->fetchAll('assoc');
        foreach ($rows as $row) {
            $greeted = strtr((string)$row['content'], self::GREETINGS);
            if ($greeted !== $row['content']) {
                $this->getUpdateBuilder()
                    ->update('content_translations')
                    ->set(['content' => $greeted])
                    ->where(['id' => $row['id']])
                    ->execute();
            }
        }
    }

    /** The old greeting could not be sent. */
    public function down(): void
    {
    }
}
