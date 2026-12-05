<?php
declare(strict_types=1);

namespace App\Command;

use App\Controller\PagesController;
use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Cake\I18n\DateTime;
use Cake\ORM\Locator\LocatorAwareTrait;

/**
 * Gives the fixed public pages a CMS page to be edited through.
 *
 * `/about` and `/contact` are routes to templates, but their words belong to the club. They used to
 * read a token named `page.about` / `page.contact`, and nothing ever created one or said it was
 * wanted, so both pages showed "Content coming soon" from the day they were written and there was
 * nothing in the admin to edit. They read a CMS page of the same slug now, which puts them in
 * *Admin → Content → Pages* beside every other page. This creates that page.
 *
 * Idempotent, and deliberately one-directional: a page that already exists is never touched, not
 * its status, its title or a word of its content. This runs on every production start, and a
 * command that ran on every deploy and reconciled what it found would overwrite the club's own
 * writing -- the mistake the email-trigger installer made, where one setting came back off after
 * every release.
 *
 *   bin/cake install_fixed_pages
 */
class InstallFixedPagesCommand extends Command
{
    use LocatorAwareTrait;

    /**
     * Starting content, per slug. Enough to prove the page is editable and to say what it is for;
     * it is expected to be replaced the first time somebody opens it.
     *
     * @var array<string, array<string, array{title: string, content: string}>>
     */
    public const PAGES = [
        'about' => [
            'en' => [
                'title' => 'About Us',
                'content' => '<p>Tell visitors who the club is: when it was founded, who it swims for, '
                    . 'and what a new family should expect. This page is edited under '
                    . '<em>Content → Pages</em>.</p>',
            ],
            'fr' => [
                'title' => 'À propos',
                'content' => '<p>Présentez le club aux visiteurs : sa fondation, les personnes à qui il '
                    . "s'adresse et ce qu'une nouvelle famille peut attendre. Cette page se modifie sous "
                    . '<em>Contenu → Pages</em>.</p>',
            ],
        ],
        'contact' => [
            'en' => [
                'title' => 'Contact',
                'content' => '<p>Add anything a visitor should know before writing to the club: where it '
                    . 'swims, when somebody will reply, or another way to get in touch. These words appear '
                    . 'above the message form.</p>',
            ],
            'fr' => [
                'title' => 'Nous joindre',
                'content' => "<p>Ajoutez ce qu'un visiteur devrait savoir avant d'écrire au club : où il "
                    . "s'entraîne, quand on lui répondra, ou une autre façon de joindre le club. Ce texte "
                    . 'apparaît au-dessus du formulaire de message.</p>',
            ],
        ],
    ];

    public function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        return $parser->setDescription(
            'Create the CMS pages that back the fixed public routes (/about, /contact), '
            . 'so they can be edited under Content → Pages. Never changes a page that exists.',
        );
    }

    public function execute(Arguments $args, ConsoleIo $io): int
    {
        $pages = $this->fetchTable('CmsPages');

        // Driven by the controller's list, which is what decides whether a route reads a CMS page
        // at all. Nothing here checks that the two agree: both are constants in this codebase, so a
        // check could never fail at runtime and would only be dead code. InstallFixedPagesCommandTest
        // is what fails if somebody adds a route and forgets the words to start it with.
        foreach (PagesController::CMS_BACKED as $slug) {
            $translations = self::PAGES[$slug];

            if ($pages->exists(['slug' => $slug])) {
                $io->out("Page '{$slug}' exists — left alone.");
                continue;
            }

            $page = $pages->newEntity([
                'slug' => $slug,
                'status' => 'published',
                'published_at' => new DateTime(),
                '_translations' => $translations,
            ], ['accessibleFields' => ['*' => true]]);

            if ($pages->save($page)) {
                $io->out("Created page '{$slug}' (id={$page->get('id')}).");
            } else {
                $io->error("  Could not create '{$slug}': " . json_encode($page->getErrors()));

                return self::CODE_ERROR;
            }
        }

        $io->success('Fixed public pages are editable under Content → Pages.');

        return self::CODE_SUCCESS;
    }
}
