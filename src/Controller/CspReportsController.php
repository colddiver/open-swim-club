<?php
declare(strict_types=1);

namespace App\Controller;

use Cake\Cache\Cache;
use Cake\Http\Response;
use Cake\Log\Log;

/**
 * What browsers say the site's Content-Security-Policy would have refused (docker/nginx.conf).
 *
 * Open to anybody, since a browser sends these by itself: each is logged once a day, and no more than
 * MAX_PER_DAY in all.
 */
class CspReportsController extends AppController
{
    private const MAX_PER_DAY = 200;
    private const CACHE = 'rate_limit';

    public function add(): Response
    {
        $this->request->allowMethod('post');
        $this->Authorization->skipAuthorization();
        $answer = $this->response->withStatus(204);

        $report = json_decode(mb_strcut((string)$this->request->getBody(), 0, 16384), true)['csp-report'] ?? null;
        if (!is_array($report)) {
            return $answer;
        }
        $line = sprintf(
            '[CSP] %s would have refused %s on %s',
            $this->_word($report['effective-directive'] ?? $report['violated-directive'] ?? null),
            $this->_word($report['blocked-uri'] ?? null),
            $this->_word($report['document-uri'] ?? null),
        );

        $today = date('Ymd');
        $seen = 'csp_' . $today . '_' . md5($line);
        $count = (int)Cache::read('csp_' . $today, self::CACHE);
        if ($count < self::MAX_PER_DAY && Cache::read($seen, self::CACHE) === null) {
            Cache::write($seen, true, self::CACHE);
            Cache::write('csp_' . $today, $count + 1, self::CACHE);
            Log::warning($line);
        }

        return $answer;
    }

    /** One value for the log: on one line, and an address without its query, which can hold a token. */
    private function _word(mixed $value): string
    {
        $value = is_string($value) ? strtok($value, '?#') : false;

        return $value === false ? '?' : mb_substr((string)preg_replace('/[^\x21-\x7e]+/', ' ', $value), 0, 200);
    }
}
