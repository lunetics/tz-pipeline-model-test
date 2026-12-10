# Entscheidungen

Die Aufgabe war ohne Rückfragen umzusetzen. Hier steht jede nicht
offensichtliche Entscheidung mit Begründung und, wo sinnvoll, mit der
verworfenen Alternative.

---

## Architektur

### D1 – Stufe = Klasse mit `validate()` + `compute()`, verbunden durch `run()`

**Entscheidung:** Abstrakte Basisklasse `Stage[In, Out]` (`tzpipeline/stage.py`).
Jede Stufe implementiert genau `validate(data) -> None` und
`compute(data) -> Out`. Die konkrete Methode `run()` ruft beide in fester
Reihenfolge auf (Template Method).

**Begründung:** Die Aufgabe fordert pro Stufe „(a) Berechnung und (b)
Validierung ihrer Eingabe“. Zwei getrennte Methoden machen beides sichtbar und
einzeln testbar. `run()` stellt sicher, dass keine Stufe die Validierung
überspringen kann, und ist der einzige Ort, an dem Fehler mit dem Stufennamen
versehen werden.

**Verworfen:** Separate Validator-Klassen je Stufe (doppelt so viele Klassen
ohne Mehrwert, weil jeder Validator genau zu einer Stufe gehört) und reine
Funktionen (verlieren den Stufennamen und die Policy-Konfiguration).

### D2 – Eigener, unveränderlicher Datentyp zwischen je zwei Stufen

**Entscheidung:** `ConversionRequest → ParsedRequest → LocalizedTime →
ConvertedTime → VerifiedConversion → FormattedResult`, alle als
`@dataclass(frozen=True, slots=True)`.

**Begründung:** Jeder Typ beschreibt, was an dieser Stelle schon garantiert ist
(z. B. „Zonen aufgelöst“, „Zeitpunkt eindeutig“, „geprüft“). Eine Stufe lässt
sich nur dort einhängen, wo ihr Eingabetyp entsteht. Unveränderlichkeit
verhindert, dass eine Stufe Daten einer anderen nachträglich verändert.

**Verworfen:** Ein gemeinsames, wachsendes Kontext-Objekt bzw. Dict (bequem,
aber untypisiert, und jede Stufe sähe alles – ein Schritt zur God-Klasse).

### D3 – Typsichere Verkettung `Pipeline.start(a).then(b)…`

**Entscheidung:** `Pipeline[Source, Result]` ist unveränderlich. `then()`
akzeptiert nur `Stage[Result, Next]` und liefert eine neue
`Pipeline[Source, Next]`.

**Begründung:** Der Typchecker lehnt eine falsche Reihenfolge ab. Geprüft mit
`mypy --strict`: `Pipeline.start(ParseStage()).then(ConvertStage())` ergibt
*incompatible type "ConvertStage"; expected "Stage[ParsedRequest, …]"*.
Unveränderlichkeit macht Pipelines wiederverwendbar und gefahrlos teilbar.

**Hinweis:** Zur Laufzeit hält die Pipeline die Stufen als
`tuple[Stage[Any, Any], ...]`. Die Typsicherheit entsteht allein über die
Signaturen von `start`/`then`. Wer den Konstruktor direkt aufruft, verzichtet
auf sie.

### D4 – Fünf statt vier Stufen: „Eingabe validieren“ = `parse` + `localize`

**Entscheidung:** Die vorgegebene Kette *validieren → umformen → prüfen →
ausgeben* wird als `parse → localize → convert → verify → format` umgesetzt.

**Begründung:** „Eingabe validieren“ umfasst zwei grundverschiedene Aufgaben:
syntaktisch (ist das ein Datum, ist das eine Zone?) und fachlich (gibt es diese
Wanduhrzeit in dieser Zone überhaupt, ist sie eindeutig?). Die fachliche
Prüfung braucht konfigurierbare Policies und ist der komplexeste Teil des
Programms. In einer gemeinsamen Klasse hätte diese Stufe zwei Gründe, sich zu
ändern.

### D5 – Ausgabe-Stufe liefert Text, schreibt aber nicht selbst

**Entscheidung:** `FormatStage` erzeugt `FormattedResult(iso, display)`. Das
`print` übernimmt `demo.py`.

**Begründung:** Seiteneffekte am Ende der Kette würden Tests zwingen, stdout
umzuleiten, und die Pipeline an die Konsole binden. So bleibt jede Stufe eine
reine Funktion ihrer Eingabe (abgesehen vom Lesen der Zonendatenbank).

---

## Fehlerbehandlung

### D6 – Typisierte Exceptions statt Result-Typ

