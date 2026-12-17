<?php

use App\Enums\JobStatus;
use App\Enums\PostCategory;
use App\Enums\TelegramPostStatus;
use App\Models\Company;
use App\Models\JobPost;
use App\Models\Resume;
use App\Models\TelegramPost;
use App\Models\TelegramTopic;
use App\Models\User;
use App\Services\TelegramPublisher;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

// Telegram nu se atinge niciodată în teste: toate cererile către API sunt înregistrate de Http::fake.

beforeEach(function () {
    config([
        'services.telegram.bot_token' => 'test-token',
        'services.telegram.bot_username' => 'resume_test_bot',
        'services.telegram.chat_id' => '-1001234567890',
    ]);

    telegramReplies(['ok' => true, 'result' => ['message_id' => 77]]);
});

/**
 * @param  array<string, mixed>  $body
 */
function telegramReplies(array $body, int $status = 200): void
{
    // Un Http::fake nou ține loc pe cel vechi (altfel primul răspuns înregistrat câștigă).
    Http::swap(new Factory);
    Http::fake(['api.telegram.org/*' => Http::response($body, $status)]);
}

/**
 * Creează un anunț fără să fie trimis în Telegram (publicarea se apelează apoi manual).
 */
function jobWithoutTelegram(array $attributes = []): JobPost
{
    config(['services.telegram.chat_id' => null]);
    $job = JobPost::factory()->create($attributes);
    config(['services.telegram.chat_id' => '-1001234567890']);

    return $job;
}

/**
 * @return list<array<string, mixed>>
 */
function telegramMessages(): array
{
    return collect(Http::recorded())
        ->filter(fn (array $pair) => str_contains($pair[0]->url(), '/sendMessage'))
        ->map(fn (array $pair) => $pair[0]->data())
        ->values()
        ->all();
}

test('a published job goes to the topic of its category', function () {
    TelegramTopic::create(['category' => 'it', 'thread_id' => 42]);

    $job = JobPost::factory()->create([
        'title' => ['ro' => 'Dezvoltator Laravel', 'ru' => '', 'en' => ''],
        'category' => PostCategory::IT,
        'location' => 'Chișinău',
    ]);

    $messages = telegramMessages();

    expect($messages)->toHaveCount(1)
        ->and($messages[0]['chat_id'])->toBe('-1001234567890')
        ->and($messages[0]['message_thread_id'])->toBe(42)
        ->and($messages[0]['parse_mode'])->toBe('HTML')
        ->and($messages[0]['text'])->toContain('Dezvoltator Laravel')
        ->and($messages[0]['text'])->toContain('Chișinău')
        ->and($messages[0]['text'])->toContain("/jobs/{$job->id}");

    $post = TelegramPost::query()->where('postable_type', JobPost::class)->where('postable_id', $job->id)->sole();
    expect($post->status)->toBe(TelegramPostStatus::Sent)
        ->and($post->thread_id)->toBe(42)
        ->and($post->message_id)->toBe(77)
        ->and($post->sent_at)->not->toBeNull();
});

test('categories without a topic and jobs without a category use the general topic', function () {
    TelegramTopic::create(['category' => null, 'thread_id' => 7]);

    JobPost::factory()->create(['category' => null]);
    JobPost::factory()->create(['category' => PostCategory::Sales]);

    $threads = collect(telegramMessages())->pluck('message_thread_id')->all();

    expect($threads)->toBe([7, 7]);
});

test('without any topic the message goes to the group itself', function () {
    JobPost::factory()->create(['category' => PostCategory::Design]);

    expect(telegramMessages())->toHaveCount(1)
        ->and(array_key_exists('message_thread_id', telegramMessages()[0]))->toBeFalse();
});

test('drafts and closed jobs are not posted', function () {
    JobPost::factory()->draft()->create();
    JobPost::factory()->closed()->create();

    Http::assertNothingSent();
    expect(TelegramPost::count())->toBe(0);
});

test('a job is posted once even when it is closed and published again', function () {
    $job = JobPost::factory()->create();
    $job->close();
    $job->publish();

    expect(telegramMessages())->toHaveCount(1)
        ->and(TelegramPost::count())->toBe(1);
});

test('titles are escaped for Telegram HTML', function () {
    JobPost::factory()->create([
        'title' => ['ro' => '<img src=x> & Co', 'ru' => '', 'en' => ''],
    ]);

    expect(telegramMessages()[0]['text'])->toContain('&lt;img src=x&gt; &amp; Co');
});

test('nothing is sent when the bot or the group is not configured', function () {
    config(['services.telegram.chat_id' => '']);

    JobPost::factory()->create();

    Http::assertNothingSent();
    expect(TelegramPost::count())->toBe(0);
});

test('only public CVs are posted, and never with contact details', function () {
    $resume = Resume::factory()->initialized()->create(['title' => 'CV Ion']);
    $resume->personal->update([
        'first_name' => 'Ion',
        'last_name' => 'Popescu',
        'headline' => ['ro' => 'Inginer software'],
        'email' => 'ion.private@example.com',
        'phone' => '+373 60 000 111',
        'city' => 'Chișinău',
        'country' => 'Moldova',
    ]);

    $resume->update(['privacy' => array_merge($resume->privacySettings(), ['mode' => 'private'])]);
    $resume->update(['privacy' => array_merge($resume->privacySettings(), ['mode' => 'link_only'])]);
    Http::assertNothingSent();

    $resume->update(['privacy' => array_merge($resume->privacySettings(), ['mode' => 'public'])]);

    $messages = telegramMessages();
    expect($messages)->toHaveCount(1)
        ->and($messages[0]['text'])->toContain('Ion Popescu')
        ->and($messages[0]['text'])->toContain('Inginer software')
        ->and($messages[0]['text'])->toContain("/ro/cv/{$resume->slug}")
        ->and($messages[0]['text'])->not->toContain('ion.private@example.com')
        ->and($messages[0]['text'])->not->toContain('+373');
});

