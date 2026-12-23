<?php

declare(strict_types=1);

namespace SlotNorth\Core;

use PDOException;
use SlotNorth\Security\Headers;
use Throwable;

/** Turns one web request into one response, even when the app cannot start. */
final class Web
{
    public static function serve(string $root): void
    {
        $request = Request::fromGlobals();
        try {
            $app = new App(Config::load(self::configFile($root)), $root);
            self::checkDemoRows($app);
            self::keepDemoReady($app);
            $response = (new Kernel($app))->handle($request);
        } catch (Throwable $error) {
            $reference = Ids::reference();
            (new Logger($root . '/storage/logs', new Clock()))->error($error, $reference, 'startup');
            $response = App::startupErrorPage($root, $request, $reference);
            Headers::apply($response, null);
        }
        $response->send($request->method !== 'HEAD');
    }

    /** A database that is down is left to the page itself, so that /health can say so. */
    private static function checkDemoRows(App $app): void
    {
        try {
            $app->demo()->refuseOutsideDemo();
        } catch (PDOException) {
        }
    }

    /** A demo often runs on hosting without a command line, so it brings its own database up to date. */
    private static function keepDemoReady(App $app): void
    {
        try {
            $app->demo()->keepReady();
        } catch (Throwable $error) {
            $app->logger()->error($error, Ids::reference(), 'demo update');
        }
    }

    /** SLOTNORTH_CONFIG is for the command line and PHP's own test server, never for a real web server. */
    public static function configFile(string $root): string
    {
        $other = getenv('SLOTNORTH_CONFIG');
        $mayChange = in_array(PHP_SAPI, ['cli', 'cli-server'], true);

        return $mayChange && is_string($other) && $other !== '' ? $other : $root . '/config/config.php';
    }
}
