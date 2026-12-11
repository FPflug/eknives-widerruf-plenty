<?php

namespace EknivesWiderruf\Providers;

use EknivesWiderruf\Middlewares\CancellationCheck;
use Plenty\Plugin\ServiceProvider;

/**
 * Registriert die Prüfung für das Widerrufsformular (POST /rest/io/cancellation).
 */
class EknivesWiderrufServiceProvider extends ServiceProvider
{
    public function register()
    {
        $this->addGlobalMiddleware(CancellationCheck::class);
    }
}
