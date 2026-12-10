<?php
declare(strict_types=1);

namespace Barberland\Poc;

/** Unversioned ERP quantities are observations, not authority to replace Woo stock. */
final class ErpStockGuard
{
    private const TABLE = 'barberland_poc_supplier_v3';
    private const MESSAGE = 'Dostupnost artikla trenutačno nije moguće potvrditi.';

    public static function register(): void
    {
        if (wp_installing() || !Protocol::role('supplier') || !defined('BARBERLAND_POC_WP_QUEUE') || !BARBERLAND_POC_WP_QUEUE
            || !defined('BARBERLAND_POC_ERP_SKU') || !isset(Fixtures::catalogue()[BARBERLAND_POC_ERP_SKU])) {
            return;
        }
        $repository = new Repository(self::TABLE);
        $repository->install(['reservations' => [], 'adjustments' => []]);
        $guard = new self($repository);
        add_filter('woocommerce_rest_pre_insert_product_object', [$guard, 'observe'], 20, 3);
        add_filter('woocommerce_rest_pre_insert_product', [$guard, 'observeLegacy'], 20, 2);
        add_filter('woocommerce_product_is_in_stock', static fn (bool $available, \WC_Product $product): bool =>
            $available && !self::paused($product), 20, 2);
        add_filter('woocommerce_get_availability_text', static fn (string $message, \WC_Product $product): string =>
            self::paused($product) ? self::MESSAGE : $message, 20, 2);
        add_action('rest_api_init', [$guard, 'registerRest']);
        if (is_admin()) {
            require_once __DIR__ . '/ErpStockAdmin.php';
            ErpStockAdmin::register();
        }
    }

    public function __construct(private Repository $repository)
    {
    }

    private static function owns(\WC_Product $product): bool
    {
        return defined('BARBERLAND_POC_ERP_SKU') && $product->get_type() === 'simple'
            && $product->get_sku() === 'SOURCE-' . BARBERLAND_POC_ERP_SKU
            && $product->get_meta('_bl_supplier_fixture') === BARBERLAND_POC_ERP_SKU;
    }

    public static function paused(\WC_Product $product): bool
    {
        if (!self::owns($product)) {
            return false;
        }
        $record = (new Repository(self::TABLE))->read()['state']['erp_stock'][$product->get_id()] ?? null;
        return ($record['state'] ?? '') === 'pending';
    }

    public function observe(mixed $product, \WP_REST_Request $request, bool $creating): mixed
    {
        if ($creating || !$product instanceof \WC_Product) {
            return $product;
        }
        $stockFields = ['stock_quantity', 'inventory_delta', 'stock_status', 'in_stock', 'manage_stock', 'backorders'];
        $fields = array_intersect($stockFields, array_keys($request->get_params()));
        if (!$fields) {
            return $product;
        }
        // Check the persisted identity because the incoming object can have a new SKU.
        $existing = wc_get_product($product->get_id());
        if (!$existing || !self::owns($existing)) {
            return $product;
        }
        $quantity = $request['stock_quantity'];
        $inventoryOnly = !array_diff(array_keys($request->get_params()), [
            'id', 'context', 'sku', 'stock_quantity', 'stock_status', 'in_stock', 'manage_stock', 'backorders',
        ]);
        if (!is_int($quantity) || $quantity < 0 || !$inventoryOnly
            || !$existing->managing_stock() || $existing->backorders_allowed()
            || ($request->has_param('sku') && $request['sku'] !== $existing->get_sku())
            || ($request->has_param('manage_stock') && $request['manage_stock'] !== true)
            || ($request->has_param('backorders') && $request['backorders'] !== 'no')) {
            return new \WP_Error('bl_erp_stock_fields', 'Za ovaj artikl pošalji samo brojčano stanje zalihe.', ['status' => 400]);
        }

        try {
            $record = $this->repository->atomic(function () use ($existing, $quantity): ?array {
                $id = $existing->get_id();
                $woo = $this->lockStock($id);
                $current = $this->repository->read()['state']['erp_stock'][$id] ?? null;
                if ($quantity === $woo) {
                    return ($current['state'] ?? '') === 'pending' ? $current : null;
                }
                if (($current['state'] ?? '') === 'pending' && $current['reported_quantity'] === $quantity
                    && $current['woo_quantity'] === $woo) {
                    return $current;
                }
                $record = [
                    'incident' => wp_generate_uuid4(), 'state' => 'pending', 'reported_quantity' => $quantity,
                    'woo_quantity' => $woo, 'detected_at' => time(),
                ];
                $this->repository->transact(static function (array &$state) use ($id, $record): void {
                    $state['erp_stock'][$id] = $record;
                });
                return $record;
            });
        } catch (\RuntimeException $error) {
            return new \WP_Error('bl_erp_stock_retry', 'Provjera Woo zalihe nije dovršena.', ['status' => 503]);
        }
        if ($record) {
            return new \WP_Error('bl_erp_stock_mismatch', self::MESSAGE, ['status' => 409, 'incident' => $record['incident']]);
        }
        // Allow a matching report as a no-op. Never save the incoming stock object.
        foreach ($fields as $field) {
            unset($request[$field]);
        }
        return $existing;
    }

