<div class="row">
    <div class="col-lg-6">
        <table class="table table-bordered text-break">
            <tbody>
            <tr>
                <th scope="row">操作</th>
                <td>
                    <form action="{{ !empty($params['secure']) ? 'https' : 'http' }}://{{ !empty($params['server_ip']) ? $params['server_ip'] : ($params['server_host'] ?? '') }}{{ !empty($params['port']) ? ':'.(int) $params['port'] : '' }}/api/vhost/host_login" method="post" target="_blank">
                        <input type="hidden" name="account" value="{{ $params['username'] ?? '' }}">
                        <input type="hidden" name="password" value="{{ $params['password'] ?? '' }}">
                        <input type="hidden" name="id" value="{{ $params['customfields']['host_id'] ?? '' }}">
                        <button type="submit" class="btn btn-info btn-sm"><i class="bx bx-exit"></i> 登录面板</button>
                    </form>
                </td>
            </tr>
            <tr><th scope="row">域名解析到</th><td>{{ $params['server_ip'] ?? '' }}</td></tr>
            <tr><th scope="row">主机名</th><td>{{ $params['domain'] ?? '' }}</td></tr>
            @foreach(['domain_max' => '可绑定域名数', 'sql_back_num' => '数据库备份数', 'web_back_num' => '网站备份数'] as $key => $label)
                <tr><th scope="row" class="text-nowrap">{{ $label }}</th><td>{{ empty($info[$key]) ? '不限制' : $info[$key].' 个' }}</td></tr>
            @endforeach
            </tbody>
        </table>
    </div>
    <div class="col-lg-6">
        <table class="table table-bordered text-break">
            <tbody>
            <tr><th scope="row">面板账号</th><td>{{ $params['username'] ?? '' }}</td></tr>
            <tr><th scope="row">面板密码</th><td>{{ $params['password'] ?? '' }}</td></tr>
            <tr><th scope="row">FTP账号</th><td>{{ $info['ftp']['username'] ?? '' }}</td></tr>
            <tr><th scope="row">FTP密码</th><td>{{ $info['ftp']['password'] ?? '' }}</td></tr>
            <tr><th scope="row" class="text-nowrap">数据库账号</th><td>{{ $info['sql'][0]['username'] ?? '' }}</td></tr>
            <tr><th scope="row" class="text-nowrap">数据库密码</th><td>{{ $info['sql'][0]['password'] ?? '' }}</td></tr>
            </tbody>
        </table>
    </div>
</div>
