<?php
/**
 * WordPress $wpdb implementation of CaravelPay\Kit\Storage using direct $wpdb->prepare() calls.
 *
 * @package CaravelPayEdd
 */

declare(strict_types=1);

namespace CaravelPay\Edd;

use CaravelPay\Kit\Storage;

if (!defined('ABSPATH')) {
    exit;
}

final class WpdbStorage implements Storage
{
    private const TABLES = ['credentials', 'invoices', 'checkouts', 'events', 'settings', 'locks'];

    /** @var \wpdb */
    private $wpdb;
    /** @var string */
    private $prefix;
    /** @var callable|null */
    private $encrypt;
    /** @var callable|null */
    private $decrypt;
    /** @var bool */
    private $ready = false;

    public function __construct($wpdb, string $prefix, ?callable $encrypt = null, ?callable $decrypt = null)
    {
        if (!preg_match('/^[A-Za-z][A-Za-z0-9_]{0,40}$/D', $prefix)) {
            throw new \InvalidArgumentException('Invalid table prefix.');
        }
        $this->wpdb = $wpdb;
        $this->prefix = $prefix;
        $this->encrypt = $encrypt;
        $this->decrypt = $decrypt;
    }

    /** @return string[] */
    public function tables(): array
    {
        $tables = [];
        foreach (self::TABLES as $name) {
            $tables[] = $this->prefix . $name;
        }
        return $tables;
    }

