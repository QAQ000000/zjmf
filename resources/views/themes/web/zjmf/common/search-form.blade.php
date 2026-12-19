@php
    $action = $action ?? '/newssearch.html';
    $placeholder = $placeholder ?? '输入关键词搜索';
    $value = $value ?? '';
@endphp
<form class="zj-search" action="{{ $action }}" method="get" role="search">
    <input type="search" name="search" value="{{ $value }}" placeholder="{{ $placeholder }}" aria-label="{{ $placeholder }}">
    <button type="submit">搜索</button>
</form>
