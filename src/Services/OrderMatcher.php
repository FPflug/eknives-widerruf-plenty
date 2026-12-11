<?php

namespace EknivesWiderruf\Services;

use Plenty\Modules\Account\Contact\Contracts\ContactRepositoryContract;
use Plenty\Modules\Authorization\Services\AuthHelper;
use Plenty\Modules\Order\Contracts\OrderRepositoryContract;

/**
 * Sucht den Auftrag zur eingegebenen Bestellnummer und prüft,
 * ob Name oder E-Mail-Adresse dazu passen.
 *
 * Bestellnummer: Plenty-Auftragsnummer (z. B. 348973) oder externe
 * Auftragsnummer eines Marktplatzes (Auftragseigenschaft Typ 7,
 * z. B. Amazon 306-7783989-5111555, Kaufland MEP8Z3B).
 * Name: Es reicht, wenn ein Namensteil (ab 3 Zeichen, Groß/klein,
 * Umlaute und Akzente egal) in Name 1–3 einer Auftragsadresse vorkommt.
 * Marktplätze geben oft nur anonyme Mailadressen weiter, deshalb zählt
 * der Name gleichwertig zur E-Mail-Adresse.
 */
class OrderMatcher
{
    const PROPERTY_EXTERNAL_ORDER_ID = 7;
    const ADDRESS_OPTION_EMAIL       = 5;

    /**
     * @return array ['ok' => bool, 'reason' => string, 'orderId' => int]
     */
    public function check(string $orderInput, string $name, string $email): array
    {
        $candidates = $this->normalizeOrderInput($orderInput);
        if (!count($candidates)) {
            return ['ok' => false, 'reason' => 'Bestellnummer leer oder ungültig', 'orderId' => 0];
        }

        $orders = $this->findOrders($candidates);
        if (!count($orders)) {
            return ['ok' => false, 'reason' => 'Auftrag nicht gefunden', 'orderId' => 0];
        }

        $email     = $this->lower(trim($email));
        $nameParts = $this->nameTokens($name);

        foreach ($orders as $order) {
            $orderId = (int)$this->val($order, 'id');

            $mails = $this->orderEmails($order);
            if ($email !== '' && in_array($email, $mails, true)) {
                return ['ok' => true, 'reason' => 'E-Mail', 'orderId' => $orderId];
            }

            $orderNameParts = $this->orderNameTokens($order);
            foreach ($nameParts as $part) {
                if (in_array($part, $orderNameParts, true)) {
                    return ['ok' => true, 'reason' => 'Name', 'orderId' => $orderId];
                }
            }
        }

        return ['ok' => false, 'reason' => 'Name/E-Mail passen nicht zum Auftrag', 'orderId' => 0];
    }

    /**
     * "#348973", "Nr. 348973", " 306-7783989-5111555 " → saubere Kandidaten.
     */
    private function normalizeOrderInput(string $input): array
    {
        $input = trim($input);
        $input = preg_replace('/^(auftrag|bestellung|bestellnummer|auftragsnummer|order|nr\.?|no\.?)\s*[:#]?\s*/i', '', $input);
        $input = preg_replace('/[^A-Za-z0-9\-]/', '', (string)$input);
        $input = trim((string)$input, '-');

        if (strlen($input) < 3 || strlen($input) > 40) {
            return [];
        }

        $result = [$input];
        $upper  = strtoupper($input);
        if ($upper !== $input) {
            $result[] = $upper;
        }
        return $result;
    }

    private function findOrders(array $candidates): array
    {
        /** @var AuthHelper $authHelper */
        $authHelper = pluginApp(AuthHelper::class);
        /** @var OrderRepositoryContract $orderRepo */
        $orderRepo = pluginApp(OrderRepositoryContract::class);

        $found = [];

        foreach ($candidates as $candidate) {
            // 1. Plenty-Auftragsnummer
            if (preg_match('/^[0-9]{1,9}$/', $candidate)) {
                try {
                    $order = $authHelper->processUnguarded(function () use ($orderRepo, $candidate) {
                        return $orderRepo->findOrderById((int)$candidate, ['addresses', 'relations']);
                    });
                    if ($order !== null && (int)$this->val($order, 'id') === (int)$candidate) {
                        $found[(int)$candidate] = $this->toArr($order);
                    }
                } catch (\Throwable $e) {
                    // nicht gefunden
                }
            }

            // 2. Externe Auftragsnummer (Marktplatz)
            try {
                $page = $authHelper->processUnguarded(function () use ($orderRepo, $candidate) {
                    $orderRepo->setFilters(['externalOrderId' => $candidate]);
                    return $orderRepo->searchOrders(1, 10, ['addresses', 'relations']);
                });
                $orderRepo->setFilters([]);
                $entries = $page !== null ? $page->getResult() : [];
                foreach ($entries as $order) {
                    // Nur übernehmen, wenn die Eigenschaft wirklich passt
                    // (falls der Filter einmal nicht greift).
                    if ($this->hasExternalOrderId($order, $candidate)) {
                        $id = (int)$this->val($order, 'id');
                        $found[$id] = $this->toArr($this->loadFull($authHelper, $orderRepo, $order));
                    }
                }
            } catch (\Throwable $e) {
                // keine Treffer
            }
        }

        return array_values(array_filter($found));
    }

