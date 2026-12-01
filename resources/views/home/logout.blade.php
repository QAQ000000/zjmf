<!doctype html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ lang('退出登录') }}</title>
</head>
<body>
    <form action="/logout" method="post">
        @csrf
        <button type="submit">{{ lang('退出登录') }}</button>
    </form>
</body>
</html>
