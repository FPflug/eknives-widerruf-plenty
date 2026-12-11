<?php

namespace EknivesWiderruf\Containers;

use Plenty\Plugin\Templates\Twig;

/**
 * Leitet das Widerrufsformular des Shops auf die geprüfte Adresse /rest/eknives/cancellation um.
 * Container: "Script loader: After scripts loaded" (Ceres::Script.AfterScriptsLoaded).
 */
class WiderrufScript
{
    public function call(Twig $twig): string
    {
        return $twig->render('EknivesWiderruf::WiderrufScript');
    }
}
