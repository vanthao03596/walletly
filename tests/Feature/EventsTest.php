<?php

declare(strict_types=1);

namespace Wallet\Tests\Feature;

use Illuminate\Support\Facades\Event;
use Wallet\Events\BalanceChanged;
use Wallet\Events\Deposited;
use Wallet\Events\HoldCancelled;
use Wallet\Events\HoldConfirmed;
use Wallet\Events\HoldCreated;
use Wallet\Events\TransferCompleted;
use Wallet\Events\TransferInitiated;
use Wallet\Events\WalletCreated;
use Wallet\Events\Withdrawn;
use Wallet\Tests\TestCase;

class EventsTest extends TestCase
{
    // =========================================================================
    // Deposit Events Tests
    // =========================================================================

    public function test_deposit_dispatches_deposited_event(): void
    {
        Event::fake([Deposited::class]);

        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 0]);
        $wallet->deposit(5000)->execute();

        Event::assertDispatched(Deposited::class);
    }

    public function test_deposited_event_contains_wallet(): void
    {
        Event::fake([Deposited::class]);

        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 0]);
        $wallet->deposit(5000)->execute();

        Event::assertDispatched(Deposited::class, function ($event) use ($wallet) {
            return $event->wallet->id === $wallet->id;
        });
    }

    public function test_deposited_event_contains_transaction(): void
    {
        Event::fake([Deposited::class]);

        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 0]);
        $wallet->deposit(5000)->execute();

        Event::assertDispatched(Deposited::class, function ($event) {
            return $event->transaction->amount === 5000;
        });
    }

    public function test_deposited_event_contains_performed_by(): void
    {
        Event::fake([Deposited::class]);

        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 0]);
        $wallet->deposit(5000)->performedBy(42)->execute();

        Event::assertDispatched(Deposited::class, function ($event) {
            return $event->performedBy === 42;
        });
    }

    public function test_deposited_event_respects_config_toggle(): void
    {
        Event::fake([Deposited::class]);

        config(['wallet.events.deposited' => false]);

        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 0]);
        $wallet->deposit(5000)->execute();

        Event::assertNotDispatched(Deposited::class);
    }

    // =========================================================================
    // Balance Changed Events Tests
    // =========================================================================

    public function test_deposit_dispatches_balance_changed_event(): void
    {
        Event::fake([BalanceChanged::class]);

        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 0]);
        $wallet->deposit(5000)->execute();

        Event::assertDispatched(BalanceChanged::class);
    }

    public function test_balance_changed_event_contains_wallet(): void
    {
        Event::fake([BalanceChanged::class]);

        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 0]);
        $wallet->deposit(5000)->execute();

        Event::assertDispatched(BalanceChanged::class, function ($event) use ($wallet) {
            return $event->wallet->id === $wallet->id;
        });
    }

    public function test_balance_changed_respects_config_toggle(): void
    {
        Event::fake([BalanceChanged::class]);

        config(['wallet.events.balance_changed' => false]);

        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 0]);
        $wallet->deposit(5000)->execute();

        Event::assertNotDispatched(BalanceChanged::class);
    }

    // =========================================================================
    // Withdraw Events Tests
    // =========================================================================

    public function test_withdraw_dispatches_withdrawn_event(): void
    {
        Event::fake([Withdrawn::class]);

        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $wallet->withdraw(3000)->execute();

        Event::assertDispatched(Withdrawn::class);
    }

    public function test_withdrawn_event_contains_wallet(): void
    {
        Event::fake([Withdrawn::class]);

        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $wallet->withdraw(3000)->execute();

        Event::assertDispatched(Withdrawn::class, function ($event) use ($wallet) {
            return $event->wallet->id === $wallet->id;
        });
    }

    public function test_withdrawn_event_contains_transaction(): void
    {
        Event::fake([Withdrawn::class]);

        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $wallet->withdraw(3000)->execute();

        Event::assertDispatched(Withdrawn::class, function ($event) {
            return $event->transaction->amount === 3000;
        });
    }

    public function test_withdrawn_event_contains_performed_by(): void
    {
        Event::fake([Withdrawn::class]);

        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $wallet->withdraw(3000)->performedBy(55)->execute();

        Event::assertDispatched(Withdrawn::class, function ($event) {
            return $event->performedBy === 55;
        });
    }

    public function test_withdrawn_event_respects_config_toggle(): void
    {
        Event::fake([Withdrawn::class]);

        config(['wallet.events.withdrawn' => false]);

        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $wallet->withdraw(3000)->execute();

        Event::assertNotDispatched(Withdrawn::class);
    }

    public function test_withdraw_dispatches_balance_changed_event(): void
    {
        Event::fake([BalanceChanged::class]);

        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $wallet->withdraw(3000)->execute();

        Event::assertDispatched(BalanceChanged::class);
    }

    // =========================================================================
    // Transfer Events Tests
    // =========================================================================

    public function test_transfer_dispatches_initiated_event(): void
    {
        Event::fake([TransferInitiated::class]);

        $sender = $this->createUser(['email' => 'sender@test.com']);
        $receiver = $this->createUser(['email' => 'receiver@test.com']);
        $senderWallet = $sender->createWallet('default', ['balance' => 10000]);
        $receiverWallet = $receiver->createWallet('default', ['balance' => 0]);

        $senderWallet->transfer(3000)->to($receiverWallet)->execute();

        Event::assertDispatched(TransferInitiated::class);
    }

    public function test_initiated_event_contains_source_wallet(): void
    {
        Event::fake([TransferInitiated::class]);

        $sender = $this->createUser(['email' => 'sender@test.com']);
        $receiver = $this->createUser(['email' => 'receiver@test.com']);
        $senderWallet = $sender->createWallet('default', ['balance' => 10000]);
        $receiverWallet = $receiver->createWallet('default', ['balance' => 0]);

        $senderWallet->transfer(3000)->to($receiverWallet)->execute();

        Event::assertDispatched(TransferInitiated::class, function ($event) use ($senderWallet) {
            return $event->sourceWallet->id === $senderWallet->id;
        });
    }

    public function test_initiated_event_contains_target_wallet(): void
    {
        Event::fake([TransferInitiated::class]);

        $sender = $this->createUser(['email' => 'sender@test.com']);
        $receiver = $this->createUser(['email' => 'receiver@test.com']);
        $senderWallet = $sender->createWallet('default', ['balance' => 10000]);
        $receiverWallet = $receiver->createWallet('default', ['balance' => 0]);

        $senderWallet->transfer(3000)->to($receiverWallet)->execute();

        Event::assertDispatched(TransferInitiated::class, function ($event) use ($receiverWallet) {
            return $event->targetWallet->id === $receiverWallet->id;
        });
    }

    public function test_initiated_event_contains_amount(): void
    {
        Event::fake([TransferInitiated::class]);

        $sender = $this->createUser(['email' => 'sender@test.com']);
        $receiver = $this->createUser(['email' => 'receiver@test.com']);
        $senderWallet = $sender->createWallet('default', ['balance' => 10000]);
        $receiverWallet = $receiver->createWallet('default', ['balance' => 0]);

        $senderWallet->transfer(3000)->to($receiverWallet)->execute();

        Event::assertDispatched(TransferInitiated::class, function ($event) {
            return $event->amount === 3000;
        });
    }

    public function test_transfer_dispatches_completed_event(): void
    {
        Event::fake([TransferCompleted::class]);

        $sender = $this->createUser(['email' => 'sender@test.com']);
        $receiver = $this->createUser(['email' => 'receiver@test.com']);
        $senderWallet = $sender->createWallet('default', ['balance' => 10000]);
        $receiverWallet = $receiver->createWallet('default', ['balance' => 0]);

        $senderWallet->transfer(3000)->to($receiverWallet)->execute();

        Event::assertDispatched(TransferCompleted::class);
    }

    public function test_completed_event_contains_wallets(): void
    {
        Event::fake([TransferCompleted::class]);

        $sender = $this->createUser(['email' => 'sender@test.com']);
        $receiver = $this->createUser(['email' => 'receiver@test.com']);
        $senderWallet = $sender->createWallet('default', ['balance' => 10000]);
        $receiverWallet = $receiver->createWallet('default', ['balance' => 0]);

        $senderWallet->transfer(3000)->to($receiverWallet)->execute();

        Event::assertDispatched(TransferCompleted::class, function ($event) use ($senderWallet, $receiverWallet) {
            return $event->sourceWallet->id === $senderWallet->id
                && $event->targetWallet->id === $receiverWallet->id;
        });
    }

    public function test_transfer_events_respect_config_toggle(): void
    {
        Event::fake([TransferInitiated::class, TransferCompleted::class]);

        config(['wallet.events.transferred' => false]);

        $sender = $this->createUser(['email' => 'sender@test.com']);
        $receiver = $this->createUser(['email' => 'receiver@test.com']);
        $senderWallet = $sender->createWallet('default', ['balance' => 10000]);
        $receiverWallet = $receiver->createWallet('default', ['balance' => 0]);

        $senderWallet->transfer(3000)->to($receiverWallet)->execute();

        Event::assertNotDispatched(TransferInitiated::class);
        Event::assertNotDispatched(TransferCompleted::class);
    }

    // =========================================================================
    // Hold Events Tests
    // =========================================================================

    public function test_hold_dispatches_hold_created_event(): void
    {
        Event::fake([HoldCreated::class]);

        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $wallet->hold(3000)->execute();

        Event::assertDispatched(HoldCreated::class);
    }

    public function test_hold_created_contains_wallet(): void
    {
        Event::fake([HoldCreated::class]);

        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $wallet->hold(3000)->execute();

        Event::assertDispatched(HoldCreated::class, function ($event) use ($wallet) {
            return $event->wallet->id === $wallet->id;
        });
    }

    public function test_hold_created_contains_pending_transaction(): void
    {
        Event::fake([HoldCreated::class]);

        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $wallet->hold(3000)->execute();

        Event::assertDispatched(HoldCreated::class, function ($event) {
            return $event->hold->amount === 3000;
        });
    }

    public function test_hold_created_contains_performed_by(): void
    {
        Event::fake([HoldCreated::class]);

        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $wallet->hold(3000)->performedBy(77)->execute();

        Event::assertDispatched(HoldCreated::class, function ($event) {
            return $event->performedBy === 77;
        });
    }

    public function test_hold_created_respects_config_toggle(): void
    {
        Event::fake([HoldCreated::class]);

        config(['wallet.events.hold_created' => false]);

        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $wallet->hold(3000)->execute();

        Event::assertNotDispatched(HoldCreated::class);
    }

    // =========================================================================
    // Hold Confirmed Events Tests
    // =========================================================================

    public function test_confirm_dispatches_hold_confirmed_event(): void
    {
        Event::fake([HoldConfirmed::class]);

        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $hold = $wallet->hold(3000)->execute();
        $hold->confirm();

        Event::assertDispatched(HoldConfirmed::class);
    }

    public function test_hold_confirmed_contains_wallet(): void
    {
        Event::fake([HoldConfirmed::class]);

        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $hold = $wallet->hold(3000)->execute();
        $hold->confirm();

        Event::assertDispatched(HoldConfirmed::class, function ($event) use ($wallet) {
            return $event->wallet->id === $wallet->id;
        });
    }

    public function test_hold_confirmed_contains_original_hold(): void
    {
        Event::fake([HoldConfirmed::class]);

        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $hold = $wallet->hold(3000)->execute();
        $hold->confirm();

        Event::assertDispatched(HoldConfirmed::class, function ($event) use ($hold) {
            return $event->hold->id === $hold->id;
        });
    }

    public function test_hold_confirmed_contains_confirm_transaction(): void
    {
        Event::fake([HoldConfirmed::class]);

        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $hold = $wallet->hold(3000)->execute();
        $hold->confirm();

        Event::assertDispatched(HoldConfirmed::class, function ($event) {
            return $event->confirmTransaction !== null;
        });
    }

    public function test_hold_confirmed_respects_config_toggle(): void
    {
        Event::fake([HoldConfirmed::class]);

        config(['wallet.events.hold_confirmed' => false]);

        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $hold = $wallet->hold(3000)->execute();
        $hold->confirm();

        Event::assertNotDispatched(HoldConfirmed::class);
    }

    // =========================================================================
    // Hold Cancelled Events Tests
    // =========================================================================

    public function test_cancel_dispatches_hold_cancelled_event(): void
    {
        Event::fake([HoldCancelled::class]);

        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $hold = $wallet->hold(3000)->execute();
        $hold->cancel();

        Event::assertDispatched(HoldCancelled::class);
    }

    public function test_hold_cancelled_contains_wallet(): void
    {
        Event::fake([HoldCancelled::class]);

        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $hold = $wallet->hold(3000)->execute();
        $hold->cancel();

        Event::assertDispatched(HoldCancelled::class, function ($event) use ($wallet) {
            return $event->wallet->id === $wallet->id;
        });
    }

    public function test_hold_cancelled_contains_original_hold(): void
    {
        Event::fake([HoldCancelled::class]);

        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $hold = $wallet->hold(3000)->execute();
        $hold->cancel();

        Event::assertDispatched(HoldCancelled::class, function ($event) use ($hold) {
            return $event->hold->id === $hold->id;
        });
    }

    public function test_hold_cancelled_contains_cancel_transaction(): void
    {
        Event::fake([HoldCancelled::class]);

        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $hold = $wallet->hold(3000)->execute();
        $hold->cancel();

        Event::assertDispatched(HoldCancelled::class, function ($event) {
            return $event->cancelTransaction !== null;
        });
    }

    public function test_hold_cancelled_respects_config_toggle(): void
    {
        Event::fake([HoldCancelled::class]);

        config(['wallet.events.hold_cancelled' => false]);

        $user = $this->createUser();
        $wallet = $user->createWallet('default', ['balance' => 10000]);
        $hold = $wallet->hold(3000)->execute();
        $hold->cancel();

        Event::assertNotDispatched(HoldCancelled::class);
    }

    // =========================================================================
    // Wallet Created Events Tests
    // =========================================================================

    public function test_create_wallet_dispatches_wallet_created_event(): void
    {
        Event::fake([WalletCreated::class]);

        $user = $this->createUser();
        $user->createWallet('main');

        Event::assertDispatched(WalletCreated::class);
    }

    public function test_wallet_created_contains_wallet(): void
    {
        Event::fake([WalletCreated::class]);

        $user = $this->createUser();
        $wallet = $user->createWallet('main');

        Event::assertDispatched(WalletCreated::class, function ($event) use ($wallet) {
            return $event->wallet->id === $wallet->id;
        });
    }

    public function test_wallet_created_contains_performed_by(): void
    {
        Event::fake([WalletCreated::class]);

        $user = $this->createUser();
        $user->createWallet('main', ['performed_by' => 88]);

        Event::assertDispatched(WalletCreated::class, function ($event) {
            return $event->performedBy === 88;
        });
    }
}
