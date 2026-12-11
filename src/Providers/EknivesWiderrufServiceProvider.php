<?php

namespace EknivesWiderruf\Providers;

use EknivesWiderruf\Middlewares\CancellationCheck;
use Plenty\Plugin\ServiceProvider;

/**
 * 1. Eigene geprüfte Route für das Widerrufsformular (das Formular wird per Script dorthin umgeleitet).
 * 2. Zusätzlich Prüfung von POST /rest/io/cancellation, falls Plenty die Middleware dort ausführt.
 */
class EknivesWiderrufServiceProvider extends ServiceProvider
{
    public function register()
    {
        $this->getApplication()->register(EknivesWiderrufRouteServiceProvider::class);
        $this->addGlobalMiddleware(CancellationCheck::class);
    }
}
