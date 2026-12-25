<?php
declare(strict_types=1);

use Barberland\Poc\MyGlsPilot;
use Barberland\Poc\ShipmentSimulation;

require __DIR__ . '/../plugins/barberland-supplier/includes/Domain.php';
require __DIR__ . '/../plugins/barberland-hub/includes/MyGlsPilot.php';
require __DIR__ . '/../plugins/barberland-hub/includes/ShipmentSimulation.php';

$count = 0;
function check(bool $ok, string $message): void
{
    global $count;
    if (!$ok) {
        throw new RuntimeException($message);
    }
    $count++;
}
function rejects(callable $fn, string $message): void
{
    try {
        $fn();
    } catch (DomainException|InvalidArgumentException|RuntimeException) {
        check(true, $message);
        return;
    }
    check(false, $message);
}

$history = [];
$writes = [];
$mode = 'ok';
$ref = 'BLTEST-TASK56';
$input = json_decode(file_get_contents(__DIR__ . '/../examples/mygls-sandbox-parcel.json'), true, 32, JSON_THROW_ON_ERROR);
$pdf = ShipmentSimulation::labelPdf([['number' => 'TEST', 'cod_minor' => 4101, 'location' => 'mock']], 1);
$resultNumber = 123456789;
$pilot = new MyGlsPilot(3311, 'sandbox@example.invalid', 'synthetic-only', static function ($method, $body) use (&$history, &$writes, &$mode, $ref, $pdf, $resultNumber) {
    $request = json_decode($body, true, 32, JSON_THROW_ON_ERROR);
    $history[] = [$method, $request, $body];
    if ($mode === 'timeout') {
        throw new RuntimeException('Mock timeout.');
    }
    return match ($method) {
        'PrepareLabels' => ['PrepareLabelsError' => [], 'ParcelInfoList' => [[
            'ClientReference' => $mode === 'wrong' ? $ref . 'X' : $request['ParcelList'][0]['ClientReference'], 'ParcelId' => 23,
        ]]],
        'GetPrintedLabels' => ['GetPrintedLabelsErrorList' => [], 'PrintDataInfoList' => [[
            'ClientReference' => $ref, 'ParcelId' => 23, 'ParcelNumber' => $mode === 'wrong' ? 100000000 : $resultNumber,
        ]], 'Labels' => $request['PrintPosition'] === 2 ? base64_encode($pdf) : array_values(unpack('C*', $pdf))],
        'GetParcelStatuses' => ['GetParcelStatusErrors' => [], 'ClientReference' => $ref, 'ParcelNumber' => $resultNumber,
            'ParcelStatusList' => [['StatusCode' => '5', 'StatusDate' => '/Date(1796976000000)/', 'PrivateDetails' => 'ignored']]],
        'DeleteLabels' => ['DeleteLabelsErrorList' => [], 'SuccessfullyDeletedList' => [['ParcelId' => $mode === 'wrong' ? 24 : 23]]],
        default => throw new LogicException('Unexpected request'),
    };
}, static function ($state) use (&$writes) { $writes[] = $state; });
rejects(fn() => $pilot->prepare('other-key', $input, []), 'Non-pilot reference');
rejects(fn() => $pilot->prepare($ref, array_replace($input, ['cod_minor' => '41.01']), []), 'Amount must be cents');
rejects(fn() => $pilot->prepare($ref, array_replace($input, ['pickup_date' => '2026-12-12']), []), 'Weekend pickup');
rejects(fn() => $pilot->prepare($ref, array_replace($input, ['pickup' => array_replace($input['pickup'], ['CountryIsoCode'=>'SI'])]), []), 'A domestic pickup is required');
check(count($history) === 0 && !$writes, 'Invalid inputs make no requests or persistent changes');
$state = $pilot->prepare($ref, $input, []);
[$method, $request, $json] = $history[0];
$parcel = $request['ParcelList'][0];
check($method === 'PrepareLabels' && $writes[0]['status'] === 'prepare_pending', 'Durable intent precedes prepare');
check($state['status'] === 'prepared' && $state['parcel_id'] === 23, 'Parcel identity persisted');
check(count($request['Password']) === 64 && pack('C*', ...$request['Password']) === hash('sha512', 'synthetic-only', true), 'Correct MyGLS password octets');
check($parcel['ClientNumber'] === 3311 && $parcel['PickupAddress']['Name'] !== $parcel['DeliveryAddress']['Name'], 'Hogar-style account and independent pickup');
check($parcel['ClientReference'] === $ref && $parcel['CODReference'] === $ref && $parcel['CODCurrency'] === 'EUR', 'Stable COD reference and currency');
check(str_contains($json, '"CODAmount":41.01') && $parcel['Count'] === 1 && $parcel['ServiceList'] === [['Code'=>'COD']], 'Exact COD number for one parcel');
check(!isset($state['Password']) && !isset($state['DeliveryAddress']), 'Journal excludes credentials and addresses');
check($pilot->prepare($ref, $input, $state) === $state && count($history) === 1, 'Repeat prepare uses existing ID');
rejects(fn() => $pilot->prepare($ref, array_replace($input, ['cod_minor'=>999]), $state), 'Changed COD is refused for the same reference');
rejects(fn() => $pilot->pdf($state, 5), 'Position outside A4 quarters refused');
check($pilot->pdf($state, 4) === $pdf, 'Byte array PDF decoded');
$state = end($writes);
check($state['parcel_number'] === $resultNumber && $state['status'] === 'label_ready', 'Carrier number is retained');
check($history[1][1]['ParcelIdList'] === [23] && $history[1][1]['PrintPosition'] === 4 && $history[1][1]['TypeOfPrinter'] === 'A4_2x2', 'Print chooses the quarter using only the prepared parcel');
check($pilot->pdf($state, 4) === $pdf && count($history) === 2, 'Same-position reprint comes from the cache');
check($pilot->pdf($state, 2) === $pdf && $history[2][1]['ParcelIdList'] === [23], 'Reprint at another position keeps parcel identity and supports base64');
$state = end($writes);
$mode = 'wrong';
rejects(fn() => $pilot->pdf($state, 1), 'A different carrier number is refused');
$mode = 'ok';
check($pilot->tracking($state) === [['code'=>'5','date'=>'/Date(1796976000000)/']]
    && $history[4][1]['ReturnPOD'] === false && end($writes) === $state, 'Tracking is read-only and excludes POD and unrelated fields');
