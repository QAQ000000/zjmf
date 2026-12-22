<?php

/** Sub2API one-time balance-code delivery. No schema or core changes required. */
class Sub2apiModuleException extends \RuntimeException
{
}
function sub2api_MetaData()
{
    return ['DisplayName' => 'Sub2API 兑换码', 'APIVersion' => '1.0', 'HelpDoc' => 'https://github.com/Wei-Shaw/sub2api'];
}

function sub2api_ConfigOptions()
{
    return [
        ['type' => 'text', 'name' => '额度配置项名称', 'default' => 'sub2api_amount', 'key' => 'amount_option_key',
            'description' => '购买页数量配置项：sub2api_amount|兑换码面额（元）。URL 填接口主机名，管理员 API Key 填接口密码（加密保存）。'],
        ['type' => 'text', 'name' => '最低面额（元）', 'default' => '1', 'key' => 'minimum_amount', 'description' => '与购买页数量配置项的最小值保持一致。'],
        ['type' => 'text', 'name' => '最高面额（元）', 'default' => '10000', 'key' => 'maximum_amount', 'description' => '与购买页数量配置项的最大值保持一致。'],
    ];
}

function sub2api_url($value)
{
    $value = trim((string) $value);
    if ($value === '') {
        throw new Sub2apiModuleException('请在接口主机名中填写 Sub2API URL');
    }
    if (!preg_match('#^https?://#i', $value)) {
        $value = 'https://' . $value;
    }
    $parts = parse_url($value);
    if (!$parts || empty($parts['host']) || !in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
        || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])
        || preg_match('/[\x00-\x20\x7f]/', $value)) {
        throw new Sub2apiModuleException('Sub2API URL 格式无效，请填写站点根地址');
    }
    // Accept both the site root and an explicitly configured /api/v1 prefix.
    return preg_replace('#/api/v1$#', '', rtrim($value, '/'));
}

function sub2api_credentials($params)
{
    $base = sub2api_url($params['server_host'] ?? ($params['hostname'] ?? ''));
    $key = trim((string) ($params['server_password'] ?? ($params['password'] ?? '')));
    if ($key === '' || preg_match('/[\r\n\x00]/', $key)) {
        throw new Sub2apiModuleException('请在接口密码中填写有效的管理员 API Key');
    }
    return [$base, $key];
}

function sub2api_http($base, $key, $path, $payload = null, $idempotency = '')
{
    if (!extension_loaded('curl')) {
        throw new Sub2apiModuleException('PHP 未安装 cURL 扩展');
    }
    $headers = ['Accept: application/json', 'Content-Type: application/json', 'x-api-key: ' . $key];
    if ($idempotency !== '') {
        $headers[] = 'Idempotency-Key: ' . $idempotency;
    }
    $ch = curl_init($base . $path);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $headers,
        CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_TIMEOUT => 30,
        CURLOPT_FOLLOWLOCATION => false, CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_SSLVERSION => CURL_SSLVERSION_TLSv1_2 | CURL_SSLVERSION_MAX_TLSv1_2,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
    ]);
    if ($payload !== null) {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
    $body = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $errno = curl_errno($ch);
    curl_close($ch);
    $data = is_string($body) ? json_decode($body, true) : null;
    $ok = $errno === 0 && $status >= 200 && $status < 300 && is_array($data) && isset($data['code']) && $data['code'] === 0;
    // Never return the upstream body/error text: it may echo administrator credentials.
    return ['ok' => $ok, 'http_code' => $status, 'data' => $data, 'errno' => $errno];
}

