@if(!is_array($info ?? null) || ($info['result'] ?? 200) != 200)
    <div class="alert alert-warning mb-0">{{ $info['msg'] ?? '获取服务器信息失败' }}</div>
@else
    <div class="row">
        <div class="col-lg-6">
            <table class="table table-bordered text-break">
                <tbody>
                <tr>
                    <th scope="row" class="text-nowrap">操作</th>
                    <td>
                        <form action="{{ !empty($params['secure']) ? 'https' : 'http' }}://{{ $params['server_ip'] ?? '' }}{{ !empty($params['port']) ? ':'.(int) $params['port'] : '' }}/vhost/index.php?c=session&a=login" method="post" target="_blank">
                            <input type="hidden" name="username" value="{{ $params['domain'] ?? '' }}">
                            <input type="hidden" name="passwd" value="{{ $params['password'] ?? '' }}">
                            <button type="submit" class="btn btn-info btn-sm"><i class="bx bx-exit"></i> 登录面板</button>
                        </form>
                    </td>
                </tr>
                <tr><th scope="row" class="text-nowrap">{{ $addressLabel }}</th><td>{{ $params['server_ip'] ?? '' }}</td></tr>
                <tr><th scope="row">账号</th><td>{{ $params['domain'] ?? '' }}</td></tr>
                <tr><th scope="row">密码</th><td>{{ $params['password'] ?? '' }}</td></tr>
                </tbody>
            </table>
        </div>
        <div class="col-lg-6">
            <table class="table table-bordered">
                <tbody>
                <tr>
                    <th scope="row">状态</th>
                    <td>
                        @if(($info['status'] ?? null) == 0)
                            <span class="badge badge-success">运行中</span>
                        @else
                            <span class="badge badge-danger">暂停中</span>
                        @endif
                    </td>
                </tr>
                <tr><th scope="row">空间大小</th><td>{{ $info['web_quota'] ?? '' }}MB</td></tr>
                <tr><th scope="row">数据库大小</th><td>{{ $info['db_quota'] ?? '' }}MB</td></tr>
                <tr><th scope="row">域名绑定数</th><td>{{ ($info['domain'] ?? null) == -1 ? '不限制' : ($info['domain'] ?? '').'个' }}</td></tr>
                </tbody>
            </table>
        </div>
    </div>
@endif
