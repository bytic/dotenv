<?php

declare(strict_types=1);

namespace ByTIC\Dotenv\Support;

use ByTIC\Dotenv\HasEnv\HasEnviroment;
use Nip\Utility\Env;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Output\ConsoleOutput;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\Dotenv\Exception\ExceptionInterface;

/**
 * Class DotenvLoader.
 */
class DotenvLoader
{
    /**
     * @param HasEnviroment $app
     */
    public static function safeLoad($app)
    {
        static::checkForSpecificEnvironmentFile($app);

        try {
            static::createDotenv($app);
        } catch (ExceptionInterface $e) {
            static::writeErrorAndDie($e);
        }
    }

    /**
     * Detect if a custom environment file matching the APP_ENV exists.
     *
     * @param HasEnviroment $app
     *
     * @return void
     */
    protected static function checkForSpecificEnvironmentFile($app)
    {
        if (method_exists($app, 'runningInConsole') && $app->runningInConsole()) {
            if (($input = new ArgvInput())->hasParameterOption('--env')) {
                if ($app->checkLoadEnvironmentFilePath(
                    $app->environmentFile() . '.' . $input->getParameterOption('--env')
                )) {
                    return;
                }
            }
        }

        $environment = Env::get('APP_ENV');

        if (!$environment) {
            return;
        }

        $app->checkLoadEnvironmentFilePath($app->environmentFile() . '.' . $environment);
    }

    /**
     * Create a Dotenv instance.
     *
     * @param HasEnviroment $app
     */
    protected static function createDotenv($app)
    {
        $dotenv = new Dotenv();
        $path = $app->environmentFilePath();
        static::readSystemVariables($path);

        if (method_exists($dotenv, 'bootEnv')) {
            $dotenv->bootEnv($path);

            return;
        }

        // Symfony 5.0 predates bootEnv(); preserve its default boot behavior.
        $compiledPath = $path . '.local.php';
        $compiled = is_file($compiledPath) ? include $compiledPath : null;
        $currentEnvironment = $_SERVER['APP_ENV'] ?? $_ENV['APP_ENV'] ?? null;

        if (is_array($compiled) && (!isset($compiled['APP_ENV']) || $currentEnvironment === null || $currentEnvironment === $compiled['APP_ENV'])) {
            $dotenv->populate($compiled);
        } else {
            $dotenv->loadEnv($path);
        }

        $_SERVER += $_ENV;
        $debug = $_SERVER['APP_DEBUG'] ?? ($_SERVER['APP_ENV'] !== 'prod');
        $_SERVER['APP_DEBUG'] = $_ENV['APP_DEBUG'] = (int) $debug || (!is_bool($debug) && filter_var($debug, FILTER_VALIDATE_BOOLEAN)) ? '1' : '0';
    }

    /**
     * Web servers can leave the environment variables of the system out of $_SERVER, and PHP fills
     * $_ENV only with "E" in variables_order. Symfony then does not see them, and the file would win.
     * Only the names in the environment files are read, so that no other variable shows up in $_ENV.
     */
    protected static function readSystemVariables(string $path)
    {
        $names = ['APP_ENV', 'APP_DEBUG'];
        foreach (glob($path . '*') ?: [] as $file) {
            $pattern = '.php' === substr($file, -4)
                ? '/^\s*[\'"]([A-Za-z_]\w*)[\'"]\s*=>/m'
                : '/^\s*(?:export\s+)?([A-Za-z_]\w*)=/m';
            if (is_file($file) && is_readable($file) && preg_match_all($pattern, (string) file_get_contents($file), $matches)) {
                $names = array_merge($names, $matches[1]);
            }
        }

        foreach (array_unique($names) as $name) {
            // With CGI, HTTP_* variables come from the headers of the request
            if (isset($_ENV[$name]) || isset($_SERVER[$name]) || 0 === strpos($name, 'HTTP_')) {
                continue;
            }
            $value = getenv($name);
            if (false !== $value) {
                $_ENV[$name] = $_SERVER[$name] = $value;
            }
        }
    }

    /**
     * Write the error information to the screen and exit.
     *
     * @return void
     */
    protected static function writeErrorAndDie(ExceptionInterface $e)
    {
        $output = (new ConsoleOutput())->getErrorOutput();

        $output->writeln('The environment file is invalid!');
        $output->writeln($e->getMessage());

        exit(1);
    }
}
