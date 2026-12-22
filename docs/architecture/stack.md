# Stack, Versions, And Dependencies

Read before adding, removing, or upgrading a Composer or npm dependency, changing a Composer patch, touching `optionalDependencies`, changing the TypeScript bridge, ESLint composition, or engine requirements, or setting up an editor.

## Current Stack

- PHP: `^8.4`
- Laravel: `^13.48`
- Inertia Laravel: `^3.8`
- Inertia client (`@inertiajs/vue3`, `@inertiajs/vite`): `^3.12`
- Reverb: `^1.15`
- Sanctum: `^4.5`
- Wayfinder: `^0.1.23` ([sole route surface](frontend-data.md#route-helpers))
- Spatie Laravel Data: `^4.24`
- Spatie TypeScript Transformer: `^3.4`
- Pest: `^5.5` with Laravel `^5.0` and PHPStan `^5.4` plugins (PHPUnit 13 engine)
- PHPStan/Larastan: `^2.4` / `^3.16` at level 9 with official strict and deprecation rules
- Rector: `^2.9`
- Pint: `^1.33`
- Laravel Boost: `^2.11`, started over MCP by `.mcp.json` (Claude Code), `.codex/config.toml` (Codex), and `.vscode/mcp.json` (VS Code). Keep the three alike
- Vue: `^3.5.48`
- VueUse: `^15.1`
- Reka UI: `^2.12`
- TypeScript checker: `7.1.2` through `typescript-native-bridge` (`6.0.3-tsgo.7.1.2.bridge.0`); see [TypeScript bridge](#typescript-bridge)
- Vitest: `^5.1` with jsdom `^31.3`
- ESLint: `^10.17`
- Prettier: `^3.10`
- Vite: `^8.4` (Rolldown bundler)
- `laravel-vite-plugin`: `^3.2`
- Tailwind CSS: `^4.3`
- Pinia: `^4.1`
- Icons: Iconify collections compiled by `unplugin-icons` `^24.0` ([icons](frontend-ui.md#icons))
- Node: `>=24.15.0`
- npm: `>=11.2.1`

## Package Management

- `.npmrc` enables `engine-strict` so installs reject incompatible dependency runtimes. Node 24.15+ is required by jsdom 31; CI uses the latest Node 24 release.
- npm's `allowScripts` has no approved dependency scripts. VueUse 15 no longer needs the `vue-demi` adapter; review any new install scripts individually.
- Published Sail Docker contexts are limited to `docker/8.4` and `docker/8.5`, matching the Composer PHP constraint.

## Version Constraints

### Composer Patches

- Wayfinder 0.1.23 mixes platform line separators with LF Blade templates, which produces different indentation and blank lines on Windows and Linux. `cweagans/composer-patches` applies `patches/wayfinder-portable-newlines.patch` during installation so Artisan, Composer, and Vite's automatic regeneration all emit identical LF helpers. Do not edit vendor files or format generated helpers separately, and keep the CI drift check strict. Remove the patch after an upstream release passes the portability regression tests on Windows and Linux.
- Wayfinder supports Laravel 13's `QUERY` verb natively since 0.1.23, so no patch is needed for it; `tests/Feature/WayfinderGenerationTest.php` keeps the route, action, and form helper regression.
- `composer install` applies the patch to a fresh installation and requires Git. An existing vendor directory that predates a patch needs `composer patches-repatch` once.
- After changing a patch, run `composer patches-relock`, `composer patches-repatch`, and the generation/quality gates, then commit the patch, `patches.lock.json`, and the regenerated helpers together. CI vendor caches include the patch lock and patch files so an older unpatched vendor directory cannot be restored.

### TypeScript Bridge

- `npm run typecheck` runs `vue-tsc --noEmit` with the TypeScript 7.1.2 native checker through [TypeScript Native Bridge](https://github.com/johnsoncodehk/typescript-native-bridge). `typescript` is an exact npm alias to `typescript-native-bridge`, with `overrides.typescript = "$typescript"` so Vue, ESLint, and Prettier share the TypeScript 7 checker and classic API adapter. Versions read `<classic API>-tsgo.<checker>.bridge.<release>`: in `6.0.3-tsgo.7.1.2.bridge.0`, `6.0.3` identifies the classic JavaScript API facade, `tsgo.7.1.2` the checker, and `bridge.0` the bridge release. The bridge prints `TNB ACTIVE` when its checker starts; the message is informational.
- The bridge preserves the API used by Vue's virtual files, ESLint, and Prettier's import organizer, which [Microsoft's stock TypeScript 7 package](https://devblogs.microsoft.com/typescript/announcing-typescript-7-0/) does not provide. Replace it with stock TypeScript only when all three consumers support it, then remove the npm override and revalidate the complete pipeline.
- Keep the bridge exactly pinned, commit the regenerated lockfile, and revalidate compiler diagnostics, formatting, lint, client/SSR builds, and clean `npm ci` when changing it. `resources/js/types/__tests__/compiler.test.ts` runs the real Vue checker against temporary fixtures in `npm run test:unit`, checking TypeScript 7 Unicode inference and rejection of invalid Vue props, template methods, and nullable backend fields.
- The bridge ships native binaries for Windows, macOS, and glibc Linux (2.35+, Ubuntu 22.04 or newer), including the Ubuntu 24.04 Sail images and Ubuntu CI. Alpine/musl is unsupported; run frontend tooling in a glibc build stage. Platform binaries come from its locked optional dependencies, so never omit optional dependencies during installation.

### Editor Setup

- In VS Code, enable Vue - Official and choose **TypeScript: Select TypeScript Version → Use Workspace Version**. The committed `.vscode/settings.json` points the SDK at `node_modules/typescript/lib`; editors using the older setting names can set `typescript.tsdk` to that path and `typescript.enablePromptUseWorkspaceTsdk` to `true`.
- Keep the classic language service for Vue plugin support. Disable the separate TypeScript 7 language server if it takes over the workspace, since it does not support the Vue plugin model.

### Native Bindings

- `optionalDependencies` pin the Linux x64 native binaries used by CI/Docker. Vite 8 bundles with Rolldown, so the binding is `@rolldown/binding-linux-x64-gnu` (not `@rollup/rollup-*`).
- Those three entries must use exact versions that match the resolved core packages (`rolldown`, `lightningcss`, `@tailwindcss/oxide`). A caret range can hoist a newer binding than the core package expects and break the Linux build. Re-check them after any Vite or Tailwind bump.
- Vite 8.4 and Tailwind 4.3.5 share Lightning CSS 1.33.0. When their versions diverge again, keep each core's matching binding in the lockfile; npm may install the binding beneath the older core.

### Other Pins

- `concurrently` 10.1 pins the fixed `shell-quote` 1.12.0, so no security override is needed.
- `overrides["js-beautify"]` moves `glob` to `^15.0.9` and `editorconfig` to `^4.0.3`. `@vue/test-utils` depends on `js-beautify` 2.0.3, whose `glob` 13 and `editorconfig` 3 ranges only resolve to releases with published `glob` and `minimatch` advisories. Only js-beautify's CLI loads either package; the formatter used by `@vue/test-utils` never does. Remove the override when a `js-beautify` release accepts patched ranges and `npm audit` stays clean without it.
- `fontaine` `^1.1` satisfies `laravel-vite-plugin` 3.2.1's optional `^0.8.0 || ^1.0.0` peer and produces the same metric-matched `Instrument Sans fallback` face as 0.8. Keep the self-hosted font fallbacks and strict peer checks when changing either package.
- ESLint composes `typescript-eslint`'s recommended configs with `eslint-plugin-vue` and `vue-eslint-parser` directly, including TypeScript expressions in templates. Preserve the Vue script/template parser, `vue/block-lang`, and every [module/import guard](frontend.md#eslint-guards); Vue typechecking remains the separate `vue-tsc` gate. `@vue/eslint-config-typescript` was removed because its `fast-glob` dependency pulls in unpatched vulnerable `braces`; no project file scan is needed for this non-type-aware lint configuration.

## Dependency Addition Policy

- Prefer the existing Laravel, Vue, Inertia, Spatie Data, and shared project abstractions before adding new dependencies.
- New packages require strong justification: a demonstrated requirement that no existing capability satisfies, without meaningful overlap with tools already in the stack.
- Prefer native framework capabilities when they are already sufficient and project-consistent.
- Avoid introducing dependencies that make generated contracts, SSR, strict typing, or CI harder to maintain.
