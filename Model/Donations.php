<?php
/**
 * Copyright Blokbay. Licensed under the MIT License, see LICENSE.txt.
 */
declare(strict_types=1);

namespace Blokbay\Donations\Model;

use Blokbay\Payment\Model\Api;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Math\Random;
use Magento\Framework\UrlInterface;
use Magento\Framework\Validator\EmailAddress;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Donations: checked form, record, Blokbay payment (client of Blokbay_Payment), webhook and return page.
 */
class Donations
{
    public const PREFIX = 'DON-';
    private const TABLE = 'blokbay_donation';
    private const RATE = 10;

    /**
     * @param Api $api
     * @param Config $config
     * @param Rules $rules
     * @param ResourceConnection $resource
     * @param UrlInterface $url
     * @param StoreManagerInterface $storeManager
     * @param Random $random
     * @param CacheInterface $cache
     * @param EmailAddress $emailValidator
     */
    public function __construct(
        private readonly Api $api,
        private readonly Config $config,
        private readonly Rules $rules,
        private readonly ResourceConnection $resource,
        private readonly UrlInterface $url,
        private readonly StoreManagerInterface $storeManager,
        private readonly Random $random,
        private readonly CacheInterface $cache,
        private readonly EmailAddress $emailValidator
    ) {
    }

    /**
     * At most 10 donation attempts per 10 minutes from one address (light protection, real donors never reach it).
     *
     * @param string $ip
     * @return bool
     */
    public function rateOk(string $ip): bool
    {
        $key = 'blokbay_donations_rate_' . substr(hash('sha256', $ip), 0, 24);
        $n = (int) $this->cache->load($key);
        if ($n >= self::RATE) {
            return false;
        }
        $this->cache->save((string) ($n + 1), $key, [], 600);
        return true;
    }

