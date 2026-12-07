@extends('catalog.layout')
@section('content')
<nav class="crumbs" aria-label="面包屑"><a href="{{ $catalogUrl }}">商品目录</a><a href="{{ $product['group_url'] }}">{{ $product['group_name'] }}</a><span>{{ $product['name'] }}</span></nav>
<div class="tools"><a href="{{ $documentUrl }}">Markdown 文档</a><a href="{{ $product['purchase_url'] }}">配置与订购</a></div>
<article>{!! $body !!}</article>
@endsection