function sub2api_amount($params)
{
    // Product settings must not be overridden by customer-controlled configoptions.
    $name = trim((string) ($params['config_option1'] ?? '')) ?: 'sub2api_amount';
    $value = $params['configoptions'][$name] ?? null;
    $minimum = ($params['config_option2'] ?? '') === '' ? 1 : $params['config_option2'];
    $maximum = ($params['config_option3'] ?? '') === '' ? 10000 : $params['config_option3'];
    foreach ([$minimum, $maximum, $value] as $number) {
        if (!is_numeric($number) || !is_finite((float) $number) || (float) $number <= 0) {
            throw new Sub2apiModuleException('兑换面额或面额范围无效');
        }
    }
    if ($minimum > $maximum || $value < $minimum || $value > $maximum || $value > 100000000) {
        throw new Sub2apiModuleException('兑换面额超出模块允许范围');
    }
    // Existing quantity controls are integer based; never silently truncate decimals.
    if (floor((float) $value) !== (float) $value) {
        throw new Sub2apiModuleException('兑换面额必须为整数元');
    }
    return (int) $value;
}

function sub2api_storage_path($id)
{
    if ((int) $id <= 0) {
        throw new Sub2apiModuleException('服务 ID 无效');
    }
    $dir = __DIR__ . '/storage';
    if (!is_dir($dir) || !is_writable($dir)) {
        throw new Sub2apiModuleException('模块 storage 目录不可写，请配置 PHP 运行用户权限');
    }
    return $dir . '/host-' . (int) $id . '.php';
}

function sub2api_storage_read($path)
{
    if (!file_exists($path)) {
        return null;
    }
    $raw = file_get_contents($path);
    if ($raw === false) {
        throw new Sub2apiModuleException('交付记录读取失败');
    }
    return $raw;
}

function sub2api_storage_header()
{
    return "<?php http_response_code(404); exit; ?>\n";
}

function sub2api_host($id, $recover_truncated = false)
{
    $path = sub2api_storage_path($id);
    $raw = sub2api_storage_read($path);
    $legacy_prefix = null;
    if ($raw !== null) {
        $header = sub2api_storage_header();
        if (strpos($raw, $header) !== 0) {
            throw new Sub2apiModuleException('模块交付记录格式异常，请管理员核对');
        }
        $info = json_decode(substr($raw, strlen($header)), true);
        if (!is_array($info)) {
            throw new Sub2apiModuleException('模块交付记录格式异常，请管理员核对');
        }
    } else {
        $row = \think\Db::name('host')->where('id', (int) $id)->field('id,stream_info')->find();
        if (!$row) {
            throw new Sub2apiModuleException('服务不存在');
        }
        // Retain compatibility with intact earlier records. Never reissue when
        // the old varchar(255) field contains a truncated delivery record.
        $legacy = (string) ($row['stream_info'] ?? '');
        $decoded = json_decode($legacy, true);
        if (strpos($legacy, 'sub2api_redeem') !== false && !is_array($decoded)) {
            if (!$recover_truncated || PHP_SAPI !== 'cli'
                || !preg_match('/,"code_encrypted":"([A-Za-z0-9+\/=]+)$/D', $legacy, $match, PREG_OFFSET_CAPTURE)) {
                throw new Sub2apiModuleException('旧交付记录已截断，请管理员恢复原兑换码；已阻止重新发码');
            }
            // Only the encrypted tail may be incomplete. Recover the intact metadata
            // and require a long code prefix to prove which existing upstream code it is.
            $decoded = json_decode(substr($legacy, 0, $match[0][1]) . '}}', true);
            $ciphertext = $match[1][0];
            if (!is_array($decoded) || strlen(base64_decode($ciphertext, true)) < 36) {
                throw new Sub2apiModuleException('旧记录无法可靠恢复，请管理员核对原兑换码');
            }
            $legacy_prefix = cmf_decrypt($ciphertext);
            if (strlen($legacy_prefix) < 16) {
                throw new Sub2apiModuleException('旧记录缺少足够的兑换码信息，恢复未写入');
            }
        }
        $info = is_array($decoded) && isset($decoded['sub2api_redeem'])
            ? ['sub2api_redeem' => $decoded['sub2api_redeem']] : [];
    }
    return ['raw' => $raw, 'info' => $info, 'legacy_code_prefix' => $legacy_prefix];
}

