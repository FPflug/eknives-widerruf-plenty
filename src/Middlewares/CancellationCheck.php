<?php

namespace EknivesWiderruf\Middlewares;

use EknivesWiderruf\Services\OrderMatcher;
use Plenty\Plugin\ConfigRepository;
use Plenty\Plugin\Http\Request;
use Plenty\Plugin\Http\Response;
use Plenty\Plugin\Log\Loggable;
use Plenty\Plugin\Middleware;

/**
 * Lässt einen Widerruf über das Formular nur durch, wenn die Bestellnummer
 * zu einem Auftrag gehört und Name oder E-Mail-Adresse dazu passen.
 * Sonst antwortet sie mit 422 und einem Hinweis; Plenty verschickt dann
 * weder die Mail an eKnives noch die Bestätigung an die angegebene Adresse.
 */
class CancellationCheck extends Middleware
{
    use Loggable;

    const DEFAULT_MESSAGE = 'Zu dieser Bestellnummer passen Ihr Name bzw. Ihre E-Mail-Adresse nicht. Bitte prüfen Sie Ihre Angaben. Alternativ können Sie Ihren Widerruf jederzeit formlos per E-Mail an info@eknives.de senden.';

    public function before(Request $request)
    {
        $uri = (string)$request->getRequestUri();
        if (strpos($uri, 'ekdebug=1') !== false) {
            header('X-Eknives-Widerruf: aktiv');
        }
        if (strpos($uri, 'io/cancellation') === false) {
            return;
        }

        /** @var ConfigRepository $config */
        $config = pluginApp(ConfigRepository::class);
        if ((string)$config->get('EknivesWiderruf.active', '1') === '0') {
            return;
        }

        $data = $request->get('data');
        if (!is_array($data)) {
            $this->reject($config, 'keine Formulardaten', '');
            return;
        }

        // Bot-Falle von Plenty: die prüft IO selbst und antwortet still mit "ok".
        $honeypot = $data['username']['value'] ?? '';
        if (is_string($honeypot) && strlen($honeypot)) {
            return;
        }

        $orderInput = (string)($data['order']['value'] ?? '');
        $name       = (string)($data['name']['value'] ?? '');
        $email      = (string)($data['email']['value'] ?? '');

        /** @var OrderMatcher $matcher */
        $matcher = pluginApp(OrderMatcher::class);
        $result  = $matcher->check($orderInput, $name, $email);

        if ($result['ok']) {
            $this->getLogger('EknivesWiderruf')->info('EknivesWiderruf::Log.accepted', [
                'orderId' => $result['orderId'],
                'match'   => $result['reason']
            ]);
            return;
        }

        $this->reject($config, $result['reason'], $orderInput);
    }

    public function after(Request $request, Response $response)
    {
        return $response;
    }

    private function reject(ConfigRepository $config, string $reason, string $orderInput)
    {
        $this->getLogger('EknivesWiderruf')->warning('EknivesWiderruf::Log.rejected', [
            'grund'          => $reason,
            'bestellnummer'  => substr($orderInput, 0, 40)
        ]);

        $message = trim((string)$config->get('EknivesWiderruf.errorMessage', ''));
        if ($message === '') {
            $message = self::DEFAULT_MESSAGE;
        }

        header('Content-Type: application/json; charset=utf-8', true, 422);
        echo json_encode([
            'error' => [
                'code'    => 422,
                'message' => $message
            ]
        ]);
        exit;
    }
}
