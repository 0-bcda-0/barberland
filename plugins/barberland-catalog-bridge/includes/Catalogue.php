<?php
declare(strict_types=1);

namespace Barberland\CatalogBridge;

final class Catalogue
{
    private const MAX_IMAGE = 2000000;
    private const MIME_EXTENSIONS = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    private const PRODUCT_KEY = '_bl_catalog_source_key';
    private const IMAGE_KEY = '_bl_catalog_media_key';

    public function __construct(private Connection $connection) {}

    public function register(): void
    {
        if ($this->connection->role() === 'export' && $this->connection->config()['enabled']) {
            register_rest_route('barberland-catalog/v1', '/products', [
                'methods' => 'GET',
                'permission_callback' => [$this->connection, 'allow'],
                'callback' => fn () => $this->export(),
            ]);
            register_rest_route('barberland-catalog/v1', '/stock', [
                'methods' => 'GET',
                'permission_callback' => [$this->connection, 'allow'],
                'callback' => fn () => $this->export(true),
            ]);
        }
    }

    public function export(bool $stockOnly = false): \WP_REST_Response|\WP_Error
    {
        $config = $this->connection->config();
        $items = [];
        foreach ($config['items'] as $id => $identifier) {
            $product = wc_get_product($id);
            if (!$product || $product->get_status() !== 'publish' || $product->get_catalog_visibility() === 'hidden'
                || (!hash_equals($product->get_sku(), $identifier) && !hash_equals($this->ean($product), $identifier))) {
                return new \WP_Error('bl_catalog_product', 'Provjeri objavljeni proizvod i njegov SKU ili EAN za ID ' . $id . '.', ['status' => 409]);
            }
            $type = $product->get_type();
            $parent = $type === 'variation' ? wc_get_product($product->get_parent_id()) : null;
            if (($type !== 'simple' && $type !== 'variation')
                || ($type === 'variation' && (!$parent || $parent->get_status() !== 'publish' || $parent->get_catalog_visibility() === 'hidden'))) {
                return new \WP_Error('bl_catalog_product', 'Odaberi jednostavan proizvod ili konkretnu objavljenu varijaciju za ID ' . $id . '.', ['status' => 409]);
            }
            $stock = $product->managing_stock() ? $product->get_stock_quantity() : null;
            $entry = [
                'id' => $id,
                'identifier' => $identifier,
                'quantity' => $stock === null ? null : (string) $stock,
            ];
            if ($stockOnly) {
                $items[] = $entry + ['stock_status' => $product->get_stock_status()];
                continue;
            }
            if ($product->get_price() === '') {
                return new \WP_Error('bl_catalog_product', 'Nedostaje cijena proizvoda ID ' . $id . '.', ['status' => 409]);
            }
            try {
                $image = $this->exportImage((int) ($product->get_image_id() ?: ($parent ? $parent->get_image_id() : 0)));
            } catch (\RuntimeException $error) {
                return new \WP_Error('bl_catalog_product', $error->getMessage() . ' ID ' . $id . '.', ['status' => 409]);
            }
            $items[] = $entry + [
                'parent_id' => $parent ? $parent->get_id() : 0,
                'sku' => $product->get_sku(),
                'ean' => $this->ean($product),
                'name' => $product->get_name(),
                'description' => $product->get_description() ?: ($parent ? $parent->get_description() : ''),
                'short_description' => $product->get_short_description(),
                'price' => $product->get_price(),
                'currency' => get_woocommerce_currency(),
                'image' => $image,
            ];
        }
        $response = new \WP_REST_Response(['origin' => $config['origin'], 'items' => $items]);
        $response->header('Cache-Control', 'private, no-store');
        return $response;
    }

    private function ean(\WC_Product $product): string
    {
        return method_exists($product, 'get_global_unique_id') ? $product->get_global_unique_id() : '';
    }

