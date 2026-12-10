"""Ausführbares Beispiel für die Zeitzonen-Pipeline."""

from timezone_pipeline import PipelineError, Request, convert


def main() -> None:
    request = Request("2024-03-31T01:30:00", "Europe/Berlin", "America/New_York")
    try:
        print(convert(request))
    except PipelineError as exc:
        raise SystemExit(f"Pipeline-Fehler: {exc}") from exc


if __name__ == "__main__":
    main()
