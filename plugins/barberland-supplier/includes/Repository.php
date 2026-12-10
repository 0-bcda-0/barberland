<?php
declare(strict_types=1);

namespace Barberland\Poc;

final class NonTransactionalStorage extends \RuntimeException {}

/** One local aggregate with optimistic locking; portable wpdb queries, not a production stock store. */
final class Repository
{
    private string $table;

    public function __construct(string $suffix = 'barberland_poc_state')
    {
        global $wpdb;
        if (!in_array($suffix, ['barberland_poc_state','barberland_poc_supplier_v2','barberland_poc_supplier_v3','barberland_poc_hub_v2','barberland_site_pilot'], true)) throw new \InvalidArgumentException('Invalid POC table.');
        $this->table = $wpdb->prefix . $suffix;
    }

    public function install(?array $initial = null): void
    {
        global $wpdb;
        $sql = "CREATE TABLE IF NOT EXISTS {$this->table} (id bigint(20) unsigned NOT NULL, revision bigint(20) unsigned NOT NULL, payload longtext NOT NULL, PRIMARY KEY (id)) " . $wpdb->get_charset_collate();
        if ($wpdb->query($sql) === false) {
            throw new \RuntimeException('Neuspjelo stvaranje POC evidencije.');
        }
        $seed = wp_json_encode($initial ?? Fixtures::state(), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        if ($wpdb->query($wpdb->prepare("INSERT IGNORE INTO {$this->table} (id, revision, payload) VALUES (1, 0, %s)", $seed)) === false) {
            throw new \RuntimeException('Neuspjelo početno stanje POC-a.');
        }
    }

    /** Group local Woo writes with their journal on a disposable InnoDB peer. */
    public function atomic(callable $change, bool $requireTransaction = false): mixed
    {
        if (!$requireTransaction && (!defined('BARBERLAND_POC_WP_QUEUE') || !BARBERLAND_POC_WP_QUEUE)) {
            return $change();
        }
        global $wpdb;
        if ($requireTransaction) {
            $tables = [$this->table, $wpdb->posts, $wpdb->postmeta, $wpdb->comments, $wpdb->commentmeta];
            foreach (['woocommerce_order_items', 'woocommerce_order_itemmeta', 'wc_orders', 'wc_order_addresses', 'wc_order_operational_data', 'wc_orders_meta'] as $suffix) {
                $tables[] = $wpdb->prefix . $suffix;
            }
            $placeholders = implode(',', array_fill(0, count($tables), '%s'));
            $engines = $wpdb->get_results($wpdb->prepare(
                "SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ({$placeholders})",
                ...$tables
            ), OBJECT_K);
            if ($wpdb->last_error || !isset($engines[$this->table])) {
                throw new \RuntimeException('Spremište probnih naloga nije dostupno.');
            }
            foreach ($engines as $entry) {
                if (strcasecmp((string) $entry->ENGINE, 'InnoDB') !== 0) {
                    throw new NonTransactionalStorage('Proba zahtijeva InnoDB za Woo tablice narudžbi.');
                }
            }
        }
        if ($wpdb->query('SET autocommit = 0') === false) {
            throw new \RuntimeException('Local transaction could not disable autocommit.');
        }
        try {
            if ($wpdb->query('START TRANSACTION') === false
                || $wpdb->query('SAVEPOINT barberland_poc_write') === false) {
                throw new \RuntimeException('Local transaction could not start.');
            }
            // Reserve or advance the journal before any Woo mutation. This also
            // serializes concurrent supplier requests against the same aggregate.
            if ((int) $wpdb->get_var("SELECT id FROM {$this->table} WHERE id=1 FOR UPDATE") !== 1) {
                throw new \RuntimeException('Local transaction could not lock its journal.');
            }
            $result = $change();
            // An InnoDB deadlock can drop a transaction before Woo retries its
            // SQL. A new implicit transaction has no original savepoint.
            if ($wpdb->query('RELEASE SAVEPOINT barberland_poc_write') === false || $wpdb->query('COMMIT') === false) {
                throw new \RuntimeException('Local transaction could not commit.');
            }
            return $result;
        } finally {
            $wpdb->query('ROLLBACK');
            $wpdb->query('SET autocommit = 1');
        }
    }

    public function read(): array
    {
        global $wpdb;
        $row = $wpdb->get_row("SELECT revision,payload FROM {$this->table} WHERE id=1", ARRAY_A);
        if (!$row) {
            throw new \RuntimeException('Nedostaje lokalno POC stanje; aktivirajte Supplier dodatak.');
        }
        return ['revision' => (int) $row['revision'], 'state' => json_decode($row['payload'], true, 512, JSON_THROW_ON_ERROR)];
    }

    public function transact(callable $change): mixed
    {
        global $wpdb;
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $record = $this->read();
            $state = $record['state'];
            $result = $change($state);
            $payload = wp_json_encode($state, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            $updated = $wpdb->query($wpdb->prepare("UPDATE {$this->table} SET revision=revision+1,payload=%s WHERE id=1 AND revision=%d", $payload, $record['revision']));
            if ($updated === 1) {
                return $result;
            }
            if ($updated === false) {
                throw new \RuntimeException('POC stanje nije spremljeno.');
            }
        }
        throw new \RuntimeException('Istodobna promjena POC stanja; ponovite isti zahtjev.');
    }
}