    private function loadFull(AuthHelper $authHelper, OrderRepositoryContract $orderRepo, $order)
    {
        $addresses = $this->val($order, 'addresses');
        if (!empty($addresses)) {
            return $order;
        }
        $id = (int)$this->val($order, 'id');
        try {
            return $authHelper->processUnguarded(function () use ($orderRepo, $id) {
                return $orderRepo->findOrderById($id, ['addresses', 'relations']);
            });
        } catch (\Throwable $e) {
            return $order;
        }
    }

    private function hasExternalOrderId($order, string $candidate): bool
    {
        $properties = $this->val($order, 'properties') ?? [];
        foreach ($properties as $property) {
            if ((int)$this->val($property, 'typeId') === self::PROPERTY_EXTERNAL_ORDER_ID
                && strcasecmp(trim((string)$this->val($property, 'value')), $candidate) === 0) {
                return true;
            }
        }
        return false;
    }

    private function orderEmails($order): array
    {
        $mails = [];
        $addresses = $this->val($order, 'addresses') ?? [];
        foreach ($addresses as $address) {
            $direct = $this->val($address, 'email');
            if (is_string($direct) && $direct !== '') {
                $mails[] = $this->lower(trim($direct));
            }
            $options = $this->val($address, 'options') ?? [];
            foreach ($options as $option) {
                if ((int)$this->val($option, 'typeId') === self::ADDRESS_OPTION_EMAIL) {
                    $mails[] = $this->lower(trim((string)$this->val($option, 'value')));
                }
            }
        }

        // E-Mail-Adresse des Kundenkontos
        $relations = $this->val($order, 'relations') ?? [];
        foreach ($relations as $relation) {
            if ($this->val($relation, 'referenceType') === 'contact' && (int)$this->val($relation, 'referenceId') > 0) {
                try {
                    $contactId = (int)$this->val($relation, 'referenceId');
                    /** @var AuthHelper $authHelper */
                    $authHelper = pluginApp(AuthHelper::class);
                    /** @var ContactRepositoryContract $contactRepo */
                    $contactRepo = pluginApp(ContactRepositoryContract::class);
                    $contact = $authHelper->processUnguarded(function () use ($contactRepo, $contactId) {
                        return $contactRepo->findContactById($contactId);
                    });
                    $mail = $contact !== null ? (string)$this->val($contact, 'email') : '';
                    if ($mail !== '') {
                        $mails[] = $this->lower(trim($mail));
                    }
                } catch (\Throwable $e) {
                    // Kontakt nicht lesbar
                }
            }
        }

        return array_values(array_unique(array_filter($mails)));
    }

    private function orderNameTokens($order): array
    {
        $tokens = [];
        $addresses = $this->val($order, 'addresses') ?? [];
        foreach ($addresses as $address) {
            foreach (['name1', 'name2', 'name3', 'name4'] as $field) {
                $tokens = array_merge($tokens, $this->nameTokens((string)$this->val($address, $field)));
            }
        }
        return array_values(array_unique($tokens));
    }

    private function nameTokens(string $name): array
    {
        $name = $this->fold($name);
        $parts = preg_split('/[^a-z0-9]+/', $name);
        $result = [];
        foreach ((array)$parts as $part) {
            if (strlen($part) >= 3) {
                $result[] = $part;
            }
        }
        return $result;
    }

    /**
     * Kleinschreibung, Umlaute/Akzente/ß vereinfachen: "Cospérec" → "cosperec", "Müller" → "muller" bzw. "mueller".
     */
    private function fold(string $text): string
    {
        $text = $this->lower($text);
        $map = [
            'ä' => 'a', 'ö' => 'o', 'ü' => 'u', 'ß' => 'ss',
            'à' => 'a', 'á' => 'a', 'â' => 'a', 'ã' => 'a', 'å' => 'a', 'æ' => 'ae',
            'ç' => 'c', 'č' => 'c', 'ć' => 'c',
            'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e', 'ě' => 'e',
            'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i',
            'ñ' => 'n', 'ń' => 'n', 'ň' => 'n',
            'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ø' => 'o', 'œ' => 'oe',
            'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ů' => 'u',
            'ý' => 'y', 'ÿ' => 'y', 'ž' => 'z', 'ź' => 'z', 'ż' => 'z',
            'š' => 's', 'ś' => 's', 'ř' => 'r', 'ł' => 'l', 'đ' => 'd', 'ğ' => 'g', 'ş' => 's', 'ı' => 'i'
        ];
        $text = str_replace(array_keys($map), array_values($map), $text);
        // "ae"/"oe"/"ue" ebenfalls auf a/o/u, damit Mueller = Müller
        $text = str_replace(['ae', 'oe', 'ue'], ['a', 'o', 'u'], $text);
        return $text;
    }

    private function lower(string $text): string
    {
        return function_exists('mb_strtolower') ? mb_strtolower($text, 'UTF-8') : strtolower($text);
    }

    /**
     * Liest ein Feld aus einem Modell oder Array.
     */
    private function val($source, string $key)
    {
        $source = $this->toArr($source);
        return $source[$key] ?? null;
    }

    /**
     * Plenty-Modelle in Arrays umwandeln (dynamische Eigenschaften sind im Plugin nicht erlaubt).
     */
    private function toArr($source): array
    {
        if (is_array($source)) {
            return $source;
        }
        if (is_object($source)) {
            $decoded = json_decode(json_encode($source), true);
            return is_array($decoded) ? $decoded : [];
        }
        return [];
    }
}
