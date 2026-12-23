<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function expectFailure(callable $action, string $exceptionClass): void
{
    try {
        $action();
    } catch (Throwable $exception) {
        if ($exception instanceof $exceptionClass) {
            return;
        }
        throw $exception;
    }
    throw new RuntimeException("Očekávána výjimka $exceptionClass.");
}
