<?php

declare(strict_types=1);

namespace Wallet\Testing;

use Illuminate\Database\Eloquent\Model;
use Wallet\Exceptions\InsufficientBalanceException;

/**
 * In-memory wallet manager for testing without database.
 */
class FakeWalletManager
{
    /**
     * @var array<int, FakeWallet>
     */
    protected array $wallets = [];

    /**
     * @var array<int, RecordedOperation>
     */
    protected array $operations = [];

    /**
     * @var array<int, FakeHold>
     */
    protected array $holds = [];

    private int $walletIdCounter = 0;

    /**
     * Create a new fake wallet.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function createWallet(array $attributes = []): FakeWallet
    {
        $id = ++$this->walletIdCounter;
        $attributes['id'] = $id;

        $wallet = new FakeWallet($attributes);
        $this->wallets[$id] = $wallet;

        return $wallet;
    }

    /**
     * Perform a deposit operation.
     *
     * @param  array<string, mixed>  $options
     */
    public function deposit(FakeWallet $wallet, int $amount, array $options = []): RecordedOperation
    {
        $wallet->balance += $amount;

        $operation = new RecordedOperation(
            type: 'deposit',
            wallet: $wallet,
            amount: $amount,
            meta: $options['meta'] ?? null,
            reference: $options['reference'] ?? null,
            referenceString: $options['reference_string'] ?? null,
            description: $options['description'] ?? null,
            performedBy: $this->resolvePerformedBy($options['performed_by'] ?? null),
        );

        $this->operations[] = $operation;

        return $operation;
    }

    /**
     * Perform a withdraw operation.
     *
     * @param  array<string, mixed>  $options
     *
     * @throws InsufficientBalanceException
     */
    public function withdraw(FakeWallet $wallet, int $amount, array $options = []): RecordedOperation
    {
        if ($wallet->getAvailableBalance() < $amount) {
            throw new InsufficientBalanceException(
                'Fake: Insufficient balance',
                $wallet->id,
                $amount,
                $wallet->getAvailableBalance()
            );
        }

        $wallet->balance -= $amount;

        $operation = new RecordedOperation(
            type: 'withdraw',
            wallet: $wallet,
            amount: $amount,
            meta: $options['meta'] ?? null,
            reference: $options['reference'] ?? null,
            referenceString: $options['reference_string'] ?? null,
            description: $options['description'] ?? null,
            performedBy: $this->resolvePerformedBy($options['performed_by'] ?? null),
        );

        $this->operations[] = $operation;

        return $operation;
    }

    /**
     * Perform a transfer operation.
     *
     * @param  array<string, mixed>  $options
     *
     * @throws InsufficientBalanceException
     */
    public function transfer(FakeWallet $source, FakeWallet $target, int $amount, array $options = []): RecordedOperation
    {
        if ($source->getAvailableBalance() < $amount) {
            throw new InsufficientBalanceException(
                'Fake: Insufficient balance for transfer',
                $source->id,
                $amount,
                $source->getAvailableBalance()
            );
        }

        $source->balance -= $amount;
        $target->balance += $amount;

        $operation = new RecordedOperation(
            type: 'transfer',
            wallet: $source,
            targetWallet: $target,
            amount: $amount,
            meta: $options['meta'] ?? null,
            reference: $options['reference'] ?? null,
            referenceString: $options['reference_string'] ?? null,
            description: $options['description'] ?? null,
            performedBy: $this->resolvePerformedBy($options['performed_by'] ?? null),
        );

        $this->operations[] = $operation;

        return $operation;
    }

    /**
     * Create a hold on wallet funds.
     *
     * @param  array<string, mixed>  $options
     *
     * @throws InsufficientBalanceException
     */
    public function hold(FakeWallet $wallet, int $amount, array $options = []): FakeHold
    {
        if ($wallet->getAvailableBalance() < $amount) {
            throw new InsufficientBalanceException(
                'Fake: Insufficient balance for hold',
                $wallet->id,
                $amount,
                $wallet->getAvailableBalance()
            );
        }

        $wallet->held_amount += $amount;

        $hold = new FakeHold($wallet, $amount, $options);
        $this->holds[$hold->id] = $hold;

        $operation = new RecordedOperation(
            type: 'hold',
            wallet: $wallet,
            amount: $amount,
            meta: $options['meta'] ?? null,
            reference: $options['reference'] ?? null,
            referenceString: $options['reference_string'] ?? null,
            description: $options['description'] ?? null,
            performedBy: $this->resolvePerformedBy($options['performed_by'] ?? null),
            hold: $hold,
        );

        $this->operations[] = $operation;

        return $hold;
    }

    /**
     * Get all recorded operations.
     *
     * @return array<int, RecordedOperation>
     */
    public function getOperations(): array
    {
        return $this->operations;
    }

    /**
     * Get all created wallets.
     *
     * @return array<int, FakeWallet>
     */
    public function getWallets(): array
    {
        return $this->wallets;
    }

    /**
     * Get all holds.
     *
     * @return array<int, FakeHold>
     */
    public function getHolds(): array
    {
        return $this->holds;
    }

    /**
     * Reset the fake manager state.
     */
    public function reset(): void
    {
        $this->wallets = [];
        $this->operations = [];
        $this->holds = [];
        $this->walletIdCounter = 0;
        FakeHold::resetIdCounter();
    }

    /**
     * Resolve performed_by to an integer ID.
     */
    protected function resolvePerformedBy(Model|int|null $performer): ?int
    {
        if ($performer === null) {
            return null;
        }

        return $performer instanceof Model
            ? (int) $performer->getKey()
            : $performer;
    }
}
