# Decisions

| Decision | Rationale |
| --- | --- |
| Four functions form an explicit chain. Immutable dataclasses transport the intermediate results. | Each stage can be invoked and checked individually. The types make visible which data each stage needs. |
| The input has a fixed local date format with seconds, optional microsecond precision, and separate IANA zone names. Outer whitespace is removed. | The source zone name determines the mapping to UTC. The fixed format avoids interpretation-dependent date specifications and preserves the entered time resolution down to the microsecond. |
| The input stage tries both `fold` values and checks them by reverse conversion from UTC. With zero or two matching UTC instants it aborts with its own error type. | A time change can skip or repeat local times. The reverse conversion recognizes both without baking in transition data or typical jump sizes. |
| The conversion starts from a UTC instant. The check stage compares the reverse-computed UTC value and the local representation valid from UTC, including `fold`. | UTC distinguishes the two occurrences of a repeated target time. The additional check of the local representation also catches skipped target times that were assigned an offset. |
| The output contains the numeric UTC offset and the zone name. | The name states the requested target zone. The offset distinguishes the two occurrences of a repeated local time. |
| Every stage reports validation errors via subclasses of `PipelineError`. Exceedances of the representable date range are reported at the stage concerned. | Callers can react to specific errors or catch all pipeline errors together. |
| The conversion uses the system's IANA data via `zoneinfo`. The demo uses fixed examples and the tests run with `unittest`. | This lets the program and the tests work without additional Python packages. Custom inputs can be passed via the public Python function. |