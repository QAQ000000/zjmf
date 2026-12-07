@extends('catalog.layout')
@section('content')
<h1>商品目录</h1>
<p class="muted">浏览商品分组，查看配置说明、计费周期与公开报价。</p>
<div class="grid">
@forelse($groups['items'] as $group)
    <section class="card"><p class="muted">{{ $group['first_name'] }}</p><h2><a href="{{ $group['url'] }}">{{ $group['name'] }}</a></h2><p>{{ $group['description'] }}</p><a href="{{ $group['url'] }}.md">Markdown 文档</a></section>
@empty
    <p>暂无公开商品分组。</p>
@endforelse
</div>
<nav class="pagination" aria-label="分页">
    @if($groups['page'] > 1)<a rel="prev" href="{{ $catalogUrl }}?page={{ $groups['page'] - 1 }}">上一页</a>@endif
    <span>第 {{ $groups['page'] }} / {{ $groups['pages'] }} 页</span>
    @if($groups['page'] < $groups['pages'])<a rel="next" href="{{ $catalogUrl }}?page={{ $groups['page'] + 1 }}">下一页</a>@endif
</nav>
@endsection
