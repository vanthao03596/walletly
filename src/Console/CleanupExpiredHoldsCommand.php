<?php

declare(strict_types=1);

namespace Wallet\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Wallet\Events\HoldExpired;
use Wallet\Models\PendingTransaction;
use Wallet\Models\Wallet;
use Wallet\Models\WalletTransaction;

/**
 * Artisan command to cleanup expired holds.
 */
class CleanupExpiredHoldsCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'wallet:cleanup-holds
                            {--dry-run : Show what would be cleaned up without making changes}
                            {--limit=100 : Maximum number of holds to process}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Cancel expired wallet holds and release held funds';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        if (! config('wallet.holds.cleanup_expired', true)) {
            $this->warn('Hold cleanup is disabled in config. Enable wallet.holds.cleanup_expired to use this command.');

            return self::SUCCESS;
        }

        $isDryRun = $this->option('dry-run');
        $limit = (int) $this->option('limit');

        // Validate limit
        if ($limit < 1) {
            $this->error('Limit must be at least 1');

            return self::FAILURE;
        }

        $this->info($isDryRun ? 'Running in dry-run mode...' : 'Cleaning up expired holds...');

        // Get expired holds (bypass global scope to get all pending holds)
        $expiredHolds = WalletTransaction::query()
            ->where('type', WalletTransaction::TYPE_HOLD)
            ->where('status', WalletTransaction::STATUS_PENDING)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<', now())
            ->limit($limit)
            ->get();

        if ($expiredHolds->isEmpty()) {
            $this->info('No expired holds found.');

            return self::SUCCESS;
        }

        $this->info("Found {$expiredHolds->count()} expired hold(s).");

        $processed = 0;
        $errors = 0;

        /** @var WalletTransaction $hold */
        foreach ($expiredHolds as $hold) {
            if ($isDryRun) {
                $this->line("  Would cancel hold #{$hold->id} (wallet #{$hold->wallet_id}, amount: {$hold->amount})");
                $processed++;

                continue;
            }

            try {
                $this->cancelExpiredHold($hold);
                $this->line("  Cancelled hold #{$hold->id} (wallet #{$hold->wallet_id}, amount: {$hold->amount})");
                $processed++;
            } catch (\Throwable $e) {
                $this->error("  Failed to cancel hold #{$hold->id}: {$e->getMessage()}");
                $errors++;
            }
        }

        $this->newLine();
        $this->info("Processed: {$processed}, Errors: {$errors}");

        return $errors > 0 ? self::FAILURE : self::SUCCESS;
    }

    /**
     * Cancel an expired hold.
     */
    protected function cancelExpiredHold(WalletTransaction $hold): void
    {
        DB::transaction(function () use ($hold) {
            /** @var Wallet|null $wallet */
            $wallet = Wallet::lockForUpdate()
                ->where('id', $hold->wallet_id)
                ->first();

            // Check if wallet exists
            if ($wallet === null) {
                throw new \RuntimeException("Wallet #{$hold->wallet_id} not found or deleted");
            }

            // Re-check hold status after acquiring wallet lock (race condition protection)
            $currentHold = WalletTransaction::lockForUpdate()
                ->where('id', $hold->id)
                ->first();

            if ($currentHold === null || $currentHold->status !== WalletTransaction::STATUS_PENDING) {
                // Hold already processed by another process, skip silently
                return;
            }

            // Validate held_amount before decrementing
            if ($wallet->held_amount < $hold->amount) {
                throw new \RuntimeException(
                    "Wallet #{$wallet->id} held_amount ({$wallet->held_amount}) is less than hold amount ({$hold->amount})"
                );
            }

            // Release held amount
            $wallet->decrement('held_amount', $hold->amount);

            // Update hold status
            $hold->update(['status' => WalletTransaction::STATUS_CANCELLED]);

            // Create cancel transaction
            $meta = $hold->expires_at ? ['expired_at' => $hold->expires_at->toIso8601String()] : null;
            WalletTransaction::create([
                'wallet_id' => $wallet->id,
                'type' => WalletTransaction::TYPE_CANCEL,
                'status' => WalletTransaction::STATUS_COMPLETED,
                'amount' => $hold->amount,
                'balance_before' => $wallet->balance,
                'balance_after' => $wallet->balance,
                'related_transaction_id' => $hold->id,
                'description' => 'Hold expired and auto-cancelled',
                'meta' => $meta,
            ]);

            // Cast to PendingTransaction for event
            $pendingHold = PendingTransaction::withoutGlobalScopes()->find($hold->id);

            // Fire event
            event(new HoldExpired($wallet, $pendingHold));
        });
    }
}