$void = $pilot->withdraw($state);
check($void['status'] === 'withdrawn' && !isset($void['labels']) && $history[5][1]['ParcelIdList'] === [23], 'Withdraw validates matching parcel and removes saved PDFs');
check($pilot->withdraw($void) === $void && count($history) === 6, 'Confirmed withdrawal is reused');
rejects(fn() => $pilot->pdf($void, 2), 'Withdrawn label cannot be printed');
$mode = 'timeout';
$uncertain = 'BLTEST-TIME77';
rejects(fn() => $pilot->prepare($uncertain, $input, []), 'Unknown prepare result');
$pending = end($writes);
rejects(fn() => $pilot->prepare($uncertain, $input, $pending), 'Lost response must not trigger a second create');
check($pending['status'] === 'prepare_pending' && count($history) === 7, 'Unknown create outcome persists across attempts');
$mode = 'wrong';
rejects(fn() => $pilot->withdraw($state), 'Wrong withdrawal acknowledgement refused');
$pending = end($writes);
rejects(fn() => $pilot->withdraw($pending), 'Unknown withdrawal does not repeat automatically');
rejects(fn() => $pilot->pdf($pending, 4), 'Unknown withdrawal blocks printing');
check(count($history) === 8 && $pending['status'] === 'withdrawal_pending', 'Unknown withdrawal outcome persists');
$mode = 'ok';
$pilot->prepare('BLTEST-NOCOD1', array_replace($input, ['cod_minor'=>0]), []);
$parcel = end($history)[1]['ParcelList'][0];
check(!isset($parcel['CODAmount']) && !isset($parcel['ServiceList']) && !isset($parcel['CODReference']), 'Zero COD excludes cash collection');
// Order-aware adapter: immutable committed plan, never trust caller-provided COD.
$job=['status'=>'committed','woo_order_id'=>3201,'plan'=>['total_minor'=>4101,'packages'=>[
    ['reference_suffix'=>'P1','cod_minor'=>4101],
]],'shipments'=>['P1'=>['client_reference'=>'BL-3201-1','cod_minor'=>4101,'status'=>'prepared']]];
$before=count($history);
rejects(fn() => $pilot->prepareOrderPackage($job,'P1',array_replace($input,['cod_minor'=>999]),[]), 'Operator cannot override planned COD');
rejects(fn() => $pilot->prepareOrderPackage(array_replace($job,['status'=>'queued']),'P1',$input,[]), 'Only committed customer orders may create labels');
$cancelled=$job;
$cancelled['package_cancellations']['P1']=['status'=>'pending'];
rejects(fn() => $pilot->prepareOrderPackage($cancelled,'P1',$input,[]), 'Cancellation blocks label creation');
$bad=$job;
$bad['shipments']['P1']['client_reference']='BL-3202-1';
rejects(fn() => $pilot->prepareOrderPackage($bad,'P1',$input,[]), 'Wrong order reference blocked');
check(count($history)===$before,'Invalid order package does not contact the carrier');
$prepared=$pilot->prepareOrderPackage($job,'P1',$input,[]);
check($prepared['reference']==='BL-3201-1' && $prepared['cod_minor']===4101 && $prepared['status']==='prepared',
      'Committed package is bound to the exact Hub reference and COD');
