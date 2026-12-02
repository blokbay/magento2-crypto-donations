<?php
/**
 * Copyright Blokbay. Licensed under the MIT License, see LICENSE.txt.
 */
declare(strict_types=1);

namespace Blokbay\Donations\Block;

use Blokbay\Donations\Model\Config;
use Blokbay\Donations\Model\Rules;
use Blokbay\Payment\Model\ConnectCore;
use Magento\Framework\FlagManager;
use Magento\Framework\Locale\CurrencyInterface;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;
use Magento\Widget\Block\BlockInterface;

/**
 * "Donate in crypto" form: page /blokbaydonate and CMS widget. The settings of the form are signed in a hidden field.
 */
class Form extends Template implements BlockInterface
{
    /**
     * @var string
     */
    protected $_template = 'Blokbay_Donations::form.phtml';

    /**
     * @param Context $context
     * @param Config $config
     * @param Rules $rules
     * @param CurrencyInterface $localeCurrency
     * @param FlagManager $flags
     * @param array $data
     */
    public function __construct(
        Context $context,
        private readonly Config $config,
        private readonly Rules $rules,
        private readonly CurrencyInterface $localeCurrency,
        private readonly FlagManager $flags,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * True when the form can be shown.
     *
     * @return bool
     */
    public function isAvailable(): bool
    {
        return $this->config->isActive() && $this->config->currency() !== '';
    }

    /**
     * Settings of this form (settings of the store changed by the widget parameters).
     *
     * @return array
     */
    public function getForm(): array
    {
        return $this->config->form([
            'amounts' => (string) $this->getData('amounts'),
            'purposes' => (string) $this->getData('purposes'),
            'allow_custom' => $this->getData('allow_custom') === null ? '' : (string) $this->getData('allow_custom'),
        ]);
    }

    /**
     * Signed settings for the hidden field.
     *
     * @param array $form
     * @return string
     */
    public function getSigned(array $form): string
    {
        return $this->rules->pack($form, $this->config->secret());
    }

    /**
     * Text of a setting, or the value given to the widget.
     *
     * @param string $key
     * @return string
     */
    public function text(string $key): string
    {
        $own = trim((string) $this->getData($key));
        $text = $own !== '' ? $own : $this->config->value($key);
        if ($key === 'intro') {
            // Only the coins the Blokbay account can receive (saved by the status panel of the admin).
            $coins = $this->flags->getFlagData('blokbay_connect_coins');
            $text = ConnectCore::onlyMyCoins($text, is_array($coins) ? $coins : []);
        }
        return $text;
    }

    /**
     * Amount with the currency symbol.
     *
     * @param string $amount
     * @param string $currency
     * @return string
     */
    public function money(string $amount, string $currency): string
    {
        try {
            $precision = Rules::CURRENCIES[$currency] ?? 2;
            return $this->localeCurrency->getCurrency($currency)->toCurrency($amount, ['precision' => $precision]);
        } catch (\Exception $e) {
            return $amount . ' ' . $currency;
        }
    }

    /**
     * Minimum and maximum of a custom amount.
     *
     * @return array [min, max]
     */
    public function limits(): array
    {
        return [max(1.0, $this->config->min()), $this->config->max()];
    }

    /**
     * Address of the form.
     *
     * @return string
     */
    public function getActionUrl(): string
    {
        return $this->getUrl('blokbaydonate/index/start', ['_secure' => $this->getRequest()->isSecure()]);
    }

    /**
     * Unique id of the form on the page.
     *
     * @return string
     */
    public function uid(): string
    {
        return 'bbd-' . substr(hash('sha256', (string) $this->getNameInLayout() . spl_object_id($this)), 0, 8);
    }
}
