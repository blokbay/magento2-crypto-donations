<?php
/**
 * Copyright Blokbay. Licensed under the MIT License, see LICENSE.txt.
 */
declare(strict_types=1);

namespace Blokbay\Donations\Model;

/**
 * Amount rules of a donation form: pure functions, no Magento calls (unit tested).
 *
 * The form carries its settings (currency, suggested amounts, custom amount allowed, purposes) signed with a key of
 * the store. The donor only sends the index of a suggested amount or a custom amount, which is checked against the
 * minimum and maximum: a changed amount, currency or purpose in the page is refused.
 */
class Rules
{
    public const MAX_AMOUNTS = 8;
    public const MAX_PURPOSES = 12;

    /**
     * Currencies accepted by Blokbay with their decimals (same list as Blokbay_Payment).
     */
    public const CURRENCIES = ['USD' => 2, 'EUR' => 2, 'GBP' => 2, 'CHF' => 2, 'JPY' => 0, 'CAD' => 2, 'AUD' => 2,
        'SGD' => 2, 'HKD' => 2, 'AED' => 2];

    /**
     * Decimal amount as text with the decimals of the currency, or '' when not a positive number.
     *
     * @param mixed $value
     * @param string $currency
     * @return string
     */
    public function amount($value, string $currency): string
    {
        $dec = self::CURRENCIES[strtoupper($currency)] ?? 2;
        $s = trim(str_replace(',', '.', is_scalar($value) ? (string) $value : ''));
        if (!preg_match('/^\d{1,9}(\.\d{1,' . max(1, $dec) . '})?$/', $s) || ($dec === 0 && strpos($s, '.') !== false)) {
            return '';
        }
        if ((float) $s <= 0) {
            return '';
        }
        return number_format((float) $s, $dec, '.', '');
    }

    /**
     * Suggested amounts from "10, 25, 50": valid, unique, sorted, at most 8.
     *
     * @param mixed $value
     * @param string $currency
     * @return string[]
     */
    public function amounts($value, string $currency): array
    {
        $out = [];
        foreach (is_array($value) ? $value : explode(',', (string) $value) as $v) {
            $a = $this->amount($v, $currency);
            if ($a !== '') {
                $out[$a] = $a;
            }
        }
        usort($out, static function ($x, $y) {
            return (float) $x <=> (float) $y;
        });
        return array_slice(array_values($out), 0, self::MAX_AMOUNTS);
    }

    /**
     * Purposes from one per line (or comma separated): plain text, at most 80 characters each, at most 12.
     *
     * @param mixed $value
     * @return string[]
     */
    public function purposes($value): array
    {
        $items = is_array($value) ? $value : preg_split('/\r\n|\r|\n|,/', (string) $value);
        $out = [];
        foreach ($items ?: [] as $p) {
            $p = trim((string) preg_replace('/[\x00-\x1F\x7F<>]/u', '', strip_tags((string) $p)));
            $p = function_exists('mb_substr') ? mb_substr($p, 0, 80) : substr($p, 0, 80);
            if ($p !== '' && !in_array($p, $out, true)) {
                $out[] = $p;
            }
        }
        return array_slice($out, 0, self::MAX_PURPOSES);
    }

    /**
     * Form settings as a signed string: base64(JSON).HMAC.
     *
     * @param array $cfg currency, amounts, custom, purposes
     * @param string $secret
     * @return string
     */
    public function pack(array $cfg, string $secret): string
    {
        $data = base64_encode((string) json_encode([
            strtoupper((string) $cfg['currency']),
            array_values($cfg['amounts']),
            !empty($cfg['custom']) ? 1 : 0,
            array_values($cfg['purposes']),
        ]));
        return $data . '.' . hash_hmac('sha256', $data, $secret);
    }

    /**
     * Signed form settings, or null when the signature does not match or the content is not valid.
     *
     * @param string $packed
     * @param string $secret
     * @return array|null
     */
    public function unpack(string $packed, string $secret): ?array
    {
        $parts = explode('.', $packed);
        if (count($parts) !== 2 || $secret === '' || !hash_equals(hash_hmac('sha256', $parts[0], $secret), $parts[1])) {
            return null;
        }
        $raw = json_decode((string) base64_decode($parts[0], true), true);
        if (!is_array($raw) || count($raw) !== 4 || !isset(self::CURRENCIES[$raw[0]])) {
            return null;
        }
        return [
            'currency' => $raw[0],
            'amounts' => $this->amounts($raw[1], $raw[0]),
            'custom' => (bool) $raw[2],
            'purposes' => $this->purposes($raw[3]),
        ];
    }

    /**
     * Amount chosen by the donor, or '' when it is not accepted.
     *
     * $choice is the index of a suggested amount or "custom"; a custom amount must be allowed and between the minimum
     * (at least 1) and the maximum (0 = no maximum).
     *
     * @param array $cfg
     * @param mixed $choice
     * @param mixed $custom
     * @param float $min
     * @param float $max
     * @return string
     */
    public function chosen(array $cfg, $choice, $custom, float $min, float $max): string
    {
        $choice = is_scalar($choice) ? (string) $choice : '';
        if ($choice !== 'custom') {
            return ctype_digit($choice) && isset($cfg['amounts'][(int) $choice]) ? (string) $cfg['amounts'][(int) $choice]
                : '';
        }
        if (empty($cfg['custom'])) {
            return '';
        }
        $value = $this->amount($custom, (string) $cfg['currency']);
        if ($value === '' || (float) $value < max($min, 1) || ($max > 0 && (float) $value > $max)) {
            return '';
        }
        return $value;
    }

    /**
     * Purpose chosen by the donor: the only purpose, the one at the index, or '' when there is none.
     *
     * @param array $cfg
     * @param mixed $choice
     * @return string|null null when the index is not valid
     */
    public function purpose(array $cfg, $choice): ?string
    {
        $list = $cfg['purposes'] ?? [];
        if (!$list) {
            return '';
        }
        if (count($list) === 1) {
            return $list[0];
        }
        $choice = is_scalar($choice) ? (string) $choice : '';
        return ctype_digit($choice) && isset($list[(int) $choice]) ? $list[(int) $choice] : null;
    }
}
