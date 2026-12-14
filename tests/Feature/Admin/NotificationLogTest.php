<?php

use App\Models\NotificationLog;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mime\Email;

test('every sent email is stored with its full content', function () {
    Mail::to('hr@firma.md')->cc('boss@firma.md')->send(
        (new Mailable)
            ->from('noreply@example.com', 'Platforma')
            ->subject('CV Ana Popescu')
            ->html('<h1>Salut</h1><p>Vă trimit CV-ul meu.</p>')
            ->withSymfonyMessage(fn (Email $m) => $m->text('Salut! Vă trimit CV-ul meu.'))
            ->attachData('PDF', 'cv.pdf', ['mime' => 'application/pdf'])
    );

    $log = NotificationLog::sole();

    expect($log->channel)->toBe('mail')
        ->and($log->type)->toBe(Mailable::class)
        ->and($log->subject)->toBe('CV Ana Popescu')
        ->and($log->to)->toContain('hr@firma.md')
        ->and($log->cc)->toContain('boss@firma.md')
        ->and($log->from)->toContain('noreply@example.com')
        ->and($log->html_body)->toContain('<h1>Salut</h1>')
        ->and($log->text_body)->toContain('Vă trimit CV-ul meu.')
        ->and($log->headers)->toContain('Subject: CV Ana Popescu')
        ->and($log->attachments)->toEqual([['name' => 'cv.pdf', 'content_type' => 'application/pdf', 'size' => 3]]);
});

test('the content is encrypted in the database', function () {
    Mail::to('hr@firma.md')->send((new Mailable)->subject('Secret')->html('<p>link-de-resetare-123</p>'));

    $raw = DB::table('notification_logs')->value('html_body');

    expect($raw)->not->toContain('link-de-resetare-123')
        ->and(NotificationLog::sole()->html_body)->toContain('link-de-resetare-123');
});

test('mail notifications are linked to the account that received them', function () {
    $user = User::factory()->unverified()->create();

    $user->sendEmailVerificationNotification();

    $log = NotificationLog::sole();

    expect($log->type)->toBe(VerifyEmail::class)
        ->and($log->notification_id)->not->toBeNull()
        ->and($log->notifiable_id)->toBe($user->id)
        ->and($log->to)->toContain($user->email)
        ->and($log->html_body)->toContain('/email/verify/');
});

test('admins see the list of sent notifications', function () {
    Mail::to('hr@firma.md')->send((new Mailable)->subject('Primul email')->html('<p>unu</p>'));

    $this->actingAs(User::factory()->admin()->create())
        ->get('/admin/notification-job')
        ->assertOk()
        ->assertSee('Primul email')
        ->assertSee('hr@firma.md');
});

test('admins see the full content of a notification, isolated in a sandboxed frame', function () {
    Mail::to('hr@firma.md')->send((new Mailable)->subject('Detaliu')->html('<p>Conținut <b>complet</b></p><script>alert(1)</script>')->withSymfonyMessage(fn (Email $m) => $m->text('Varianta text')));
    $log = NotificationLog::sole();

    $response = $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.notifications.show', $log))
        ->assertOk()
        ->assertSee('Detaliu')
        ->assertSee('Varianta text')
        ->assertSee('sandbox=""', false);

    // HTML-ul emailului apare doar escapat (în srcdoc / sursă), niciodată ca markup activ.
    expect($response->getContent())->not->toContain('<script>alert(1)</script>');
});

test('the list can be searched by recipient or subject', function () {
    Mail::to('ana@firma.md')->send((new Mailable)->subject('Pentru Ana')->html('a'));
    Mail::to('ion@firma.md')->send((new Mailable)->subject('Pentru Ion')->html('b'));

    Livewire\Livewire::actingAs(User::factory()->admin()->create())
        ->test('pages::admin.notifications')
        ->set('search', 'ion@')
        ->assertSee('Pentru Ion')
        ->assertDontSee('Pentru Ana');
});

test('only admins can open the notification log', function (bool $company) {
    $user = $company ? User::factory()->company()->create() : User::factory()->create();
    Mail::to('hr@firma.md')->send((new Mailable)->subject('x')->html('x'));

    $this->actingAs($user)->get('/admin/notification-job')->assertForbidden();
    $this->actingAs($user)->get(route('admin.notifications.show', NotificationLog::sole()))->assertForbidden();
})->with(['candidate' => false, 'company' => true]);

test('guests are redirected to login', function () {
    $this->get('/admin/notification-job')->assertRedirect(route('login'));
});

test('old entries are pruned after the retention period', function () {
    config(['notifications.log_retention_days' => 30]);
    Mail::to('a@b.md')->send((new Mailable)->subject('nou')->html('x'));
    Mail::to('a@b.md')->send((new Mailable)->subject('vechi')->html('x'));
    NotificationLog::where('subject', 'vechi')->update(['sent_at' => now()->subDays(31)]);

    $this->artisan('model:prune', ['--model' => [NotificationLog::class]])->assertSuccessful();

    expect(NotificationLog::pluck('subject')->all())->toBe(['nou']);
});
