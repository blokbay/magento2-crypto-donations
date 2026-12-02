<?php
/**
 * Copyright Blokbay. Licensed under the MIT License, see LICENSE.txt.
 */
declare(strict_types=1);

namespace Blokbay\Donations\Plugin;

use Blokbay\Donations\Model\Donations;
use Blokbay\Payment\Model\Applier;

/**
 * Webhook of Blokbay_Payment (one URL for all modules): payments of donations (reference "DON-...") are applied to the
 * donation instead of an order. The signature, the account and the event were already checked by Blokbay_Payment.
 */
class ApplierPlugin
{
    /**
     * @param Donations $donations
     */
    public function __construct(private readonly Donations $donations)
    {
    }

    /**
     * Applies donation payments.
     *
     * @param Applier $subject
     * @param callable $proceed
     * @param array $payment
     * @return string
     */
    public function aroundApply(Applier $subject, callable $proceed, array $payment)
    {
        if ($this->donations->isDonationReference($payment['reference'] ?? null)) {
            return $this->donations->apply($payment);
        }
        return $proceed($payment);
    }
}
