<?php
declare(strict_types=1);
namespace Barberland\Poc;

final class RemoteAdmin
{
    public function register():void
    {
        add_action('admin_menu',function(){add_submenu_page('barberland-poc','Udaljeni lokalni POC','Veza s dobavljačem','manage_woocommerce','barberland-remote-poc',[$this,'page']);},20);
        add_action('admin_post_barberland_remote_poc',[$this,'handle']);
    }
    private function allowed():void
    {
        if(!Protocol::role('hub')||!current_user_can('manage_woocommerce'))wp_die('Nemate pristup lokalnom POC-u.','',['response'=>403]);
    }
    private function preview(array $cart):array
    {
        $s=(new HubApi())->listing();$lines=[];
        foreach($cart as $sku=>$qty){$item=$s['catalogue'][$sku]??null;if(!$item||$item['quantity']<$qty)throw new \DomainException('Osvježite dobavljačku raspoloživost.');$lines[]=array_merge($item,['sku'=>$sku,'quantity'=>$qty]);}
        return Planner::quote($lines,get_option('barberland_poc_config',Fixtures::config()));
    }
    public function handle():void
    {
        $this->allowed();check_admin_referer('barberland_remote_poc');
        try{
            $ref=Protocol::reference(sanitize_text_field(wp_unslash($_POST['reference']??'')));
            if(($_POST['operation']??'')==='retry' && class_exists(OrderQueue::class)){
                OrderQueue::retry($ref);
            }elseif(($_POST['operation']??'')==='cancel'){
                (new HubApi())->event(['reference'=>$ref,'event'=>'cancelling']);
            }else{
                $cart=Protocol::cart(json_decode((string)wp_unslash($_POST['cart']??''),true,16,JSON_THROW_ON_ERROR));$plan=$this->preview($cart);
                if(!hash_equals(hash('sha256',wp_json_encode($plan)),(string)($_POST['plan_hash']??'')))throw new \DomainException('Plan je promijenjen. Ponovno pregledajte ponudu.');
                (new HubApi())->queue(['reference'=>$ref,'cart'=>$cart,'expected_plan_hash'=>(string)($_POST['plan_hash']??'')]);
            }
            $args=['page'=>'barberland-remote-poc','saved'=>'1'];
        }catch(\Throwable $e){$args=['page'=>'barberland-remote-poc','error'=>$e->getMessage()];}
        wp_safe_redirect(add_query_arg($args,admin_url('admin.php')));exit;
    }
    public function page():void
    {
        $this->allowed();$api=new HubApi();$s=$api->listing();
        echo '<div class="wrap"><h1>Barberland — veza s lokalnim dobavljačem</h1><p><strong>SAMO LOKALNI POC.</strong> Dvije odvojene baze; izmišljeni artikli i zalihe. Nema pravih pošiljki ili naplate. </p>';
        echo '<p>'.(class_exists(OrderQueue::class) ? 'Obrada koristi WooCommerce Action Scheduler.' : 'Obrada koristi lokalni Node radnik.').'</p>';
        if(isset($_GET['error']))echo '<div class="notice notice-error"><p>'.esc_html(wp_unslash($_GET['error'])).'</p></div>';
        if(isset($_GET['saved']))echo '<div class="notice notice-success"><p>Zahtjev je spremljen u interni red. To još nije potvrda dobavljačke obrade.</p></div>';
        if(!$s['catalogue']){echo '<p>Pokrenite radnika za početni uvoz kataloga.</p></div>';return;}
        echo '<form method="post">';wp_nonce_field('barberland_remote_preview');echo '<h2>Probna košarica</h2><table class="widefat striped"><tr><th>SKU / artikl</th><th>Preslika zalihe</th><th>Količina</th></tr>';
        foreach($s['catalogue']as$sku=>$i)echo '<tr><td>'.esc_html($sku.' / '.$i['name']).'</td><td>'.esc_html((string)$i['quantity']).'</td><td><input aria-label="'.esc_attr($sku).'" name="qty['.esc_attr($sku).']" type="number" min="0" max="5" step="1" value="0"></td></tr>';
        echo '</table>';submit_button('Prikaži plan prije potvrde');echo '</form>';
        if($_SERVER['REQUEST_METHOD']==='POST'){
            check_admin_referer('barberland_remote_preview');
            try{
                $cart=[];foreach((array)wp_unslash($_POST['qty']??[])as$sku=>$qty){if(!is_string($qty)||!preg_match('/^[0-5]$/D',$qty))throw new \InvalidArgumentException('Neispravna količina.');if((int)$qty)$cart[$sku]=(int)$qty;}
                $cart=Protocol::cart($cart);$plan=$this->preview($cart);echo '<h2>Plan za potvrdu</h2><p>'.esc_html($plan['mode'].' · Ukupno '.Money::decimal($plan['total_minor']).' €').'</p><ul>';
                foreach($plan['packages']as$p)echo '<li>'.esc_html($p['reference_suffix'].' · '.Money::decimal($p['cod_minor']).' € pouzećem · '.implode('–',$p['delivery_business_days']).' radnih dana').'</li>';
                echo '</ul><p>Probni rokovi, bez potvrđenog partnerova kalendara. Dobavljač ponovno provjerava zalihu prije stvaranja Woo naloga.</p><form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';wp_nonce_field('barberland_remote_poc');
                foreach(['action'=>'barberland_remote_poc','operation'=>'create','reference'=>'remote-ui-'.wp_generate_uuid4(),'cart'=>wp_json_encode($cart),'plan_hash'=>hash('sha256',wp_json_encode($plan))]as$k=>$v)echo '<input type="hidden" name="'.esc_attr($k).'" value="'.esc_attr($v).'">';submit_button('Potvrdi testnu kupnju');echo '</form>';
            }catch(\Throwable $e){echo '<p>'.esc_html($e->getMessage()).'</p>';}
        }
        echo '<h2>Trajni red i Woo nalozi</h2><table class="widefat striped"><tr><th>Referenca / stanje</th><th>Plan i pouzeće</th><th>Nalozi</th><th>Radnja</th></tr>';
        foreach(array_reverse($s['jobs'])as$ref=>$j){echo '<tr><td>'.esc_html($ref).' / <strong>'.esc_html($j['status']).'</strong></td><td>'.esc_html($j['plan']['mode'].' / '.Money::decimal($j['plan']['total_minor']).' €').'</td><td>';
            if($j['woo_order_id']){$o=wc_get_order($j['woo_order_id']);if($o)echo '<a href="'.esc_url($o->get_edit_order_url()).'">Barberland #'.esc_html((string)$o->get_id()).'</a><br>';}
            foreach ($j['supplier_orders'] as $id => $oid) {
                // All peers in the local launcher use the same order store.
                $path = \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled()
                    ? 'admin.php?page=wc-orders&action=edit&id=' . (int) $oid
                    : 'post.php?action=edit&post=' . (int) $oid;
                $origin = class_exists(LocalSupplierClient::class) ? LocalSupplierClient::origin($id) : 'http://127.0.0.1:9448';
                echo '<a href="'.esc_url($origin.'/wp-admin/'.$path).'">'.esc_html($id.' #'.$oid).'</a><br>';
            }
            if (isset($j['queue'])) {
                foreach ($j['queue']['parts'] as $id => $part) {
                    echo '<div>'.esc_html($id.' · '.$part['status'].' · #'.$part['woo_order_id']).'</div>';
                }
                if ($j['queue']['error']) {
                    echo '<p>'.esc_html($j['queue']['error'].' ('.$j['queue']['attempts'].')').'</p>';
                }
            }
            echo '</td><td>';
            if (!empty($j['queue']['paused'])) {
                $this->jobButton($ref, 'retry', 'Ponovi obradu');
            }
            if(in_array($j['status'],['queued','dispatching','committed'],true)){
                $this->jobButton($ref, 'cancel', 'Zatraži POC otkaz');
            }
            echo '</td></tr>';
        }
        echo '</table></div>';
    }

    private function jobButton(string $ref, string $operation, string $label): void
    {
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
        wp_nonce_field('barberland_remote_poc');
        foreach (['action'=>'barberland_remote_poc', 'operation'=>$operation, 'reference'=>$ref] as $key=>$value) {
            echo '<input type="hidden" name="'.esc_attr($key).'" value="'.esc_attr($value).'">';
        }
        submit_button($label, 'secondary', 'submit', false);
        echo '</form>';
    }
}
