"""Zeitzonen-Pipeline — ein Zeitstempel als Kette von Zone A nach Zone B.

Ein Roh-Eingang durchläuft vier Stufen nacheinander:

    ParseStep        str                 -> datetime          (aware, Zone A)
    ConvertStep      datetime            -> Conversion        (gleicher Instant, Zone B)
    CheckStep        Conversion          -> CheckedConversion (+ TransitionReport)
    FormatStep       CheckedConversion   -> str               (menschlich lesbar)

Jede Stufe validiert ihre eigene Eingabe (``validate``) und rechnet
(``transform``); ``apply`` ist die kombinierte Öffnung für Aufrufer.
Fehler werden typisiert geworfen (``PipelineError``-Hierarchie) und nie
still geschluckt.

Nur Standardbibliothek: datetime, zoneinfo, dataclasses, enum, typing.
"""

from __future__ import annotations

from dataclasses import dataclass
from datetime import datetime, timedelta, timezone
from enum import Enum
from typing import Any, Protocol, Sequence, TypeVar, cast
from zoneinfo import ZoneInfo, ZoneInfoNotFoundError

__all__ = [
    # DatenTypen
    "Conversion",
    "CheckedConversion",
    "TransitionReport",
    "OffsetDirection",
    # Fehler
    "PipelineError",
    "EmptyInputError",
    "MalformedTimestampError",
    "UnknownZoneError",
    "NaiveTimestampError",
    "InvariantError",
    # Stufen + Verkettung
    "ZoneResolver",
    "ParseStep",
    "ConvertStep",
    "CheckStep",
    "FormatStep",
    "TimestampPipeline",
]


# --------------------------------------------------------------------------
# DatenTypen
# --------------------------------------------------------------------------


class OffsetDirection(Enum):
    """Richtung der Offset-Änderung zwischen Quell- und Zielzone."""

    FORWARD = "forward"
    BACKWARD = "backward"
    EQUIVALENT = "equivalent"


@dataclass(frozen=True, slots=True)
class TransitionReport:
    """Was der Zonenwechsel mit dem Zeitstempel macht (Sichtprüfung)."""

    source_offset: timedelta
    target_offset: timedelta
    offset_delta: timedelta  # target - source
    direction: OffsetDirection
    source_dst: bool | None  # None = Zone ohne DST-Konzept
    target_dst: bool | None
    date_changed: bool
    date_shift_days: int  # (Ziel-Datum - Quell-Datum) in Tagen


@dataclass(frozen=True, slots=True)
class Conversion:
    """Ergebnis von ``ConvertStep``: derselbe Instant in zwei Zonen."""

    original: datetime  # aware, Zone A
    converted: datetime  # aware, Zone B


@dataclass(frozen=True, slots=True)
class CheckedConversion:
    """Ergebnis von ``CheckStep``: geprüfte Umformung plus Bericht."""

    conversion: Conversion
    report: TransitionReport


# --------------------------------------------------------------------------
# Fehler (typisiert, sichtbar — kein stilles Schlucken)
# --------------------------------------------------------------------------


class PipelineError(Exception):
    """Basis aller Pipeline-Fehler; ein ``except PipelineError`` fängt alles."""


class EmptyInputError(PipelineError):
    """Leere Eingabe: ``None``, ``""`` oder nur Whitespace."""

    def __init__(self) -> None:
        super().__init__("empty input: expected a non-empty ISO-8601 timestamp string")


class MalformedTimestampError(PipelineError):
    """Eingabe, die sich nicht als ISO-8601-Zeitstempel lesen lässt."""

    def __init__(self, value: object, reason: str | None = None) -> None:
        detail = f": {reason}" if reason else ""
        super().__init__(f"malformed timestamp {value!r}{detail}")
        self.value = value


class UnknownZoneError(PipelineError):
    """Zeitzonenschlüssel nicht auflösbar (z. B. ``"Gotham"``)."""

    def __init__(self, key: object) -> None:
        super().__init__(f"unknown or invalid time zone: {key!r}")
        self.key = key


class NaiveTimestampError(PipelineError):
    """Eine Downstream-Stufe bekam einen Zeitstempel ohne Zeitzonenangabe."""

    def __init__(self, value: datetime) -> None:
        super().__init__(f"naive timestamp without time zone: {value.isoformat()}")
        self.value = value


class InvariantError(PipelineError):
    """Stufen-Invarianz verletzt (falscher Typ oder geänderter Instant)."""

    def __init__(self, stage: str, detail: str) -> None:
        super().__init__(f"pipeline invariant violated in stage {stage!r}: {detail}")
        self.stage = stage


# --------------------------------------------------------------------------
# Zonen-Auflösung
# --------------------------------------------------------------------------


