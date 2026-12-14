<?php
declare(strict_types=1);

namespace App\View\Helper;

use Authorization\AuthorizationServiceInterface;
use Cake\Http\ServerRequest;
use Cake\Routing\Router;
use Cake\View\Helper;
use Laminas\Diactoros\Uri;
use Throwable;

/**
 * Whether the person viewing the page may reach a URL, asked of `config/permissions.php` itself.
 *
 * Screens drew buttons by their own idea of the roles, and it drifted from the rules: an
 * administrator saw Delete and Merge buttons that only sent them to the home page (SimpleRbac
 * refuses with a redirect, not a message), and an executive saw greyed-out Edit buttons on lists
 * they could edit. Asking the same rules the request will meet keeps the two in step.
 *
 * The Html and Form helpers ask it before drawing a link to one of the GUARDED_ACTIONS, so a
 * Delete or Merge button that would be refused is not drawn at all, on any screen; a template that
 * writes its own form asks with can().
 */
class AccessHelper extends Helper
{
    /**
     * The actions `permissions.php` keeps from most of the people who can see the screens that link
     * to them (superusers only, with a few exceptions it names). Links to anything else are drawn as
     * before: the screen they sit on was reachable, and so, as a rule, is where they lead.
     */
    public const GUARDED_ACTIONS = ['delete', 'merge', 'pruneSignups', 'orphans'];

    /** The same actions as they appear in a dashed URL. */
    private const GUARDED_PATH = '~/(delete|merge|prune-signups|orphans)(/|\?|$)~';

    /**
     * Answers so far, by plugin, prefix, controller and action: no rule looks at the record.
     *
     * @var array<string, bool>
     */
    private array $answers = [];

    /**
     * Whether a link to this URL should be drawn: false only when it leads to a guarded action that
     * the rules would refuse this person.
     */
    public function shows(array|string|null $url): bool
    {
        if ($url === null || $url === '') {
            return true;
        }
        if (is_array($url)) {
            if (!in_array($url['action'] ?? null, self::GUARDED_ACTIONS, true)) {
                return true;
            }
        } elseif (!preg_match(self::GUARDED_PATH, $url)) {
            return true;
        }

        return $this->can($url);
    }

    /**
     * Whether the rules let the person viewing the page reach this URL.
     *
     * Where there is nothing to ask (an email, a PDF, a page with no signed-in reader), it says yes
     * and leaves the decision to the request itself, as before.
     */
    public function can(array|string $url): bool
    {
        $request = $this->getView()->getRequest();
        $service = $request->getAttribute('authorization');
        if (!$service instanceof AuthorizationServiceInterface) {
            return true;
        }

        try {
            $path = is_array($url) ? Router::url($url) : $url;
            $base = (string)$request->getAttribute('base');
            if ($base !== '' && str_starts_with($path, $base)) {
                $path = substr($path, strlen($base));
            }
            $target = new ServerRequest(['uri' => new Uri($path)]);
            $params = Router::parseRequest($target);
        } catch (Throwable) {
            // Not a route of this application (an external link, a typo): nothing to decide here.
            return true;
        }

        $key = implode('|', [
            $params['plugin'] ?? '', $params['prefix'] ?? '', $params['controller'] ?? '', $params['action'] ?? '',
        ]);

        return $this->answers[$key] ??= $service->can(
            $request->getAttribute('identity'),
            'access',
            $target->withAttribute('params', $params)->withAttribute('rbac', $request->getAttribute('rbac')),
        );
    }
}
