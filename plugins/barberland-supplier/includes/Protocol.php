<?php
declare(strict_types=1);
namespace Barberland\Poc;

/** Local POC protocol. These endpoints are deliberately unavailable outside loopback. */
final class Protocol
{
    public static function role(string $role): bool
    {
        return local_only() && defined('BARBERLAND_POC_ROLE') && BARBERLAND_POC_ROLE === $role
            && defined('BARBERLAND_POC_SHARED_SECRET') && strlen(BARBERLAND_POC_SHARED_SECRET) >= 32;
    }

    public static function permission(\WP_REST_Request $r): bool|\WP_Error
    {
        if (!local_only() || !defined('BARBERLAND_POC_SHARED_SECRET')) return new \WP_Error('bl_offline', 'Local protocol unavailable.', ['status'=>403]);
        $time=$r->get_header('x-bl-timestamp');$nonce=$r->get_header('x-bl-nonce');$sig=$r->get_header('x-bl-signature');
        if ($r->get_header('x-bl-key-id')!=='local-peer' || !preg_match('/^\d{10}$/D',$time) || abs(time()-(int)$time)>60 || !preg_match('/^[a-f0-9]{32}$/D',$nonce)) return new \WP_Error('bl_auth','Invalid authentication.', ['status'=>401]);
        // Queries are not accepted: all mutable input is signed in the raw JSON body.
        if ($r->get_query_params()) return new \WP_Error('bl_query','Query arguments are not supported.', ['status'=>400]);
        $canonical=implode("\n",[$r->get_method(),$r->get_route(),hash('sha256',$r->get_body()),$time,$nonce,'local-peer']);
        if (!hash_equals(hash_hmac('sha256',$canonical,BARBERLAND_POC_SHARED_SECRET),$sig)) return new \WP_Error('bl_auth','Invalid authentication.', ['status'=>401]);
        if (!add_option('_bl_poc_nonce_'.hash('sha256',$nonce),time(),'',false)) return new \WP_Error('bl_replay','Nonce already used.', ['status'=>409]);
        global $wpdb;
        $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND CAST(option_value AS SIGNED) < %d",$wpdb->esc_like('_bl_poc_nonce_').'%',time()-120));
        return true;
    }

    public static function route(string $namespace,string $path,string $methods,callable $handler): void
    {
        register_rest_route($namespace,$path,['methods'=>$methods,'permission_callback'=>[self::class,'permission'],'callback'=>static function(\WP_REST_Request $r) use($handler) {
            try {
                if (strlen($r->get_body())>2000000) throw new \InvalidArgumentException('Payload too large.');
                $body=$r->get_body()===''?[]:json_decode($r->get_body(),true,32,JSON_THROW_ON_ERROR);
                if (!is_array($body)) throw new \InvalidArgumentException('JSON object required.');
                return rest_ensure_response($handler($body,$r));
            } catch (\InvalidArgumentException|\JsonException $e) {return new \WP_Error('bl_input',$e->getMessage(),['status'=>400]);}
              catch (\DomainException $e) {return new \WP_Error('bl_conflict',$e->getMessage(),['status'=>409]);}
              catch (\Throwable $e) {return new \WP_Error('bl_retry','Local operation interrupted; retry the same reference.',['status'=>503]);}
        }]);
    }

    public static function reference(mixed $value): string
    {
        if (!is_string($value)||!preg_match('/^[a-zA-Z0-9_-]{8,100}$/D',$value)) throw new \InvalidArgumentException('Invalid reference.');
        return $value;
    }

    public static function cart(mixed $value): array
    {
        if (!is_array($value)||!$value||count($value)>5) throw new \InvalidArgumentException('Invalid cart.');
        foreach($value as $sku=>$qty) if(!is_string($sku)||(!isset(Fixtures::catalogue()[$sku])&&!CatalogueContract::validKey($sku))||!is_int($qty)||$qty<1||$qty>5) throw new \InvalidArgumentException('Invalid fixture or quantity.');
        ksort($value);return $value;
    }

    public static function deliveryAddress(mixed $value): array
    {
        if (!is_array($value)) {
            throw new \InvalidArgumentException('Dostavna adresa nije valjana.');
        }
        $limits = [
            'first_name' => 100, 'last_name' => 100, 'company' => 200,
            'address_1' => 200, 'address_2' => 200, 'city' => 120,
            'postcode' => 12, 'state' => 30, 'country' => 2, 'phone' => 40,
        ];
        $required = ['first_name', 'last_name', 'address_1', 'city', 'postcode', 'country', 'phone'];
        $address = [];
        foreach ($limits as $field => $limit) {
            $input = $value[$field] ?? '';
            if (!is_string($input) || strlen($input) > $limit) {
                throw new \InvalidArgumentException('Dostavna adresa sadrži nevaljano polje.');
            }
            $address[$field] = sanitize_text_field($input);
            if ($address[$field] === '' && in_array($field, $required, true)) {
                throw new \InvalidArgumentException('Dovrši obavezna polja dostavne adrese.');
            }
        }
        if ($address['country'] !== 'HR') {
            throw new \InvalidArgumentException('Ova dostava dostupna je za adrese u Hrvatskoj.');
        }
        return $address;
    }
}
