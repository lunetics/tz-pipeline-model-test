<?php

declare(strict_types=1);

use TzPipeline\Tests\Harness\Assert;
use TzPipeline\Tests\Harness\TestSuite;
use TzPipeline\Time\LocalDateTimeParser;
use TzPipeline\Time\LocalTimeResolver;

return static function (TestSuite $suite): void {
    $parser = new LocalDateTimeParser();
    $resolver = new LocalTimeResolver();
    /** @return list<string> candidates as ISO-8601 with offset */
    $resolve = static fn (string $local, string $zone): array => array_map(
        static fn (DateTimeImmutable $candidate): string => $candidate->format(DATE_ATOM),
        $resolver->resolve($parser->parse($local), new DateTimeZone($zone)),
    );

    $suite->add('Resolver: gewöhnliche Ortszeit ist eindeutig', static function () use ($resolve): void {
        Assert::same(['2024-07-01T12:00:00+02:00'], $resolve('2024-07-01T12:00', 'Europe/Berlin'));
    });

    $suite->add('Resolver: DST-Lücke Europe/Berlin (02:30 am 31.03.2024) hat keinen Treffer', static function () use ($resolve): void {
        Assert::same([], $resolve('2024-03-31T02:30', 'Europe/Berlin'));
    });

    $suite->add('Resolver: DST-Lücke – Grenzen 01:59:59 und 03:00:00 sind eindeutig', static function () use ($resolve): void {
        Assert::same(['2024-03-31T01:59:59+01:00'], $resolve('2024-03-31T01:59:59', 'Europe/Berlin'));
        Assert::same(['2024-03-31T03:00:00+02:00'], $resolve('2024-03-31T03:00:00', 'Europe/Berlin'));
    });

    $suite->add('Resolver: DST-Rückstellung Europe/Berlin liefert zwei Kandidaten, früherer zuerst', static function () use ($resolve): void {
        Assert::same(
            ['2024-10-27T02:30:00+02:00', '2024-10-27T02:30:00+01:00'],
            $resolve('2024-10-27T02:30', 'Europe/Berlin'),
        );
    });

    $suite->add('Resolver: DST-Rückstellung – 02:00:00 mehrdeutig, 03:00:00 eindeutig', static function () use ($resolve): void {
        Assert::same(2, count($resolve('2024-10-27T02:00:00', 'Europe/Berlin')));
        Assert::same(2, count($resolve('2024-10-27T02:59:59', 'Europe/Berlin')));
        Assert::same(['2024-10-27T03:00:00+01:00'], $resolve('2024-10-27T03:00:00', 'Europe/Berlin'));
    });

    $suite->add('Resolver: DST-Lücke America/New_York und Südhalbkugel (Australia/Sydney)', static function () use ($resolve): void {
        Assert::same([], $resolve('2024-03-10T02:30', 'America/New_York'));
        Assert::same([], $resolve('2024-10-06T02:30', 'Australia/Sydney'));
    });

    $suite->add('Resolver: DST mit 30-Minuten-Umstellung (Australia/Lord_Howe)', static function () use ($resolve): void {
        Assert::same([], $resolve('2024-10-06T02:15', 'Australia/Lord_Howe'));
        Assert::same(
            ['2024-04-07T01:45:00+11:00', '2024-04-07T01:45:00+10:30'],
            $resolve('2024-04-07T01:45', 'Australia/Lord_Howe'),
        );
    });

    $suite->add('Resolver: kompletter Tag übersprungen (Pacific/Apia, 30.12.2011)', static function () use ($resolve): void {
        Assert::same(['2011-12-29T23:59:59-10:00'], $resolve('2011-12-29T23:59:59', 'Pacific/Apia'));
        Assert::same([], $resolve('2011-12-30T12:00', 'Pacific/Apia'));
        Assert::same(['2011-12-31T00:00:00+14:00'], $resolve('2011-12-31T00:00', 'Pacific/Apia'));
    });
};
