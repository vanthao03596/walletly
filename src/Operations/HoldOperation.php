<?php

declare(strict_types=1);

namespace Wallet\Operations;

use DateTimeInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Wallet\Events\HoldCreated;
use Wallet\Exceptions\InsufficientBalanceException;
use Wallet\Exceptions\InvalidAmountException;
use Wallet\Models\PendingTransaction;
use Wallet\Models\Wallet;
use Wallet\Models\WalletTransaction;
use Wallet\Operations\Concerns\HasDescription;
use Wallet\Operations\Concerns\HasMeta;
use Wallet\Operations\Concerns\HasPerformedBy;
use Wallet\Operations\Concerns\HasReference;
use Wallet\Support\DeadlockRetryHandler;

/**
 * Fluent builder for hold operations.
 */
class HoldOperation
{
    use HasDescription;
    use HasMeta;
    use HasPerformedBy;
    use HasReference;

    protected ?Carbon $expiresAt = null;

    /**
     * Create a new hold operation.
     *
     * @throws InvalidAmountException
     */
    public function __construct(
        protected Wallet $wallet,
        protected int $amount
    ) {
        if ($amount <= 0) {
            throw new InvalidAmountException('Hold amount must be positive', $amount);
        }
    }

    /**
     * Set when the hold expires.
     */
    public function expiresAt(Carbon|DateTimeInterface $expiresAt): static
    {
        $this->expiresAt = Carbon::instance($expiresAt);

        return $this;
    }

    /**
     * Set hold to expire in given hours.
     */
    public function expiresInHours(int $hours): static
    {
        $this->expiresAt = now()->addHours($hours);

        return $this;
    }

    /**
     * Set hold to expire in given minutes.
     */
    public function expiresInMinutes(int $minutes): static
    {
        $this->expiresAt = now()->addMinutes($minutes);

        return $this;
    }

    /**
     * Execute the hold operation.
     */
    public function execute(): PendingTransaction
    {
        return DeadlockRetryHandler::execute(function () {
            return DB::transaction(function () {
                // Lock wallet for update
                /** @var Wallet $wallet */
                $wallet = Wallet::lockForUpdate()
                    ->where('id', $this->wallet->id)
                    ->first();

                // Check available balance
                $availableBalance = $wallet->balance - $wallet->held_amount;

                if ($availableBalance < $this->amount) {
                    throw new InsufficientBalanceException(
                        'Insufficient balance for hold',
                        $wallet->id,
                        $this->amount,
                        $availableBalance
                    );
                }

                // Increment held_amount
                $wallet->increment('held_amount', $this->amount);

                // Apply default expiry if configured
                $expiresAt = $this->expiresAt;
                if ($expiresAt === null) {
                    $defaultHours = config('wallet.holds.default_expiry_hours');
                    if ($defaultHours !== null) {
                        $expiresAt = now()->addHours((int) $defaultHours);
                    }
                }

                // Create pending transaction (hold)
                // We need to create it without the global scope
                $transaction = new PendingTransaction;
                $transaction->fill([
                    'wallet_id' => $wallet->id,
                    'type' => WalletTransaction::TYPE_HOLD,
                    'status' => WalletTransaction::STATUS_PENDING,
                    'amount' => $this->amount,
                    'balance_before' => $wallet->balance,
                    'balance_after' => $wallet->balance, // Balance doesn't change yet
                    'reference_type' => $this->reference?->getMorphClass(),
                    'reference_id' => $this->reference?->getKey(),
                    'reference_string' => $this->referenceString,
                    'description' => $this->description,
                    'meta' => $this->meta,
                    'performed_by' => $this->performedBy,
                    'expires_at' => $expiresAt,
                ]);
                $transaction->save();

                // Refresh the original wallet instance
                $this->wallet->refresh();

                // Fire event
                if (config('wallet.events.hold_created', true)) {
                    event(new HoldCreated($wallet, $transaction, $this->performedBy));
                }

                return $transaction;
            });
        });
    }
}
