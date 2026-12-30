<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Nettt\NetttTools\Http\Middleware\RejectPhpUploads;

final class UploadControllerWithOwnMiddleware implements HasMiddleware
{
    public static function middleware(): array
    {
        return [new Middleware('web')];
    }

    public function __invoke(Request $request): string
    {
        $request->file('photo')->storeAs('', $request->file('photo')->getClientOriginalName(), 'uploads');

        return 'stored';
    }
}

beforeEach(function (): void {
    config()->set('app.key', 'base64:'.base64_encode(str_repeat('a', 32)));
    Storage::fake('uploads');

    $store = function (Request $request): string {
        collect($request->allFiles())->flatten()->each(
            fn (UploadedFile $file) => $file->storeAs('', $file->getClientOriginalName(), 'uploads'),
        );

        return 'stored';
    };

    Route::post('upload', $store)->middleware('web');
    Route::post('api/upload', $store);
    Route::post('controller-upload', UploadControllerWithOwnMiddleware::class);
    Route::post('forms/{form}', $store)->middleware('web')->name('statamic.forms.submit');
});

function phpUpload(string $name = 'x.php.jpg'): UploadedFile
{
    return UploadedFile::fake()->create($name, 1);
}

it('sends the visitor back to the form with an error and stores nothing', function (): void {
    $this->from('/contact')
        ->post('upload', ['name' => 'Jan', 'photo' => phpUpload()])
        ->assertRedirect('/contact')
        ->assertSessionHasErrors('photo')
        ->assertSessionHasInput('name', 'Jan');

    Storage::disk('uploads')->assertDirectoryEmpty('');
});

it('answers json requests with a 422', function (string $uri): void {
    $this->postJson($uri, ['photo' => phpUpload()])
        ->assertStatus(422)
        ->assertJsonValidationErrors('photo');

    Storage::disk('uploads')->assertDirectoryEmpty('');
})->with(['upload', 'api/upload', 'controller-upload']);

it('never ends in a server error on a route without a session', function (): void {
    $this->post('api/upload', ['photo' => phpUpload()])->assertRedirect();

    Storage::disk('uploads')->assertDirectoryEmpty('');
});

it('flashes the error when the controller brings the session middleware', function (): void {
    $this->from('/contact')
        ->post('controller-upload', ['photo' => phpUpload()])
        ->assertRedirect('/contact')
        ->assertSessionHasErrors('photo');
});

it('refuses the whole request when one nested file is a php file', function (): void {
    $this->postJson('upload', ['rows' => [['photos' => [phpUpload('foto.jpg'), phpUpload('y.PHTML.jpg')]]]])
        ->assertStatus(422)
        ->assertJsonValidationErrors('rows.0.photos.1');

    Storage::disk('uploads')->assertDirectoryEmpty('');
});

it('keeps accepting normal uploads', function (string $name): void {
    $this->post('upload', ['photo' => phpUpload($name)])->assertOk();

    Storage::disk('uploads')->assertExists($name);
})->with(['jaarverslag.2026.pdf', 'foto.jpg', 'php-handleiding.pdf']);

it('keeps protecting a route that already handled another request', function (): void {
    $this->post('upload', ['name' => 'Jan'])->assertOk();
    $this->post('upload', ['photo' => phpUpload('foto.jpg')])->assertOk();
    $this->postJson('upload', ['photo' => phpUpload()])->assertStatus(422);
    $this->postJson('upload', ['photo' => phpUpload()])->assertStatus(422);
});

it('writes the message in the language of the site', function (string $locale, string $expected): void {
    app()->setLocale($locale);
    config()->set('app.fallback_locale', 'de');

    $this->postJson('upload', ['photo' => phpUpload()])
        ->assertStatus(422)
        ->assertJsonPath('message', fn (string $message): bool => str_starts_with($message, $expected));
})->with([
    ['nl', 'Dit bestand is geweigerd'],
    ['nl_NL', 'Dit bestand is geweigerd'],
    ['nl-BE', 'Dit bestand is geweigerd'],
    ['en', 'This file was refused'],
    ['de', 'This file was refused'],
]);

it('can only be switched off with an explicit false in the config', function (mixed $value, int $status): void {
    config()->set('nettt-tools.uploads', $value);

    $this->postJson('upload', ['photo' => phpUpload()])->assertStatus($status);
})->with([
    'switched off' => [['block_php_extensions' => false], 200],
    'switched on' => [['block_php_extensions' => true], 422],
    'published config without the key' => [null, 422],
    'empty value' => [['block_php_extensions' => null], 422],
]);

it('has no env variable for the switch', function (): void {
    $config = file_get_contents(__DIR__.'/../../config/nettt-tools.php');

    expect($config)->toContain("'block_php_extensions' => true,");
});

it('is active in production without any configuration', function (): void {
    $this->app['env'] = 'production';

    $this->withHeader('X-CSRF-TOKEN', 'token')
        ->withSession(['_token' => 'token'])
        ->postJson('upload', ['photo' => phpUpload()])
        ->assertStatus(422);
});

it('uses the error bag and the field name that statamic form templates read', function (): void {
    $this->from('/contact')
        ->post('forms/contact', ['attachments' => [phpUpload()]])
        ->assertRedirect('/contact')
        ->assertSessionHasErrorsIn('form.contact', 'attachments');
});

it('only follows an internal error redirect of a statamic form', function (string $redirect, string $expected): void {
    $this->from('/contact')
        ->post('forms/contact', ['cv' => phpUpload(), '_error_redirect' => $redirect])
        ->assertRedirect($expected);
})->with([
    ['/contact/fout', '/contact/fout'],
    ['https://evil.example', '/contact'],
    ['//evil.example', '/contact'],
    ['/\\evil.example', '/contact'],
]);

it('answers a statamic ajax form in the shape its scripts read', function (): void {
    $response = $this->post('forms/contact', ['cv' => [phpUpload()]], ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertStatus(422);

    expect($response->json('error.cv'))->toBeString()
        ->and($response->json('errors'))->toBe([$response->json('error.cv')])
        ->and($response->json('message'))->toBe($response->json('error.cv'));
});

it('adds nothing to a request without files', function (): void {
    $this->post('upload', ['name' => 'x.php.jpg'])->assertOk();

    expect(Route::getRoutes()->match(Request::create('upload', 'POST'))->gatherMiddleware())
        ->not->toContain(RejectPhpUploads::class);
});
