<?php
declare(strict_types=1);

/*
 * Asks a model with a real session open, and prints whether it was held meanwhile (AiClientTest).
 */

use App\Service\Ai\AiClient;
use App\Service\Ai\AiRequest;
use App\Service\Ai\AiResponse;
use App\Service\Ai\AiSettings;
use App\Service\Ai\Connection;
use App\Service\Ai\Provider\ProviderInterface;
use Cake\Http\ServerRequest;
use Cake\Http\Session;
use Cake\Routing\Router;

require dirname(__DIR__, 2) . '/bootstrap.php';

$session = new class extends Session {
    /** As the web server has it: on the command line Cake only pretends. */
    public function __construct()
    {
        parent::__construct(['ini' => ['session.use_cookies' => 0, 'session.cache_limiter' => '']]);
        $this->_isCLI = false;
    }
};
$say = fn(string $when, bool $yes, string $one, string $other): string => "$when: " . ($yes ? $one : $other) . PHP_EOL;

$session->write('wizard', 'step 2');
$said = $say('before', session_status() === PHP_SESSION_ACTIVE, 'held', 'free');
Router::setRequest(new ServerRequest(['session' => $session]));

$provider = new class implements ProviderInterface {
    public bool $held = true;

    public function complete(AiRequest $request, Connection $connection, string $model, array $limits): AiResponse
    {
        $this->held = session_status() === PHP_SESSION_ACTIVE;

        return new AiResponse('Hello', $model, 1, 1);
    }
};
$settings = new AiSettings([
    'ai_connection_1_type' => 'fixture',
    'ai_connection_1_model' => 'm',
    'ai_category_translation' => '{"connection":1}',
]);
(new AiClient($settings, [Connection::FIXTURE => $provider]))->run(new AiRequest('t', 'translation', 'x'));
$said .= $say('while asking', $provider->held, 'held', 'free');

$session->write('wizard_step', 3);
$said .= $say('after', $session->read('wizard') === 'step 2' && $session->read('wizard_step') === 3, 'kept', 'lost');
session_destroy();
echo $said;