    public function observeLegacy(mixed $product, \WP_REST_Request $request): mixed
    {
        $result = $this->observe($product, $request, empty($request['id']));
        if (is_wp_error($result)) {
            $data = $result->get_error_data();
            throw new \WC_Data_Exception($result->get_error_code(), $result->get_error_message(), $data['status'], $data);
        }
        return $result;
    }

    public function registerRest(): void
    {
        $allowed = static fn (): bool => current_user_can('manage_woocommerce');
        register_rest_route('barberland-supplier/v1', '/erp-reconciliations/(?P<id>\d+)', [[
            'methods' => 'GET',
            'permission_callback' => $allowed,
            'callback' => function (\WP_REST_Request $request): \WP_REST_Response|\WP_Error {
                $id = (int) $request['id'];
                $product = wc_get_product($id);
                if (!$product || !self::owns($product)) {
                    return new \WP_Error('bl_erp_stock_product', 'Artikl nije u lokalnom ERP pilotu.', ['status' => 404]);
                }
                return rest_ensure_response([
                    'current_woo_quantity' => $product->get_stock_quantity(),
                    'reconciliation' => $this->repository->read()['state']['erp_stock'][$id] ?? null,
                ]);
            },
        ], [
            'methods' => 'POST',
            'permission_callback' => $allowed,
            'args' => [
                'incident' => ['type' => 'string', 'required' => true, 'pattern' => '^[0-9a-f-]{36}$'],
                'verified_quantity' => ['type' => 'integer', 'required' => true, 'minimum' => 0],
                'verification_ref' => ['type' => 'string', 'required' => true, 'pattern' => '^[a-zA-Z0-9_-]{1,48}$'],
            ],
            'callback' => [$this, 'reconcile'],
        ]]);
    }

    public function reconcile(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $id = (int) $request['id'];
        $product = wc_get_product($id);
        if (!$product || !self::owns($product)) {
            return new \WP_Error('bl_erp_stock_product', 'Artikl nije u lokalnom ERP pilotu.', ['status' => 404]);
        }
        try {
            $result = $this->repository->atomic(function () use ($request, $id): array {
                $woo = $this->lockStock($id);
                $record = $this->repository->read()['state']['erp_stock'][$id] ?? [];
                if (($record['incident'] ?? null) !== $request['incident']) {
                    throw new \DomainException('Usklađivanje traži aktualnu referencu neslaganja.');
                }
                $evidence = [
                    'verified_quantity' => $request['verified_quantity'], 'verification_ref' => $request['verification_ref'],
                ];
                if ($record['state'] === 'resolved') {
                    if ($record['resolution'] !== $evidence) {
                        throw new \DomainException('Ta provjera već ima evidentiran rezultat.');
                    }
                    return $record;
                }
                if ($woo !== $evidence['verified_quantity']) {
                    throw new \DomainException('Potvrđena količina mora odgovarati trenutačnom stanju u WooCommerceu.');
                }
                $record['state'] = 'resolved';
                $record['resolved_at'] = time();
                $record['resolved_by'] = get_current_user_id();
                $record['resolution'] = $evidence;
                $this->repository->transact(static function (array &$state) use ($id, $record): void {
                    $state['erp_stock'][$id] = $record;
                });
                return $record;
            });
            return rest_ensure_response($result);
        } catch (\DomainException $error) {
            return new \WP_Error('bl_erp_stock_conflict', $error->getMessage(), ['status' => 409]);
        } catch (\RuntimeException $error) {
            return new \WP_Error('bl_erp_stock_retry', 'Usklađivanje nije dovršeno.', ['status' => 503]);
        }
    }

    private function lockStock(int $id): int
    {
        global $wpdb;
        // Match the native Woo product row, independent of the order storage mode.
        $values = $wpdb->get_col($wpdb->prepare(
            "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id=%d AND meta_key='_stock' FOR UPDATE",
            $id
        ));
        if (count($values) !== 1 || !preg_match('/^\d+$/D', $values[0])) {
            throw new \RuntimeException('Expected managed integer Woo stock.');
        }
        return (int) $values[0];
    }
}
