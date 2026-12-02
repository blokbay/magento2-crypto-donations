<?php
/**
 * Copyright Blokbay. Licensed under the MIT License, see LICENSE.txt.
 */
declare(strict_types=1);

namespace Blokbay\Donations\Model;

use Magento\Framework\Model\AbstractModel;

/**
 * One crypto donation (row of blokbay_donation).
 */
class Donation extends AbstractModel
{
    /**
     * @inheritdoc
     */
    protected function _construct()
    {
        $this->_init(ResourceModel\Donation::class);
    }
}