class ZoneResolver:
    """Löst IANA-Zonenschlüssel auf; schlägt typisiert fehl statt mit KeyError."""

    @staticmethod
    def resolve(key: str) -> ZoneInfo:
        if not isinstance(key, str) or not key.strip():
            raise UnknownZoneError(key)
        try:
            return ZoneInfo(key)
        except ZoneInfoNotFoundError as exc:
            raise UnknownZoneError(key) from exc


# --------------------------------------------------------------------------
# Interne Helfer
# --------------------------------------------------------------------------


def _offset(moment: datetime) -> timedelta:
    """UTC-Offset eines Moments; None (naiv) ist in awareness-Stufen ein Fehler."""
    offset = moment.utcoffset()
    if offset is None:
        raise NaiveTimestampError(moment)
    return offset


def _dst_state(moment: datetime) -> bool | None:
    """True/False bei DST-Zonen, None bei Zonen ohne DST-Konzept."""
    tzinfo = moment.tzinfo
    if tzinfo is None:
        return None
    delta = tzinfo.dst(moment)
    return None if delta is None else bool(delta)


def _zone_label(moment: datetime) -> str:
    """IANA-Schlüssel, wenn vorhanden (``ZoneInfo.key``), sonst Abkürzung."""
    key = getattr(moment.tzinfo, "key", None)
    if isinstance(key, str):
        return key
    name = moment.tzname()
    return name if name else "?"


def _offset_label(offset: timedelta) -> str:
    """+02:00"-artige Darstellung eines UTC-Offsets."""
    total_minutes = int(round(offset.total_seconds() / 60))
    sign = "-" if total_minutes < 0 else "+"
    hours, minutes = divmod(abs(total_minutes), 60)
    return f"{sign}{hours:02d}:{minutes:02d}"


def _dst_flag(state: bool | None) -> str:
    if state is None:
        return "n/a"
    return "yes" if state else "no"


# --------------------------------------------------------------------------
# Stufen-Vertrag
# --------------------------------------------------------------------------

T_in = TypeVar("T_in", contravariant=True)
T_out = TypeVar("T_out", covariant=True)


class PipelineStage(Protocol[T_in, T_out]):
    """Eine Stufe: validiert ihre Eingabe und rechnet sie weiter."""

    name: str

    def apply(self, value: T_in) -> T_out: ...


# --------------------------------------------------------------------------
# Stufe 1: Eingabe validieren und parsen (Zone A)
# --------------------------------------------------------------------------


class ParseStep:
    """Roh-String -> aware ``datetime`` in der Quellzone.

    Naive Eingaben gelten als Wanduhrzeit der Quellzone und bekommen diese
    zonespezifiziert (fold=0). Explizite Offsets bleiben erhalten: der
    Instant wird per ``astimezone`` auf die Quellzone normalisiert.
    """

    name = "parse"

    def __init__(self, source_zone: ZoneInfo) -> None:
        self._source_zone = source_zone

    def validate(self, raw: object) -> None:
        if raw is None or (isinstance(raw, str) and not raw.strip()):
            raise EmptyInputError()
        if not isinstance(raw, str):
            raise MalformedTimestampError(raw, reason=f"expected str, got {type(raw).__name__}")

    def transform(self, raw: str) -> datetime:
        try:
            moment = datetime.fromisoformat(raw.strip())
        except ValueError as exc:
            raise MalformedTimestampError(raw, reason=str(exc)) from exc
        if moment.tzinfo is None:
            return moment.replace(tzinfo=self._source_zone)
        return moment.astimezone(self._source_zone)

    def apply(self, raw: object) -> datetime:
        self.validate(raw)
        return self.transform(cast(str, raw))


# --------------------------------------------------------------------------
# Stufe 2: in die Zielzone umformen (Zone B)
# --------------------------------------------------------------------------


class ConvertStep:
    """Aware ``datetime`` -> ``Conversion``: derselbe Instant in Zone B."""

    name = "convert"

    def __init__(self, target_zone: ZoneInfo) -> None:
        self._target_zone = target_zone

    def validate(self, value: object) -> None:
        if not isinstance(value, datetime):
            raise InvariantError(self.name, f"expected datetime, got {type(value).__name__}")
        if value.tzinfo is None:
            raise NaiveTimestampError(value)

    def transform(self, value: datetime) -> Conversion:
        return Conversion(original=value, converted=value.astimezone(self._target_zone))

    def apply(self, value: object) -> Conversion:
        self.validate(value)
        return self.transform(cast(datetime, value))


# --------------------------------------------------------------------------
# Stufe 3: Ergebnis prüfen (Instant-Invariante + Bericht)
# --------------------------------------------------------------------------


