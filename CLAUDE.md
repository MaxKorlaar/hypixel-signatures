# Hypixel Signatures

Generates signature images for Hypixel (Minecraft) players and guilds. Laravel 12 on PHP 8.4, Twig templates, Vue 3
built with Laravel Mix, and Horizon for queues.

## Commands

- Setup: `cp .env.example .env`, `composer install`, `pnpm install --shamefully-hoist` (the flag is needed for Vue to
  compile), `pnpm run development`, `php artisan key:generate`
- Assets: `pnpm run development`, `pnpm run watch`, `pnpm run hot`, `pnpm run production`
- Tests: `vendor/bin/phpunit`, narrowed with a file path, `--filter testName` or `--testsuite=Unit`
- Queue worker: `php artisan horizon`
- Code modernization: `vendor/bin/rector`
- Pass `--no-interaction` to Artisan commands. Create files with `php artisan make:*`.

## Working style

- Run the tests for what you changed, once. Run the full suite once at the end.
- Don't benchmark, compare old and new, or re-run passing tests unless I ask.
- Do what I asked. If you notice other work worth doing, list it at the end and leave it alone.
- For a bug that's hard to reproduce, or a risky change like a migration, check as much as you need to.
- Keep explanations concise: what matters, not the obvious details.
- Ask before changing dependencies, adding base folders, deleting tests, or creating documentation files.

## Structure

- Signature controllers are in `app/Http/Controllers/Signatures/`, with `Guild/` and `SkyBlock/` subfolders. They all
  extend `BaseSignature`, which also handles watermarks. Images are drawn with GD and cached.
- `app/Utilities/HypixelAPI.php` wraps `plancke/hypixel-php` and handles caching and errors. Send all Hypixel API
  requests through it.
- `app/Utilities/MinecraftAvatar/` renders 2D and 3D avatars (`ThreeDAvatar`); `ColourHelper` handles colours.
- SkyBlock constants come from the SkyCrypt submodule in `resources/data/skyblock/SkyCrypt`.
- Views are Twig, not Blade. JavaScript is in `resources/js`, styles in `resources/sass`.
- The app keeps the Laravel 10 structure on purpose; don't migrate it. Middleware is registered in `app/Http/Kernel.php`
  and the schedule in `app/Console/Kernel.php`.

## Code style

- Follow the conventions already in the code; check sibling files, and reuse existing components before writing new ones.
- Type all parameters, properties and return values. Add PHPDoc only for what types can't express, such as array shapes.
  Add inline comments only when the code is genuinely unclear.
- Always use curly braces for control structures.
- Read environment variables only in config files; use `config()` elsewhere.

## Testing

- Cover every behaviour change with a new or updated test. Tests are PHPUnit classes, not Pest.
- The API integration tests need `HYPIXEL_API_KEY`. If it isn't set, say those tests weren't checked.
