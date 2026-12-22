<?php

declare(strict_types=1);

use Illuminate\Foundation\Vite;

test('a page does not download the other pages in the background', function (): void {
    $publicPath = $this->temporaryDirectoryPath('prefetch');
    $this->ensureDirectory($publicPath.'/build');
    file_put_contents($publicPath.'/build/manifest.json', json_encode([
        'app.ts' => ['file' => 'assets/app.js', 'src' => 'app.ts', 'isEntry' => true, 'dynamicImports' => ['Users.vue']],
        'Users.vue' => ['file' => 'assets/Users.js', 'src' => 'Users.vue', 'isDynamicEntry' => true],
    ], JSON_THROW_ON_ERROR));
    $this->app->usePublicPath($publicPath);
    $this->withVite();

    expect(resolve(Vite::class)(['app.ts'])->toHtml())
        ->toContain('assets/app.js')
        ->not->toContain('Users.js');
});
