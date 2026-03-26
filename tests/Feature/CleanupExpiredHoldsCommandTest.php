<?php

declare(strict_types=1);

namespace Wallet\Tests\Feature;

use Illuminate\Support\Carbon;
use Wallet\Events\HoldExpired;
use Wallet\Models\WalletTransaction;
use Wallet\Tests\TestCase;

class CleanupExpiredHoldsCommandTest extends TestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // =========================================================================
    // Basic Functionality Tests (SQLite limitation - skipped)
    // =========================================================================

    public function test_command_cancels_expired_holds(): void
    {
        Carbon::setTestNow('2026-02-05 10:00:00');

        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $hold = $wallet->hold(3000)
            ->expiresInMinutes(30)
            ->execute();

        // Move past expiry
        Carbon::setTestNow('2026-02-05 11:00:00');

        $this->artisan('wallet:cleanup-holds')
            ->assertSuccessful();

        // Hold should be cancelled
        $updatedHold = WalletTransaction::withoutGlobalScopes()->find($hold->id);
        $this->assertEquals(WalletTransaction::STATUS_CANCELLED, $updatedHold->status);
    }

    public function test_command_releases_held_amount(): void
    {
        Carbon::setTestNow('2026-02-05 10:00:00');

        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $wallet->hold(3000)
            ->expiresInMinutes(30)
            ->execute();

        $this->assertEquals(3000, $wallet->fresh()->getHeldAmount());

        Carbon::setTestNow('2026-02-05 11:00:00');

        $this->artisan('wallet:cleanup-holds')
            ->assertSuccessful();

        $this->assertEquals(0, $wallet->fresh()->getHeldAmount());
    }

    public function test_command_creates_cancel_transaction(): void
    {
        Carbon::setTestNow('2026-02-05 10:00:00');

        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $hold = $wallet->hold(3000)
            ->expiresInMinutes(30)
            ->execute();

        Carbon::setTestNow('2026-02-05 11:00:00');

        $this->artisan('wallet:cleanup-holds')
            ->assertSuccessful();

        // Verify cancel transaction was created
        $cancelTx = WalletTransaction::where('type', WalletTransaction::TYPE_CANCEL)
            ->where('related_transaction_id', $hold->id)
            ->first();

        $this->assertNotNull($cancelTx);
        $this->assertEquals(WalletTransaction::STATUS_COMPLETED, $cancelTx->status);
        $this->assertEquals(3000, $cancelTx->amount);
    }

    public function test_command_updates_hold_status(): void
    {
        Carbon::setTestNow('2026-02-05 10:00:00');

        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $hold = $wallet->hold(3000)
            ->expiresInMinutes(30)
            ->execute();

        $this->assertEquals(WalletTransaction::STATUS_PENDING, $hold->status);

        Carbon::setTestNow('2026-02-05 11:00:00');

        $this->artisan('wallet:cleanup-holds')
            ->assertSuccessful();

        $updatedHold = WalletTransaction::withoutGlobalScopes()->find($hold->id);
        $this->assertEquals(WalletTransaction::STATUS_CANCELLED, $updatedHold->status);
    }

    // =========================================================================
    // Output Tests
    // =========================================================================

    public function test_command_reports_processed_count(): void
    {
        Carbon::setTestNow('2026-02-05 10:00:00');

        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $wallet->hold(1000)->expiresInMinutes(30)->execute();
        $wallet->hold(2000)->expiresInMinutes(30)->execute();

        Carbon::setTestNow('2026-02-05 11:00:00');

        $this->artisan('wallet:cleanup-holds')
            ->expectsOutputToContain('Processed: 2')
            ->assertSuccessful();
    }

    public function test_command_reports_no_expired_holds(): void
    {
        $user = $this->createUser();
        $user->createWallet('default', ['balance' => 10000]);
        // No expired holds

        $this->artisan('wallet:cleanup-holds')
            ->expectsOutput('No expired holds found.')
            ->assertSuccessful();
    }

    public function test_command_returns_success_code(): void
    {
        $this->artisan('wallet:cleanup-holds')
            ->assertSuccessful();
    }

    // =========================================================================
    // Options Tests
    // =========================================================================

    public function test_command_dry_run_does_not_modify(): void
    {
        Carbon::setTestNow('2026-02-05 10:00:00');

        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $hold = $wallet->hold(3000)
            ->expiresInMinutes(30)
            ->execute();

        Carbon::setTestNow('2026-02-05 11:00:00');

        $this->artisan('wallet:cleanup-holds', ['--dry-run' => true])
            ->assertSuccessful();

        // Hold should still be pending
        $updatedHold = WalletTransaction::withoutGlobalScopes()->find($hold->id);
        $this->assertEquals(WalletTransaction::STATUS_PENDING, $updatedHold->status);

        // Held amount should remain
        $this->assertEquals(3000, $wallet->fresh()->getHeldAmount());
    }

    public function test_command_dry_run_shows_what_would_happen(): void
    {
        Carbon::setTestNow('2026-02-05 10:00:00');

        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $wallet->hold(3000)
            ->expiresInMinutes(30)
            ->execute();

        Carbon::setTestNow('2026-02-05 11:00:00');

        $this->artisan('wallet:cleanup-holds', ['--dry-run' => true])
            ->expectsOutputToContain('Would cancel hold')
            ->assertSuccessful();
    }

    public function test_command_respects_limit_option(): void
    {
        Carbon::setTestNow('2026-02-05 10:00:00');

        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);

        // Create 5 expired holds
        for ($i = 0; $i < 5; $i++) {
            $wallet->hold(1000)->expiresInMinutes(30)->execute();
        }

        Carbon::setTestNow('2026-02-05 11:00:00');

        // Run with limit of 2
        $this->artisan('wallet:cleanup-holds', ['--limit' => 2])
            ->expectsOutputToContain('Processed: 2')
            ->assertSuccessful();

        // 3 holds should still be pending
        $remaining = WalletTransaction::query()
            ->where('type', WalletTransaction::TYPE_HOLD)
            ->where('status', WalletTransaction::STATUS_PENDING)
            ->count();

        $this->assertEquals(3, $remaining);
    }

    // =========================================================================
    // Config Tests
    // =========================================================================

    public function test_command_respects_cleanup_disabled_config(): void
    {
        config(['wallet.holds.cleanup_expired' => false]);

        Carbon::setTestNow('2026-02-05 10:00:00');

        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $hold = $wallet->hold(3000)
            ->expiresInMinutes(30)
            ->execute();

        Carbon::setTestNow('2026-02-05 11:00:00');

        $this->artisan('wallet:cleanup-holds')
            ->assertSuccessful();

        // Hold should remain unchanged
        $updatedHold = WalletTransaction::withoutGlobalScopes()->find($hold->id);
        $this->assertEquals(WalletTransaction::STATUS_PENDING, $updatedHold->status);
    }

    public function test_command_warns_when_disabled(): void
    {
        config(['wallet.holds.cleanup_expired' => false]);

        $this->artisan('wallet:cleanup-holds')
            ->expectsOutputToContain('cleanup is disabled')
            ->assertSuccessful();
    }

    // =========================================================================
    // Event Tests
    // =========================================================================

    public function test_command_dispatches_hold_expired_event(): void
    {
        \Illuminate\Support\Facades\Event::fake([HoldExpired::class]);

        Carbon::setTestNow('2026-02-05 10:00:00');

        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $wallet->hold(3000)
            ->expiresInMinutes(30)
            ->execute();

        Carbon::setTestNow('2026-02-05 11:00:00');

        $this->artisan('wallet:cleanup-holds')
            ->assertSuccessful();

        \Illuminate\Support\Facades\Event::assertDispatched(HoldExpired::class);
    }

    public function test_hold_expired_event_contains_wallet(): void
    {
        // Test event construction directly
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $hold = $wallet->hold(3000)->execute();

        $event = new HoldExpired($wallet, $hold);

        $this->assertEquals($wallet->id, $event->wallet->id);
    }

    public function test_hold_expired_event_contains_hold(): void
    {
        // Test event construction directly
        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $hold = $wallet->hold(3000)->execute();

        $event = new HoldExpired($wallet, $hold);

        $this->assertEquals($hold->id, $event->hold->id);
    }

    // =========================================================================
    // Edge Cases Tests
    // =========================================================================

    public function test_command_does_not_cancel_non_expired_holds(): void
    {
        Carbon::setTestNow('2026-02-05 10:00:00');

        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $hold = $wallet->hold(3000)
            ->expiresInHours(24)
            ->execute();

        // Only advance 1 hour (hold expires in 24)
        Carbon::setTestNow('2026-02-05 11:00:00');

        $this->artisan('wallet:cleanup-holds')
            ->assertSuccessful();

        // Hold should still be pending
        $updatedHold = WalletTransaction::withoutGlobalScopes()->find($hold->id);
        $this->assertEquals(WalletTransaction::STATUS_PENDING, $updatedHold->status);
    }

    public function test_command_does_not_cancel_holds_without_expiry(): void
    {
        config(['wallet.holds.default_expiry_hours' => null]);

        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $hold = $wallet->hold(3000)->execute();

        $this->artisan('wallet:cleanup-holds')
            ->assertSuccessful();

        // Hold should still be pending
        $updatedHold = WalletTransaction::withoutGlobalScopes()->find($hold->id);
        $this->assertEquals(WalletTransaction::STATUS_PENDING, $updatedHold->status);
    }

    public function test_command_processes_multiple_wallets(): void
    {
        Carbon::setTestNow('2026-02-05 10:00:00');

        $user1 = $this->createUser(['email' => 'user1@test.com']);
        $user2 = $this->createUser(['email' => 'user2@test.com']);
        $wallet1 = $user1->createWallet('default', ['balance' => 10000]);
        $wallet2 = $user2->createWallet('default', ['balance' => 10000]);

        $wallet1->hold(2000)->expiresInMinutes(30)->execute();
        $wallet2->hold(3000)->expiresInMinutes(30)->execute();

        Carbon::setTestNow('2026-02-05 11:00:00');

        $this->artisan('wallet:cleanup-holds')
            ->expectsOutputToContain('Processed: 2')
            ->assertSuccessful();

        $this->assertEquals(0, $wallet1->fresh()->getHeldAmount());
        $this->assertEquals(0, $wallet2->fresh()->getHeldAmount());
    }

    // =========================================================================
    // Command Signature Tests
    // =========================================================================

    public function test_command_has_dry_run_option(): void
    {
        $command = $this->app->make(\Wallet\Console\CleanupExpiredHoldsCommand::class);
        $definition = $command->getDefinition();

        $this->assertTrue($definition->hasOption('dry-run'));
    }

    public function test_command_has_limit_option(): void
    {
        $command = $this->app->make(\Wallet\Console\CleanupExpiredHoldsCommand::class);
        $definition = $command->getDefinition();

        $this->assertTrue($definition->hasOption('limit'));
    }

    public function test_command_limit_default_is_100(): void
    {
        $command = $this->app->make(\Wallet\Console\CleanupExpiredHoldsCommand::class);
        $definition = $command->getDefinition();

        $this->assertEquals(100, $definition->getOption('limit')->getDefault());
    }

    // =========================================================================
    // Query Tests (verify command queries correctly)
    // =========================================================================

    public function test_command_query_finds_expired_holds(): void
    {
        Carbon::setTestNow('2026-02-05 10:00:00');

        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $hold = $wallet->hold(3000)
            ->expiresInMinutes(30)
            ->execute();

        Carbon::setTestNow('2026-02-05 11:00:00');

        // Simulate what the command does
        $expiredHolds = WalletTransaction::query()
            ->where('type', WalletTransaction::TYPE_HOLD)
            ->where('status', WalletTransaction::STATUS_PENDING)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<', now())
            ->get();

        $this->assertEquals(1, $expiredHolds->count());
        $this->assertEquals($hold->id, $expiredHolds->first()->id);
    }

    public function test_command_query_respects_limit(): void
    {
        Carbon::setTestNow('2026-02-05 10:00:00');

        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);

        // Create 5 expired holds
        for ($i = 0; $i < 5; $i++) {
            $wallet->hold(1000)->expiresInMinutes(30)->execute();
        }

        Carbon::setTestNow('2026-02-05 11:00:00');

        $expiredHolds = WalletTransaction::query()
            ->where('type', WalletTransaction::TYPE_HOLD)
            ->where('status', WalletTransaction::STATUS_PENDING)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<', now())
            ->limit(3)
            ->get();

        $this->assertEquals(3, $expiredHolds->count());
    }

    public function test_command_query_ignores_non_pending_holds(): void
    {
        Carbon::setTestNow('2026-02-05 10:00:00');

        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $hold = $wallet->hold(3000)
            ->expiresInMinutes(30)
            ->execute();

        // Confirm the hold (status becomes completed)
        $hold->confirm();

        Carbon::setTestNow('2026-02-05 11:00:00');

        // Query should not find the confirmed hold
        $expiredHolds = WalletTransaction::query()
            ->where('type', WalletTransaction::TYPE_HOLD)
            ->where('status', WalletTransaction::STATUS_PENDING)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<', now())
            ->get();

        $this->assertEquals(0, $expiredHolds->count());
    }
}