**Entscheidung:** Eine Hierarchie unter `PipelineError` (siehe README),
fail-fast beim ersten Fehler.

**Begründung:**
- Idiomatisch in Python. Die Standardbibliothek (inkl. `zoneinfo`) arbeitet
  ebenso, ein Result-Typ wäre ein Fremdkörper.
- Eine Exception lässt sich nicht versehentlich ignorieren. Ein `Result`, das
  der Aufrufer nicht auspackt, verschluckt den Fehler still – genau das
  verbietet die Aufgabe.
- Die Hierarchie erlaubt grobes (`except InputError`) wie feines
  (`except AmbiguousLocalTimeError`) Fangen. Die Fehler tragen strukturierte
  Attribute (`field_name`, `zone_key`, `offset_before` …), sodass niemand
  Meldungstexte parsen muss.

**Verworfen:** Alle Eingabefehler sammeln und gemeinsam melden. Die Stufen
bauen aufeinander auf (ohne gültige Zone keine DST-Prüfung). Sammeln ginge also
nur innerhalb von `parse` und würde zwei Fehlermodelle nebeneinander erzeugen.

### D7 – Stufenname wird in `Stage.run()` an den Fehler geschrieben

**Entscheidung:** `PipelineError.stage` ist anfangs `None`. `Stage.run()` setzt
es beim Durchlauf, sofern noch nicht gesetzt (die innerste Stufe gewinnt).
`str(error)` lautet dann `"[localize] …"`.

**Begründung:** Aufrufer sehen, *wo* in der Kette es scheiterte, ohne dass jede
`raise`-Stelle den Namen wiederholen muss.

**Verworfen:** Eine Wrapper-Exception `StageFailed(stage, cause)`. Sie würde
`except InvalidTimezoneError` beim Aufrufer brechen, weil der eigentliche Typ
nur noch in `__cause__` steckt.

### D8 – Nur fachliche Fehler werden behandelt, Programmierfehler laufen durch

**Entscheidung:** `Stage.run()` fängt ausschließlich `PipelineError`. Jede
andere Exception (z. B. ein `ZeroDivisionError` durch einen Bug) wird weder
verpackt noch umbenannt. Erwartbare Standard-Exceptions werden gezielt an der
Entstehungsstelle übersetzt: `OverflowError → DateOverflowError`,
`ZoneInfoNotFoundError/ValueError/OSError → InvalidTimezoneError`, jeweils mit
`raise … from error`, damit die Ursache erhalten bleibt.

**Begründung:** Kein stilles Schlucken, aber auch kein `except Exception`, das
Bugs als „fachlichen Fehler“ tarnt.

### D9 – Jede Stufe prüft echte Laufzeit-Invarianten (`StageContractError`)

**Entscheidung:** Die `validate()`-Methoden prüfen nur, was der Typchecker
nicht ausdrücken kann: naiv vs. zonenbehaftet, `ZoneInfo` vs. festes Offset,
konsistenter `day_shift`. Reine `isinstance`-Prüfungen auf die Datenklasse
selbst gibt es nicht.

**Begründung:** In der Standardkette sind diese Verträge immer erfüllt. Jede
Stufe ist aber einzeln nutzbar und testbar, und eine fremde Vorstufe könnte
etwa einen naiven `datetime` liefern. Die Prüfung sitzt in der Stufe und nicht
im `__post_init__` der Datenklassen, weil die Aufgabe ausdrücklich Validierung
*pro Stufe* fordert und die Datenträger dumm bleiben sollen.

---

## Fachliche Entscheidungen (Zeit)

### D10 – DST-Konflikte standardmäßig als Fehler, Auflösung nur per expliziter Policy

**Entscheidung:** `AmbiguousTimePolicy` (`RAISE`/`EARLIER`/`LATER`) und
`NonexistentTimePolicy` (`RAISE`/`SHIFT_FORWARD`), beide mit Standard `RAISE`.
Jede angewandte Policy wird im Ergebnis vermerkt (`LocalTimeResolution`) und
in der Anzeige als Hinweis ausgegeben.

**Begründung:** 02:30 am 29.03.2026 gibt es in Berlin nicht, 02:30 am
25.10.2026 gibt es zweimal. Still eine Variante zu wählen (wie
`datetime.replace(tzinfo=…)` es mit `fold=0` tut) wäre genau das stille
Schlucken, das die Aufgabe verbietet. Die Policies decken die üblichen
Wünsche ab. `EARLIER` + `SHIFT_FORWARD` entspricht dem Verhalten von RFC 5545
(iCalendar).

### D11 – `SHIFT_FORWARD` verschiebt um die Lückenlänge (02:30 → 03:30)

**Entscheidung:** Die Wanduhrzeit wird mit dem Offset *vor* der Umstellung
interpretiert und dann normalisiert.

