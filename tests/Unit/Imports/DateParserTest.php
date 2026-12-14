<?php

use App\Imports\DateParser;
use App\Imports\LocaleDetector;

test('single dates are read in English, Romanian and Russian', function (string $input, ?string $expected) {
    expect(DateParser::parse($input))->toBe($expected);
})->with([
    ['Jan 2020', '2020-01'],
    ['September 2016', '2016-09'],
    ['ianuarie 2021', '2021-01'],
    ['iun. 2019', '2019-06'],
    ['янв. 2020', '2020-01'],
    ['сентября 2018', '2018-09'],
    ['03.2021', '2021-03'],
    ['3/2021', '2021-03'],
    ['2021-03-15', '2021-03'],
    ['15.03.2021', '2021-03'],
    ['2019', '2019-01'],
    ['Present', null],
    ['13.2020', null],
    ['hello', null],
]);

test('periods are found inside a line', function (string $line, string $start, string $end, bool $current) {
    $range = DateParser::findRange($line);

    expect($range)->not->toBeNull()
        ->and($range['start'])->toBe($start)
        ->and($range['end'])->toBe($end)
        ->and($range['current'])->toBe($current);
})->with([
    ['March 2021 - Present (5 years 10 months)', '2021-03', '', true],
    ['03.2022 – prezent', '2022-03', '', true],
    ['09.2018 – 02.2022', '2018-09', '2022-02', false],
    ['янв. 2020 – настоящее время', '2020-01', '', true],
    ['Developer, Acme | 2014 - 2018', '2014-01', '2018-01', false],
    ['din 2020', '2020-01', '', true],
]);

test('phone numbers are not mistaken for periods', function () {
    expect(DateParser::findRange('+373 69 555 444'))->toBeNull()
        ->and(DateParser::findRange('Tel: 0 22 123 456'))->toBeNull();
});

test('the CV language is detected', function () {
    expect(LocaleDetector::detect('Experiență profesională în dezvoltare și educație'))->toBe('ro')
        ->and(LocaleDetector::detect('Опыт работы и образование'))->toBe('ru')
        ->and(LocaleDetector::detect('Work experience and education with the team'))->toBe('en');
});
