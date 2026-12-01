<?php

namespace App\Services\Client;

use App\Services\Logic\Currencies;
use App\Services\Logic\Menu;
use App\Support\ClientRequestRecord;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class ClientBootstrap
{
    public function __construct(private Currencies $currencies, private Menu $menu) {}

    public function permissions(Request $request): array
    {
        if ((int) $request->attributes->get('uid', 0) <= 0) {
            return [];
        }
        $available = array_column(config('contact_permissions', []), 'name');
        $contactId = (int) $request->attributes->get('contactid', 0);
        if ($contactId === 0) {
            return $available;
        }
        if ($request->attributes->has('client_contact_permissions')) {
            return array_values(array_intersect($available, $request->attributes->get('client_contact_permissions')));
        }
        $permissions = DB::table('contacts')->where('id', $contactId)
            ->where('uid', (int) $request->attributes->get('uid'))->where('status', 1)->value('permissions');
        if (! is_string($permissions)) {
            throw new HttpResponseException(response()->json(['status' => 403, 'msg' => 'Contact is unavailable'], 403));
        }

        return array_values(array_intersect($available, array_map('trim', explode(',', $permissions))));
    }

    public function data(Request $request): array
    {
        $uid = (int) $request->attributes->get('uid', 0);
        $contactId = (int) $request->attributes->get('contactid', 0);
        $permissions = $this->permissions($request);
        $client = $uid > 0 ? ClientRequestRecord::read($uid) : null;
        $user = $client === null ? null : [
            'id' => $uid,
            'username' => (string) ($client['username'] ?? ''),
            'avatar' => (string) ($client['avatar'] ?? ''),
            'email' => in_array('profile', $permissions, true) ? (string) ($client['email'] ?? '') : '',
            'credit' => in_array('invoices', $permissions, true) ? (string) ($client['credit'] ?? '0.00') : null,
        ];

        return [
            'site' => [
                'name' => (string) (configuration('company_name') ?: '智简魔方'),
                'logo' => (string) (configuration('logo_url') ?: ''),
                'home_logo' => (string) (configuration('logo_url_home') ?: ''),
                'terms_url' => (string) (configuration('server_clause_url') ?: ''),
                'privacy_url' => (string) (configuration('privacy_clause_url') ?: ''),
                'login_background' => (string) (configuration('custom_login_background_img') ?: ''),
                'login_heading' => (string) (configuration('custom_login_background_char') ?: ''),
                'login_description' => (string) (configuration('custom_login_background_description') ?: ''),
            ],
            'auth' => ['authenticated' => $uid > 0, 'contact_id' => $contactId, 'permissions' => $permissions],
            'user' => $user,
            'currency' => $this->currencies->getUserCurrency($uid),
            'navigation' => $this->menu->getNavs('client', '', $this->locale($request)),
            'unread' => $this->unread($uid),
            'features' => [
                'registration' => (bool) (configuration('allow_register_email') || configuration('allow_register_phone')),
                'recharge' => (bool) configuration('addfunds_enabled'),
                'certification' => (int) configuration('certifi_open') === 1,
                'contracts' => (bool) configuration('contract_open'),
                'vouchers' => (bool) configuration('voucher_manager'),
                'affiliates' => (bool) configuration('affiliate_enabled'),
                'api' => (bool) configuration('allow_resource_api'),
                'second_verification' => (bool) configuration('second_verify_home'),
            ],
            // Enum labels stay server-driven so the SPA never renders raw values
            // like `product`, `monthly` or `Pending` in the middle of Chinese UI.
            'labels' => $this->labels(),
            'locale' => $this->locale($request),
        ];
    }

    /** Display labels for the enums the client surfaces reuse (invoice type, cycle, status). */
    private function labels(): array
    {
        return [
            'invoice_type' => array_map('strval', (array) config('invoice_type_all', [])),
            'billing_cycle' => array_map('strval', (array) config('billing_cycle', [])),
            'domain_status' => array_map('strval', (array) config('domainstatus', [])),
            'pay_type' => array_map('strval', (array) config('pay_type', [])),
        ];
    }

    public function unread(int $uid): array
    {
        $counts = $uid > 0 ? DB::table('system_message')->where('uid', $uid)->where('read_time', 0)
            ->where('delete_time', 0)->whereIn('type', [1, 2, 3, 4])->selectRaw('type, COUNT(*) AS total')
            ->groupBy('type')->pluck('total', 'type')->all() : [];
        $types = [];
        foreach ([1, 2, 3, 4] as $type) {
            $types[] = ['type' => $type, 'count' => (int) ($counts[$type] ?? 0)];
        }

        return ['total' => array_sum(array_column($types, 'count')), 'types' => $types];
    }

    private function locale(Request $request): string
    {
        $locale = $request->query('language', configuration('language') ?: 'chinese');

        return is_string($locale) && preg_match('/^[a-zA-Z0-9_-]{1,32}$/D', $locale) ? $locale : 'chinese';
    }
}
