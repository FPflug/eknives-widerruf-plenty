<?php

namespace EknivesWiderruf\Controllers;

use EknivesWiderruf\Services\OrderMatcher;
use IO\Helper\Utils;
use Plenty\Modules\Webshop\Storefront\Contracts\CancellationRepositoryContract;
use Plenty\Plugin\ConfigRepository;
use Plenty\Plugin\Controller;
use Plenty\Plugin\Http\Request;
use Plenty\Plugin\Http\Response;
use Plenty\Plugin\Log\Loggable;

/**
 * Nimmt den Widerruf aus dem Formular entgegen, prüft Bestellnummer + Name/E-Mail
 * und reicht ihn nur dann an Plenty weiter (gleicher Aufruf wie IO\Api\Resources\CancellationResource).
 */
class CancellationController extends Controller
{
    use Loggable;

    const DEFAULT_MESSAGE = 'Zu dieser Bestellnummer passen Ihr Name bzw. Ihre E-Mail-Adresse nicht. Bitte prüfen Sie Ihre Angaben. Alternativ können Sie Ihren Widerruf jederzeit formlos per E-Mail an info@eknives.de senden.';

    public function store(Request $request, Response $response, ConfigRepository $config, CancellationRepositoryContract $cancellationRepository)
    {
        $data = $request->get('data');
        if (!is_array($data)) {
            return $this->reject($response, $config, 'keine Formulardaten', '');
        }

        // Bot-Falle: still "ok" antworten, nichts senden (wie Plenty selbst)
        $honeypot = $data['username']['value'] ?? '';
        if (is_string($honeypot) && strlen($honeypot)) {
            return $response->json(['events' => [], 'data' => true], 200);
        }

        $orderInput = (string)($data['order']['value'] ?? '');

        if ((string)$config->get('EknivesWiderruf.active', '1') !== '0') {
            /** @var OrderMatcher $matcher */
            $matcher = pluginApp(OrderMatcher::class);
            $result  = $matcher->check(
                $orderInput,
                (string)($data['name']['value'] ?? ''),
                (string)($data['email']['value'] ?? '')
            );
            if (!$result['ok']) {
                return $this->reject($response, $config, $result['reason'], $orderInput);
            }
            $this->getLogger('EknivesWiderruf')->info('EknivesWiderruf::Log.accepted', [
                'orderId' => $result['orderId'],
                'match'   => $result['reason']
            ]);
        }

        try {
            $requestData = $request->all();
            $requestData['lang'] = Utils::getLang();
            $cancellationRepository->submitCancellationRequest($requestData);
            return $response->json(['events' => [], 'data' => true], 200);
        } catch (\Exception $exception) {
            $code = $exception->getCode() ?: 500;
            return $response->json(['events' => [], 'data' => false], $code);
        }
    }

    private function reject(Response $response, ConfigRepository $config, string $reason, string $orderInput)
    {
        $this->getLogger('EknivesWiderruf')->warning('EknivesWiderruf::Log.rejected', [
            'grund'         => $reason,
            'bestellnummer' => substr($orderInput, 0, 40)
        ]);

        $message = trim((string)$config->get('EknivesWiderruf.errorMessage', ''));
        if ($message === '') {
            $message = self::DEFAULT_MESSAGE;
        }

        return $response->json(['error' => ['code' => 422, 'message' => $message]], 422);
    }
}
