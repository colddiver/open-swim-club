<?php
declare(strict_types=1);

namespace Feedback\Inspector;

use Cake\Http\ServerRequest;

/**
 * Reads a rendered page and says what about it should be reported.
 *
 * Run by `PageInspectionMiddleware` over HTML a signed-in reader received. An inspector looks at
 * markup only — it knows nothing of the host, its forms or its theme — which is what lets it work
 * in any application the plugin is loaded into. It must be cheap (it runs on real requests) and it
 * may throw: the middleware swallows anything an inspector does wrong.
 */
interface InspectorInterface
{
    /**
     * @param string $html The response body.
     * @param \Cake\Http\ServerRequest $request The request it answered.
     * @return list<\Feedback\Inspector\Observation>
     */
    public function inspect(string $html, ServerRequest $request): array;
}