    private function exportImage(int $id): ?array
    {
        if (!$id) {
            return null;
        }
        $path = get_attached_file($id);
        $root = realpath(wp_get_upload_dir()['basedir']);
        $file = $path ? realpath($path) : false;
        if (!$root || !$file || !str_starts_with($file, $root . DIRECTORY_SEPARATOR)) {
            throw new \RuntimeException('Glavna slika nije dostupna u lokalnoj medijskoj zbirci.');
        }

        $paths = [$file];
        $metadata = wp_get_attachment_metadata($id);
        foreach (['woocommerce_single', 'large', 'medium_large', 'medium'] as $size) {
            if (isset($metadata['sizes'][$size]['file'])) {
                $paths[] = dirname($file) . DIRECTORY_SEPARATOR . basename($metadata['sizes'][$size]['file']);
            }
        }
        foreach ($paths as $candidate) {
            $path = realpath($candidate);
            if ($path && str_starts_with($path, $root . DIRECTORY_SEPARATOR) && is_file($path)
                && filesize($path) <= self::MAX_IMAGE && isset(self::MIME_EXTENSIONS[$mime = wp_get_image_mime($path)])) {
                $bytes = file_get_contents($path, false, null, 0, self::MAX_IMAGE + 1);
                if ($bytes !== false && strlen($bytes) <= self::MAX_IMAGE) {
                    return ['mime' => $mime, 'data' => base64_encode($bytes)];
                }
            }
        }
        throw new \RuntimeException('Potreban je lokalni JPEG, PNG ili WebP glavne slike do 2 MB.');
    }

    public function import(): array
    {
        if ($this->connection->role() !== 'import') {
            throw new \RuntimeException('Uvoz je dostupan na Barberlandu.');
        }
        return $this->connection->withLock(function (): array {
            $config = $this->connection->config();
            $items = $this->validate($this->connection->fetch($config), $config['items']);
            $prepared = [];
            $localSkus = [];
            foreach ($items as $item) {
                $sourceKey = $this->sourceKey($config['origin'], $item['id']);
                // The selected pilot must support identical source SKU on independent suppliers.
                $localSku = Connection::selectedLocal() ? 'BL-' . substr($sourceKey, 0, 40) : ($item['sku'] ?: $item['identifier']);
                $id = $this->existing('product', self::PRODUCT_KEY, $sourceKey);
                $product = $id ? wc_get_product($id) : new \WC_Product_Simple();
                $current = wc_get_product_id_by_sku($localSku);
                if (!$product || $product->get_type() !== 'simple' || ($id && $product->get_status() !== 'draft')
                    || ($current && $current !== $id) || isset($localSkus[strtolower($localSku)])) {
                    throw new \RuntimeException('Uvoz je zaustavljen zbog postojećeg proizvoda ili SKU-a ' . $localSku . '.');
                }
                $localSkus[strtolower($localSku)] = true;
                $prepared[] = [$product, $item, $sourceKey, $localSku];
            }

            $result = [];
            foreach ($prepared as [$product, $item, $sourceKey, $localSku]) {
                $result[$item['id']] = $this->saveProduct($product, $item, $sourceKey, $localSku, $config['origin']);
            }
            return $result;
        });
    }