**Begründung:** Abstände bleiben so erhalten („30 Minuten nach 02:00“ bleibt 30
Minuten nach dem Umstellungszeitpunkt). Das entspricht RFC 5545 und
`java.time.ZonedDateTime`. Es funktioniert auch bei ungewöhnlichen Lücken
(Lord Howe: 30 min, Samoa 2011: ein ganzer Tag) ohne Sonderfall.

**Verworfen:** Auf den Lückenanfang (03:00) runden. Das ließe mehrere
Eingaben auf denselben Zeitpunkt fallen und verlöre Information.

### D12 – Lücke und Doppelung werden über Offsets erkannt, nicht über DST-Flags

**Entscheidung:** Lücke = die Wanduhrzeit übersteht den Weg über UTC und zurück
nicht. Doppelung = `fold=0` und `fold=1` liefern verschiedene Offsets (PEP 495).

**Begründung:** Das erfasst jede Offset-Änderung, nicht nur Sommerzeit:
Zonenwechsel (Samoa 2011) und Irlands „negative Sommerzeit“ in tzdata. Beide
Fälle sind getestet.

### D13 – Expliziter UTC-Offset im Zeitstempel ist erlaubt, muss aber passen

**Entscheidung:** `2026-10-25T02:30+01:00` mit Zone `Europe/Berlin` ist gültig
und eindeutig (zweites 02:30). Passt der Offset nicht zur Zone (z. B. `+01:00`
im Juli), folgt `OffsetMismatchError`.

**Begründung:** ISO-Zeitstempel aus Logs/APIs tragen oft einen Offset. Er ist
der natürliche Weg, die doppelte Stunde ohne Policy aufzulösen. Einen
widersprüchlichen Offset still zu verwerfen oder still zu bevorzugen wäre
beides eine Annahme. Ein Offset kann eine Lückenzeit nicht „existent“ machen.
Auch das ist ein Widerspruch und wird so gemeldet.

### D14 – Reines Datum ohne Uhrzeit wird abgelehnt

**Entscheidung:** `"2026-03-29"` führt zu `InvalidTimestampError("Uhrzeit fehlt")`.

**Begründung:** `datetime.fromisoformat` ergänzt still 00:00. Bei einer
Zeitzonen-Umrechnung ist das fast nie gemeint und verschiebt das Datum.

### D15 – Eingabeformat ISO 8601 über `datetime.fromisoformat`

**Entscheidung:** Kein eigenes Format und keine Locale-Formate wie
`29.03.2026 14:00`.

**Begründung:** ISO 8601 ist eindeutig (keine Verwechslung von Tag und Monat)
und wird ab Python 3.11 von `fromisoformat` vollständig unterstützt
(inkl. `Z`, Basisformat `20260329T1430`, Bruchteilsekunden). Ein eigener
Parser wäre zusätzlicher Code ohne Gewinn.

### D16 – Zonennamen: exakte IANA-Schreibweise, abgeglichen mit `available_timezones()`

**Entscheidung:** Vor `ZoneInfo(name)` wird der Name exakt gegen die (einmalig
gecachte) Liste `zoneinfo.available_timezones()` geprüft. Umgebender
Leerraum wird in allen Feldern entfernt, Groß-/Kleinschreibung zählt.

**Begründung:** `ZoneInfo("europe/berlin")` scheitert unter Linux, lädt aber auf
macOS (Dateisystem ohne Groß-/Kleinschreibung). Ohne den Abgleich hinge das
Verhalten (und ein Test) vom Dateisystem ab. Nebenbei fallen Pfade wie
`../../etc/passwd` oder Dateien wie `zone.tab` heraus, bevor das Dateisystem
berührt wird. Der Scan kostet einmalig rund 20 ms.

**Bekannte Grenze:** Gültig ist, was die Zonendatenbank des Systems kennt.
Unter Debian/Ubuntu gehört dazu auch der Systemlink `localtime`. Er wird nicht
gesondert ausgeschlossen.

### D17 – Datumsüberlauf in zwei Bedeutungen

**Entscheidung:**
1. **Mitternacht/Datumswechsel** ist kein Fehler, sondern ein Ergebnis:
   `VerifiedConversion.day_shift` (−2 … +2) und in der Anzeige „+1 Tag“ bzw.
   „-2 Tage“.
2. **Bereichsüberlauf** (Ergebnis vor Jahr 1 oder nach 9999, z. B.
   9999-12-31 23:00 UTC → Kiritimati UTC+14) ist ein Fehler
   (`DateOverflowError`) statt eines nackten `OverflowError`.

