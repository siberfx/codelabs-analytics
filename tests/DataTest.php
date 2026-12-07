<?php

use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Siberfx\CodelabStats\Data\DashboardSummary;
use Siberfx\CodelabStats\Data\Row;
use Siberfx\CodelabStats\Data\StatsReport;
use Siberfx\CodelabStats\Data\Website;
use Siberfx\CodelabStats\Data\WebsiteList;
use Siberfx\CodelabStats\Facades\CodelabStats;
use Siberfx\CodelabStats\Report;

beforeEach(fn () => Carbon::setTestNow('2026-09-24 12:00:00'));

it('builds a row from an API row', function () {
    $row = Row::fromArray(['value' => 'NL', 'count' => '8']);

    expect($row->value)->toBe('NL')
        ->and($row->count)->toBe(8)
        ->and($row->toArray())->toBe(['value' => 'NL', 'count' => 8])
        ->and(Row::fromArray([])->toArray())->toBe(['value' => '', 'count' => 0]);
});

it('returns a typed report', function () {
    Http::fake([API.'/*' => mockResponse('stats-pageview')]);

    $report = CodelabStats::report(Report::Pageview, '2026-09-01', '2026-09-02');

    expect($report)->toBeInstanceOf(StatsReport::class)
        ->and($report->rows)->toEqual([new Row('2026-09-01', 10), new Row('2026-09-02', 5)])
        ->and($report->total())->toBe(15)
        ->and($report)->toHaveCount(2)
        ->and($report->isEmpty())->toBeFalse()
        ->and($report->toArray())->toBe(mockBody('stats-pageview'))
        ->and(json_encode($report))->toBe(json_encode(mockBody('stats-pageview')))
        ->and(iterator_to_array($report))->toBe($report->rows);

    Http::assertSent(fn (Request $request) => $request['name'] === 'pageview');
});

it('handles an empty or malformed report', function () {
    expect(StatsReport::fromArray(mockBody('stats-empty'))->isEmpty())->toBeTrue()
        ->and(StatsReport::fromArray(['data' => 'nope'])->rows)->toBe([])
        ->and(StatsReport::fromArray(['data' => [['value' => 'a', 'count' => 1], 'junk']])->rows)->toHaveCount(1);
});

it('returns a typed dashboard', function () {
    Http::fake(fn (Request $request) => mockResponse(match ($request['name']) {
        'pageview', 'visitor', 'country' => 'stats-'.$request['name'],
        default => 'stats-empty',
    }));

    $dashboard = CodelabStats::dashboard('2026-09-01', '2026-09-02');

    expect($dashboard)->toBeInstanceOf(DashboardSummary::class)
        ->and($dashboard->pageviews)->toBe(15)
        ->and($dashboard->visitors)->toBe(3)
        ->and($dashboard->countries)->toEqual([new Row('NL', 8)])
        ->and($dashboard->pages)->toBe([])
        ->and($dashboard->toArray())->toBe(CodelabStats::summary('2026-09-01', '2026-09-02'));
});

it('returns a typed website list', function () {
    Http::fake([API.'/websites*' => mockResponse('websites')]);

    $list = CodelabStats::websiteList();

    expect($list)->toBeInstanceOf(WebsiteList::class)
        ->and($list)->toHaveCount(2)
        ->and($list->ids())->toBe([13, 14])
        ->and($list->find('14'))->toEqual(new Website(14, 'shop.example.com', '2026-09-20T09:12:00.000000Z'))
        ->and($list->find(99))->toBeNull()
        ->and($list->toArray())->toBe(mockBody('websites'))
        ->and($list->websites[0]->toArray())->toBe(mockBody('websites')['data'][0]);
});

it('keeps the array methods unchanged', function () {
    Http::fake([API.'/*' => mockResponse('stats-country')]);

    expect(CodelabStats::stats('country', '2026-09-01', '2026-09-02'))->toBe(mockBody('stats-country'));
});
