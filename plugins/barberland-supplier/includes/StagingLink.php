<?php
declare(strict_types=1);

namespace Barberland\Poc;

/** Izričito uključena provjera veze na odobrenom paru instalacija. */
final class StagingLink
{
    public const HUB = 'https://barberland.hr';
    public const SUPPLIER = 'https://staging.nishman.hr';
    public const NAMESPACE = 'barberland-supplier/v1';
    public const SOURCE = 'nishman-staging';
    public const CATALOGUE_OPTION = 'barberland_staging_selected_items';

    public static function role(string $role): bool
    {
        $origin = match ($role) {
            'hub' => self::HUB,
            'supplier' => self::SUPPLIER,
            default => '',
        };
        return $origin !== '' && defined('BARBERLAND_STAGING_LINK') && BARBERLAND_STAGING_LINK === true
            && rtrim(home_url('/'), '/') === $origin && rtrim(site_url('/'), '/') === $origin;
    }

    public static function registerSupplier(): void
    {
        Protocol::route(self::NAMESPACE, '/health', 'GET', static fn() => [
            'role' => 'supplier',
            'origin' => self::SUPPLIER,
            'mode' => 'staging-health',
        ], [Protocol::class, 'stagingPermission']);
        Protocol::route(self::NAMESPACE, '/catalog', 'GET', [self::class, 'catalogue'], [Protocol::class, 'stagingPermission']);
    }

    public static function catalogue(): array
    {
        $selected = CatalogueContract::selection(self::SOURCE, get_option(self::CATALOGUE_OPTION, []));
        return [
            'origin' => self::SUPPLIER,
            'source_id' => self::SOURCE,
            'items' => array_map([SelectedCatalogue::class, 'snapshot'], $selected),
        ];
    }
}
