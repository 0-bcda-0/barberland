<?php
declare(strict_types=1);

namespace Barberland\Poc;

final class OrderQueue
{
    public const GROUP = 'barberland-poc';
    public const WORK = 'barberland_poc_process_job';
    public const SWEEP = 'barberland_poc_sweep';
    private const RETRY_DELAYS = [1, 3, 10, 30, 60];

    public static function register(): void
    {
        $worker = new self();
        add_action('barberland_poc_queue_job', [self::class, 'schedule']);
        add_action(self::WORK, [$worker, 'process']);
        add_action(self::SWEEP, [$worker, 'sweep']);
        add_action('action_scheduler_init', static function (): void {
            if (!as_has_scheduled_action(self::SWEEP, [], self::GROUP)) {
                as_schedule_recurring_action(time(), 5, self::SWEEP, [], self::GROUP, true);
            }
        });
    }

    public static function schedule(string $ref): void
    {
        as_enqueue_async_action(self::WORK, [$ref], self::GROUP, true);
    }

    public static function retry(string $ref): void
    {
        (new HubApi())->queueProgress($ref, static function (array &$progress): void {
            $progress['attempts'] = $progress['next_at'] = 0;
            $progress['paused'] = false;
            $progress['error'] = '';
        });
        self::schedule($ref);
    }

    private static function active(array $job): bool
    {
        return in_array($job['status'], ['queued', 'dispatching', 'creating', 'cancelling'], true)
            || SupplierLink::needsWork($job);
    }

    public function sweep(): void
    {
        $hub = new HubApi();
        self::sync($hub, new LocalSupplierClient());
        foreach ($hub->listing()['jobs'] as $ref => $job) {
            $progress = $job['queue'] ?? [];
            if (self::active($job) && empty($progress['paused']) && ($progress['next_at'] ?? 0) <= time()) {
                self::schedule($ref);
            }
        }
    }

    private static function sync(HubApi $hub, LocalSupplierClient $supplier): void
    {
        try {
            $snapshot = $supplier->catalogue();
            if ($pending = $hub->listing()['sync_snapshot'] ?? null) {
                $hub->sync($pending);
            }
            $hub->sync($snapshot);
        } catch (\Exception $error) {
            // Fail closed for new selected purchases, without blocking existing cancellations.
            try { $hub->selectedSyncFailed(); } catch (\Exception $ignored) {}
            // Next sweep retries.
        }
    }

    /**
     * Per-job database lock. The queue holds it while it talks to suppliers; carrier events take it
     * too, so a GLS scan lands either before a supplier release is attempted or after it finished.
     */
    public static function lock(string $ref, int $wait): ?string
    {
        global $wpdb;
        $lock = 'bl-q-' . substr(hash('sha256', DB_NAME . ':' . $wpdb->prefix . ':' . $ref), 0, 48);
        return (int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, %d)', $lock, $wait)) === 1 ? $lock : null;
    }

    public static function unlock(string $lock): void
    {
        global $wpdb;
        $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
    }

    public function process(string $ref): void
    {
        // Actions may be enqueued again after a crash. Only one handler can drive
        // a reference, including its network calls, on this Hub database.
        $lock = self::lock($ref, 0);
        if ($lock === null) {
            return;
        }
        try {
            $hub = new HubApi();
            $job = $hub->job($ref);
            $progress = $job['queue'] ?? [];
            if (!self::active($job) || !empty($progress['paused']) || ($progress['next_at'] ?? 0) > time()) {
                return;
            }
            $supplier = new LocalSupplierClient();
            try {
                if ($job['status'] === 'cancelling') {
                    self::cancel($hub, $supplier, $job);
                } elseif ($job['status'] === 'committed') {
                    SupplierLink::run($hub, $supplier, $job);
                } else {
                    self::dispatch($hub, $supplier, $job);
                }
                $hub->queueProgress($ref, static function (array &$progress): void {
                    $progress['next_at'] = 0;
                    $progress['error'] = '';
                });
            } catch (\Throwable $error) {
                $hub->queueProgress($ref, static function (array &$progress): void {
                    $delay = self::RETRY_DELAYS[$progress['attempts']++] ?? null;
                    $progress['next_at'] = $delay === null ? 0 : time() + $delay;
                    $progress['paused'] = $delay === null;
                    $progress['error'] = 'Zadnji pokušaj obrade nije dovršen.';
                });
            }
        } finally {
            self::unlock($lock);
        }
    }

    private static function dispatch(HubApi $hub, LocalSupplierClient $supplier, array $job): void
    {
        $ref = $job['reference'];
        if ($job['status'] === 'creating') {
            $hub->event(['reference' => $ref, 'event' => 'complete', 'supplier_orders' => $job['supplier_orders']]);
            return;
        }
        $job = $hub->event(['reference' => $ref, 'event' => 'dispatching']);
        $orders = [];
        try {
            // Revalidate all reservations before starting any new commitment.
            foreach ($job['parts'] as $id => $part) {
                $reservation = $supplier->request('POST', 'reserve', [
                    'reference' => $part['reference'], 'cart' => $part['cart'], 'expected_costs' => $part['expected_costs'],
                ], $id);
                self::checkpoint($hub, $ref, $id, $reservation);
            }
            foreach ($job['parts'] as $id => $part) {
                $result = $supplier->request('POST', 'commit', [
                    'reference' => $part['reference'], 'instruction' => $part['instruction'],
                ], $id);
                $orders[$id] = $result['woo_order_id'];
                self::checkpoint($hub, $ref, $id, $result);
            }
        } catch (LocalSupplierConflict $error) {
            if (!in_array($error->getMessage(), [
                'Insufficient supplier inventory.', 'Purchase price changed.',
                'Reference conflict or inactive reservation.',
            ], true)) {
                throw $error;
            }
            $job = $hub->event(['reference' => $ref, 'event' => 'cancelling']);
            self::cancel($hub, $supplier, $job);
            return;
        }
        $job = $hub->event(['reference' => $ref, 'event' => 'complete', 'supplier_orders' => $orders]);
        self::sync($hub, $supplier);
        try {
            // Deliver labels right away; the sweep repeats anything left unfinished.
            SupplierLink::run($hub, $supplier, $job);
        } catch (\Throwable $error) {
            $hub->queueProgress($ref, static function (array &$progress): void {
                $progress['next_at'] = time() + 1;
            });
        }
    }

    private static function cancel(HubApi $hub, LocalSupplierClient $supplier, array $job): void
    {
        foreach ($job['parts'] as $id => $part) {
            try {
                $cancelled = $supplier->request('POST', 'cancel', ['reference' => $part['reference']], $id);
                self::checkpoint($hub, $job['reference'], $id, $cancelled);
            } catch (LocalSupplierConflict $error) {
                if ($error->getMessage() !== 'Unknown reservation.') {
                    throw $error;
                }
            }
        }
        $hub->event(['reference' => $job['reference'], 'event' => 'cancelled']);
        self::sync($hub, $supplier);
    }

    private static function checkpoint(HubApi $hub, string $ref, string $id, array $result): void
    {
        if (!is_int($result['woo_order_id'] ?? null) || $result['woo_order_id'] < 1
            || !in_array($result['status'] ?? null, ['reserved', 'committed', 'cancelled'], true)) {
            throw new \RuntimeException('Invalid local supplier order checkpoint.');
        }
        $hub->queueProgress($ref, static function (array &$progress) use ($id, $result): void {
            $progress['parts'][$id] = ['status' => $result['status'], 'woo_order_id' => $result['woo_order_id']];
        });
    }
}
