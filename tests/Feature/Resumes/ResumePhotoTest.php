<?php

use App\Models\Resume;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/**
 * JPEG generat cu GD, cu un segment EXIF (APP1) inserat după SOI, ca să verificăm că dispare.
 */
function jpegWithExif(int $width = 1600, int $height = 1200): string
{
    $image = imagecreatetruecolor($width, $height);
    imagefill($image, 0, 0, (int) imagecolorallocate($image, 200, 50, 50));
    ob_start();
    imagejpeg($image);
    $jpeg = (string) ob_get_clean();

    $tiff = "II*\0".pack('V', 8).pack('v', 1)
        .pack('vvVV', 0x010F, 2, 12, 26).pack('V', 0)  // Make = „SecretCamera”
        ."SecretCamera\0\0";
    $app1 = "Exif\0\0".$tiff;
    $segment = "\xFF\xE1".pack('n', strlen($app1) + 2).$app1;

    return substr($jpeg, 0, 2).$segment.substr($jpeg, 2);
}

beforeEach(fn () => Storage::fake('local'));

test('an uploaded photo is resized, re-encoded without EXIF and stored privately', function () {
    $resume = Resume::factory()->initialized()->create();
    $file = UploadedFile::fake()->createWithContent('me.jpg', jpegWithExif());

    expect(jpegWithExif())->toContain('SecretCamera');

    Livewire::actingAs($resume->user)
        ->test('pages::resumes.edit', ['resume' => $resume])
        ->set('photo', $file)
        ->assertHasNoErrors()
        ->assertSee('data-test="photo-preview"', false);

    $path = $resume->fresh()->photo_path;
    expect($path)->toStartWith('resume-photos/')->toEndWith('.jpg');
    Storage::disk('local')->assertExists($path);

    $stored = Storage::disk('local')->get($path);
    [$width, $height] = getimagesizefromstring($stored);

    expect($stored)->not->toContain('SecretCamera')->not->toContain('Exif')
        ->and(max($width, $height))->toBe(config('resumes.photo.max_side'))
        ->and($width / $height)->toEqualWithDelta(1600 / 1200, 0.01);
});

test('replacing and removing the photo deletes the old file', function () {
    $resume = Resume::factory()->initialized()->create();
    $editor = Livewire::actingAs($resume->user)->test('pages::resumes.edit', ['resume' => $resume]);

    $editor->set('photo', UploadedFile::fake()->image('a.png', 300, 300));
    $first = $resume->fresh()->photo_path;

    $editor->set('photo', UploadedFile::fake()->image('b.jpg', 300, 300));
    $second = $resume->fresh()->photo_path;

    expect($second)->not->toBe($first);
    Storage::disk('local')->assertMissing($first);

    $editor->call('removePhoto');
    expect($resume->fresh()->photo_path)->toBeNull();
    Storage::disk('local')->assertMissing($second);
});

test('only images are accepted as photo', function () {
    $resume = Resume::factory()->initialized()->create();

    Livewire::actingAs($resume->user)
        ->test('pages::resumes.edit', ['resume' => $resume])
        ->set('photo', UploadedFile::fake()->create('cv.pdf', 100, 'application/pdf'))
        ->assertHasErrors(['photo'])
        ->set('photo', UploadedFile::fake()->image('tiny.jpg', 20, 20))
        ->assertHasErrors(['photo']);

    expect($resume->fresh()->photo_path)->toBeNull();
});

test('the photo is served only to the owner', function () {
    $resume = Resume::factory()->initialized()->create();
    Livewire::actingAs($resume->user)
        ->test('pages::resumes.edit', ['resume' => $resume])
        ->set('photo', UploadedFile::fake()->image('a.jpg', 300, 300));

    $this->actingAs($resume->user)
        ->get(route('resumes.photo', $resume))
        ->assertOk()
        ->assertHeader('Content-Type', 'image/jpeg');

    $this->actingAs(User::factory()->create())
        ->get(route('resumes.photo', $resume))
        ->assertForbidden();

    auth()->logout();
    $this->get(route('resumes.photo', $resume))->assertRedirect(route('login'));
});
