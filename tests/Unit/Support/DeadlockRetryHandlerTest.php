<?php

declare(strict_types=1);

namespace Wallet\Tests\Unit\Support;

use Illuminate\Database\QueryException;
use Wallet\Support\DeadlockRetryHandler;
use Wallet\Tests\TestCase;

class DeadlockRetryHandlerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Set config for tests
        config(['wallet.deadlock.max_retries' => 3]);
        config(['wallet.deadlock.delay_ms' => 10]); // Small delay for faster tests
    }

    // =========================================================================
    // Basic Execution Tests
    // =========================================================================

    public function test_execute_returns_callback_result(): void
    {
        $result = DeadlockRetryHandler::execute(fn () => 'success');

        $this->assertEquals('success', $result);
    }

    public function test_execute_runs_callback_once_on_success(): void
    {
        $attempts = 0;

        DeadlockRetryHandler::execute(function () use (&$attempts) {
            $attempts++;

            return true;
        });

        $this->assertEquals(1, $attempts);
    }

    public function test_execute_returns_various_types(): void
    {
        $this->assertEquals(42, DeadlockRetryHandler::execute(fn () => 42));
        $this->assertEquals(['a' => 1], DeadlockRetryHandler::execute(fn () => ['a' => 1]));
        $this->assertNull(DeadlockRetryHandler::execute(fn () => null));
    }

    // =========================================================================
    // Retry Behavior Tests
    // =========================================================================

    public function test_retries_on_deadlock_exception(): void
    {
        $attempts = 0;

        $result = DeadlockRetryHandler::execute(function () use (&$attempts) {
            $attempts++;

            if ($attempts < 3) {
                throw $this->createDeadlockException('Deadlock found when trying to get lock');
            }

            return 'success';
        });

        $this->assertEquals('success', $result);
        $this->assertEquals(3, $attempts);
    }

    public function test_retries_on_lock_timeout_exception(): void
    {
        $attempts = 0;

        $result = DeadlockRetryHandler::execute(function () use (&$attempts) {
            $attempts++;

            if ($attempts < 2) {
                throw $this->createDeadlockException('Lock wait timeout exceeded');
            }

            return 'done';
        });

        $this->assertEquals('done', $result);
        $this->assertEquals(2, $attempts);
    }

    public function test_retries_up_to_max_retries(): void
    {
        config(['wallet.deadlock.max_retries' => 3]);
        $attempts = 0;

        $this->expectException(QueryException::class);

        DeadlockRetryHandler::execute(function () use (&$attempts) {
            $attempts++;
            throw $this->createDeadlockException('Deadlock found');
        });
    }

    public function test_throws_after_max_retries_exceeded(): void
    {
        config(['wallet.deadlock.max_retries' => 2]);
        $attempts = 0;

        try {
            DeadlockRetryHandler::execute(function () use (&$attempts) {
                $attempts++;
                throw $this->createDeadlockException('Deadlock found');
            });
        } catch (QueryException $e) {
            $this->assertEquals(2, $attempts);
            $this->assertStringContainsString('Deadlock', $e->getMessage());

            return;
        }

        $this->fail('Expected QueryException to be thrown');
    }

    public function test_does_not_retry_non_deadlock_exceptions(): void
    {
        $attempts = 0;

        try {
            DeadlockRetryHandler::execute(function () use (&$attempts) {
                $attempts++;
                throw $this->createDeadlockException('Connection refused');
            });
        } catch (QueryException $e) {
            $this->assertEquals(1, $attempts);

            return;
        }

        $this->fail('Expected QueryException to be thrown');
    }

    // =========================================================================
    // Exception Detection Tests
    // =========================================================================

    public function test_detects_deadlock_in_message(): void
    {
        $exception = $this->createDeadlockException('Deadlock found when trying to get lock');

        $this->assertTrue(DeadlockRetryHandler::isDeadlockException($exception));
    }

    public function test_detects_lock_timeout_in_message(): void
    {
        $exception = $this->createDeadlockException('Lock wait timeout exceeded');

        $this->assertTrue(DeadlockRetryHandler::isDeadlockException($exception));
    }

    public function test_case_insensitive_detection(): void
    {
        $this->assertTrue(
            DeadlockRetryHandler::isDeadlockException(
                $this->createDeadlockException('DEADLOCK FOUND')
            )
        );

        $this->assertTrue(
            DeadlockRetryHandler::isDeadlockException(
                $this->createDeadlockException('Lock Wait Timeout')
            )
        );
    }

    public function test_does_not_detect_regular_errors(): void
    {
        $exception = $this->createDeadlockException('Table not found');

        $this->assertFalse(DeadlockRetryHandler::isDeadlockException($exception));
    }

    public function test_does_not_detect_constraint_violations(): void
    {
        $exception = $this->createDeadlockException('Duplicate entry for key');

        $this->assertFalse(DeadlockRetryHandler::isDeadlockException($exception));
    }

    // =========================================================================
    // Configuration Tests
    // =========================================================================

    public function test_respects_max_retries_config(): void
    {
        config(['wallet.deadlock.max_retries' => 5]);
        $attempts = 0;

        $result = DeadlockRetryHandler::execute(function () use (&$attempts) {
            $attempts++;

            if ($attempts < 5) {
                throw $this->createDeadlockException('Deadlock found');
            }

            return 'success';
        });

        $this->assertEquals('success', $result);
        $this->assertEquals(5, $attempts);
    }

    public function test_respects_single_retry_config(): void
    {
        config(['wallet.deadlock.max_retries' => 1]);
        $attempts = 0;

        $this->expectException(QueryException::class);

        DeadlockRetryHandler::execute(function () use (&$attempts) {
            $attempts++;
            throw $this->createDeadlockException('Deadlock found');
        });
    }

    // =========================================================================
    // Helper Methods
    // =========================================================================

    private function createDeadlockException(string $message): QueryException
    {
        return new QueryException(
            'mysql',
            'SELECT * FROM wallets FOR UPDATE',
            [],
            new \Exception($message)
        );
    }
}
