<!doctype html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>系统更新</title>
    <style>
        body{font:15px/1.6 system-ui,sans-serif;max-width:780px;margin:3rem auto;padding:0 1rem;color:#212529}
        .card{border:1px solid #dee2e6;border-radius:8px;padding:1.5rem}
        .notice{padding:1rem;border-radius:6px;background:#fff3cd;color:#664d03;margin:1rem 0}
        .error{padding:1rem;border-radius:6px;background:#f8d7da;color:#842029;margin:1rem 0}
        .success{padding:1rem;border-radius:6px;background:#d1e7dd;color:#0f5132;margin:1rem 0}
        button{background:#0d6efd;border:0;border-radius:5px;color:#fff;padding:.65rem 1rem;font-size:1rem;cursor:pointer}
        label{display:block;margin:1rem 0}
    </style>
</head>
<body>
<main class="card">
    <h1>覆盖源码包更新</h1>
    <p>请先覆盖源码并安装锁定依赖。此页面不会下载、解压或执行更新包内脚本。</p>

    @if($error)
        <div class="error" role="alert">{{ $error }}</div>
        <p>请核对日志和当前维护状态。若已开始更新，保持停写，排障后再继续。</p>
        <a href="{{ route('update.index') }}">返回更新检查</a>
    @elseif($result)
        <div class="success" role="status">
            <strong>更新完成。</strong>
            <p>版本：{{ $result['release'] }}</p>
            <p>业务库专项升级和 Laravel 迁移已完成。@if($result['update_directory_removed'])项目根目录的 <code>update/</code> 已删除。@endif</p>
            @if($result['maintenance_active'])
                <p>外部维护模式仍在生效。请由运维核对后解除，再恢复队列、Cron 和其他写入者。</p>
            @else
                <p>请按发布说明刷新缓存并确认站点正常，再恢复队列、Cron 和其他写入者。</p>
            @endif
        </div>
        @if(!$result['update_directory_removed'])
            <div class="notice">
                当前 PHP 用户无权删除项目根目录的 <code>update/</code>。请用项目属主执行 <code>rm -rf update</code>，再重新打开本页点击“继续更新”清除更新进度；在此之前请勿覆盖其他源码包。
            </div>
        @endif
    @elseif($inspection)
        <h2>更新预检通过</h2>
        <p>更新包版本：<strong>{{ $inspection['release'] }}</strong>（PHP {{ $inspection['php'] }}）</p>
        @if($inspection['phase'] === 'cleanup')
            <p>数据库阶段已完成。本次仅完成目录清理和维护收尾，不再运行迁移。</p>
        @elseif($inspection['phase'] === 'migrations')
            <p>私有备份和业务库阶段已完成。本次继续执行 Laravel 迁移。</p>
        @else
            <p>本次先完成私有备份和业务库专项升级，再执行 Laravel 迁移。</p>
        @endif
        @if(!$inspection['update_directory_removable'])
            <div class="notice">
                当前 PHP 用户无权删除项目根目录的 <code>update/</code>，无需为此放开项目目录权限。更新仍可执行；数据库和迁移完成后，请用项目属主执行 <code>rm -rf update</code>，再回到本页点击“继续更新”清除更新进度。
            </div>
        @endif
        <div class="notice">
            <strong>执行前请确认：</strong>已停止并排空队列 worker、Cron、MySQL 事件及所有其他数据库写入者。维护模式不会停止已运行的进程。
        </div>
        <form method="post" action="{{ route('update.apply') }}">
            @csrf
            <input type="hidden" name="release" value="{{ $inspection['release'] }}">
            <label><input type="checkbox" name="writers_paused" value="1" required> 我已暂停并排空所有数据库写入者。</label>
            @error('writers_paused')<div class="error" role="alert">请确认写入者已暂停。</div>@enderror
            @error('release')<div class="error" role="alert">请重新打开更新页确认发布版本。</div>@enderror
            <button type="submit">{{ $inspection['phase'] === 'business' ? '开始更新' : '继续更新' }}</button>
        </form>
    @else
        <div class="notice">当前没有待处理的更新包。覆盖源码包后，确认项目根目录含 <code>update/manifest.json</code>，再访问本页。</div>
    @endif
</main>
</body>
</html>