test('a public CV is posted once, even when its settings change later', function () {
    $resume = Resume::factory()->initialized()->published()->create();
    expect(telegramMessages())->toHaveCount(1);

    Livewire::actingAs($resume->user)
        ->test('pages::resumes.privacy', ['resume' => $resume])
        ->set('show_photo', false)
        ->call('save');

    expect(telegramMessages())->toHaveCount(1)
        ->and(TelegramPost::where('postable_type', Resume::class)->count())->toBe(1);
});

test('the category of a CV is chosen on the privacy page', function () {
    $resume = Resume::factory()->initialized()->create();

    Livewire::actingAs($resume->user)
        ->test('pages::resumes.privacy', ['resume' => $resume])
        ->set('category', 'marketing')
        ->call('save')
        ->assertHasNoErrors();

    expect($resume->fresh()->category)->toBe(PostCategory::Marketing);
});

test('temporary Telegram errors are retried and permanent ones are not', function () {
    telegramReplies(['ok' => false, 'description' => 'Too Many Requests: retry after 5'], 429);

    $job = jobWithoutTelegram();
    $publisher = app(TelegramPublisher::class);

    expect(fn () => $publisher->publish(JobPost::class, $job->id))->toThrow(RuntimeException::class);

    $post = TelegramPost::where('postable_type', JobPost::class)->where('postable_id', $job->id)->sole();
    expect($post->status)->toBe(TelegramPostStatus::Pending)
        ->and($post->attempts)->toBe(1)
        ->and($post->last_error)->toContain('Too Many Requests');

    telegramReplies(['ok' => false, 'description' => 'Bad Request: message thread not found'], 400);
    $other = jobWithoutTelegram();
    $publisher->publish(JobPost::class, $other->id);

    expect(TelegramPost::where('postable_id', $other->id)->sole()->status)->toBe(TelegramPostStatus::Failed);
});

test('failed posts are sent again after the topic is fixed', function () {
    telegramReplies(['ok' => false, 'description' => 'Bad Request: message thread not found'], 400);
    $job = jobWithoutTelegram(['category' => PostCategory::HumanResources]);
    app(TelegramPublisher::class)->publish(JobPost::class, $job->id);

    expect(TelegramPost::where('postable_id', $job->id)->sole()->status)->toBe(TelegramPostStatus::Failed);

    TelegramTopic::create(['category' => 'hr', 'thread_id' => 9]);
    telegramReplies(['ok' => true, 'result' => ['message_id' => 88]]);

    $this->artisan('telegram:topics', ['action' => 'retry'])->assertSuccessful();

    $post = TelegramPost::where('postable_id', $job->id)->sole();
    expect($post->status)->toBe(TelegramPostStatus::Sent)
        ->and($post->thread_id)->toBe(9);
});

test('admins map categories to topics from the command line', function () {
    $this->artisan('telegram:topics', ['action' => 'set', 'category' => 'it', 'thread' => '42'])->assertSuccessful();
    $this->artisan('telegram:topics', ['action' => 'set', 'category' => 'general', 'thread' => '7'])->assertSuccessful();

    expect(TelegramTopic::threadFor(PostCategory::IT))->toBe(42)
        ->and(TelegramTopic::threadFor(PostCategory::Sales))->toBe(7)
        ->and(TelegramTopic::threadFor(null))->toBe(7);

    $this->artisan('telegram:topics', ['action' => 'set', 'category' => 'it', 'thread' => '43'])->assertSuccessful();
    expect(TelegramTopic::where('category', 'it')->count())->toBe(1)
        ->and(TelegramTopic::threadFor(PostCategory::IT))->toBe(43);

    $this->artisan('telegram:topics', ['action' => 'remove', 'category' => 'it'])->assertSuccessful();
    expect(TelegramTopic::threadFor(PostCategory::IT))->toBe(7);

    $this->artisan('telegram:topics', ['action' => 'set', 'category' => 'nope', 'thread' => '1'])->assertFailed();
    $this->artisan('telegram:topics', ['action' => 'set', 'category' => 'it', 'thread' => 'abc'])->assertFailed();
});

test('the publisher skips a job that closed before the message was sent', function () {
    $job = JobPost::factory()->create(['status' => JobStatus::Published]);
    TelegramPost::query()->delete();
    $job->forceFill(['status' => JobStatus::Closed])->saveQuietly();

    app(TelegramPublisher::class)->publish(JobPost::class, $job->id);

    expect(TelegramPost::where('postable_id', $job->id)->sole()->status)->toBe(TelegramPostStatus::Skipped);
    expect(telegramMessages())->toHaveCount(1); // doar mesajul de la crearea anunțului
});

test('a job published from the company form goes to the topic of the chosen category', function () {
    TelegramTopic::create(['category' => 'sales', 'thread_id' => 21]);

    $owner = User::factory()->company()->create();
    Company::factory()->withOwner($owner)->create(['name' => 'Acme']);

    Livewire::actingAs($owner)
        ->test('pages::company.jobs.form')
        ->set('form.title.ro', 'Manager vânzări')
        ->set('form.description.ro', 'Descriere în română.')
        ->set('form.category', 'sales')
        ->call('publish')
        ->assertHasNoErrors();

    $job = JobPost::query()->sole();
    expect($job->category)->toBe(PostCategory::Sales)
        ->and(telegramMessages()[0]['message_thread_id'])->toBe(21)
        ->and(telegramMessages()[0]['text'])->toContain('Acme');
});
