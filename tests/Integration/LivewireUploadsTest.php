<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;
use Livewire\Features\SupportFileUploads\GenerateSignedUploadUrl;
use Livewire\Livewire;
use Livewire\WithFileUploads;

beforeEach(function (): void {
    if (! class_exists(Livewire::class)) {
        $this->markTestSkipped('livewire/livewire is not installed, see "Testing" in AGENTS.md');
    }

    Storage::fake('tmp-for-tests');
});

function uploadToLivewire(string ...$fileNames)
{
    return test()->post(
        app(GenerateSignedUploadUrl::class)->forLocal(),
        ['files' => array_map(fn (string $name): UploadedFile => UploadedFile::fake()->create($name, 1), $fileNames)],
        ['Accept' => 'application/json'],
    );
}

it('refuses a livewire upload with a php file and stores nothing', function (): void {
    uploadToLivewire('foto.jpg', 'x.php.jpg')
        ->assertStatus(422)
        ->assertJsonValidationErrors('files.1');

    expect(FileUploadConfiguration::storage()->allFiles())->toBe([]);
});

it('shows the message on the livewire field', function (): void {
    $component = new class extends Component
    {
        use WithFileUploads;

        public $photo;

        public function render(): string
        {
            return '<div>@error("photo") {{ $message }} @enderror</div>';
        }
    };

    Livewire::test($component::class)
        ->call('_uploadErrored', 'photo', uploadToLivewire('x.php.jpg')->getContent(), false)
        ->assertHasErrors('photo')
        ->assertSee('This file was refused');
});

it('keeps accepting normal livewire uploads', function (): void {
    uploadToLivewire('jaarverslag.2026.pdf', 'php-handleiding.pdf')->assertOk();

    expect(FileUploadConfiguration::storage()->allFiles())->not->toBe([]);
});
