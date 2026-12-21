<?php
declare(strict_types=1);

namespace Barberland\Poc;

/**
 * Hub side of automatic MyGLS tracking: settings, a 30-minute Action Scheduler run, and the HTTP transport.
 * The API user's password lives only in this Hub's options table and is never printed back.
 */
final class MyGlsTracker
{
    public const HOOK = 'barberland_poc_mygls_tracking';
    public const INTERVAL = 1800;
    private const OPTION = 'barberland_hub_mygls_api';
    private const LAST = 'barberland_hub_mygls_api_last';
    public const ENDPOINTS = [
        'test' => 'https://api.test.mygls.hr/ParcelService.svc/json/',
    ];

    public static function register(): void
    {
        add_action(self::HOOK, [self::class, 'run']);
        add_action('action_scheduler_init', [self::class, 'schedule']);
    }

    public static function settings(): array
    {
        $settings = get_option(self::OPTION, []);
        return is_array($settings) ? $settings : [];
    }

    public static function configured(): bool
    {
        $settings = self::settings();
        return ($settings['environment'] ?? '') === 'test' && ($settings['client'] ?? 0) > 0 && ($settings['username'] ?? '') !== '' && ($settings['password'] ?? '') !== '';
    }

    public static function schedule(): void
    {
        if (!function_exists('as_has_scheduled_action')) {
            return;
        }
        $scheduled = as_has_scheduled_action(self::HOOK, [], OrderQueue::GROUP);
        if (self::configured() && !$scheduled) {
            as_schedule_recurring_action(time() + 60, self::INTERVAL, self::HOOK, [], OrderQueue::GROUP, true);
        } elseif (!self::configured() && $scheduled) {
            as_unschedule_all_actions(self::HOOK, [], OrderQueue::GROUP);
        }
    }

    /** Save settings from the admin form. An empty password keeps the stored one. */
    public static function save(array $input): void
    {
        $current = self::settings();
        $client = (int) ($input['client'] ?? 0);
        $username = sanitize_email((string) ($input['username'] ?? ''));
        $password = (string) ($input['password'] ?? '');
        $environment = (string) ($input['environment'] ?? 'test');
        if (!empty($input['clear'])) {
            delete_option(self::OPTION);
            delete_option(self::LAST);
            self::schedule();
            return;
        }
        if ($client < 1 || !is_email($username) || !isset(self::ENDPOINTS[$environment])) {
            throw new \InvalidArgumentException('Upiši MyGLS ClientNumber, e-mail API korisnika i okruženje.');
        }
        $password = $password !== '' ? $password : (string) ($current['password'] ?? '');
        if ($password === '') {
            throw new \InvalidArgumentException('Upiši lozinku MyGLS API korisnika.');
        }
        update_option(self::OPTION, ['client' => $client, 'username' => $username, 'password' => $password,
            'environment' => $environment], false);
        self::schedule();
    }

    public static function last(): array
    {
        $last = get_option(self::LAST, []);
        return is_array($last) ? $last : [];
    }

    /** One tracking run. Errors are stored for the admin page; the next scheduled run tries again. */
    public static function run(): array
    {
        if (!self::configured()) {
            return [];
        }
        $settings = self::settings();
        $requests = 0;
        $record = ['at' => time(), 'environment' => $settings['environment']];
        try {
            $hub = new HubApi();
            $watched = MyGlsApiTracking::watched($hub->listing()['jobs']);
            $record['watched'] = count($watched);
            $rows = [];
            if ($watched) {
                $endpoint = self::ENDPOINTS[$settings['environment']];
                $api = new MyGlsApiTracking($settings['client'], $settings['username'], $settings['password'],
                    static function (string $method, string $body) use ($endpoint, &$requests): ?array {
                        ++$requests;
                        $response = wp_remote_post($endpoint . $method, [
                            'headers' => ['Content-Type' => 'application/json'], 'body' => $body, 'timeout' => 30, 'redirection' => 0, 'sslverify' => true,
                        ]);
                        if (is_wp_error($response)) {
                            throw new \RuntimeException('MyGLS nije dostupan: ' . $response->get_error_message());
                        }
                        $code = (int) wp_remote_retrieve_response_code($response);
                        if ($code !== 200) {
                            throw new \RuntimeException('MyGLS je odgovorio HTTP ' . $code . ' na ' . $method . '.');
                        }
                        $data = json_decode((string) wp_remote_retrieve_body($response), true);
                        return is_array($data) ? $data : null;
                    });
                $rows = $api->poll($watched, new \DateTimeImmutable('now', wp_timezone()));
            }
            $record['summary'] = $rows ? $hub->importMyGlsTracking($rows) : null;
        } catch (\DomainException|\InvalidArgumentException|\RuntimeException $error) {
            $record['error'] = $error->getMessage();
        }
        $record['requests'] = $requests;
        update_option(self::LAST, $record, false);
        return $record;
    }
}
