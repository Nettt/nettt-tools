<?php

declare(strict_types=1);

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Foundation\Http\Middleware\HandlePrecognitiveRequests;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

final class PartialValidationRequest extends FormRequest
{
    public function rules(): array
    {
        return ['name' => 'required', 'email' => 'required'];
    }
}

beforeEach(function (): void {
    Route::post('header', fn (Request $request) => ['header' => $request->header('Precognition-Validate-Only')]);
    Route::post('validated', fn (PartialValidationRequest $request) => 'processed')
        ->middleware(HandlePrecognitiveRequests::class);
});

it('removes the header from a request that is processed normally', function (array $headers): void {
    $this->postJson('header', [], ['Precognition-Validate-Only' => 'name', ...$headers])
        ->assertOk()
        ->assertJsonPath('header', null);
})->with([
    'header alone' => [[]],
    'precognition refused by value' => [['Precognition' => 'false']],
    'precognition claimed on a route that does not support it' => [['Precognition' => 'true']],
]);

it('keeps real precognitive requests working', function (): void {
    $headers = ['Precognition' => 'true'];

    $this->postJson('validated', ['name' => 'Jan'], [...$headers, 'Precognition-Validate-Only' => 'name'])
        ->assertNoContent()
        ->assertHeader('Precognition-Success', 'true');

    $this->postJson('validated', ['name' => 'Jan'], [...$headers, 'Precognition-Validate-Only' => 'email'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('email')
        ->assertJsonMissingValidationErrors('name');
});

it('validates everything on the same route after a precognitive request', function (): void {
    $this->postJson('validated', ['name' => 'Jan'], ['Precognition' => 'true', 'Precognition-Validate-Only' => 'name'])
        ->assertNoContent();

    $this->postJson('validated', ['name' => 'Jan'], ['Precognition-Validate-Only' => 'name'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('email');
});

it('cannot be switched off together with the upload protection', function (): void {
    config()->set('nettt-tools.uploads.block_php_extensions', false);

    $this->postJson('header', [], ['Precognition-Validate-Only' => 'name'])->assertJsonPath('header', null);
});