    public function credentials(): array
    {
        $wpdb = $this->wpdb;
        $table = $this->table('credentials');
        $rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom plugin credentials table; must always read fresh state.
            $wpdb->prepare(
                "SELECT * FROM %i ORDER BY CASE WHEN status = 'current' THEN 0 ELSE 1 END, created_at DESC, merchant_id DESC",
                $table
            ),
            ARRAY_A
        );
        if (!is_array($rows)) {
            throw new \RuntimeException('Caravel Pay storage: query failed.');
        }
        foreach ($rows as &$row) {
            $row['secret'] = null === $this->decrypt ? (string) $row['secret'] : (string) call_user_func($this->decrypt, (string) $row['secret']);
            $row['created_at'] = (int) $row['created_at'];
            $row['retired_at'] = null === $row['retired_at'] ? null : (int) $row['retired_at'];
        }
        return $rows;
    }

    public function addCredentials(array $row): void
    {
        $wpdb = $this->wpdb;
        $table = $this->table('credentials');
        $secret = (string) $row['secret'];
        $storedSecret = null === $this->encrypt ? $secret : (string) call_user_func($this->encrypt, $secret);
        $suppress = $wpdb->suppress_errors(true);
        try {
            $result = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom plugin credentials table.
                $wpdb->prepare(
                    'INSERT INTO %i (merchant_id, secret, payout_address, site_url, status, created_at, retired_at) VALUES (%s, %s, %s, %s, %s, %d, NULL)',
                    $table,
                    (string) $row['merchant_id'],
                    $storedSecret,
                    (string) $row['payout_address'],
                    (string) $row['site_url'],
                    (string) $row['status'],
                    (int) $row['created_at']
                )
            );
        } finally {
            $wpdb->suppress_errors($suppress);
        }
        if (false === $result) {
            throw new \RuntimeException('Caravel Pay storage: statement failed.');
        }
    }

    public function retireCredentials(string $merchantId, int $at): void
    {
        $wpdb = $this->wpdb;
        $table = $this->table('credentials');
        $suppress = $wpdb->suppress_errors(true);
        try {
            $result = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom plugin credentials table.
                $wpdb->prepare(
                    "UPDATE %i SET status = 'retired', retired_at = %d WHERE merchant_id = %s AND status = 'current'",
                    $table,
                    $at,
                    $merchantId
                )
            );
        } finally {
            $wpdb->suppress_errors($suppress);
        }
        if (false === $result) {
            throw new \RuntimeException('Caravel Pay storage: statement failed.');
        }
    }

    public function deleteCredentials(string $merchantId): void
    {
        $wpdb = $this->wpdb;
        $table = $this->table('credentials');
        $suppress = $wpdb->suppress_errors(true);
        try {
            $result = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom plugin credentials table.
                $wpdb->prepare(
                    'DELETE FROM %i WHERE merchant_id = %s',
                    $table,
                    $merchantId
                )
            );
        } finally {
            $wpdb->suppress_errors($suppress);
        }
        if (false === $result) {
            throw new \RuntimeException('Caravel Pay storage: statement failed.');
        }
    }

    public function invoiceState(string $ref): ?array
    {
        $wpdb = $this->wpdb;
        $table = $this->table('invoices');
        $row = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom plugin invoice state table.
            $wpdb->prepare(
                'SELECT * FROM %i WHERE invoice_ref = %s',
                $table,
                $ref
            ),
            ARRAY_A
        );
        if ('' !== (string) $wpdb->last_error && null === $row) {
            throw new \RuntimeException('Caravel Pay storage: query failed.');
        }
        if (!is_array($row)) {
            return null;
        }
        $row['attempt'] = (int) $row['attempt'];
        $row['pending'] = null === $row['pending'] || '' === $row['pending'] ? null : json_decode((string) $row['pending'], true);
        $row['current_checkout'] = null === $row['current_checkout'] ? '' : (string) $row['current_checkout'];
        return $row;
    }

    public function saveInvoiceState(array $state): void
    {
        $wpdb = $this->wpdb;
        $table = $this->table('invoices');
        $pending = isset($state['pending']) && is_array($state['pending']) ? (string) wp_json_encode($state['pending'], JSON_UNESCAPED_SLASHES) : '';
        $salt = (string) $state['salt'];
        $attempt = (int) $state['attempt'];
        $currentCheckout = (string) $state['current_checkout'];
        $updatedAt = (int) $state['updated_at'];
        $invoiceRef = (string) $state['invoice_ref'];

        $suppress = $wpdb->suppress_errors(true);
        try {
            $updated = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom plugin invoice state table.
                $wpdb->prepare(
                    'UPDATE %i SET salt = %s, attempt = %d, current_checkout = %s, pending = %s, updated_at = %d WHERE invoice_ref = %s',
                    $table,
                    $salt,
                    $attempt,
                    $currentCheckout,
                    $pending,
                    $updatedAt,
                    $invoiceRef
                )
            );
        } finally {
            $wpdb->suppress_errors($suppress);
        }
        if (false === $updated) {
            throw new \RuntimeException('Caravel Pay storage: statement failed.');
        }
        // MySQL reports 0 affected rows for an unchanged row, so check before inserting.
        if (0 === (int) $updated && null === $this->invoiceState($invoiceRef)) {
            $suppress = $wpdb->suppress_errors(true);
            try {
                $inserted = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom plugin invoice state table.
                    $wpdb->prepare(
                        'INSERT INTO %i (salt, attempt, current_checkout, pending, updated_at, invoice_ref) VALUES (%s, %d, %s, %s, %d, %s)',
                        $table,
                        $salt,
                        $attempt,
                        $currentCheckout,
                        $pending,
                        $updatedAt,
                        $invoiceRef
                    )
                );
            } finally {
                $wpdb->suppress_errors($suppress);
            }
            if (false === $inserted) {
                throw new \RuntimeException('Caravel Pay storage: statement failed.');
            }
        }
    }

    public function checkout(string $checkoutId): ?array
    {
        $wpdb = $this->wpdb;
        $table = $this->table('checkouts');
        $row = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom plugin checkouts table.
            $wpdb->prepare(
                'SELECT * FROM %i WHERE checkout_id = %s',
                $table,
                $checkoutId
            ),
            ARRAY_A
        );
        if ('' !== (string) $wpdb->last_error && null === $row) {
            throw new \RuntimeException('Caravel Pay storage: query failed.');
        }
        if (!is_array($row)) {
            return null;
        }
        foreach (['expires_at', 'applied', 'created_at', 'updated_at'] as $int) {
            $row[$int] = (int) $row[$int];
        }
        return $row;
    }

    public function saveCheckout(array $row): void
    {
        $wpdb = $this->wpdb;
        $table = $this->table('checkouts');
        $invoiceRef = isset($row['invoice_ref']) ? (string) $row['invoice_ref'] : '';
        $merchantId = isset($row['merchant_id']) ? (string) $row['merchant_id'] : '';
        $orderId = isset($row['order_id']) ? (string) $row['order_id'] : '';
        $amount = isset($row['amount']) ? (string) $row['amount'] : '';
        $nativeAmount = isset($row['native_amount']) ? (string) $row['native_amount'] : '';
        $nativeCurrency = isset($row['native_currency']) ? (string) $row['native_currency'] : '';
        $checkoutUrl = isset($row['checkout_url']) ? (string) $row['checkout_url'] : '';
        $expiresAt = isset($row['expires_at']) ? (int) $row['expires_at'] : 0;
        $status = isset($row['status']) ? (string) $row['status'] : '';
        $paidAmount = isset($row['paid_amount']) ? (string) $row['paid_amount'] : '';
        $applied = isset($row['applied']) ? (int) $row['applied'] : 0;
        $createdAt = isset($row['created_at']) ? (int) $row['created_at'] : 0;
        $updatedAt = isset($row['updated_at']) ? (int) $row['updated_at'] : 0;
        $checkoutId = (string) $row['checkout_id'];

        $suppress = $wpdb->suppress_errors(true);
        try {
            $updated = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom plugin checkouts table.
                $wpdb->prepare(
                    'UPDATE %i SET invoice_ref = %s, merchant_id = %s, order_id = %s, amount = %s, native_amount = %s, native_currency = %s, checkout_url = %s, expires_at = %d, status = %s, paid_amount = %s, applied = %d, created_at = %d, updated_at = %d WHERE checkout_id = %s',
                    $table,
                    $invoiceRef,
                    $merchantId,
                    $orderId,
                    $amount,
                    $nativeAmount,
                    $nativeCurrency,
                    $checkoutUrl,
                    $expiresAt,
                    $status,
                    $paidAmount,
                    $applied,
                    $createdAt,
                    $updatedAt,
                    $checkoutId
                )
            );
        } finally {
            $wpdb->suppress_errors($suppress);
        }
        if (false === $updated) {
            throw new \RuntimeException('Caravel Pay storage: statement failed.');
        }
        if (0 === (int) $updated && null === $this->checkout($checkoutId)) {
            $suppress = $wpdb->suppress_errors(true);
            try {
                $inserted = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom plugin checkouts table.
                    $wpdb->prepare(
                        'INSERT INTO %i (invoice_ref, merchant_id, order_id, amount, native_amount, native_currency, checkout_url, expires_at, status, paid_amount, applied, created_at, updated_at, checkout_id) VALUES (%s, %s, %s, %s, %s, %s, %s, %d, %s, %s, %d, %d, %d, %s)',
                        $table,
                        $invoiceRef,
                        $merchantId,
                        $orderId,
                        $amount,
                        $nativeAmount,
                        $nativeCurrency,
                        $checkoutUrl,
                        $expiresAt,
                        $status,
                        $paidAmount,
                        $applied,
                        $createdAt,
                        $updatedAt,
                        $checkoutId
                    )
                );
            } finally {
                $wpdb->suppress_errors($suppress);
            }
            if (false === $inserted) {
                throw new \RuntimeException('Caravel Pay storage: statement failed.');
            }
        }
    }

    public function latestCheckoutAt(string $merchantId): int
    {
        $wpdb = $this->wpdb;
        $table = $this->table('checkouts');
        $row = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom plugin checkouts table.
            $wpdb->prepare(
                'SELECT MAX(created_at) AS latest FROM %i WHERE merchant_id = %s',
                $table,
                $merchantId
            ),
            ARRAY_A
        );
        if ('' !== (string) $wpdb->last_error && null === $row) {
            throw new \RuntimeException('Caravel Pay storage: query failed.');
        }
        return !is_array($row) || null === $row['latest'] ? 0 : (int) $row['latest'];
    }

    /**
     * Read-only check for an applied, live (non-test) paid checkout for an order.
     * Does not run schema creation on passive reads.
     */
    public function hasAppliedLiveCheckout(string $invoiceRef): bool
    {
        $wpdb = $this->wpdb;
        $table = $this->prefix . 'checkouts';
        $suppress = $wpdb->suppress_errors(true);
        try {
            $rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom plugin checkouts table.
                $wpdb->prepare(
                    "SELECT checkout_id FROM %i WHERE invoice_ref = %s AND status = 'paid' AND applied = 1",
                    $table,
                    $invoiceRef
                ),
                ARRAY_A
            );
        } finally {
            $wpdb->suppress_errors($suppress);
        }
        if (!is_array($rows)) {
            return false;
        }
        foreach ($rows as $row) {
            $checkoutId = isset($row['checkout_id']) ? (string) $row['checkout_id'] : '';
            if ('' !== $checkoutId && 0 !== strpos($checkoutId, 'chk_test_')) {
                return true;
            }
        }
        return false;
    }

    public function eventSeen(string $eventId): bool
    {
        $wpdb = $this->wpdb;
        $table = $this->table('events');
        $row = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- webhook idempotency table; must bypass object cache.
            $wpdb->prepare(
                'SELECT event_id FROM %i WHERE event_id = %s',
                $table,
                $eventId
            ),
            ARRAY_A
        );
        if ('' !== (string) $wpdb->last_error && null === $row) {
            throw new \RuntimeException('Caravel Pay storage: query failed.');
        }
        return is_array($row);
    }

    public function rememberEvent(string $eventId, int $at): void
    {
        if (!$this->eventSeen($eventId)) {
            $wpdb = $this->wpdb;
            $table = $this->table('events');
            $suppress = $wpdb->suppress_errors(true);
            try {
                $result = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- webhook idempotency table.
                    $wpdb->prepare(
                        'INSERT INTO %i (event_id, at) VALUES (%s, %d)',
                        $table,
                        $eventId,
                        $at
                    )
                );
            } finally {
                $wpdb->suppress_errors($suppress);
            }
            if (false === $result) {
                throw new \RuntimeException('Caravel Pay storage: statement failed.');
            }
        }
    }

    public function forgetEventsBefore(int $at): void
    {
        $wpdb = $this->wpdb;
        $table = $this->table('events');
        $suppress = $wpdb->suppress_errors(true);
        try {
            $result = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- webhook idempotency cleanup.
                $wpdb->prepare(
                    'DELETE FROM %i WHERE at < %d',
                    $table,
                    $at
                )
            );
        } finally {
            $wpdb->suppress_errors($suppress);
        }
        if (false === $result) {
            throw new \RuntimeException('Caravel Pay storage: statement failed.');
        }
    }

    public function setting(string $name): ?string
    {
        $wpdb = $this->wpdb;
        $table = $this->table('settings');
        $row = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom plugin settings table.
            $wpdb->prepare(
                'SELECT value FROM %i WHERE name = %s',
                $table,
                $name
            ),
            ARRAY_A
        );
        if ('' !== (string) $wpdb->last_error && null === $row) {
            throw new \RuntimeException('Caravel Pay storage: query failed.');
        }
        return is_array($row) ? (string) $row['value'] : null;
    }

    public function saveSetting(string $name, string $value): void
    {
        $wpdb = $this->wpdb;
        $table = $this->table('settings');
        $suppress = $wpdb->suppress_errors(true);
        try {
            $updated = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom plugin settings table.
                $wpdb->prepare(
                    'UPDATE %i SET value = %s WHERE name = %s',
                    $table,
                    $value,
                    $name
                )
            );
        } finally {
            $wpdb->suppress_errors($suppress);
        }
        if (false === $updated) {
            throw new \RuntimeException('Caravel Pay storage: statement failed.');
        }
        if (0 === (int) $updated && null === $this->setting($name)) {
            $suppress = $wpdb->suppress_errors(true);
            try {
                $inserted = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom plugin settings table.
                    $wpdb->prepare(
                        'INSERT INTO %i (name, value) VALUES (%s, %s)',
                        $table,
                        $name,
                        $value
                    )
                );
            } finally {
                $wpdb->suppress_errors($suppress);
            }
            if (false === $inserted) {
                throw new \RuntimeException('Caravel Pay storage: statement failed.');
            }
        }
    }

    public function lock(string $name, int $ttlSeconds, int $now): ?string
    {
        $wpdb = $this->wpdb;
        $table = $this->table('locks');
        $token = bin2hex(random_bytes(16));
        // Take over an expired lock, otherwise insert a new one; the primary key makes the insert exclusive.
        $suppress = $wpdb->suppress_errors(true);
        try {
            $cleared = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- atomic plugin lock table.
                $wpdb->prepare(
                    'DELETE FROM %i WHERE name = %s AND expires < %d',
                    $table,
                    $name,
                    $now
                )
            );
        } finally {
            $wpdb->suppress_errors($suppress);
        }
        if (false === $cleared) {
            throw new \RuntimeException('Caravel Pay storage: statement failed.');
        }
        $suppress = $wpdb->suppress_errors(true);
        try {
            $inserted = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- atomic plugin lock table; duplicate primary key means another request holds the lock.
                $wpdb->prepare(
                    'INSERT INTO %i (name, token, expires) VALUES (%s, %s, %d)',
                    $table,
                    $name,
                    $token,
                    $now + $ttlSeconds
                )
            );
        } finally {
            $wpdb->suppress_errors($suppress);
        }
        return false !== $inserted && (int) $inserted > 0 ? $token : null;
    }

    public function unlock(string $name, string $token): void
    {
        $wpdb = $this->wpdb;
        $table = $this->table('locks');
        $suppress = $wpdb->suppress_errors(true);
        try {
            $result = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- atomic plugin lock table.
                $wpdb->prepare(
                    'DELETE FROM %i WHERE name = %s AND token = %s',
                    $table,
                    $name,
                    $token
                )
            );
        } finally {
            $wpdb->suppress_errors($suppress);
        }
        if (false === $result) {
            throw new \RuntimeException('Caravel Pay storage: statement failed.');
        }
    }

    private function table(string $name): string
    {
        if (!in_array($name, self::TABLES, true)) {
            throw new \InvalidArgumentException('Unknown storage table.');
        }
        $this->schema();
        return $this->prefix . $name;
    }

    private function schema(): void
    {
        if ($this->ready) {
            return;
        }
        $this->ready = true;
        $wpdb = $this->wpdb;
        $credentials = $this->prefix . 'credentials';
        $invoices = $this->prefix . 'invoices';
        $checkouts = $this->prefix . 'checkouts';
        $checkoutsIndex = $this->prefix . 'checkouts_invoice';
        $events = $this->prefix . 'events';
        $settings = $this->prefix . 'settings';
        $locks = $this->prefix . 'locks';

        if (empty($wpdb->caravel_sqlite)) {
            $ok = false !== $wpdb->query($wpdb->prepare('CREATE TABLE IF NOT EXISTS %i (merchant_id VARCHAR(64) NOT NULL PRIMARY KEY, secret TEXT NOT NULL, payout_address VARCHAR(42) NOT NULL, site_url VARCHAR(2048) NOT NULL, status VARCHAR(16) NOT NULL, created_at BIGINT NOT NULL, retired_at BIGINT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin', $credentials)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- one-time schema setup for custom plugin table.
            $ok = $ok && false !== $wpdb->query($wpdb->prepare('CREATE TABLE IF NOT EXISTS %i (invoice_ref VARCHAR(64) NOT NULL PRIMARY KEY, salt VARCHAR(16) NOT NULL, attempt INT NOT NULL, current_checkout VARCHAR(140) NULL, pending TEXT NULL, updated_at BIGINT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin', $invoices)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- one-time schema setup for custom plugin table.
            $ok = $ok && false !== $wpdb->query($wpdb->prepare('CREATE TABLE IF NOT EXISTS %i (checkout_id VARCHAR(140) NOT NULL PRIMARY KEY, invoice_ref VARCHAR(64) NOT NULL, merchant_id VARCHAR(64) NOT NULL, order_id VARCHAR(128) NOT NULL, amount VARCHAR(20) NOT NULL, native_amount VARCHAR(20) NOT NULL, native_currency VARCHAR(8) NOT NULL, checkout_url VARCHAR(2048) NOT NULL, expires_at BIGINT NOT NULL, status VARCHAR(20) NOT NULL, paid_amount VARCHAR(20) NOT NULL, applied INT NOT NULL, created_at BIGINT NOT NULL, updated_at BIGINT NOT NULL, INDEX %i (invoice_ref)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin', $checkouts, $checkoutsIndex)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- one-time schema setup for custom plugin table.
            $ok = $ok && false !== $wpdb->query($wpdb->prepare('CREATE TABLE IF NOT EXISTS %i (event_id VARCHAR(140) NOT NULL PRIMARY KEY, at BIGINT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin', $events)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- one-time schema setup for custom plugin table.
            $ok = $ok && false !== $wpdb->query($wpdb->prepare('CREATE TABLE IF NOT EXISTS %i (name VARCHAR(64) NOT NULL PRIMARY KEY, value TEXT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin', $settings)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- one-time schema setup for custom plugin table.
            $ok = $ok && false !== $wpdb->query($wpdb->prepare('CREATE TABLE IF NOT EXISTS %i (name VARCHAR(140) NOT NULL PRIMARY KEY, token VARCHAR(64) NOT NULL, expires BIGINT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin', $locks)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- one-time schema setup for custom plugin table.
        } else {
            $ok = false !== $wpdb->query($wpdb->prepare('CREATE TABLE IF NOT EXISTS %i (merchant_id VARCHAR(64) NOT NULL PRIMARY KEY, secret TEXT NOT NULL, payout_address VARCHAR(42) NOT NULL, site_url VARCHAR(2048) NOT NULL, status VARCHAR(16) NOT NULL, created_at BIGINT NOT NULL, retired_at BIGINT NULL)', $credentials)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- one-time schema setup for custom plugin table.
            $ok = $ok && false !== $wpdb->query($wpdb->prepare('CREATE TABLE IF NOT EXISTS %i (invoice_ref VARCHAR(64) NOT NULL PRIMARY KEY, salt VARCHAR(16) NOT NULL, attempt INT NOT NULL, current_checkout VARCHAR(140) NULL, pending TEXT NULL, updated_at BIGINT NOT NULL)', $invoices)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- one-time schema setup for custom plugin table.
            $ok = $ok && false !== $wpdb->query($wpdb->prepare('CREATE TABLE IF NOT EXISTS %i (checkout_id VARCHAR(140) NOT NULL PRIMARY KEY, invoice_ref VARCHAR(64) NOT NULL, merchant_id VARCHAR(64) NOT NULL, order_id VARCHAR(128) NOT NULL, amount VARCHAR(20) NOT NULL, native_amount VARCHAR(20) NOT NULL, native_currency VARCHAR(8) NOT NULL, checkout_url VARCHAR(2048) NOT NULL, expires_at BIGINT NOT NULL, status VARCHAR(20) NOT NULL, paid_amount VARCHAR(20) NOT NULL, applied INT NOT NULL, created_at BIGINT NOT NULL, updated_at BIGINT NOT NULL)', $checkouts)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- one-time schema setup for custom plugin table.
            $ok = $ok && false !== $wpdb->query($wpdb->prepare('CREATE TABLE IF NOT EXISTS %i (event_id VARCHAR(140) NOT NULL PRIMARY KEY, at BIGINT NOT NULL)', $events)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- one-time schema setup for custom plugin table.
            $ok = $ok && false !== $wpdb->query($wpdb->prepare('CREATE TABLE IF NOT EXISTS %i (name VARCHAR(64) NOT NULL PRIMARY KEY, value TEXT NOT NULL)', $settings)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- one-time schema setup for custom plugin table.
            $ok = $ok && false !== $wpdb->query($wpdb->prepare('CREATE TABLE IF NOT EXISTS %i (name VARCHAR(140) NOT NULL PRIMARY KEY, token VARCHAR(64) NOT NULL, expires BIGINT NOT NULL)', $locks)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- one-time schema setup for custom plugin table.
            $ok = $ok && false !== $wpdb->query($wpdb->prepare('CREATE INDEX IF NOT EXISTS %i ON %i (invoice_ref)', $checkoutsIndex, $checkouts)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- one-time index setup for custom plugin table.
        }
        if (!$ok) {
            throw new \RuntimeException('Caravel Pay storage: schema statement failed.');
        }
    }
}
