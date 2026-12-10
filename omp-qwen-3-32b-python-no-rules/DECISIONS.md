# DECISIONS — getroffene Entscheidungen (One-Shot, keine Rückfragen)

Jede Position: **Entscheidung + Begründung**.

1. **Ein Modul `tz_pipeline.py` statt Paket.**
   Der Umfang ist klein (acht kleine Klassen plus DatenTypen); ein Paket
   hätte Import-Zeremonie ohne Strukturgewinn gebracht. „Keine
   God-Klasse" ist auf Klassenebene erfüllt: je Stufe, Fehler und
   DatenTyp eine kleine, klar benannte Einheit.

2. **Jede Stufe = Klasse mit öffentlichem `validate()` + `transform()`;
   `apply()` = validate + transform.**
   Die Aufgabe verlangt pro Stufe (a) Berechnung und (b) Validierung der
   Eingabe. `apply` als kombinierter Einstieg macht jede Stufe für sich
   sicher und isoliert testbar; die Kette (`TimestampPipeline.run`) ruft
   nur der Reihe nach `apply` auf und enthält selbst keine Logik.

3. **Typisierte Exceptions statt Result-Typ.**
   Die Aufgabe erlaubt beides. Ein Result-Monad hätte bei nur
   Standardbibliothek je Stufe einen handgebauten Wrapper gebraucht, ohne
   Gewinn an Klarheit; Exceptions werden am Aufrufort sichtbar, und die
   Basisklasse `PipelineError` erlaubt einheitliches Fangen. Die Fehler
   tragen den offender-Wert mit (`.value`, `.key`, `.stage`).

4. **Zonen werden bei Pipeline-Aufbau aufgelöst (fail fast).**
   `TimestampPipeline.standard(...)` löst beide Schlüssel über
   `ZoneResolver` auf; eine unbekannte Zone fällt beim Aufbau auf, nicht
   mitten im Lauf. `ZoneResolver` übersetzt `ZoneInfoNotFoundError` in
   `UnknownZoneError`.

5. **Naive Eingaben = Wanduhrzeit der Quellzone; explizite Offsets gehen
   vor.**
   Ein Zeitstempel mit Offset behält seinen Instant und wird per
   `astimezone` auf die Quellzone normalisiert; naive Zeitstempel
   bekommen die Quellzone angehaftet. Begründung: beide Lesarten sind
   gängig; der Instant bleibt in beiden Fällen erhalten, und die
   Normalisierung ist im Ergebnis sichtbar.

6. **fold=0 für ambigue und nicht existierende Wanduhrzeiten
   (deterministischer Vertrag).**
   Lücke (z. B. Berlin 2026-03-29 02:30, existiert nicht) → Offset vor
   dem Übergang (+01:00). Ambig (z. B. 2026-10-25 02:30, doppelt) →
   erste (Sommerzeit-) Vorkommnis. Begründung: vorhersehbarer Default für
   die Pipeline; wer fold=1 will, baut den `datetime` direkt. Deklariert
   und durch Tests gedeckt.

7. **CheckStep erzwingt die „gleicher Instant"-Invariante — Vergleich über
   UTC, nicht über nacktes `==`.**
   Bei fold-sensiblen Operanden (Lücken- und ambigue Wanduhrzeiten) ist
   `==` zwischen zwei aware Datetimes strenger (PEP 495: verlangt dann
   tzinfo-Gleichheit) und hätte Lücke-Zeiten zu Unrecht abgelehnt —
   gefunden über den Demo-Lauf, fixiert durch Regressionstest. Die
   Invariante verhindert den Klassiker „Wanduhr über Zonen kopieren".

8. **`TransitionReport` mit `OffsetDirection`-Enum.**
   Die Richtung (forward / backward / equivalent) ist dreiwertig; das
   Enum macht sie im Typsystem sichtbar. `date_shift_days` macht den
   Mitternacht-Überlauf messbar (`date_changed` leitet sich daraus ab).
   `source_dst`/`target_dst` sind `bool | None`, weil Zonen ohne
   DST-Konzept (z. B. Asia/Tokyo, UTC) aus `tzinfo.dst()` `None`
   zurückgeben.

9. **Zonen-Labels über `tzinfo.key`, Fallback `tzname()`.**
   IANA-Schlüssel sind eindeutig („Europe/Berlin"); Fix-Offset-Zonen
   haben keinen Key → Abkürzung als Fallback.

10. **Frozen- + slots-Dataclasses für Pipeline-Werte** (`Conversion`,
    `CheckedConversion`, `TransitionReport`).
    Stufen mutieren nichts, Werte sind billig und klar typisiert.

11. **Python ≥ 3.11-Baseline:** `from __future__ import annotations`,
    PEP-604-Vereinigungen (`bool | None`), `Protocol` mit
    contravarianten/kovarianten TypeVars für die Stufen-Typisierung.
    (Ausgeführt und getestet unter Python 3.14.)

12. **Tests als eine Suite `test_tz_pipeline.py`** mit einem `TestCase`
    je Belang (Resolver, je Stufe, DST, Mitternacht, Kette,
    DatenTypen). Begründung: `unittest discover` findet sie per
    Namensschema; die Belang-Klassen halten die Suite navigierbar, ohne
    Paketstruktur.
