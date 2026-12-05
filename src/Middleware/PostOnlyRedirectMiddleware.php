<?php
declare(strict_types=1);

namespace App\Middleware;

use Cake\Controller\Exception\FormProtectionException;
use Cake\Http\Exception\MethodNotAllowedException;
use Cake\Http\Response;
use Cake\Log\Log;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * A GET that lands on an action which only accepts POST should not dead-end on "Method Not Allowed".
 *
 * ## What goes wrong without this
 *
 * 126 actions across 30 controllers begin `$this->request->allowMethod(['post'])` — every "apply
 * this rebate", "assign that coach", "issue this refund". They are commands, reached by submitting
 * a form, and a GET never means anything sensible.
 *
 * A GET arrives anyway, and by more routes than are worth enumerating: the browser's back button
 * onto a page that was itself the result of a form post; a refresh; a bookmark somebody made of the
 * wrong URL. The one this application creates for itself is the login round trip — an unauthorised
 * GET is stashed as `?redirect=` and replayed **as a GET** once the person signs in, so a URL that
 * can only ever be posted to is guaranteed to be fetched. That is what produced FB-0001 and
 * FB-0002, both of them showing `/login` as the page they came from.
 *
 * What the person sees is a bare *Method Not Allowed* in the middle of a task they were halfway
 * through, with no way back and nothing explaining it.
 *
 * ## What this does instead
 *
 * Sends them somewhere real, and says what happened. The action is not performed — a GET is not
 * consent to change anything, and turning one into a command would be a far worse bug than the one
 * being fixed.
 *
 * **Only for GET.** Any other method reaching a POST-only action is a genuine mistake by whatever
 * sent it, and deserves the 405 it gets: a redirect would hide a real fault from whoever wrote it.
 *
 * ## The same dead end by a second route
 *
 * A stale form token lands somebody in exactly the same place, and it lives here because the remedy
 * is the same one. FormProtection salts its token with the session id, and signing in regenerates
 * that id -- so a form rendered before an idle timeout and submitted after signing back in is
 * refused as tampering. That is FB-0033: a session expired on /admin, the person signed in again,
 * the redirect replayed a form that had been rendered in the previous session, and what they saw
 * was a bare *Form tampering protection token validation failed* in the middle of their own work.
 * Reloading fixed it, which is the signature of the whole class of problem.
 *
 * **The refusal still stands.** The action is not performed, and that is the entire job of the
 * check -- an exception page was never part of the protection, only of the presentation. Somebody
 * genuinely tampering gets a redirect and nothing done, which costs them exactly as much as an
 * error page did. It is logged either way, so a real attempt still leaves a trail; without the log
 * this would be a security control that had been quietly turned into a redirect.
 */
class PostOnlyRedirectMiddleware implements MiddlewareInterface
{
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        try {
            return $handler->handle($request);
        } catch (MethodNotAllowedException $e) {
            if (strtoupper($request->getMethod()) !== 'GET') {
                throw $e;
            }

            return $this->sendThemBack($request);
        } catch (FormProtectionException $e) {
            // Kept in the log because this is a security control and a redirect is not a record.
            // Almost every one of these is a timed-out session; the rare one that is not should
            // still be findable afterwards.
            Log::warning(sprintf(
                '[FormProtection] refused %s %s (referer: %s)',
                $request->getMethod(),
                $request->getUri()->getPath(),
                $request->getHeaderLine('Referer') ?: '-',
            ));

            return $this->sendThemBack($request);
        }
    }

    private function sendThemBack(ServerRequestInterface $request): ResponseInterface
    {
        $target = $this->safeReturnTo($request);

        $session = $request->getAttribute('session');
        if ($session !== null) {
            // Written straight to the session because FlashComponent belongs to a controller, and
            // by the time this runs the controller has thrown. Same shape the component writes.
            $session->write('Flash.flash', [[
                'message' => __(
                    'That action has to be started from the page it belongs to — most often this '
                        . 'means your session had expired and you were signed back in. Nothing was '
                        . 'changed. Please try it again from here.',
                ),
                'key' => 'flash',
                'element' => 'flash/error',
                'params' => [],
            ]]);
        }

        return (new Response())->withLocation($target)->withStatus(302);
    }

    /**
     * Where to put somebody who arrived here by accident.
     *
     * The page they came from, when that is a page on this site and not one of the two that would
     * send them straight back round: the URL that just failed, and the login screen — which is the
     * referer in exactly the case this exists for, and bouncing a freshly signed-in person back to
     * it would be its own bug.
     *
     * Otherwise the administration panel if they were in it, and the front page if they were not.
     */
    private function safeReturnTo(ServerRequestInterface $request): string
    {
        $here = $request->getUri()->getPath();
        $referer = $request->getHeaderLine('Referer');

        if ($referer !== '') {
            $host = parse_url($referer, PHP_URL_HOST);
            $path = (string)parse_url($referer, PHP_URL_PATH);
            $sameOrigin = $host === null || strcasecmp((string)$host, $request->getUri()->getHost()) === 0;

            if ($sameOrigin && $path !== '' && $path !== $here && !str_starts_with($path, '/login')) {
                $query = parse_url($referer, PHP_URL_QUERY);

                return $path . ($query ? '?' . $query : '');
            }
        }

        return str_starts_with($here, '/admin') ? '/admin' : '/';
    }
}