**Begründung:** Der Pflicht-Testfall „Datumsüberlauf (Mitternacht)“ meint den
Datumswechsel. Der echte Bereichsüberlauf ist derselbe Mechanismus am Rand und
würde sonst als unbehandelter `OverflowError` enden. Der Bereich von ±2 Tagen
folgt zwingend aus den Offset-Grenzen (`|offset| < 24 h`). Eine eigene
Plausibilitätsprüfung dafür wäre unerreichbarer Code und wurde deshalb
weggelassen.

### D18 – Ergebnisprüfung (`verify`) rechnet unabhängig nach

**Entscheidung:** `VerifyStage` prüft (1) Zielzone = angeforderte Zone, (2)
derselbe Moment über ganzzahlige Mikrosekunden seit Epoche, (3) dass die
Ziel-Wanduhrzeit existiert und kanonisches `fold` trägt.

**Begründung:** Zu (2): `==` zwischen `datetime`-Werten mit *gleicher* `tzinfo`
vergleicht in Python nur Wanduhrzeiten und ignoriert `fold`. Die beiden
02:30-Zeitpunkte am 25.10. gelten dort als gleich (siehe Test). Die
Mikrosekunden-Rechnung nutzt nur `timedelta` und kann an den
Bereichsgrenzen nicht überlaufen. Die Stufe fängt damit Fehler einer fremden
oder fehlerhaften `convert`-Stufe ab. Das ist der Sinn von „Ergebnis prüfen“.

### D19 – Ausgabeformat

**Entscheidung:** Zwei Formen – `iso` (maschinenlesbar,
`2027-01-01T07:30:00+09:00`) und `display`
(`2027-01-01 07:30:00 JST (UTC+09:00) [Asia/Tokyo], +1 Tag`). Offsets mit
Sekundenanteil (historische LMT, z. B. `+00:53:28`) werden vollständig
ausgegeben.

**Begründung:** Abkürzungen wie `CST` sind mehrdeutig, deshalb stehen Offset und
IANA-Schlüssel immer daneben.

---

## Qualität, Tests, Umfeld

### D20 – Tests mit `unittest`, je Stufe eine Datei, Pflichtfälle zusätzlich End-to-End

**Entscheidung:** `test_<stufe>.py` testet jede Stufe isoliert mit von Hand
gebauten Eingaben. `test_pipeline.py` testet die Verkettungsmechanik mit
Hilfsstufen sowie die vier Pflichtfälle durch die komplette Kette. Testdaten
sind feste Daten aus 2026 (Vergangenheit, Regeln stehen fest) bzw. historische
Fälle.

**Begründung:** Isolierte Stufentests decken die Randfälle präzise ab.
End-to-End-Tests belegen, dass die Kette sie korrekt durchreicht. Feste
vergangene Daten halten die Tests deterministisch, auch wenn künftige
tzdata-Versionen Regeln für kommende Jahre ändern (etwa eine Abschaffung der
Sommerzeit in der EU). Der `OSError`-Zweig beim Laden einer Zone ist nicht
portabel herstellbar und wird per `unittest.mock` simuliert.

### D21 – Nur Standardbibliothek, Python ≥ 3.11

**Entscheidung:** Generics über `TypeVar`/`Generic` (nicht die
3.12-Syntax `class Stage[In, Out]`), dazu `typing.assert_never`
(Vollständigkeit der `match`-Zweige über die Policies) und `datetime.UTC`, beides ab 3.11.

**Begründung:** Vorgabe der Aufgabe. Statisch geprüft mit
`mypy --strict --python-version 3.11` und `ruff` (beides nur lokal als
Werkzeug, keine Projektabhängigkeit, keine Konfigurationsdatei im Ordner).

### D22 – Sprache

**Entscheidung:** Bezeichner auf Englisch, Kommentare, Docstrings,
Fehlermeldungen und Doku auf Deutsch.

**Begründung:** Englische Bezeichner entsprechen der Python-Konvention und der
Standardbibliothek. Die Aufgabe und ihr Publikum sind deutschsprachig.

### D23 – `demo.py` ist Demo und Mini-CLI zugleich

**Entscheidung:** Ohne Argumente laufen 15 kommentierte Szenarien (Exit 0, auch
wenn Szenarien absichtlich Fehler zeigen). Mit Argumenten wird ein
einzelner Zeitstempel umgerechnet (Exit 1 bei fachlichem Fehler).

**Begründung:** `verify.sh` ruft `python3 demo.py` ohne Argumente auf und
erwartet Exit 0. Die CLI macht die Pipeline ohne Python-Code ausprobierbar.
`main()` nimmt `argv`/`out`/`err` als Parameter und ist dadurch ohne
Prozessstart testbar.
