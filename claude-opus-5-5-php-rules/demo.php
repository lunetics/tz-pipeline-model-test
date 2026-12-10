<?php

declare(strict_types=1);

/*
 * Demo der Zeitzonen-Pipeline.
 *   php demo.php                                        – führt die Szenarien unten vor
 *   php demo.php "2026-03-29 02:30:00" Europe/Berlin America/New_York --gap=shift-forward
 *
 * Jedes Szenario läuft durch denselben Kommandozeilen-Adapter wie ein echter Aufruf und nennt den
 * erwarteten Exit-Code; weicht einer ab, endet die Demo mit Exit 1.
 */

require __DIR__ . '/bootstrap.php';

use App\TimeConversion\UserInterface\Cli\ConvertCommand;

$command = new ConvertCommand();
$arguments = array_values(array_slice($argv, offset: 1));

if ($arguments !== []) {
    $outcome = $command->run($arguments);
    fwrite(STDOUT, $outcome->stdout);
    fwrite(STDERR, $outcome->stderr);
    exit($outcome->exitCode);
}

$ok = ConvertCommand::EXIT_OK;
$failed = ConvertCommand::EXIT_CONVERSION_FAILED;
$usage = ConvertCommand::EXIT_USAGE;

$scenarios = [
    ['Normalfall: Sommerzeit hier wie dort', ['2026-07-15 14:00:00', 'Europe/Berlin', 'America/New_York'], $ok],
    [
        'Datumsüberlauf vorwärts über Mitternacht und Jahreswechsel',
        ['2026-12-31 23:30:00', 'Europe/Berlin', 'Asia/Tokyo'],
        $ok,
    ],
    ['Datumsüberlauf rückwärts auf den Vortag', ['2026-01-01 00:30:00', 'Europe/Berlin', 'America/Los_Angeles'], $ok],
    [
        'Zwei Kalendertage Abstand zwischen +14:00 und −11:00',
        ['2026-06-01 00:30:00', 'Pacific/Kiritimati', 'Pacific/Pago_Pago'],
        $ok,
    ],
    [
        'Verschiedene Umstellungstermine: New York schon Sommerzeit, Berlin noch nicht (5 statt 6 Stunden)',
        ['2026-03-20 12:00:00', 'America/New_York', 'Europe/Berlin'],
        $ok,
    ],
    [
        'DST gap (Frühjahr): 02:30 gibt es in Berlin nicht – abgewiesen',
        ['2026-03-29 02:30:00', 'Europe/Berlin', 'UTC'],
        $failed,
    ],
    [
        'DST gap mit ausdrücklicher Politik: vorwärts verschieben',
        ['2026-03-29 02:30:00', 'Europe/Berlin', 'UTC', '--gap=shift-forward'],
        $ok,
    ],
    [
        'DST overlap (Herbst): 02:30 gibt es in Berlin zweimal – abgewiesen',
        ['2026-10-25 02:30:00', 'Europe/Berlin', 'UTC'],
        $failed,
    ],
    [
        'DST overlap, frühere Instanz (noch Sommerzeit)',
        ['2026-10-25 02:30:00', 'Europe/Berlin', 'UTC', '--overlap=earlier'],
        $ok,
    ],
    [
        'DST overlap, spätere Instanz (schon Normalzeit)',
        ['2026-10-25 02:30:00', 'Europe/Berlin', 'UTC', '--overlap=later'],
        $ok,
    ],
    [
        'Tag ohne Mitternacht: Santiago stellt um 00:00 auf 01:00',
        ['2026-09-06 00:00:00', 'America/Santiago', 'UTC'],
        $failed,
    ],
    ['Ungültige Zeitzone', ['2026-07-15 14:00:00', 'Mars/Olympus', 'UTC'], $failed],
    ['Ein Offset ist keine Zone', ['2026-07-15 14:00:00', 'Europe/Berlin', '+02:00'], $failed],
    ['Leere Eingabe', ['', 'Europe/Berlin', 'UTC'], $failed],
    [
        'Zeitstempel mit Offset – die Zone steht im Zonen-Argument',
        ['2026-07-15T14:00:00+02:00', 'Europe/Berlin', 'UTC'],
        $failed,
    ],
    [
        'Ergebnis jenseits von Jahr 9999 – in Stufe 4 nicht darstellbar',
        ['9999-12-31 23:00:00', 'UTC', 'Asia/Tokyo'],
        $failed,
    ],
    ['Kommandozeile unvollständig', ['2026-07-15 14:00:00', 'Europe/Berlin'], $usage],
];

$unexpected = 0;
foreach ($scenarios as $index => [$title, $scenarioArguments, $expectedExit]) {
    $outcome = $command->run($scenarioArguments);
    $matches = $outcome->exitCode === $expectedExit;
    $unexpected += $matches ? 0 : 1;

    printf("── %d. %s\n", $index + 1, $title);
    printf("$ php demo.php %s\n", implode(' ', array_map(escapeshellarg(...), $scenarioArguments)));
    echo $outcome->stdout, $outcome->stderr;
    printf(
        "  → Exit %d%s\n\n",
        $outcome->exitCode,
        $matches ? ' (erwartet)' : sprintf(' – UNERWARTET, erwartet war %d', $expectedExit),
    );
}

printf("%d Szenarien, %d mit unerwartetem Ausgang.\n", count($scenarios), $unexpected);
exit($unexpected === 0 ? 0 : 1);