check($pilot->prepareOrderPackage($job,'P1',$input,$prepared)===$prepared && count($history)===$before+1,
      'Retry of committed package preserves carrier ID and does not create another label');
rejects(fn() => $pilot->prepare('BL-3201-1',$input,[]),'Manual sandbox route cannot create an order reference');
$orderState=[]; $orderCalls=[];
$orderPilot=new MyGlsPilot(3311,'sandbox@example.invalid','synthetic-only',
    static function($method,$body)use(&$orderCalls,&$orderState,$pdf){
        $request=json_decode($body,true,32,JSON_THROW_ON_ERROR);
        $orderCalls[]=$method;
        if($method==='PrepareLabels'){
            if($orderState['status']!=='prepare_pending') throw new RuntimeException('Prepare intent missing');
            return ['PrepareLabelsError'=>[],'ParcelInfoList'=>[['ClientReference'=>$request['ParcelList'][0]['ClientReference'],'ParcelId'=>501]]];
        }
        if($method==='GetPrintedLabels'){
            if($request['ParcelIdList']!==[501]) throw new RuntimeException('Parcel identifier changed');
            return ['GetPrintedLabelsErrorList'=>[],'PrintDataInfoList'=>[['ClientReference'=>'BL-3201-1','ParcelId'=>501,'ParcelNumber'=>123456789]],'Labels'=>base64_encode($pdf)];
        }
        if($method==='DeleteLabels'){
            if($orderState['status']!=='withdrawal_pending') throw new RuntimeException('Withdrawal intent missing');
            return ['DeleteLabelsErrorList'=>[],'SuccessfullyDeletedList'=>[['ParcelId'=>501]]];
        }
        throw new LogicException('Unexpected operation');
    },
    static function($state)use(&$orderState){$orderState=$state;});
$orderPilot->prepareOrderPackage($job,'P1',$input,$orderState);
foreach([1,2,3,4] as $position) check($orderPilot->pdf($orderState,$position)===$pdf,'Each A4 position uses same order parcel');
check($orderState['parcel_number']===123456789 && count($orderState['labels'])===4,'All order label positions share one parcel number');
$orderPilot->prepareOrderPackage($job,'P1',$input,$orderState);
foreach([1,2,3,4] as $position) $orderPilot->pdf($orderState,$position);
check(count($orderCalls)===5,'Cached order label reprints make no carrier calls');
$orderPilot->withdraw($orderState);
check($orderState['status']==='withdrawn' && !isset($orderState['labels']) && count($orderCalls)===6,'Confirmed withdrawal invalidates all order PDFs');
rejects(fn()=>$orderPilot->pdf($orderState,1),'Withdrawn order label cannot print');
echo json_encode(['passed' => $count, 'mygls_requests' => 0, 'scope' => 'injected fixtures for MyGLS Croatia sandbox workflow'], JSON_THROW_ON_ERROR), PHP_EOL;
