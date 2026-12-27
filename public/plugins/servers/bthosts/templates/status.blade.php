<div class="table-responsive">
    <table class="table table-bordered mb-0">
        <tbody>
        <tr><th scope="row">主机状态</th><td>{{ $info['status'] ?? '' }}</td></tr>
        @foreach(['site' => '站点使用量', 'sql' => '数据库使用量', 'flow' => '月流量使用量'] as $key => $label)
            <tr>
                <th scope="row" class="text-nowrap">{{ $label }}</th>
                <td>
                    @if(empty($info[$key.'_max']))
                        不限制大小
                    @else
                        {{ $info[$key.'_size'] ?? 0 }}/{{ $info[$key.'_max'] }}MB
                        <progress class="d-block w-100" aria-label="{{ $label }}" value="{{ $info[$key.'_size'] ?? 0 }}" max="{{ $info[$key.'_max'] }}"></progress>
                    @endif
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div>