    /**
     * Checks the form, records the donation and creates its Blokbay payment.
     *
     * @param array $in cfg (signed settings), amount (index or "custom"), custom, purpose, name, email, message
     * @param string $ip
     * @return array ['url' => string] or ['error' => code]
     */
    public function start(array $in, string $ip): array
    {
        if (!$this->config->isActive()) {
            return ['error' => 'off'];
        }
        $cfg = $this->rules->unpack((string) ($in['cfg'] ?? ''), $this->config->secret());
        if (!$cfg || $cfg['currency'] !== $this->config->currency()) {
            return ['error' => 'form'];
        }
        $amount = $this->rules->chosen(
            $cfg,
            $in['amount'] ?? '',
            $in['custom'] ?? '',
            $this->config->min(),
            $this->config->max()
        );
        if ($amount === '') {
            return ['error' => 'amount'];
        }
        $purpose = $this->rules->purpose($cfg, $in['purpose'] ?? '');
        if ($purpose === null) {
            return ['error' => 'purpose'];
        }
        $email = trim((string) ($in['email'] ?? ''));
        if ($email !== '' && (strlen($email) > 255 || !$this->emailValidator->isValid($email))) {
            return ['error' => 'email'];
        }
        if (!$this->rateOk($ip)) {
            return ['error' => 'rate'];
        }
        $clean = static function ($v, int $len): string {
            $s = trim((string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F<>]/u', '', strip_tags((string) $v)));
            return function_exists('mb_substr') ? mb_substr($s, 0, $len) : substr($s, 0, $len);
        };
        $db = $this->resource->getConnection();
        $table = $this->resource->getTableName(self::TABLE);
        $token = $this->random->getRandomString(32, '0123456789abcdef');
        $currency = $cfg['currency'];
        $db->insert($table, [
            'status' => 'pending',
            'store_id' => (int) $this->storeManager->getStore()->getId(),
            'amount' => $amount,
            'currency' => $currency,
            'purpose' => $clean($purpose, 120),
            'donor_name' => $clean($in['name'] ?? '', 120),
            'email' => $email,
            'message' => $clean($in['message'] ?? '', 500),
            'token' => $token,
        ]);
        $id = (int) $db->lastInsertId($table);
        $reference = self::PREFIX . $id . '-' . substr($token, 0, 6);
        $db->update($table, ['reference' => $reference], ['entity_id = ?' => $id]);
        $fields = [
            'amount' => $amount,
            'currency' => $currency,
            'reference' => $reference,
            'description' => $purpose !== '' ? 'Donation: ' . $clean($purpose, 80) : 'Donation',
            'customer_email' => $email,
            'url_success' => $this->url->getUrl('blokbaydonate/index/thanks', ['_query' => ['d' => $id, 't' => $token]]),
            'url_cancel' => $this->url->getUrl('blokbaydonate'),
        ];
        $key = 'mgd-' . substr(hash('sha256', strtolower(rtrim($this->url->getBaseUrl(), '/'))), 0, 16) . '-' . $id
            . '-' . $token . '-' . $amount;
        $res = $this->api->createPayment($fields, $key);
        if (empty($res['id']) || empty($res['url']) || !$this->api->matchesOrder($res, $reference, $amount, $currency)) {
            $db->update($table, ['status' => 'expired'], ['entity_id = ?' => $id]);
            return ['error' => 'api'];
        }
        $db->update($table, ['payment_id' => (string) $res['id']], ['entity_id = ?' => $id]);
        return ['url' => (string) $res['url'], 'id' => $id];
    }

    /**
     * Donation by id, or null.
     *
     * @param int $id
     * @return array|null
     */
    public function get(int $id): ?array
    {
        $db = $this->resource->getConnection();
        $row = $db->fetchRow(
            $db->select()->from($this->resource->getTableName(self::TABLE))->where('entity_id = ?', $id)
        );
        return $row ?: null;
    }

    /**
     * Donation of the thank-you page (id and key), or null.
     *
     * @param int $id
     * @param string $token
     * @return array|null
     */
    public function forThanks(int $id, string $token): ?array
    {
        $row = $this->get($id);
        return $row && $token !== '' && hash_equals((string) $row['token'], $token) ? $row : null;
    }

    /**
     * Donation of a payment of the webhook, by reference and payment id, or null.
     *
     * @param array $payment
     * @return array|null
     */
    public function find(array $payment): ?array
    {
        $ref = (string) ($payment['reference'] ?? '');
        if (!preg_match('/^' . self::PREFIX . '(\d+)-[0-9a-f]{6}$/', $ref, $m)) {
            return null;
        }
        $row = $this->get((int) $m[1]);
        return $row && $row['reference'] === $ref ? $row : null;
    }

    /**
     * True when the reference belongs to a donation.
     *
     * @param mixed $reference
     * @return bool
     */
    public function isDonationReference($reference): bool
    {
        return is_string($reference) && strpos($reference, self::PREFIX) === 0;
    }

    /**
     * Applies a payment (webhook or API) to its donation: paid once, with amount and currency checked; expired.
     *
     * @param array $payment
     * @return string
     */
    public function apply(array $payment): string
    {
        $row = $this->find($payment);
        if (!$row || (string) $row['payment_id'] === '' || (string) $row['payment_id'] !== (string) ($payment['id'] ?? '')) {
            return 'unknown donation';
        }
        $db = $this->resource->getConnection();
        $table = $this->resource->getTableName(self::TABLE);
        $status = (string) ($payment['status'] ?? '');
        if ($status === 'paid') {
            $amount = $this->api->amount($row['amount'], (string) $row['currency']);
            if (!$this->api->matchesOrder($payment, (string) $row['reference'], $amount, (string) $row['currency'])) {
                return 'amount mismatch';
            }
            $n = $db->update($table, [
                'status' => 'paid',
                'coin' => substr((string) ($payment['coin'] ?? ''), 0, 20),
                'network' => substr((string) ($payment['network'] ?? ''), 0, 40),
                'tx' => substr((string) ($payment['tx'] ?? ''), 0, 128),
                'paid_at' => gmdate('Y-m-d H:i:s'),
            ], ['entity_id = ?' => (int) $row['entity_id'], 'status <> ?' => 'paid']);
            return $n ? 'paid' : 'already paid';
        }
        if ($status === 'expired') {
            $db->update($table, ['status' => 'expired'], ['entity_id = ?' => (int) $row['entity_id'], 'status = ?' => 'pending']);
            return 'expired';
        }
        return 'ok';
    }

    /**
     * Asks the API about a donation still waiting (return page without webhook) and returns the fresh row.
     *
     * @param array $row
     * @return array
     */
    public function check(array $row): array
    {
        if ($row['status'] !== 'pending' || (string) $row['payment_id'] === '') {
            return $row;
        }
        $payment = $this->api->getPayment((string) $row['payment_id']);
        if (($payment['id'] ?? '') === $row['payment_id']) {
            $this->apply($payment);
        }
        return $this->get((int) $row['entity_id']) ?? $row;
    }
}
