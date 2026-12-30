<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Nettt\NetttTools\Support\PhpUploadScanner;

it('recognises a php extension anywhere in the file name', function (string $fileName): void {
    expect(PhpUploadScanner::hasPhpExtension($fileName))->toBeTrue();
})->with([
    'last part' => 'shell.php',
    'hidden before an image extension' => 'x.php.jpg',
    'uppercase' => 'X.PHP.JPG',
    'mixed case' => 'x.PhTmL.png',
    'in the middle' => 'a.b.phar.c.pdf',
    'first part' => '.php.jpg',
    'trailing dot' => 'x.php.',
    'space after the extension' => 'x.php .jpg',
    'null byte' => "x.php\0.jpg",
    'encoded dot' => 'x%2Ephp.jpg',
    'encoded letter' => 'x.p%68p.jpg',
    'double encoded dot' => 'x%252Ephp.jpg',
    'soft hyphen that slugging removes' => "x.p\u{00AD}hp.jpg",
    'encoded soft hyphen' => 'x.p%C2%ADhp.jpg',
    'invalid byte that slugging removes' => "x.p\xffhp.jpg",
    'invalid utf-8 elsewhere in the name' => "\xff\xfe.php.jpg",
]);

it('recognises every php extension', function (string $extension): void {
    expect(PhpUploadScanner::hasPhpExtension("x.{$extension}.jpg"))->toBeTrue()
        ->and(PhpUploadScanner::hasPhpExtension("x.{$extension}"))->toBeTrue();
})->with(['php', 'php3', 'php4', 'php5', 'php6', 'php7', 'php8', 'phtml', 'phar', 'phps', 'pht']);

it('accepts normal file names', function (string $fileName): void {
    expect(PhpUploadScanner::hasPhpExtension($fileName))->toBeFalse();
})->with([
    'jaarverslag.2026.pdf',
    'foto.jpg',
    'php-handleiding.pdf',
    'handleiding-php.pdf',
    'Cursus PHP 8.4.pdf',
    'telegraph.photo.png',
    '100% korting.pdf',
    'één+twee.docx',
    "\xff\xfe.jpg",
    'zonder-extensie',
    '',
]);

it('returns the dotted keys of refused files at every level', function (): void {
    $request = Request::create('/', 'POST', files: [
        'cv' => UploadedFile::fake()->create('cv.pdf'),
        'photo' => UploadedFile::fake()->create('x.php.jpg'),
        'photos' => [
            UploadedFile::fake()->create('foto.jpg'),
            UploadedFile::fake()->create('y.phtml.jpg'),
        ],
        'rows' => [['docs' => ['main' => UploadedFile::fake()->create('z.phar.pdf')]]],
    ]);

    expect(PhpUploadScanner::refusedKeys($request))->toBe(['photo', 'photos.1', 'rows.0.docs.main']);
});
