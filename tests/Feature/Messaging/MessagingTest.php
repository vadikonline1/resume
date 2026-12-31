<?php

use App\Messaging\MessageRefused;
use App\Messaging\Messenger;
use App\Models\Company;
use App\Models\Conversation;
use App\Models\ConversationMessage;
use App\Models\JobApplication;
use App\Models\JobPost;
use App\Models\Resume;
use App\Models\User;
use App\Notifications\NewConversationMessage;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

beforeEach(function () {
    Notification::fake();

    $this->owner = User::factory()->company()->create(['name' => 'Ion HR']);
    $this->company = Company::factory()->withOwner($this->owner)->verified()->create(['name' => 'Acme Labs']);
    $this->candidate = User::factory()->create(['name' => 'Ana Popescu']);
    $this->resume = Resume::factory()->published('public')->initialized()->create(['user_id' => $this->candidate->id]);
});

function applyToAcme(): JobApplication
{
    return JobApplication::query()->create([
        'job_post_id' => JobPost::factory()->for(test()->company)->create()->id,
        'user_id' => test()->candidate->id,
        'resume_id' => test()->resume->id,
    ])->fresh();
}

function firstMessage(string $body = 'Bună, Ana!'): ConversationMessage
{
    applyToAcme();

    return app(Messenger::class)->toCandidate(test()->owner, test()->company, test()->candidate, $body);
}

test('the company writes to an applicant and the candidate answers', function () {
    $application = applyToAcme();

    Livewire::actingAs($this->owner)
        ->test('pages::company.jobs.applications', ['job' => $application->job])
        ->call('openContact', $application->id)
        ->set('contactBody', 'Putem vorbi mâine?')
        ->call('sendMessage')
        ->assertHasNoErrors()
        ->assertRedirect(route('messages.show', Conversation::query()->firstOrFail()));

    Notification::assertSentTo($this->candidate, NewConversationMessage::class, function ($notification) {
        $html = (string) $notification->toMail($this->candidate)->render();

        return str_contains($html, 'Putem vorbi mâine?') && ! str_contains($html, $this->owner->email);
    });

    $conversation = Conversation::query()->firstOrFail();
    expect(Conversation::unreadCountFor($this->candidate))->toBe(1);

    $this->actingAs($this->candidate)->get(route('messages.show', $conversation))
        ->assertOk()
        ->assertSee('Putem vorbi mâine?')
        ->assertDontSee($this->owner->email);
    expect(Conversation::unreadCountFor($this->candidate))->toBe(0);

    Livewire::actingAs($this->candidate)
        ->test('pages::messages.index', ['conversation' => $conversation])
        ->set('body', 'Da, la ora 10.')
        ->call('send')
        ->assertHasNoErrors()
        ->assertSet('body', '');

    Notification::assertSentTo($this->owner, NewConversationMessage::class);
    expect(Conversation::unreadCountFor($this->owner))->toBe(1)
        ->and(Conversation::count())->toBe(1);
});

test('a company cannot write to somebody who neither applied nor agreed to be found', function () {
    expect(fn () => app(Messenger::class)->toCandidate($this->owner, $this->company, $this->candidate, 'Salut'))
        ->toThrow(MessageRefused::class);
    expect(Conversation::count())->toBe(0);
    Notification::assertNothingSent();
});

test('a candidate who agreed to be found can be contacted only by verified companies', function () {
    $this->resume->update(['visible_to_companies' => true]);
    $unverified = Company::factory()->withOwner($user = User::factory()->company()->create())->create();

    expect(app(Messenger::class)->mayStart($this->company, $this->candidate))->toBeTrue()
        ->and(app(Messenger::class)->mayStart($unverified, $this->candidate))->toBeFalse();
});

test('a blocked company cannot write again until it is unblocked', function () {
    $conversation = firstMessage()->conversation;

    $page = Livewire::actingAs($this->candidate)->test('pages::messages.index', ['conversation' => $conversation])->call('toggleBlock');
    expect($conversation->fresh()->isBlocked())->toBeTrue();

    expect(fn () => app(Messenger::class)->reply($this->owner, $conversation->fresh(), 'Încă ceva'))->toThrow(MessageRefused::class);

    $page->call('toggleBlock');
    expect(app(Messenger::class)->reply($this->owner, $conversation->fresh(), 'Încă ceva')->exists)->toBeTrue();
});

test('only the two sides can read a conversation, and the company cannot use the block', function () {
    $conversation = firstMessage('Mesaj secret')->conversation;
    $otherOwner = User::factory()->company()->create();
    Company::factory()->withOwner($otherOwner)->verified()->create();

    $this->actingAs(User::factory()->create())->get(route('messages.show', $conversation))->assertForbidden();
    $this->actingAs($otherOwner)->get(route('messages.show', $conversation))->assertForbidden();
    $this->actingAs($otherOwner)->get(route('messages.index'))->assertOk()->assertDontSee('Mesaj secret');

    Livewire::actingAs($this->owner)->test('pages::messages.index', ['conversation' => $conversation])->call('toggleBlock')->assertForbidden();
});

test('a company has a daily limit of new conversations, but answers are not limited by it', function () {
    config(['messaging.new_conversations_per_day' => 1]);
    $conversation = firstMessage()->conversation;

    $second = User::factory()->create();
    Resume::factory()->published('public')->initialized()->create(['user_id' => $second->id, 'visible_to_companies' => true]);

    expect(fn () => app(Messenger::class)->toCandidate($this->owner, $this->company, $second, 'Salut'))->toThrow(MessageRefused::class);
    expect(app(Messenger::class)->reply($this->owner, $conversation, 'Revin')->exists)->toBeTrue();
});

test('HTML in a message is shown as text', function () {
    $conversation = firstMessage('<script>alert(1)</script>')->conversation;

    $this->actingAs($this->candidate)->get(route('messages.show', $conversation))
        ->assertDontSee('<script>alert(1)</script>', false)
        ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
});

test('the company page still works after the candidate deactivates the account', function () {
    $conversation = firstMessage()->conversation;
    $this->candidate->delete();

    $this->actingAs($this->owner)->get(route('messages.show', $conversation))->assertOk()->assertSee('data-test="conversation-closed"', false);
});
