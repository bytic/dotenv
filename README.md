# Dotenv

A backwards-compatible wrapper for [Symfony Dotenv](https://symfony.com/doc/current/configuration.html#configuring-environment-variables-in-env-files).

## Requirements

PHP 7.2.5 or later and Symfony Dotenv 5.1 or later and Console 5 or later, up to version 8. Each Symfony major has its own PHP requirements; in particular, Symfony 8 requires PHP 8.4 or later. Composer selects compatible versions for your PHP version.

## Usage

Implement `environmentPathGeneric()` on your application and use the existing `HasEnviroment` trait:

```php
use ByTIC\Dotenv\HasEnv\HasEnviroment;
use ByTIC\Dotenv\Support\DotenvLoader;

class Application
{
    use HasEnviroment;

    protected function environmentPathGeneric()
    {
        return __DIR__;
    }
}

$app = new Application();
DotenvLoader::safeLoad($app);
```

The files are loaded like in Symfony. Each file overrides the ones before it:

1. `.env`: default values for the application.
2. `.env.local`: overrides for one machine. It is skipped when `APP_ENV` is `test`.
3. `.env.<environment>` (for example `.env.test`): overrides for one environment, on all machines.
4. `.env.<environment>.local` (for example `.env.test.local`): overrides for one environment on one machine.

`.env` must exist (or `.env.dist`); the other files are optional. Real environment variables always win over all the files. Commit `.env` and `.env.<environment>`, and ignore the files ending in `.local`.

The environment comes from the real `APP_ENV` variable, or else from `.env` or `.env.local`. If the application has a `runningInConsole()` method that returns true, `--env` sets `APP_ENV` and `--no-debug` sets `APP_DEBUG` to `0`.

When `APP_DEBUG` is not set, it is `0` in the `prod` and `production` environments and `1` in the others.

Use `useEnvironmentPath($path)` and `loadEnvironmentFrom($file)` to change the folder or the base file. Invalid environment files are reported to stderr and end the process with exit code 1.

### Upgrading from 4.0

When `.env.<APP_ENV>` existed, 4.0 loaded it instead of `.env`. Now it is loaded on top of `.env`, so `.env` has to exist, and values that are only in `.env` are also set. `--env` now sets `APP_ENV`, also when there is no file for that environment. In `production`, debug is now off when `APP_DEBUG` is not set; before, only `prod` turned it off.

## Development

Run `vendor/bin/phpunit` after installing dependencies. The PHP-CS-Fixer configuration uses the Symfony ruleset as a starting point for gradual style migration; run `vendor/bin/php-cs-fixer fix --dry-run --diff` to review changes. Run the fixer with a PHP version compatible with the minimum supported PHP version, so it does not introduce unsupported syntax.

#### Inspiration
* https://github.com/sroze/companienv