function sub2api_compare_save($id, $snapshot, $info)
{
    $path = sub2api_storage_path($id);
    $encoded = json_encode($info, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($encoded === false) {
        throw new Sub2apiModuleException('交付记录无法编码');
    }
    $lock = fopen($path . '.lock.php', 'c+');
    if (!$lock) {
        throw new Sub2apiModuleException('交付记录无法加锁');
    }
    $temp = null;
    try {
        if (!flock($lock, LOCK_EX)) {
            throw new Sub2apiModuleException('交付记录无法加锁');
        }
        if (sub2api_storage_read($path) !== $snapshot['raw']) {
            return false;
        }
        // Keep the PHP guard effective even during the atomic-write window.
        $temp = $path . '.tmp-' . bin2hex(random_bytes(12)) . '.php';
        $handle = fopen($temp, 'x');
        if (!$handle) {
            throw new Sub2apiModuleException('交付记录无法保存');
        }
        $content = sub2api_storage_header() . $encoded;
        try {
            $written = fwrite($handle, $content);
            $flushed = fflush($handle);
        } finally {
            fclose($handle);
        }
        if ($written !== strlen($content) || !$flushed || !chmod($temp, 0660) || !rename($temp, $path)) {
            throw new Sub2apiModuleException('交付记录保存失败，请管理员核对');
        }
        $temp = null;
        return true;
    } finally {
        if ($temp !== null && is_file($temp)) {
            unlink($temp);
        }
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

function sub2api_save_record($id, $record)
{
    // Persist only module delivery data; do not write the limited host.stream_info field.
    for ($attempt = 0; $attempt < 3; $attempt++) {
        $snapshot = sub2api_host($id);
        $current = $snapshot['info']['sub2api_redeem'] ?? [];
        if (($current['idempotency_key'] ?? '') !== $record['idempotency_key']) {
            throw new Sub2apiModuleException('交付记录已变化，请管理员核对');
        }
        $snapshot['info']['sub2api_redeem'] = $record;
        if (sub2api_compare_save($id, $snapshot, $snapshot['info'])) {
            return;
        }
    }
    throw new Sub2apiModuleException('交付记录保存失败，结果待核对，请勿重新发码');
}

function sub2api_validate_code($data, $amount, $allow_used = false)
{
    if (!is_array($data) || empty($data['id']) || !ctype_digit((string) $data['id'])
        || !is_string($data['code'] ?? null) || trim($data['code']) === '' || strlen($data['code']) > 128
        || ($data['type'] ?? '') !== 'balance' || !is_numeric($data['value'] ?? null)
        || (float) $data['value'] !== (float) $amount
        || !in_array($data['status'] ?? '', $allow_used ? ['unused', 'used'] : ['unused'], true)) {
        throw new Sub2apiModuleException('上游兑换码结果与订单面额不符或状态无效，结果待核对');
    }
    return $data;
}

function sub2api_CreateAccount($params)
{
    try {
        if (($params['type'] ?? '') !== 'software' || ($params['billingcycle'] ?? '') !== 'onetime'
            || !in_array($params['domainstatus'] ?? '', ['Pending', 'Active'], true) || empty($params['hostid'])) {
            throw new Sub2apiModuleException('仅支持一次性付费的软件服务开通');
        }
        $id = (int) $params['hostid'];
        $snapshot = sub2api_host($id);
        $record = $snapshot['info']['sub2api_redeem'] ?? [];
        // A delivered service always keeps its original face value, even if settings change.
        if (($record['state'] ?? '') === 'delivered' && !empty($record['code_encrypted'])) {
            return ['status' => 'success', 'msg' => '兑换码已交付，复用原兑换码'];
        }
        if (in_array($record['state'] ?? '', ['processing', 'uncertain'], true)) {
            throw new Sub2apiModuleException('发码结果待核对，已阻止重复发码；请管理员核对后恢复交付');
        }
        list($base, $key) = sub2api_credentials($params);
        $amount = sub2api_amount($params);
        if ($record && ((int) $record['amount'] !== $amount || $record['base_url'] !== $base)) {
            throw new Sub2apiModuleException('已记录的开通面额或目标地址发生变化，请管理员核对');
        }
        $record = array_merge($record, [
            'state' => 'processing', 'amount' => $amount, 'base_url' => $base,
            'idempotency_key' => $record['idempotency_key'] ?? ('zjmf-sub2api-' . bin2hex(random_bytes(16))),
            'requested_at' => time(),
        ]);
        $snapshot['info']['sub2api_redeem'] = $record;
        if (!sub2api_compare_save($id, $snapshot, $snapshot['info'])) {
            throw new Sub2apiModuleException('该服务正在开通或记录已变化，请稍后核对');
        }
        $response = sub2api_http($base, $key, '/api/v1/admin/redeem-codes/generate',
            ['count' => 1, 'type' => 'balance', 'value' => $amount], $record['idempotency_key']);
        if (!$response['ok']) {
            // Only explicit authentication/validation rejection is safely retryable.
            $rejected = $response['errno'] === 0 && is_array($response['data'])
                && in_array($response['http_code'], [400, 401, 403, 404, 422], true)
                && is_int($response['data']['code'] ?? null) && $response['data']['code'] !== 0;
            $record['state'] = $rejected ? 'rejected' : 'uncertain';
            $record['last_http_code'] = $response['http_code'];
            sub2api_save_record($id, $record);
            throw new Sub2apiModuleException($rejected
                ? 'Sub2API 拒绝请求（HTTP ' . $response['http_code'] . '），请核对地址、密钥和额度后重试'
                : 'Sub2API 请求结果不确定，已阻止重复发码，请管理员核对');
        }
        $codes = $response['data']['data'] ?? null;
        if (!is_array($codes) || count($codes) !== 1 || !isset($codes[0])) {
            throw new Sub2apiModuleException('Sub2API 返回的兑换码数量异常，结果待核对');
        }
        $code = sub2api_validate_code($codes[0], $amount);
        $record['state'] = 'delivered';
        $record['code_encrypted'] = cmf_encrypt($code['code']);
        $record['upstream_id'] = (int) $code['id'];
        $record['expires_at'] = $code['expires_at'] ?? null;
        $record['delivered_at'] = time();
        sub2api_save_record($id, $record);
        return ['status' => 'success', 'msg' => '兑换码已生成'];
    } catch (Sub2apiModuleException $e) {
        return ['status' => 'error', 'msg' => $e->getMessage()];
    } catch (\Throwable $e) {
        // SQL, TLS and encryption exceptions may contain private configuration.
        return ['status' => 'error', 'msg' => '模块执行失败，请管理员核对交付记录；请勿重新发码'];
    }
}

function sub2api_TestLink($params)
{
    try {
        list($base, $key) = sub2api_credentials($params);
        $response = sub2api_http($base, $key, '/api/v1/admin/redeem-codes/stats');
        return ['status' => 200, 'data' => ['server_status' => $response['ok'] ? 1 : 0,
            'msg' => $response['ok'] ? '连接成功' : '连接失败（HTTP ' . $response['http_code'] . '），请核对 URL 和管理员 API Key']];
    } catch (\Throwable $e) {
        return ['status' => 200, 'data' => ['server_status' => 0, 'msg' => '连接失败，请核对接口配置和 PHP cURL 扩展']];
    }
}

function sub2api_Renew($params)
{
    return ['status' => 'error', 'msg' => '兑换码为一次性交付，不支持续费'];
}

function sub2api_ChangePackage($params)
{
    return ['status' => 'error', 'msg' => '兑换码为一次性交付，不支持升降级'];
}

function sub2api_ClientArea($params)
{
    return ['redeem' => ['name' => '兑换码', 'template' => 'templates/redeem.html']];
}

function sub2api_ClientAreaOutput($params, $key)
{
    if ($key !== 'redeem') {
        return '';
    }
    try {
        $record = sub2api_host((int) $params['hostid'])['info']['sub2api_redeem'] ?? [];
        $delivered = ($record['state'] ?? '') === 'delivered' && !empty($record['code_encrypted']);
        $redeem_code = $delivered ? cmf_decrypt($record['code_encrypted']) : '';
        if ($delivered && trim($redeem_code) === '') {
            throw new Sub2apiModuleException('兑换码解密失败，请管理员核对');
        }
        return ['template' => 'templates/redeem.html', 'vars' => [
            'delivered' => $delivered,
            'redeem_code' => $redeem_code,
            'redeem_amount' => $delivered ? number_format($record['amount'], 0) : '',
            'redeem_url' => $delivered ? $record['base_url'] . '/redeem' : '',
            'expires_at' => $delivered ? ($record['expires_at'] ?? '') : '',
        ]];
    } catch (\Throwable $e) {
        return '<p>兑换码信息暂时无法读取，请联系管理员。</p>';
    }
}

function sub2api_AdminArea($params)
{
    try {
        $record = sub2api_host((int) $params['hostid'])['info']['sub2api_redeem'] ?? [];
        return ['Sub2API 交付' => '<p>Sub2API 交付状态：' . htmlspecialchars($record['state'] ?? '未发码', ENT_QUOTES, 'UTF-8')
            . '；面额：' . htmlspecialchars((string) ($record['amount'] ?? '-'), ENT_QUOTES, 'UTF-8')
            . ' 元；上游兑换码 ID：' . (int) ($record['upstream_id'] ?? 0) . '</p>'];
    } catch (\Throwable $e) {
        return ['Sub2API 交付' => '<p>Sub2API 交付记录无法读取。</p>'];
    }
}

/** CLI-only recovery; the administrator first identifies the original upstream code. */
function sub2api_RecoverDelivery($params, $upstream_id)
{
    if (PHP_SAPI !== 'cli' || !ctype_digit((string) $upstream_id) || (int) $upstream_id <= 0) {
        throw new Sub2apiModuleException('恢复交付只允许管理员通过 CLI 执行');
    }
    if (($params['type'] ?? '') !== 'software' || ($params['billingcycle'] ?? '') !== 'onetime') {
        throw new Sub2apiModuleException('仅支持一次性付费的软件服务');
    }
    $id = (int) $params['hostid'];
    $snapshot = sub2api_host($id, true);
    $record = $snapshot['info']['sub2api_redeem'] ?? [];
    $legacy_prefix = $snapshot['legacy_code_prefix'];
    if (!in_array($record['state'] ?? '', ['processing', 'uncertain'], true)
        && !($legacy_prefix !== null && ($record['state'] ?? '') === 'delivered')) {
        throw new Sub2apiModuleException('仅允许恢复结果待核对的交付记录');
    }
    list($base, $key) = sub2api_credentials($params);
    if ($base !== $record['base_url']) {
        throw new Sub2apiModuleException('目标实例已变化，请恢复原接口地址后核对');
    }
    $response = sub2api_http($base, $key, '/api/v1/admin/redeem-codes/' . (int) $upstream_id);
    if (!$response['ok']) {
        throw new Sub2apiModuleException('无法读取上游兑换码，未修改交付记录');
    }
    $code = sub2api_validate_code($response['data']['data'] ?? null, $record['amount'], true);
    if ((int) $code['id'] !== (int) $upstream_id) {
        throw new Sub2apiModuleException('上游返回的兑换码 ID 不匹配');
    }
    if ($legacy_prefix !== null) {
        $created_at = isset($code['created_at']) ? strtotime($code['created_at']) : false;
        if (!hash_equals($legacy_prefix, substr($code['code'], 0, strlen($legacy_prefix)))
            || !$created_at || empty($record['requested_at'])
            || abs($created_at - (int) $record['requested_at']) > 120) {
            throw new Sub2apiModuleException('原兑换码前缀或生成时间不匹配，恢复未写入');
        }
    }
    // The administrator confirms ownership; a matching amount alone cannot prove it.
    $snapshot['info']['sub2api_redeem'] = array_merge($record, [
        'state' => 'delivered', 'code_encrypted' => cmf_encrypt($code['code']),
        'upstream_id' => (int) $code['id'], 'expires_at' => $code['expires_at'] ?? null,
        'delivered_at' => time(), 'recovered' => true,
    ]);
    if (!sub2api_compare_save($id, $snapshot, $snapshot['info'])) {
        throw new Sub2apiModuleException('交付记录已变化，恢复未写入，请重新核对');
    }
}
