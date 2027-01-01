<?php

declare(strict_types=1);

namespace ByTIC\Dotenv\Tests\Support;

use ByTIC\Dotenv\Support\DotenvLoader;
use ByTIC\Dotenv\Tests\AbstractTest;
use ByTIC\Dotenv\Tests\Fixtures\Application;

/**
 * Class DotenvLoaderTest.
 */
class DotenvLoaderTest extends AbstractTest
{
    public function testSafeLoad()
    {
        $application = new Application();
        DotenvLoader::safeLoad($application);

        static::assertSame('foe', env('TEST_STRING'));
        static::assertEmpty(env('TEST_EMPTY'));

        static::assertSame('foe-var', env('TEST_VAR'));
        static::assertSame('rootpass', env('TEST_VAR_DEFAULT'));
    }

    /**
     * @dataProvider dataFilesForEnvironment
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testFilesAreLoadedInSymfonyOrder($environment, array $expected)
    {
        $this->setEnvironment($environment);
        $application = $this->layeredApplication();

        DotenvLoader::safeLoad($application);

        static::assertSame('.env', $application->environmentFile());
        foreach ($expected as $name => $value) {
            static::assertSame($value, $_ENV[$name], $name);
        }
    }

    public function dataFilesForEnvironment()
    {
        return [
            'APP_ENV from .env' => [null, [
                'APP_ENV' => 'dev', 'BASE' => 'env', 'LOCAL' => 'local', 'ENVIRONMENT' => 'local', 'MACHINE' => 'local',
            ]],
            'test ignores .env.local' => ['test', [
                'APP_ENV' => 'test', 'BASE' => 'env', 'LOCAL' => 'env', 'ENVIRONMENT' => 'test', 'MACHINE' => 'test.local',
            ]],
            'other environment' => ['stage', [
                'APP_ENV' => 'stage', 'BASE' => 'env', 'LOCAL' => 'local', 'ENVIRONMENT' => 'stage', 'MACHINE' => 'stage.local',
            ]],
            'environment without files' => ['missing', [
                'APP_ENV' => 'missing', 'BASE' => 'env', 'LOCAL' => 'local', 'ENVIRONMENT' => 'local', 'MACHINE' => 'local',
            ]],
        ];
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testRealVariablesWinOverAllFiles()
    {
        $this->setEnvironment('test');
        $_SERVER['MACHINE'] = $_ENV['MACHINE'] = 'real';

        DotenvLoader::safeLoad($this->layeredApplication());

        static::assertSame('real', $_ENV['MACHINE']);
        static::assertSame('test', $_ENV['ENVIRONMENT']);
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testConsoleOptionSetsTheEnvironment()
    {
        $this->setEnvironment('stage');
        $_SERVER['argv'] = ['console', '--env=test'];

        DotenvLoader::safeLoad($this->layeredApplication(true));

        static::assertSame('test', $_SERVER['APP_ENV']);
        static::assertSame('env', $_ENV['BASE']);
        static::assertSame('test', $_ENV['ENVIRONMENT']);
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testConsoleOptionIsIgnoredOutsideTheConsole()
    {
        $this->setEnvironment('stage');
        $_SERVER['argv'] = ['console', '--env=test'];

        DotenvLoader::safeLoad($this->layeredApplication());

        static::assertSame('stage', $_SERVER['APP_ENV']);
        static::assertSame('stage', $_ENV['ENVIRONMENT']);
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testConsoleCanTurnDebugOff()
    {
        $this->setEnvironment('test');
        $_SERVER['argv'] = ['console', '--no-debug'];

        DotenvLoader::safeLoad($this->layeredApplication(true));

        static::assertSame('0', $_SERVER['APP_DEBUG']);
    }

    /**
     * @dataProvider dataDefaultDebug
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testDebugDefaultsToOffInProduction($environment, $debug)
    {
        $this->setEnvironment($environment);

        DotenvLoader::safeLoad($this->layeredApplication());

        static::assertSame($debug, $_SERVER['APP_DEBUG']);
    }

    public function dataDefaultDebug()
    {
        return [['prod', '0'], ['production', '0'], ['test', '1'], [null, '1']];
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testBootLoadsCompiledEnvironmentAndNormalizesDebug()
    {
        unset($_SERVER['APP_ENV'], $_ENV['APP_ENV'], $_SERVER['APP_DEBUG'], $_ENV['APP_DEBUG']);
        putenv('APP_ENV');
        $application = new Application();
        $application->loadEnvironmentFrom('.env.compat-compiled');

        DotenvLoader::safeLoad($application);

        static::assertSame('compiled', $_ENV['BYTIC_COMPAT_VALUE']);
        static::assertSame('test', $_SERVER['APP_ENV']);
        static::assertSame('0', $_SERVER['APP_DEBUG']);
        static::assertSame('0', $_ENV['APP_DEBUG']);
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testBootIgnoresCompiledEnvironmentWhenItDoesNotMatch()
    {
        $_SERVER['APP_ENV'] = $_ENV['APP_ENV'] = 'prod';
        unset($_SERVER['APP_DEBUG'], $_ENV['APP_DEBUG']);
        $application = new Application();
        $application->loadEnvironmentFrom('.env.compat-compiled');

        DotenvLoader::safeLoad($application);

        static::assertSame('uncompiled', $_ENV['BYTIC_COMPAT_VALUE']);
        static::assertSame('prod', $_SERVER['APP_ENV']);
        static::assertSame('0', $_SERVER['APP_DEBUG']);
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testSystemVariablesWinWhenPhpDoesNotListThem()
    {
        foreach (['TEST_STRING' => 'system', 'NOT_IN_THE_FILE' => 'other'] as $name => $value) {
            putenv($name . '=' . $value);
            unset($_ENV[$name], $_SERVER[$name]);
        }

        DotenvLoader::safeLoad(new Application());

        static::assertSame('system', $_ENV['TEST_STRING']);
        static::assertSame('system', env('TEST_STRING'));
        static::assertSame('system-var', env('TEST_VAR'));
        static::assertArrayNotHasKey('NOT_IN_THE_FILE', $_ENV);
    }

    public function testInvalidFileIsReportedAndTerminates()
    {
        $code = 'require ' . var_export(TEST_BASE_PATH . '/bootstrap.php', true) . ';'
            . '$app = new \ByTIC\Dotenv\Tests\Fixtures\Application();'
            . '$app->loadEnvironmentFrom(".env.compat-invalid");'
            . '\ByTIC\Dotenv\Support\DotenvLoader::safeLoad($app);';
        $command = escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code) . ' 2>&1';

        exec($command, $output, $status);

        static::assertSame(1, $status);
        static::assertStringContainsString('The environment file is invalid!', implode("\n", $output));
    }

    private function setEnvironment($environment)
    {
        unset($_SERVER['APP_ENV'], $_ENV['APP_ENV'], $_SERVER['APP_DEBUG'], $_ENV['APP_DEBUG']);
        putenv('APP_ENV');
        if (null !== $environment) {
            $_SERVER['APP_ENV'] = $_ENV['APP_ENV'] = $environment;
        }
    }

    private function layeredApplication($console = false)
    {
        $application = new class($console) extends Application {
            private $console;

            public function __construct($console)
            {
                $this->console = $console;
            }

            public function runningInConsole()
            {
                return $this->console;
            }
        };

        return $application->useEnvironmentPath(TEST_FIXTURE_PATH . '/layers');
    }
}
