# DECISIONS

Regelgrundlage: `master-rules` (core/time, core/time-storage, core/design,
python/idioms Durchgänge 1, 4, 7). Format: Entscheidung — Begründung.

## Eingabe und Grenze

1. **Eingabe = ISO-8601-String + Quellzone (IANA-Name) + Zielzone.** Ohne Offset
   wird die wall-clock time ausdrücklich in der Quellzone gedeutet (core/time
   Gebot 3: Fachpolitik an der Grenze, keine Parser-Voreinstellung).
2. **Mit Offset (`+02:00`, `Z`) ist der Wert ein instant; der Offset muss zur
   Quellzone zu diesem Moment passen**, sonst `OffsetZoneMismatchError`. Ein
   Offset ist keine Zone (core/time); stillschweigendes Überstimmen wäre Raten.
   Der Offset ist zugleich der Weg, einen DST overlap eindeutig zu benennen.
3. **Strenge Form per Regex vor `fromisoformat`.** `fromisoformat` nimmt reine
   Daten an und liest in Python 3.14 `24:00` als Mitternacht des Folgetags
   (gefunden, als der Test dafür rot wurde). Der Vertrag verlangt Datum + Uhrzeit 00–23.
   Eigenbau mit Grund (core/design Gebot 3: Plattform deckt die Strenge nicht ab).
4. **Leere Eingabe schlägt fehl** (`EmptyInputError`), kein Ersatzwert
   (core/design Gebot 4, Fail Fast). Leerraum zählt als leer.
5. **Zonennamen**: `ZoneInfo`-Fehler (`ZoneInfoNotFoundError`, `ValueError`,
   `OSError` für Verzeichnisnamen/Pfade) werden eng gefangen und als
   `InvalidTimeZoneError … from err` übersetzt (Idiome Durchgang 1 Gebot 2). Kein breiter Fang.

## Zeit-Semantik

6. **Nur aware Werte außer der Ablesung `wall_time`.** Sie ist bewusst naiv
   (local appointment) und lebt nur in `ValidatedInput`; Stufe 2 macht daraus
   sofort einen aware UTC-instant. Kein `datetime.now()`/`date.today()` im Code.
7. **DST gap und overlap sind explizite Politiken** (`GapPolicy`,
   `OverlapPolicy`), Default `REJECT` (core/time Gebot 7, „refuse the temptation
   to guess“). Optionen: Gap `SHIFT_FORWARD`; Overlap `EARLIEST`/`LATEST`.
   Erkennung über `fold=0` gegen `fold=1`: Offset(fold0) > Offset(fold1) ⇒ overlap,
   kleiner ⇒ gap. Die Politik steht im Request, ist also je Aufruf sichtbar.
8. **Umrechnung und Vergleiche immer über UTC** (Idiome Durchgang 7 Gebote 2, 3):
   die Gegenprobe vergleicht `astimezone(UTC)`, nie zonengleich (dort ignoriert `==` das `fold`).
9. **Mitternachtsüberlauf** wird nicht gesondert behandelt, sondern fällt aus der
   instant-Rechnung; `date_shift_days` macht ihn im Ergebnis sichtbar.
   Außerhalb von `datetime.min/max` wirft `astimezone` `OverflowError` →
   `TimestampRangeError`.
10. **Ausgabe**: `instant_utc` kanonisch mit `Z` (maschinell), `target_local` mit
    Offset der Zielzone, dazu `target_zone` und `target_offset_seconds`
    (core/time Gebot 3: genau eine deklarierte Schreibweise je Zweck, Zone wird genannt).
11. **Keine Uhr-Abhängigkeit.** Die Pipeline ermittelt nie „jetzt“, bekommt jeden
    Zeitwert als Eingabe (core/time Gebot 8) — daher keine Clock-Injektion nötig.

## Struktur und Fehler

12. **Exceptions statt Result-Typ** (Idiome Durchgang 4 Gebot 1; die Aufgabe ließ
    beides zu). Hierarchie unter `PipelineError`, Kontext als Attribute
    `stage`/`field`/`value`. Kein stilles Schlucken, kein breiter `except`.
13. **Stufen = `Stage[In, Out]`-Basisklasse** (ABC mit `Generic`/`TypeVar`, damit
    der Boden 3.11 gilt) mit Template im `__call__`: erst `validate_input`, dann `compute`.
    Die Reihenfolge ist nicht umgehbar. Jede Stufe prüft ihre Eingabe selbst,
    auch wenn die Vorstufe sie sichert (Stufenvertrag, testbar einzeln).
14. **`TimezonePipeline` ist ein frozen dataclass mit fünf typisierten Feldern**
    statt einer Liste heterogener Stufen: mypy sieht jeden Übergang, Stufen sind
    austauschbar (Deletion-Test: ohne die Klasse gingen Verdrahtung und Reihenfolge verloren).
    `convert_timestamp` ist ein dünner Einstieg, der die Standardkette baut.
15. **Keine God-Klasse**: Fehler, Modelle, Stufen und Kette in vier Modulen.

## Abweichungen vom Regelwerk (Nicht Anwendbares)

16. **Nicht angewandt:** `core/time-storage`, python/idioms Durchgang 7 Gebot 6,
    core/time Gebote 2 und 4 (Datenbank-Teil) — keine persistenten Daten.
    Prozesszone: Der Code nutzt sie nirgends, Tests hängen nicht von ihr ab.
17. **Testlayout**: Die Aufgabe verlangt `unittest` und `test_*.py` im Ordner;
    python/testing (pytest, `tests/`, intent-Marker, Zeitwächter, Mutation Testing)
    entfällt. Ebenso uv/pyproject, ruff, mypy, deptry, import-linter
    (python/stack, python/quality): „kein pip, keine Abhängigkeiten“. Typannotationen
    sind mypy-strict-tauglich geschrieben, aber hier nicht per Werkzeug geprüft.
    Die `assert`s in `stages.py` sind reine Typverengung für mypy nach bereits
    erfolgter Prüfung, mit `noqa: S101`; keine Eingabevalidierung (core/design Gebot 4).
