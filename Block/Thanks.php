<?php
/**
 * Copyright Blokbay. Licensed under the MIT License, see LICENSE.txt.
 */
declare(strict_types=1);

namespace Blokbay\Donations\Block;

use Blokbay\Donations\Model\Config;
use Blokbay\Donations\Model\Donations;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;

/**
 * Thank-you page after the payment.
 */
class Thanks extends Template
{
    /**
     * @var array|null|false
     */
    private $row = false;

    /**
     * @param Context $context
     * @param Donations $donations
     * @param Config $config
     * @param Form $form
     * @param array $data
     */
    public function __construct(
        Context $context,
        private readonly Donations $donations,
        private readonly Config $config,
        private readonly Form $form,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * Donation of the page, checked with the API if still waiting; null when the link is not valid.
     *
     * @return array|null
     */
    public function getDonation(): ?array
    {
        if ($this->row === false) {
            $row = $this->donations->forThanks(
                (int) $this->getRequest()->getParam('d'),
                (string) $this->getRequest()->getParam('t')
            );
            $this->row = $row ? $this->donations->check($row) : null;
        }
        return $this->row;
    }

    /**
     * Thank-you message of the settings.
     *
     * @return string
     */
    public function getThanks(): string
    {
        return $this->config->value('thanks');
    }

    /**
     * Amount with the currency symbol.
     *
     * @param array $row
     * @return string
     */
    public function money(array $row): string
    {
        $dec = \Blokbay\Donations\Model\Rules::CURRENCIES[$row['currency']] ?? 2;
        return $this->form->money(number_format((float) $row['amount'], $dec, '.', ''), (string) $row['currency']);
    }
}
