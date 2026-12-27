<div class="table-responsive">
    <table class="table table-bordered text-break mb-0">
        <tbody>
        <tr>
            <th scope="row" class="text-nowrap">操作</th>
            <td>
                <form action="{{ $url ?? '' }}" method="post" target="_blank">
                    <input type="hidden" name="username" value="{{ $username ?? '' }}">
                    <input type="hidden" name="password" value="{{ $password ?? '' }}">
                    <button type="submit" class="btn btn-info btn-sm"><i class="bx bx-exit"></i> 登录面板</button>
                </form>
            </td>
        </tr>
        <tr><th scope="row" class="text-nowrap">产品名</th><td>{{ $product_name ?? '' }}</td></tr>
        <tr><th scope="row">账号</th><td>{{ $username ?? '' }}</td></tr>
        <tr><th scope="row">密码</th><td>{{ $password ?? '' }}</td></tr>
        <tr><th scope="row">备注</th><td>{{ $note ?? '' }}</td></tr>
        </tbody>
    </table>
</div>
