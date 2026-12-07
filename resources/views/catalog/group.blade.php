@extends('catalog.layout')
@section('content')
<nav class="crumbs" aria-label="面包屑"><a href="{{ $catalogUrl }}">商品目录</a><span>{{ $group['first_name'] }}</span><span>{{ $group['name'] }}</span></nav>
<div class="tools"><a href="{{ $documentUrl }}">Markdown 文档</a><a href="{{ $group['purchase_url'] }}">进入订购目录</a></div>
<article>{!! $body !!}</article>
<nav class="pagination" aria-label="分页">
    @if($group['page'] > 1)<a rel="prev" href="{{ $group['url'] }}?page={{ $group['page'] - 1 }}">上一页</a>@endif
    <span>第 {{ $group['page'] }} / {{ $group['pages'] }} 页</span>
    @if($group['page'] < $group['pages'])<a rel="next" href="{{ $group['url'] }}?page={{ $group['page'] + 1 }}">下一页</a>@endif
</nav>
@endsection
