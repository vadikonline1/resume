<?php

use App\Jobs\AggregateResumeViews;
use App\Models\Resume;
use App\Models\ResumeView;
use App\Models\ResumeViewDaily;
use App\Models\User;
use App\Stats\ResumeStats;
use App\Stats\ViewAggregator;
use Illuminate\Console\Scheduling\Schedule;
use Livewire\Livewire;

function statsOwner(): array
{
    $user = User::factory()->create();
    $a = Resume::factory()->published()->for($user)->create(['title' => 'CV Alpha']);
    $b = Resume::factory()->published()->for($user)->create(['title' => 'CV Beta']);

    return [$user, $a, $b];
}

// ---- Agregare și retenție ----

test('the aggregator builds daily totals per CV, day and language', function () {
    [, $a, $b] = statsOwner();
    $yesterday = today()->subDay()->toDateString();

    ResumeView::factory()->for($a)->on($yesterday)->count(3)->create(['visitor_hash' => str_repeat('a', 64)]);
    ResumeView::factory()->for($a)->on($yesterday)->create();
    ResumeView::factory()->for($a)->on($yesterday)->pdf()->create();
    ResumeView::factory()->for($a)->on($yesterday)->create(['locale' => 'en']);
    ResumeView::factory()->for($b)->on($yesterday)->create();
    ResumeView::factory()->for($a)->create(); // azi: nu se agregă încă

    expect(app(ViewAggregator::class)->aggregate())->toBe(3);

    $ro = ResumeViewDaily::where('resume_id', $a->id)->where('locale', 'ro')->sole();
    expect($ro->day)->toBe($yesterday)
        ->and($ro->views)->toBe(4)
        ->and($ro->pdf_views)->toBe(1)
        ->and($ro->visitors)->toBe(3);
    expect(ResumeViewDaily::where('resume_id', $a->id)->where('locale', 'en')->sole()->views)->toBe(1)
        ->and(ResumeViewDaily::where('resume_id', $b->id)->sole()->views)->toBe(1);
});

test('aggregation is idempotent and picks up new days', function () {
    [, $a] = statsOwner();
    ResumeView::factory()->for($a)->on(today()->subDays(3)->toDateString())->count(2)->create();

    $aggregator = app(ViewAggregator::class);
    $aggregator->aggregate();
    $aggregator->aggregate();
    expect(ResumeViewDaily::count())->toBe(1)
        ->and((int) ResumeViewDaily::sum('views'))->toBe(2);

    ResumeView::factory()->for($a)->on(today()->subDay()->toDateString())->create();
    $aggregator->aggregate();

    expect(ResumeViewDaily::count())->toBe(2)
        ->and((int) ResumeViewDaily::sum('views'))->toBe(3);
});

test('old raw views are pruned after aggregation, daily totals stay', function () {
    [, $a] = statsOwner();
    config(['resumes.stats.raw_retention_days' => 30]);
    $old = today()->subDays(40)->toDateString();

    ResumeView::factory()->for($a)->on($old)->count(2)->create();
    ResumeView::factory()->for($a)->on(today()->subDays(5)->toDateString())->create();

    (new AggregateResumeViews)->handle(app(ViewAggregator::class));

    expect(ResumeView::count())->toBe(1)
        ->and(ResumeViewDaily::where('day', $old)->sole()->views)->toBe(2);

    // Rularea următoare nu șterge agregatul zilelor fără date brute.
    (new AggregateResumeViews)->handle(app(ViewAggregator::class));
    expect(ResumeViewDaily::where('day', $old)->sole()->views)->toBe(2);
});

test('the aggregation job is scheduled daily and the command works', function () {
    $events = collect(app(Schedule::class)->events())
        ->filter(fn ($event) => str_contains((string) $event->description, AggregateResumeViews::class) || $event->description === 'aggregate-resume-views');
    expect($events)->toHaveCount(1)
        ->and($events->first()->expression)->toBe('20 0 * * *');

    [, $a] = statsOwner();
    ResumeView::factory()->for($a)->on(today()->subDay()->toDateString())->create();

    $this->artisan('resume-views:aggregate')->assertSuccessful();
    expect(ResumeViewDaily::count())->toBe(1);
});

// ---- Interogările pentru dashboard ----

test('stats combine aggregated days with raw days without double counting', function () {
    [, $a] = statsOwner();
    ResumeView::factory()->for($a)->on(today()->subDays(2)->toDateString())->count(2)->create();
    app(ViewAggregator::class)->aggregate();
    ResumeView::factory()->for($a)->on(today()->subDay()->toDateString())->create();
    ResumeView::factory()->for($a)->count(3)->create(['viewed_at' => now(), 'viewed_on' => today()->toDateString()]);

    $stats = new ResumeStats([$a->id]);
    $daily = $stats->daily(7);

    expect($daily)->toHaveCount(7)
        ->and($daily[today()->subDays(2)->toDateString()]['views'])->toBe(2)
        ->and($daily[today()->subDay()->toDateString()]['views'])->toBe(1)
        ->and($daily[today()->toDateString()]['views'])->toBe(3)
        ->and($stats->totals(7)['views'])->toBe(6)
        ->and($stats->allTimeViews())->toBe(6)
        ->and($stats->viewsPerResume(7))->toEqual([$a->id => 6]);
});

