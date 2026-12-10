# Entscheidungen

| Entscheidung | Begründung |
|---|---|
| Vier Klassen mit je einer statischen `run`-Methode, explizit in `convert_timestamp` verkettet | Jeder Schritt prüft und verarbeitet einen eigenen Eingabevertrag. Die feste Folge bleibt direkt lesbar und die Stufen lassen sich einzeln testen. Eingabe und Zwischenergebnisse laufen über unveränderliche Dataclasses. Der konsumierende Schritt prüft die für ihn relevanten Invarianten. |
| Ortszeit und IANA-Zonen als getrennte Parameter | So ist eindeutig, welche Zonenregeln bei der Interpretation gelten. `datetime.fromisoformat` dekodiert die Zeit einmal. Das Eingabeformat begrenzt die Genauigkeit auf Mikrosekunden, damit überschüssige Stellen nicht still abgeschnitten werden. |
| DST-Lücken und mehrdeutige Quellzeiten mit getrennten Exceptions abweisen | Bei einer Lücke passt keiner der beiden `fold`-Kandidaten nach der Rückumrechnung zur Eingabe, bei einem Überlapp passen zwei verschiedene UTC-Zeitpunkte. Ohne Auswahl durch den Aufrufer wäre die Zuordnung willkürlich. In der Zielzone ist der Zeitpunkt bereits eindeutig und der ausgegebene Offset macht beide Vorkommen unterscheidbar. |
| UTC als Darstellung des Zeitpunkts und als Vergleichsbasis | Die Prüfung erkennt eine veränderte Zeit auch dann, wenn die lokale Anzeige bei der Rückstellung gleich aussieht. Die Zielzone bleibt als separates `ZoneInfo`-Feld verfügbar. |
| Lesbare Ausgabe mit Offset und IANA-Name | Technische Aufruf- und Anzeigegrenze haben unterschiedliche Aufgaben. Der Text ist für Menschen bestimmt und zeigt die tatsächlich angefragte Zielzone. |
| Exceptions mit Feld und Wert sowie Exit-Code 2 für Vertragsfehler | Aufrufer können die Fehlerursache ohne Auswertung des Meldungstexts unterscheiden. Beim Übersetzen von Bibliotheksfehlern bleibt die Ursache per Exception Chaining erhalten. |
| Aufruf ohne Argumente ist der Demo-Modus | Der geforderte Demo-Befehl ist reproduzierbar. Sobald eigene Argumente übergeben werden, sind alle drei Werte Pflicht. Demo und eigener Aufruf verwenden dieselbe Pipeline. |

## Anwendung des Regelkanons

Grundlage ist `~/Projekte/master-rules/RULES.md`, Kanon-Stand 2026-12-09.

| Regelbereich | Anwendung und Abweichung |
|---|---|
| `core/design.md`, `python/idioms.md` | `datetime` und `zoneinfo` übernehmen Parsing und Zonenarithmetik. Die Eingangsgrenze ergänzt die fachlichen Prüfungen in Standard-Python. Pydantic für Ein- und Ausgabe entfällt wegen der Standardbibliotheksvorgabe. Guard Clauses, präzise Exceptions und unveränderliche Übergabedaten gelten. |
| `core/time.md`, `python/idioms.md` Durchgang 7 | Die Ortszeit ohne Offset existiert nur an der Eingangsgrenze. Intern sind alle weitergegebenen `datetime`-Werte zonenbewusst. Die Anwendung setzt die Prozesszone nicht auf UTC, da sie die Zonen in jeder Umrechnung ausdrücklich übergibt und als importierbares Modul in anderen Prozessen laufen kann. Die Suite lässt sich auch mit `TZ=Pacific/Honolulu` starten. Regeln für „jetzt“, Intervalle, Dauer und Kalenderschritte greifen mangels solcher Operationen nicht. |
| `core/time-storage.md`, `core/time.md` Gebote 2 und 4 | Das Programm arbeitet im Speicher. Datenbanktypen, UTC für Datenbanksitzungen, Migrationen und Persistenztests entfallen. |
| `python/stack.md`, `python/quality.md` | Python 3.11, flache Dateien und direkte Python-Aufrufe folgen der Aufgabenstellung. Ein Paketbuild mit Hatchling, uv, Lockfile, Bibliothekspins, Dependency- und Import-Gates entfallen beim eigenständigen Skript. Signaturen sind vollständig annotiert. Externe Entwicklungswerkzeuge sind keine Projektvoraussetzung. |
| `core/testing.md`, `python/testing.md` | `unittest` ist vorgegeben. Testabsichten stehen in den Methodendocstrings. Die Suite prüft fachliche Sollwerte und den jeweiligen Abweisungsgrund. pytest-Plugins, History-Gates, Test-Commits, Slow-Suite und das optionale Mutationsprofil entfallen beim lokalen One-Shot-Artefakt. |
| `core/process.md` | `verify.sh` dient als vorhandener lokaler Prüfpfad für Syntax, Demo und Tests. Die vorgegebenen Direktaufrufe und der isolierte Ordner ersetzen hier Container, `just`, Git-Hooks und CI. Deployment, Secrets, persistente Schreibvorgänge und Web-UI gehören nicht zum Programm. |

Die verfügbaren Werkzeuge Ruff und mypy strict wurden zusätzlich mit Zielversion
3.11 ausgeführt. Die Prüflänge von 88 Zeichen entspricht der Voreinstellung des
Formatierers. Die lokale Ruff-Prüfung lässt `T201` in `demo.py` für die
angeforderte stdout-Ausgabe und `PT` in den Tests für die vorgegebenen
`unittest`-Assertions aus. Die CLI-Tests rufen mit festen Argumentlisten
den aktuellen Python-Interpreter direkt auf. Für diese Aufrufe ist `S603`
im Testmodul ausgenommen.
