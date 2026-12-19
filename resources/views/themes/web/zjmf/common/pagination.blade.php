@php
    $total = (int) ($total ?? 0);
    $current = (int) ($current ?? 1);
    $url = $url ?? null;
    $window = 3;
@endphp
@if($total > 1 && $url)
<nav class="zj-pagination" aria-label="分页">
@if($current > 1)
    <a href="{{ $url(max(1, $current - 1)) }}" rel="prev">上一页</a>
@endif
@for($i = max(1, $current - $window); $i <= min($total, $current + $window); $i++)
@if($i === $current)
    <span class="is-active" aria-current="page">{{ $i }}</span>
@else
    <a href="{{ $url($i) }}">{{ $i }}</a>
@endif
@endfor
@if($current < $total)
    <a href="{{ $url(min($total, $current + 1)) }}" rel="next">下一页</a>
@endif
</nav>
@endif
