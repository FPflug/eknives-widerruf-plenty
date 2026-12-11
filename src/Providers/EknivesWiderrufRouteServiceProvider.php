<?php

namespace EknivesWiderruf\Providers;

use Plenty\Plugin\RouteServiceProvider;
use Plenty\Plugin\Routing\ApiRouter;
use Plenty\Plugin\Routing\Router;

/**
 * Eigene, geprüfte Adresse für das Widerrufsformular: POST /rest/eknives/cancellation
 */
class EknivesWiderrufRouteServiceProvider extends RouteServiceProvider
{
    public function map(Router $router, ApiRouter $api)
    {
        $api->version(
            ['v1'],
            ['namespace' => 'EknivesWiderruf\Controllers', 'middleware' => ['throttleFrontend:cancellation-form']],
            function (ApiRouter $api) {
                $api->post('eknives/cancellation', 'CancellationController@store');
            }
        );
    }
}