    public function refreshStock(bool $scheduled = false): array
    {
        return $this->connection->withLock(function () use ($scheduled): array {
            $config = $this->connection->config();
            if ($scheduled && (!$config['enabled'] || !$config['auto_stock'])) {
                return [];
            }
            $expected = $config['items'];
            $entries = $this->connection->fetch($config, true);
            if (!$expected || count($entries) !== count($expected)) {
                throw new \RuntimeException('Broj stanja zalihe ne odgovara dogovorenom katalogu.');
            }
            $updates = [];
            foreach ($entries as $entry) {
                $sourceId = $entry['id'] ?? null;
                if (!is_int($sourceId) || !isset($expected[$sourceId]) || isset($updates[$sourceId])
                    || $expected[$sourceId] !== ($entry['identifier'] ?? null) || !array_key_exists('quantity', $entry)
                    || !$this->validQuantity($entry['quantity'])
                    || !in_array($entry['stock_status'] ?? '', ['instock', 'outofstock', 'onbackorder'], true)) {
                    throw new \RuntimeException('Stanje zalihe ne odgovara dogovorenom artiklu.');
                }
                $id = $this->existing('product', self::PRODUCT_KEY, $this->sourceKey($config['origin'], $sourceId));
                $product = $id ? wc_get_product($id) : null;
                $source = $product ? $product->get_meta('_bl_catalog_source') : null;
                if (!is_array($source) || ($source['origin'] ?? null) !== $config['origin'] || ($source['id'] ?? null) !== $sourceId
                    || $product->get_status() === 'trash'
                    || !in_array($expected[$sourceId], [$source['sku'] ?? null, $source['ean'] ?? null], true)) {
                    throw new \RuntimeException('Prvo uvezi ili vrati skicu za izvorni ID ' . $sourceId . '.');
                }
                $source['quantity'] = $entry['quantity'];
                $source['stock_status'] = $entry['stock_status'];
                $source['stock_checked_at'] = time();
                $updates[$sourceId] = [$product, $source];
            }
            $result = [];
            foreach ($updates as $sourceId => [$product, $source]) {
                $product->update_meta_data('_bl_catalog_source', $source);
                $product->save_meta_data();
                $result[$sourceId] = $product->get_id();
            }
            return $result;
        });
    }

    private function sourceKey(string $origin, int $id): string
    {
        return hash('sha256', $origin . ':' . $id);
    }

    private function validQuantity(mixed $value): bool
    {
        return $value === null || (is_string($value) && (bool) preg_match('/^-?[0-9]{1,14}(?:\.[0-9]{1,8})?$/D', $value));
    }

    private function validate(array $products, array $expected): array
    {
        if (!$expected || count($products) !== count($expected)) {
            throw new \RuntimeException('Broj artikala ne odgovara dogovorenom katalogu.');
        }
        $items = [];
        foreach ($products as $item) {
            if (!is_array($item) || !is_int($item['id'] ?? null) || !isset($expected[$item['id']])
                || isset($items[$item['id']]) || $expected[$item['id']] !== ($item['identifier'] ?? null)
                || !is_int($item['parent_id'] ?? null) || $item['parent_id'] < 0 || !array_key_exists('quantity', $item)
                || ($item['currency'] ?? '') !== get_woocommerce_currency()
                || !is_string($item['price'] ?? null) || !preg_match('/^[0-9]{1,6}(?:\.[0-9]{1,6})?$/D', $item['price'])) {
                throw new \RuntimeException('Artikl, cijena ili valuta ne odgovaraju dogovorenom katalogu.');
            }
            foreach (['sku', 'ean', 'name', 'description', 'short_description'] as $field) {
                if (!is_string($item[$field] ?? null) || strlen($item[$field]) > 120000) {
                    throw new \RuntimeException('Katalog sadrži nevaljano tekstualno polje.');
                }
            }
            if (sanitize_text_field($item['name']) === '' || strlen($item['sku']) > 80 || strlen($item['ean']) > 80
                || !in_array($item['identifier'], [$item['sku'], $item['ean']], true)
                || !$this->validQuantity($item['quantity'])) {
                throw new \RuntimeException('Katalog sadrži nevaljan naziv, SKU ili stanje zalihe.');
            }
            $item['image'] = $this->decodeImage($item['image'] ?? null);
            $items[$item['id']] = $item;
        }
        return $items;
    }

