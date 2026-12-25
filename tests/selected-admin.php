<?php
declare(strict_types=1);
require __DIR__.'/../plugins/barberland-supplier/includes/Domain.php';
require __DIR__.'/../plugins/barberland-supplier/includes/SelectedCatalogueAdmin.php';
use Barberland\Poc\SelectedCatalogueAdmin;
$selected=SelectedCatalogueAdmin::parse('mock-a',"42;ABC;63,50;zg-a;yes\n43;DEF;0.00;zg-a;no");
if (count($selected)!==2 || $selected[0]['cost_minor']!==6350 || $selected[1]['collectable']!==false) throw new RuntimeException('Invalid parsed selection');
foreach (['42;ABC;63.555;zg-a;yes','42;ABC;63;zg-a;maybe','42;ABC;;zg-a;yes','0;ABC;63;zg-a;yes',"42;ABC;63;zg-a;yes\n42;ABC;63;zg-a;yes","42;ABC;63;zg-a;yes\n43;DEF;63;zg-b;yes"] as $invalid) {
    try { SelectedCatalogueAdmin::parse('mock-a',$invalid); throw new RuntimeException('Invalid selection accepted'); }
    catch (InvalidArgumentException|DomainException $e) {}
}
if (SelectedCatalogueAdmin::parse('mock-a','')!==[]) throw new RuntimeException('Empty selection must be able to delist');
echo json_encode(['passed'=>8,'scope'=>'selected catalogue settings parser']).PHP_EOL;
