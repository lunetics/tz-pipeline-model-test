from timezone_pipeline import Pipeline, PipelineError, RawRequest

CASES = [
    RawRequest("2024-06-15T12:00:00", "Europe/Berlin", "America/New_York"),
    RawRequest("2024-12-31T23:30:00", "America/New_York", "Asia/Tokyo"),
    RawRequest("2024-03-31T01:30:00", "Europe/Berlin", "UTC"),
    RawRequest("2024-03-31T02:30:00", "Europe/Berlin", "UTC"),  # DST-Lücke
    RawRequest("2024-10-27T02:30:00", "Europe/Berlin", "UTC"),  # mehrdeutig
    RawRequest("2024-06-15T12:00:00", "Mars/Olympus", "UTC"),
    RawRequest("", "UTC", "UTC"),
]

if __name__ == "__main__":
    pipeline = Pipeline()
    for case in CASES:
        try:
            print("OK    ", pipeline.run(case).text)
        except PipelineError as exc:
            print(f"FEHLER {type(exc).__name__}: {exc}")
