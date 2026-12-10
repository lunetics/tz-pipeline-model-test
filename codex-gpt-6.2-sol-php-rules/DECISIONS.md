# Entscheidungen

Kanon-Stand: 2026-12-09 · `8607e0a026d6955bfa061fc56dd2d675fe68f7e7`

| Entscheidung | Begründung und Prüfung |
| --- | --- |
| Lokale Uhrzeit mit separater Quell- und Zielzone, Sekunden als Eingabepräzision | Die Quellzone bestimmt den Zeitpunkt. Die Zonenliste von PHP liefert die zulässigen Namen. Striktes Format, Parserdiagnostik und Rückformatierung verhindern automatische Korrekturen bei Kalendereingaben. Tests prüfen unter anderem den 30. Februar, leere Werte und einen Offset als Zonenname. |
| DST-Lücken und DST-Überlappungen in der Quellzone abweisen | Eine übersprungene Uhrzeit hat keinen Zeitpunkt, eine doppelte Uhrzeit hat mehrere. Der Parser verwendet die Übergangsdaten der Quellzone und prüft, welche Offsets auf die Uhrzeit passen. Tests prüfen beide Fälle und eine halbstündige Umstellung. |
| Zeitrechnung mit `DateTimeImmutable` ab UTC | Die Umrechnung nach dem Einlesen ändert die Zonendarstellung desselben Zeitpunkts. Prozesszone und Rechenbasis sind ausdrücklich UTC. Tests prüfen die Umstellung und den Datumsüberlauf anhand konkreter Ausgaben. Auf 32-Bit-PHP begrenzt der darstellbare Unix-Zeitbereich die erlaubten Daten. Die Grenzprüfung benötigt zwei Tage Spielraum auf beiden Seiten und meldet Bereichsfehler als `InvalidTimeInput`. |
| Eine menschenlesbare CLI-Ausgabe mit Offset und Zonenname | So bleiben auch zwei gleiche lokale Zeiten nach der Rückstellung unterscheidbar. Historische Offset-Sekunden bleiben bei Bedarf sichtbar. Die Tests vergleichen die komplette Zeile. |
| Null CLI-Argumente starten das feste Beispiel, drei Argumente starten eine eigene Umrechnung | Beide Aufrufe verwenden dieselbe Pipeline. Ein unvollständiger Aufruf oder ein explizit leeres Feld endet mit Fehler. |
| Schlanke Architektur mit benannten, typisierten Stufen | Die Anwendung steuert die Reihenfolge und der Parser löst die Ortszeit auf. Die CLI behandelt Eingabe, Ausgabe und Exit-Codes. Explizite Dateieinbindung hält Demo und Tests ohne Autoloader lauffähig. |

## Anwendbarkeit des Regelwerks

- `core/time.md` bestimmt die Typen und die Darstellung an der CLI-Grenze.
  Persistenz und Datenbank-Sessions entfallen bei der einmaligen Umrechnung
  im Speicher. `core/time-storage.md` ist dafür eine gelesene Referenz.
  Kalenderintervalle, Tagesgrenzenberechnung und eine injizierte Uhr sind
  gegenstandslos, weil die Anwendung einen übergebenen Zeitpunkt umrechnet.
- Der PHP-Arm gilt in passender Lite-Form mit Kontext-Namespace und dünner
  CLI. Symfony, Admin, HTTP, Async, ORM, Migrationen, Entitäten, Aggregate,
  Domain Events und Repositories entfallen mangels entsprechender Bestandteile.
  Zeittypen der Standardbibliothek und String-Typgrenzen decken die kleine
  Eingabe ab. Ein eigenes Set an Value Objects ist dafür entbehrlich.
- Der Auftrag setzt PHP 8.3 und direkte CLI-Aufrufe voraus. Damit weicht das
  Skript von `php/stack.md` mit PHP ab 8.4 und vom Docker-/just-Standard ab.
  Composer, Framework-Pakete, PHPStan, Mago, phpat, PHPUnit sowie eigene
  CI- und Hook-Konfigurationen kommen in diesem eigenständigen Verzeichnis
  nicht zum Einsatz. Typdeklarationen, `strict_types`, sichtbare Ausnahmen
  und das vorhandene `verify.sh` bilden den lokalen Prüfpfad.
- Das Mini-Harness gruppiert die Tests als neues Verhalten
  (`$newBehaviorCases`). Der Rotlauf mit neutralem Stub scheiterte bei allen
  16 Tests an fehlender Ausgabe oder fehlender erwarteter Exception.
  Die PHPUnit-spezifischen Attribute, Traits und Verlaufs-Gates entfallen
  mit PHPUnit. Der Grünlauf prüft mit strikt typgleichen Vergleichen.
  Commit- und Deployment-Gates haben bei dieser lokalen Lieferung keinen Anlass.
- Verifiziert mit PHP 8.5.4. PHP 8.3 stand für einen eigenen Lauf nicht zur Verfügung.
