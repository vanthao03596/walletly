<?php

declare(strict_types=1);

namespace Wallet\Support;

use Illuminate\Database\QueryException;

/**
 * Handles automatic retry of database operations on deadlock detection.
 */
final class DeadlockRetryHandler
{
    /**
     * Execute a callback with automatic retry on deadlock.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     *
     * @throws QueryException If deadlock persists after max retries
     */
    public static function execute(callable $callback): mixed
    {
        $maxRetries = (int) config('wallet.deadlock.max_retries', 3);
        $baseDelay = (int) config('wallet.deadlock.delay_ms', 100);
        $attempts = 0;

        while (true) {
            try {
                return $callback();
            } catch (QueryException $e) {
                $attempts++;

                if ($attempts >= $maxRetries || ! self::isDeadlockException($e)) {
                    throw $e;
                }

                // Exponential backoff: 100ms, 200ms, 400ms
                $delay = $baseDelay * (2 ** ($attempts - 1));
                usleep($delay * 1000);
            }
        }
    }

    /**
     * Check if exception is a deadlock or lock timeout.
     */
    public static function isDeadlockException(QueryException $e): bool
    {
        $message = strtolower($e->getMessage());

        return str_contains($message, 'deadlock')
            || str_contains($message, 'lock wait timeout');
    }
}
