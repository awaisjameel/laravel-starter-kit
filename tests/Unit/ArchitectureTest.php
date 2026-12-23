<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Symfony\Component\Finder\SplFileInfo;

arch('first-party namespaces use strict types')
    ->expect(['App', 'Database', 'Tests'])
    ->toUseStrictTypes();

arch('application code excludes debugging calls')
    ->expect('App')
    ->not->toUse(['dd', 'dump', 'ray', 'var_dump']);

arch('application code follows the security preset')
    ->preset()
    ->security()
    ->ignoring('sha1');

test('classes carry the suffix of the layer they live in', function (string $layer, string $suffix): void {
    $misnamedFiles = collect(File::allFiles(app_path()))
        ->map(static fn (SplFileInfo $splFileInfo): string => str_replace('\\', '/', $splFileInfo->getRelativePathname()))
        ->filter(static fn (string $path): bool => str_ends_with('/'.dirname($path), '/'.$layer) && ! str_ends_with($path, $suffix.'.php'))
        ->values()
        ->all();

    expect($misnamedFiles)->toBe([]);
})->with([
    ['Http/Controllers', 'Controller'],
    ['Http/Requests', 'Request'],
    ['Http/Resources', 'Resource'],
    ['Data', 'Data'],
    ['Handlers', 'Handler'],
    ['Queries', 'Queries'],
    ['Policies', 'Policy'],
    ['Providers', 'Provider'],
    ['Notifications', 'Notification'],
    ['Console/Commands', 'Command'],
]);

test('crud requests and data classes name the resource before the action', function (): void {
    $misnamedFiles = collect(File::allFiles(app_path()))
        ->map(static fn (SplFileInfo $splFileInfo): string => $splFileInfo->getFilename())
        ->filter(static fn (string $name): bool => preg_match('/^(Create|Update|Delete|Destroy)[A-Z]\w*(Request|Data)\.php$/', $name) === 1)
        ->values()
        ->all();

    expect($misnamedFiles)->toBe([]);
});
