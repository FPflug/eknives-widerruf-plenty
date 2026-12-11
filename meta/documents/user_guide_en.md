# eKnives Widerrufsprüfung

Prüft beim Absenden des Widerrufsformulars (plentyShop LTS, „Vertrag widerrufen“), ob die Bestellnummer zu einem Auftrag gehört und ob Name oder E-Mail-Adresse dazu passen. Sonst wird der Widerruf nicht angenommen, und der Kunde sieht den Hinweis aus der Konfiguration (Alternative per E-Mail an info@eknives.de).

Abschalten: Plugin-Konfiguration › „Prüfung der Bestellnummer aktiv“ = Nein.
Protokoll: Daten › Log, Bereich „EknivesWiderruf“ (abgelehnt = Warnung, angenommen = Info).
