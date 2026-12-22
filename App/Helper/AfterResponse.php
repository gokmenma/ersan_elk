<?php

namespace App\Helper;

class AfterResponse
{
    private static array $tasks = [];
    private static bool $registered = false;

    public static function run(callable $task): void
    {
        if (PHP_SAPI === 'cli' || !empty($_SESSION['observer_mode']['active'])) {
            self::execute($task);
            return;
        }

        self::$tasks[] = $task;
        if (!self::$registered) {
            self::$registered = true;
            register_shutdown_function([self::class, 'flush']);
        }
    }

    public static function flush(): void
    {
        $error = error_get_last();
        $isFatal = $error !== null
            && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true);

        if (!$isFatal) {
            self::finishResponse();
        }

        while (self::$tasks !== []) {
            self::execute(array_shift(self::$tasks));
        }
    }

    private static function finishResponse(): void
    {
        $finisher = null;
        foreach (['litespeed_finish_request', 'fastcgi_finish_request'] as $candidate) {
            if (function_exists($candidate)) {
                $finisher = $candidate;
                break;
            }
        }
        if ($finisher === null) {
            return;
        }

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        while (ob_get_level() > 0) {
            if (!@ob_end_flush()) {
                break;
            }
        }
        @flush();
        $finisher();
    }

    private static function execute(callable $task): void
    {
        try {
            $task();
        } catch (\Throwable $e) {
            error_log('Yanıt sonrası görev hatası: ' . $e->getMessage());
        }
    }
}
