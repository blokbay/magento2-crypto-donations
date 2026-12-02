<?php
/**
 * Copyright Blokbay. Licensed under the MIT License, see LICENSE.txt.
 */
declare(strict_types=1);

namespace Blokbay\Donations\Model\Source;

use Magento\Framework\Data\OptionSourceInterface;

/**
 * Statuses of a donation.
 */
class Status implements OptionSourceInterface
{
    /**
     * @inheritdoc
     */
    public function toOptionArray()
    {
        return [
            ['value' => 'pending', 'label' => __('Waiting for payment')],
            ['value' => 'paid', 'label' => __('Paid')],
            ['value' => 'expired', 'label' => __('Not paid in time')],
        ];
    }
}