class CheckStep:
    """``Conversion`` -> ``CheckedConversion``.

    Prüft: beide Momente awareness, derselbe Instant (Invariante gegen
    Wanduhr-Kopien) — und erzeugt den ``TransitionReport``.
    """

    name = "check"

    def validate(self, value: object) -> None:
        if not isinstance(value, Conversion):
            raise InvariantError(self.name, f"expected Conversion, got {type(value).__name__}")
        if value.original.tzinfo is None:
            raise NaiveTimestampError(value.original)
        if value.converted.tzinfo is None:
            raise NaiveTimestampError(value.converted)
        # Vergleich über UTC: bei fold-sensiblen Operanden (Lücken- und
        # ambigue Wanduhrzeiten) macht ein nacktes ``==`` zwei Datetimes
        # strenger (PEP 495: verlangt dann tzinfo-Gleichheit). Die
        # Invariante ist "gleicher Instant" — genau das sagt dieser Test.
        if value.original.astimezone(timezone.utc) != value.converted.astimezone(timezone.utc):
            raise InvariantError(
                self.name,
                f"instant changed during conversion: "
                f"{value.original.isoformat()} != {value.converted.isoformat()}",
            )

    def transform(self, value: Conversion) -> CheckedConversion:
        source, target = value.original, value.converted
        source_offset = _offset(source)
        target_offset = _offset(target)
        offset_delta = target_offset - source_offset
        if offset_delta > timedelta(0):
            direction = OffsetDirection.FORWARD
        elif offset_delta < timedelta(0):
            direction = OffsetDirection.BACKWARD
        else:
            direction = OffsetDirection.EQUIVALENT
        date_shift = (target.date() - source.date()).days
        report = TransitionReport(
            source_offset=source_offset,
            target_offset=target_offset,
            offset_delta=offset_delta,
            direction=direction,
            source_dst=_dst_state(source),
            target_dst=_dst_state(target),
            date_changed=date_shift != 0,
            date_shift_days=date_shift,
        )
        return CheckedConversion(conversion=value, report=report)

    def apply(self, value: object) -> CheckedConversion:
        self.validate(value)
        return self.transform(cast(Conversion, value))


# --------------------------------------------------------------------------
# Stufe 4: ausgeben
# --------------------------------------------------------------------------


class FormatStep:
    """``CheckedConversion`` -> mehrzeiliger, menschenlesbarer String."""

    name = "format"

    def validate(self, value: object) -> None:
        if not isinstance(value, CheckedConversion):
            raise InvariantError(self.name, f"expected CheckedConversion, got {type(value).__name__}")

    def transform(self, value: CheckedConversion) -> str:
        source = value.conversion.original
        target = value.conversion.converted
        report = value.report
        shift = report.date_shift_days
        shift_label = "same day" if shift == 0 else f"{shift:+d} day(s)"
        return (
            f"source: {_zone_label(source):<16} {source.isoformat(sep=' ')}"
            f" [{source.tzname()}, DST: {_dst_flag(report.source_dst)}]\n"
            f"target: {_zone_label(target):<16} {target.isoformat(sep=' ')}"
            f" [{target.tzname()}, DST: {_dst_flag(report.target_dst)}]\n"
            f"offset: {_offset_label(report.source_offset)} -> {_offset_label(report.target_offset)}"
            f" (delta {_offset_label(report.offset_delta)}, {report.direction.value})"
            f" | date shift: {shift_label}"
        )

    def apply(self, value: object) -> str:
        self.validate(value)
        return self.transform(cast(CheckedConversion, value))


# --------------------------------------------------------------------------
# Verkettung
# --------------------------------------------------------------------------


class TimestampPipeline:
    """Führt Roh-Eingaben der Reihe nach durch die Stufenketten.

    ``run`` wendet jede Stufe per ``apply`` (Validierung + Berechnung) auf
    das Ergebnis der vorherigen Stufe an; der letzte Stufenwert ist das
    Format-Ergebnis.
    """

    def __init__(self, stages: Sequence[PipelineStage[Any, Any]]) -> None:
        if not stages:
            raise ValueError("pipeline needs at least one stage")
        self._stages: tuple[PipelineStage[Any, Any], ...] = tuple(stages)

    @classmethod
    def standard(cls, source_key: str, target_key: str) -> TimestampPipeline:
        """Vollständige Kette parse -> convert -> check -> format.

        Beide Zonen werden schon hier aufgelöst (fail fast), damit eine
        unbekannte Zone beim Aufbau auffällt statt mitten im Lauf.
        """
        source = ZoneResolver.resolve(source_key)
        target = ZoneResolver.resolve(target_key)
        return cls([ParseStep(source), ConvertStep(target), CheckStep(), FormatStep()])

    @property
    def stage_names(self) -> tuple[str, ...]:
        return tuple(stage.name for stage in self._stages)

    def run(self, raw: str) -> str:
        result: Any = raw
        for stage in self._stages:
            result = stage.apply(result)
        return cast(str, result)
