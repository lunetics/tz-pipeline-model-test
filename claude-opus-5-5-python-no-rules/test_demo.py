"""Tests des Demo-/CLI-Einstiegspunkts."""

import io
import unittest
from contextlib import redirect_stderr

import demo


class DemoScenariosTest(unittest.TestCase):
    def test_scenario_mode_runs_all_scenarios_and_exits_zero(self) -> None:
        out = io.StringIO()
        self.assertEqual(demo.main([], out=out), 0)
        text = out.getvalue()
        for scenario in demo.SCENARIOS:
            with self.subTest(scenario.title):
                self.assertIn(scenario.title, text)

    def test_scenario_mode_shows_results_and_typed_errors(self) -> None:
        out = io.StringIO()
        demo.main([], out=out)
        text = out.getvalue()
        self.assertIn("2027-01-01T07:30:00+09:00", text)
        self.assertIn("NonexistentLocalTimeError in Stufe 'localize'", text)
        self.assertIn("InvalidTimezoneError in Stufe 'parse'", text)
        self.assertIn("EmptyInputError in Stufe 'parse'", text)


class DemoCliTest(unittest.TestCase):
    def test_single_conversion_succeeds(self) -> None:
        out, err = io.StringIO(), io.StringIO()
        code = demo.main(["2026-12-31T23:30", "Europe/Berlin", "Asia/Tokyo"], out=out, err=err)
        self.assertEqual(code, 0)
        self.assertIn("2027-01-01T07:30:00+09:00", out.getvalue())
        self.assertEqual(err.getvalue(), "")

    def test_policies_are_passed_to_pipeline(self) -> None:
        out = io.StringIO()
        code = demo.main(
            ["2026-10-25T02:30", "Europe/Berlin", "UTC", "--ambiguous", "later"], out=out
        )
        self.assertEqual(code, 0)
        self.assertIn("2026-10-25T01:30:00+00:00", out.getvalue())

    def test_pipeline_error_exits_one_on_stderr(self) -> None:
        out, err = io.StringIO(), io.StringIO()
        code = demo.main(["2026-07-15T14:00", "Europe/Berlin", "Nope/Zone"], out=out, err=err)
        self.assertEqual(code, 1)
        self.assertIn("InvalidTimezoneError", err.getvalue())
        self.assertEqual(out.getvalue(), "")

    def test_wrong_arguments_exit_two(self) -> None:
        with redirect_stderr(io.StringIO()), self.assertRaises(SystemExit) as caught:
            demo.main(["nur-ein-argument"])
        self.assertEqual(caught.exception.code, 2)


if __name__ == "__main__":
    unittest.main()