    private function decodeImage(mixed $image): ?array
    {
        if ($image === null) {
            return null;
        }
        if (!is_array($image) || !is_string($image['mime'] ?? null) || !isset(self::MIME_EXTENSIONS[$image['mime']])
            || !is_string($image['data'] ?? null) || strlen($image['data']) > 2700000) {
            throw new \RuntimeException('Nevaljana glavna slika.');
        }
        $bytes = base64_decode($image['data'], true);
        $info = $bytes !== false && strlen($bytes) <= self::MAX_IMAGE ? @getimagesizefromstring($bytes) : false;
        if (!$info || $info['mime'] !== $image['mime'] || $info[0] * $info[1] > 16000000) {
            throw new \RuntimeException('Format ili dimenzije glavne slike nisu podržani.');
        }
        return ['mime' => $image['mime'], 'bytes' => $bytes];
    }

    private function existing(string $type, string $key, string $value): int
    {
        $ids = get_posts([
            'post_type' => $type, 'post_status' => array_keys(get_post_stati()), 'fields' => 'ids',
            'posts_per_page' => 2, 'meta_key' => $key, 'meta_value' => $value,
        ]);
        if (count($ids) > 1) {
            throw new \RuntimeException('Pronađeno je više zapisa za isti izvor. Uvoz je zaustavljen.');
        }
        return (int) ($ids[0] ?? 0);
    }

    private function saveProduct(\WC_Product $product, array $item, string $sourceKey, string $sku, string $origin): int
    {
        $product->set_name(sanitize_text_field($item['name']));
        $product->set_sku($sku);
        $product->set_status('draft');
        $product->set_catalog_visibility('hidden');
        $product->set_regular_price($item['price']);
        $product->set_sale_price('');
        $product->set_description(wp_kses_post($item['description']));
        $product->set_short_description(wp_kses_post($item['short_description']));
        $product->set_manage_stock(false);
        $product->set_stock_status('outofstock');
        $product->update_meta_data(self::PRODUCT_KEY, $sourceKey);
        $product->update_meta_data('_bl_catalog_source', [
            'origin' => $origin, 'id' => $item['id'], 'parent_id' => $item['parent_id'],
            'sku' => $item['sku'], 'ean' => $item['ean'], 'price' => $item['price'], 'quantity' => $item['quantity'],
        ]);
        $id = $product->save();
        if (!$id) {
            throw new \RuntimeException('WooCommerce nije spremio skicu.');
        }
        if ($item['image']) {
            $imageId = $this->storeImage($item['image'], $product, $sourceKey);
            if ((int) $product->get_image_id() !== $imageId) {
                $product->set_image_id($imageId);
                $product->save();
            }
        }
        return $id;
    }

    private function storeImage(array $image, \WC_Product $product, string $sourceKey): int
    {
        $hash = hash('sha256', $sourceKey . $image['bytes']);
        $existing = $this->existing('attachment', self::IMAGE_KEY, $hash);
        if ($existing) {
            if (get_post_status($existing) === 'trash') {
                throw new \RuntimeException('Vrati glavnu sliku iz smeća prije ponovnog uvoza.');
            }
            return $existing;
        }
        $filename = 'bl-katalog-' . substr($hash, 0, 24) . '.' . self::MIME_EXTENSIONS[$image['mime']];
        $upload = wp_upload_bits($filename, null, $image['bytes']);
        if ($upload['error']) {
            throw new \RuntimeException('Spremanje slike nije uspjelo. Skica je dostupna za ponovni uvoz.');
        }
        $id = wp_insert_attachment([
            'post_title' => $product->get_name(),
            'post_mime_type' => $image['mime'],
            'post_status' => 'inherit',
            'meta_input' => [self::IMAGE_KEY => $hash],
        ], $upload['file'], $product->get_id(), true);
        if (is_wp_error($id) || !$id) {
            wp_delete_file($upload['file']);
            throw new \RuntimeException('Medijska zbirka nije spremila glavnu sliku.');
        }
        require_once ABSPATH . 'wp-admin/includes/image.php';
        wp_update_attachment_metadata($id, wp_generate_attachment_metadata($id, $upload['file']));
        return $id;
    }
}
