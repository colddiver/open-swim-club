<?php
declare(strict_types=1);

namespace App\Controller;

use App\Mailer\BrandedUsersMailer;
use App\Service\Email\EmailPreferences;
use App\Service\RequestThrottle;
use Cake\Http\Response;
use Cake\I18n\I18n;
use Cake\Log\Log;
use Throwable;

/**
 * Where somebody stops the club's newsletters and announcements, or starts them again.
 *
 * It is about one address: the one a signed link was made for, or that of the account signed in.
 * Anybody else asks for the link, which goes to the address itself. Opening the page changes
 * nothing, since mail scanners open every link: a button does.
 */
class EmailPreferencesController extends AppController
{
    public function index(): ?Response
    {
        $this->request->allowMethod(['get', 'post']);
        $this->Authorization->skipAuthorization();

        $query = $this->request->getQueryParams();
        $linked = EmailPreferences::addressFrom($query['address'] ?? null, $query['key'] ?? null);
        $address = $linked ?? $this->_ownAddress();
        /** @var \App\Model\Table\EmailOptOutsTable $optOuts */
        $optOuts = $this->fetchTable('EmailOptOuts');

        if ($this->request->is('post')) {
            if ($address === null) {
                return $this->_sendLink();
            }
            $stop = (string)$this->request->getData('newsletters') === '0';
            $optOuts->setOut($address, $stop);
            $this->Flash->success($stop
                ? __('Done. {0} will not get the club’s newsletters and announcements any more.', $address)
                : __('Done. {0} gets the club’s newsletters and announcements.', $address));

            return $this->redirect($linked === null ? ['action' => 'index'] : EmailPreferences::urlFor($linked));
        }

        $this->set('address', $address);
        $this->set('isOut', $address !== null && $optOuts->isOut($address));
        $this->set('title', __('Newsletters and announcements'));

        return null;
    }

    private function _ownAddress(): ?string
    {
        $email = trim((string)($this->request->getAttribute('identity')?->get('email') ?? ''));

        return $email === '' ? null : $email;
    }

    /**
     * Email the link to whoever asks, when the club writes to that address. The answer is the same
     * either way: this page does not say whether it does.
     */
    private function _sendLink(): ?Response
    {
        $typed = $this->request->getData('email');
        $email = is_string($typed) ? mb_strtolower(trim($typed)) : '';
        $isAddress = filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
        if (!RequestThrottle::forEmailPreferences()->hit($this->request, $email) && $isAddress) {
            $locale = $this->_localeOf($email);
            if ($locale !== null) {
                $was = I18n::getLocale();
                I18n::setLocale($locale);
                try {
                    $this->getMailer(BrandedUsersMailer::class)
                        ->send('emailPreferences', [$email, EmailPreferences::urlFor($email), $locale]);
                } catch (Throwable $e) {
                    Log::error('[EmailPreferences] link not sent: ' . $e->getMessage(), ['exception' => $e]);
                } finally {
                    I18n::setLocale($was);
                }
            }
        }
        // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence
        $this->Flash->success(__('If the club writes to that address, a message is on its way to it with a link to choose which emails it gets.'));

        return $this->redirect(['action' => 'index']);
    }

    /** The language to write to an address in, or null when the club does not have it. */
    private function _localeOf(string $email): ?string
    {
        $account = $this->fetchTable('Users')->find()
            ->select(['Users.preferred_language'])
            ->where(['Users.email' => $email])
            ->first();
        if ($account !== null) {
            return (string)$account->get('preferred_language') ?: I18n::getLocale();
        }
        foreach (['MeetSwimmers', 'MeetVolunteers', 'EmailOptOuts'] as $table) {
            if ($this->fetchTable($table)->exists(['email' => $email])) {
                return I18n::getLocale();
            }
        }

        return null;
    }
}
