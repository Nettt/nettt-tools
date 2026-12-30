<?php

declare(strict_types=1);

use Facades\Statamic\Version;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Statamic\Facades\AssetContainer;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Form;
use Statamic\Facades\Site;
use Statamic\Facades\User;
use Statamic\Statamic;

beforeEach(function (): void {
    if (! class_exists(Statamic::class)) {
        $this->markTestSkipped('statamic/cms is not installed, see "Testing" in AGENTS.md');
    }

    Version::shouldReceive('get')->andReturn('1.0.0');
    AssetContainer::make('assets')->disk('assets')->save();
    Blueprint::setDirectory($this->contentPath.'/blueprints');
    Blueprint::make('contact')->setNamespace('forms')->setContents(['fields' => [
        ['handle' => 'name', 'field' => ['type' => 'text']],
        ['handle' => 'email', 'field' => ['type' => 'text', 'validate' => 'required|email']],
        ['handle' => 'cv', 'field' => ['type' => 'assets', 'container' => 'assets']],
    ]])->save();
    Form::make('contact')->title('Contact')->save();
});

function fakeUpload(string $fileName): UploadedFile
{
    return str_ends_with($fileName, '.jpg')
        ? UploadedFile::fake()->image($fileName)
        : UploadedFile::fake()->create($fileName, 1);
}

function uploadToForm(string $fileName, array $headers = [])
{
    return test()->from('/contact')->post(
        route('statamic.forms.submit', 'contact'),
        ['name' => 'Jan', 'email' => 'jan@example.com', 'cv' => fakeUpload($fileName)],
        ['CONTENT_TYPE' => 'multipart/form-data', ...$headers],
    );
}

function uploadToControlPanel(string $fileName)
{
    $user = User::make()->email('redactie@example.com')->makeSuper();
    $user->save();

    return test()->actingAs($user)->post(
        cp_route('assets.store'),
        ['container' => 'assets', 'folder' => '/', 'file' => fakeUpload($fileName)],
        ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'],
    );
}

it('would store the file without the protection', function (string $fileName): void {
    config()->set('nettt-tools.uploads.block_php_extensions', false);

    uploadToForm($fileName)->assertSessionHasNoErrors();

    Storage::disk('assets')->assertExists('x.php.jpg');
})->with(['x.php.jpg', 'x%2Ephp.jpg', 'x.p%C2%ADhp.jpg']);

it('refuses a frontend form with a php file', function (string $fileName): void {
    uploadToForm($fileName)
        ->assertRedirect('/contact')
        ->assertSessionHasErrorsIn('form.contact', 'cv');

    expect(Storage::disk('assets')->allFiles())->toBe([])
        ->and(Form::find('contact')->submissions())->toHaveCount(0);
})->with(['x.php.jpg', 'x%2Ephp.jpg', 'x.p%C2%ADhp.jpg']);

it('refuses an ajax frontend form with a php file', function (): void {
    uploadToForm('x.php.jpg', ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertStatus(422)
        ->assertJsonStructure(['message', 'errors', 'error' => ['cv']]);

    expect(Storage::disk('assets')->allFiles())->toBe([]);
});

it('keeps accepting normal files in a frontend form', function (string $fileName): void {
    uploadToForm($fileName)->assertSessionHasNoErrors();

    Storage::disk('assets')->assertExists($fileName);
    expect(Form::find('contact')->submissions())->toHaveCount(1);
})->with(['jaarverslag.2026.pdf', 'foto.jpg', 'php-handleiding.pdf']);

it('refuses a php file in the control panel', function (): void {
    uploadToControlPanel('x.php.jpg')
        ->assertStatus(422)
        ->assertJsonValidationErrors('file');

    expect(Storage::disk('assets')->allFiles())->toBe([]);
});

it('keeps accepting normal files in the control panel', function (): void {
    uploadToControlPanel('jaarverslag.2026.pdf')->assertSuccessful();

    Storage::disk('assets')->assertExists('jaarverslag.2026.pdf');
});

it('validates every field when only the partial validation header is sent', function (): void {
    $this->from('/contact')
        ->post(route('statamic.forms.submit', 'contact'), ['name' => 'Jan'], ['Precognition-Validate-Only' => 'name'])
        ->assertRedirect('/contact')
        ->assertSessionHasErrorsIn('form.contact', 'email');

    expect(Form::find('contact')->submissions())->toHaveCount(0);
});

it('refuses a php file when the partial validation header is sent', function (array $headers): void {
    uploadToForm('x.php.jpg', ['Accept' => 'application/json', 'Precognition-Validate-Only' => 'name', ...$headers])
        ->assertStatus(422)
        ->assertJsonValidationErrors('cv');

    expect(Storage::disk('assets')->allFiles())->toBe([])
        ->and(Form::find('contact')->submissions())->toHaveCount(0);
})->with([
    'header alone' => [[]],
    'real precognitive request' => [['Precognition' => 'true']],
]);

it('keeps real precognitive requests on a form working', function (): void {
    $url = route('statamic.forms.submit', 'contact');
    $headers = ['Precognition' => 'true', 'Accept' => 'application/json'];

    $this->post($url, ['name' => 'Jan'], [...$headers, 'Precognition-Validate-Only' => 'name'])
        ->assertNoContent()
        ->assertHeader('Precognition-Success', 'true');

    $this->post($url, ['name' => 'Jan'], [...$headers, 'Precognition-Validate-Only' => 'email'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('email');

    expect(Form::find('contact')->submissions())->toHaveCount(0);
});

it('writes the message in the language of the site the form is on', function (): void {
    Site::setSites([
        'en' => ['name' => 'English', 'url' => 'http://localhost/', 'locale' => 'en_US'],
        'nl' => ['name' => 'Nederlands', 'url' => 'http://localhost/nl/', 'locale' => 'nl_NL'],
    ]);

    $this->from('http://localhost/nl/contact')
        ->post(route('statamic.forms.submit', 'contact'), ['cv' => fakeUpload('x.php.jpg')])
        ->assertRedirect('http://localhost/nl/contact');

    expect(session('errors')->getBag('form.contact')->first('cv'))->toStartWith('Dit bestand is geweigerd');
});
