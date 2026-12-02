<?php
/**
 * Copyright Blokbay. Licensed under the MIT License, see LICENSE.txt.
 */
declare(strict_types=1);

namespace Blokbay\Donations\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Settings of the donation form and the signed settings of each form on the page.
 */
class Config
{
    private const PATH = 'blokbay_donations/general/';

    /**
     * @param ScopeConfigInterface $scope
     * @param StoreManagerInterface $storeManager
     * @param EncryptorInterface $encryptor
     * @param Rules $rules
     */
    public function __construct(
        private readonly ScopeConfigInterface $scope,
        private readonly StoreManagerInterface $storeManager,
        private readonly EncryptorInterface $encryptor,
        private readonly Rules $rules
    ) {
    }

    /**
     * Setting value of the current store.
     *
     * @param string $key
     * @return string
     */
    public function value(string $key): string
    {
        return trim((string) $this->scope->getValue(self::PATH . $key, ScopeInterface::SCOPE_STORE));
    }

    /**
     * True when the form is enabled and the gateway has a secret key.
     *
     * @return bool
     */
    public function isActive(): bool
    {
        return $this->scope->isSetFlag(self::PATH . 'active', ScopeInterface::SCOPE_STORE)
            && (string) $this->scope->getValue('payment/blokbay/secret_key', ScopeInterface::SCOPE_WEBSITE) !== '';
    }

    /**
     * Currency of the donations: base currency of the store, '' when Blokbay does not accept it.
     *
     * @return string
     */
    public function currency(): string
    {
        $c = strtoupper((string) $this->storeManager->getStore()->getBaseCurrencyCode());
        return isset(Rules::CURRENCIES[$c]) ? $c : '';
    }

    /**
     * Form settings: from the settings, changed by the parameters of a widget.
     *
     * @param array $params amounts, purposes, allow_custom
     * @return array currency, amounts, custom, purposes
     */
    public function form(array $params = []): array
    {
        $currency = $this->currency();
        $amounts = $this->rules->amounts(trim((string) ($params['amounts'] ?? '')) !== '' ? $params['amounts']
            : $this->value('amounts'), $currency ?: 'USD');
        $purposes = $this->rules->purposes(trim((string) ($params['purposes'] ?? '')) !== '' ? $params['purposes']
            : $this->value('purposes'));
        $custom = isset($params['allow_custom']) && $params['allow_custom'] !== ''
            ? (bool) $params['allow_custom'] : $this->scope->isSetFlag(self::PATH . 'allow_custom', ScopeInterface::SCOPE_STORE);
        if (!$amounts) {
            $custom = true;
        }
        return ['currency' => $currency, 'amounts' => $amounts, 'custom' => $custom, 'purposes' => $purposes];
    }

    /**
     * Key of the signature of the form settings (derived from the store key).
     *
     * @return string
     */
    public function secret(): string
    {
        return $this->encryptor->hash('blokbay_donations_form');
    }

    /**
     * Minimum custom amount.
     *
     * @return float
     */
    public function min(): float
    {
        return max(0.0, (float) $this->value('min_amount'));
    }

    /**
     * Maximum custom amount (0 = none).
     *
     * @return float
     */
    public function max(): float
    {
        return max(0.0, (float) $this->value('max_amount'));
    }
}