test('sources and referrers are grouped and sorted', function () {
    [, $a] = statsOwner();
    ResumeView::factory()->for($a)->count(3)->create(['utm_source' => 'linkedin', 'utm_medium' => 'social']);
    ResumeView::factory()->for($a)->create(['utm_source' => 'firma.md', 'utm_medium' => 'email', 'referrer_host' => 'mail.google.com']);
    ResumeView::factory()->for($a)->create(['referrer_host' => 'mail.google.com']);
    ResumeView::factory()->for($a)->pdf()->create(['utm_source' => 'pdf-only']);

    $stats = new ResumeStats([$a->id]);

    expect($stats->sources(30)->pluck('views', 'source')->all())->toEqual(['linkedin' => 3, 'firma.md' => 1, '' => 1])
        ->and($stats->referrers(30)->all())->toEqual([['host' => 'mail.google.com', 'views' => 2, 'visitors' => 2]]);
});

test('the language filter narrows the stats', function () {
    [, $a] = statsOwner();
    ResumeView::factory()->for($a)->count(2)->create(['locale' => 'ro']);
    ResumeView::factory()->for($a)->create(['locale' => 'en']);

    expect((new ResumeStats([$a->id], 'en'))->totals(30)['views'])->toBe(1)
        ->and((new ResumeStats([$a->id]))->totals(30)['views'])->toBe(3);
});

// ---- Pagina de statistici ----

test('guests and companies cannot open the stats page', function () {
    $this->get(route('stats'))->assertRedirect(route('login'));

    $this->actingAs(User::factory()->company()->create())->get(route('stats'))->assertForbidden();
});

test('the stats page shows cards, chart, sources and referrers for own CVs only', function () {
    [$user, $a, $b] = statsOwner();
    $other = Resume::factory()->published()->create(['title' => 'Strangers CV']);

    ResumeView::factory()->for($a)->count(2)->create(['utm_source' => 'linkedin', 'referrer_host' => 'linkedin.com']);
    ResumeView::factory()->for($b)->create();
    ResumeView::factory()->for($a)->pdf()->create();
    ResumeView::factory()->for($other)->count(5)->create(['utm_source' => 'stranger-source']);

    $this->actingAs($user)->get(route('stats'))
        ->assertOk()
        ->assertSee('data-test="stats-value-views">3<', false)
        ->assertSee('data-test="stats-value-pdf">1<', false)
        ->assertSee('linkedin.com')
        ->assertSee('CV Alpha')
        ->assertDontSee('stranger-source')
        ->assertDontSee('Strangers CV');
});

test('the CV filter, range and language are validated against own CVs', function () {
    [$user, $a, $b] = statsOwner();
    $other = Resume::factory()->published()->create();
    ResumeView::factory()->for($a)->count(2)->create();
    ResumeView::factory()->for($b)->create();
    ResumeView::factory()->for($a)->create(['viewed_at' => now()->subDays(20), 'viewed_on' => today()->subDays(20)->toDateString()]);

    Livewire::actingAs($user)->test('pages::stats.index')
        ->assertSee('data-test="stats-value-views">4<', false)
        ->set('resumeId', $b->id)
        ->assertSee('data-test="stats-value-views">1<', false)
        ->set('resumeId', $other->id)
        ->assertSet('resumeId', 0)
        ->set('range', 7)
        ->assertSee('data-test="stats-value-views">3<', false)
        ->set('range', 5)
        ->assertSet('range', 30)
        ->set('locale', 'xx')
        ->assertSet('locale', '')
        ->set('locale', 'en')
        ->assertSee('data-test="stats-value-views">0<', false);

    Livewire::actingAs($user)->withQueryParams(['cv' => $other->id, 'range' => 999])
        ->test('pages::stats.index')
        ->assertSet('resumeId', 0)
        ->assertSet('range', 30);
});

test('the stats page has an empty state without CVs and without views', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->get(route('stats'))->assertOk()->assertSee('data-test="stats-no-resumes"', false);

    Resume::factory()->for($user)->create();
    $this->get(route('stats'))->assertOk()->assertSee('data-test="stats-chart-empty"', false);
});

test('the dashboard shows the 30 day totals with a link to the stats page', function () {
    [$user, $a] = statsOwner();
    ResumeView::factory()->for($a)->count(2)->create();

    $this->actingAs($user)->get(route('dashboard'))
        ->assertOk()
        ->assertSee('data-test="dashboard-stats-views">2<', false)
        ->assertSee(route('stats'));
});

test('the CV list links to the stats of each CV', function () {
    [$user, $a] = statsOwner();

    $this->actingAs($user)->get(route('resumes.index'))
        ->assertOk()
        ->assertSee(route('stats', ['cv' => $a->id]), false);
});
