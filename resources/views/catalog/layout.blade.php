<!doctype html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
    <meta name="description" content="{{ $description }}">
    <meta name="keywords" content="{{ $keywords }}">
    <meta name="robots" content="index, follow">
    <link rel="canonical" href="{{ $canonical }}">
    <link rel="alternate" type="text/markdown" href="{{ $documentUrl }}" title="Markdown 文档">
    @if($structuredJson !== '')
    <script type="application/ld+json">{!! $structuredJson !!}</script>
    @endif
    <style>
        :root{color-scheme:light;--ink:#172b44;--muted:#5d6d80;--line:#dbe3ed;--accent:#1659b7}
        *{box-sizing:border-box}body{margin:0;font-family:system-ui,-apple-system,"Segoe UI",sans-serif;color:var(--ink);background:#f6f8fb;line-height:1.8}
        a{color:var(--accent);text-underline-offset:3px}a:hover{text-decoration-thickness:2px}
        header{background:white;border-bottom:1px solid var(--line)}header>div,main,footer{max-width:1080px;margin:auto;padding:24px}
        header>div{display:flex;justify-content:space-between;gap:20px;align-items:center}header .brand{font-weight:700;text-decoration:none}
        main{min-height:65vh}article{padding:32px;background:white;border:1px solid var(--line);border-radius:12px;overflow-wrap:anywhere}
        h1{font-size:2rem;line-height:1.4;margin-top:0}h2{margin-top:2rem;font-size:1.35rem}h3{font-size:1.1rem}p,ul{margin:1em 0}
        .crumbs,.tools,.pagination{display:flex;flex-wrap:wrap;gap:16px;margin-bottom:20px}.tools{justify-content:flex-end;font-size:.9rem}
        .grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:20px}.card{padding:24px;background:white;border:1px solid var(--line);border-radius:12px}
        .card h2{margin-top:0}.muted,footer{color:var(--muted)}.pagination{margin-top:24px;justify-content:space-between}
        article img{max-width:100%;height:auto}article table{display:block;overflow:auto;max-width:100%;border-collapse:collapse}th,td{border:1px solid var(--line);padding:8px}
        pre{overflow:auto;padding:16px;background:#f2f5fa}footer{font-size:.9rem;border-top:1px solid var(--line)}
        @media(max-width:600px){main{padding:16px}article{padding:20px}h1{font-size:1.6rem}header>div{padding:16px}}
    </style>
</head>
<body>
<header><div><a class="brand" href="{{ $catalogUrl }}">{{ $siteName }} · 商品目录</a><a href="{{ $catalogUrl }}/index.md">文档目录</a></div></header>
<main>
    @yield('content')
</main>
<footer>公开报价使用本站默认币种。商品配置、计费和购买条件请在订购前确认。</footer>
</body>
</html>
