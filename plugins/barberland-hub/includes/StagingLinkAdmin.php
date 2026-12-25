<?php
declare(strict_types=1);

namespace Barberland\Poc;

final class StagingLinkAdmin
{
    private const PAGE = 'barberland-staging-link';

    public static function register(): void
    {
        add_action('admin_menu', static function (): void {
            add_management_page('Barberland staging veza', 'Barberland staging veza', 'manage_woocommerce', self::PAGE, [self::class, 'render']);
        });
    }

    public static function render(): void
    {
        if (!StagingLink::role('hub') || !current_user_can('manage_woocommerce')) {
            wp_die('Nemate pristup ovoj postavci.', '', ['response' => 403]);
        }
        $status = '';
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
            check_admin_referer(self::PAGE);
            try {
                (new LocalSupplierClient())->stagingHealth();
                $status = 'Nishman staging je potvrdio potpisanu HTTPS vezu.';
            } catch (\Exception $error) {
                $status = 'Provjera staging veze nije prošla. Provjerite adresu, TLS i ključeve na objema instalacijama.';
            }
        }
        echo '<div class="wrap"><h1>Barberland staging veza</h1>';
        if ($status !== '') {
            echo '<p role="status">' . esc_html($status) . '</p>';
        }
        echo '<form method="post">';
        wp_nonce_field(self::PAGE);
        submit_button('Provjeri Nishman staging vezu');
        echo '</form></div>';
    }
}
