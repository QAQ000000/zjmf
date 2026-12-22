<style>
    .info-card {
        background: #f8f9fa;
        border: 1px solid #dee2e6;
        border-radius: 0.375rem;
        padding: 1.5rem;
        margin-bottom: 1.5rem;
    }

    .info-item {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 0.5rem 0;
        border-bottom: 1px solid #e9ecef;
    }

    .info-item:last-child {
        border-bottom: none;
    }

    .info-label {
        font-weight: 600;
        color: #495057;
    }

    .info-value {
        color: #6c757d;
    }

    .action-section {
        background: #ffffff;
        border: 1px solid #dee2e6;
        border-radius: 0.375rem;
        padding: 2rem;
        text-align: center;
    }

    .success-message {
        color: #28a745;
        background: #d4edda;
        border: 1px solid #c3e6cb;
        border-radius: 0.375rem;
        padding: 1rem;
        margin-bottom: 1rem;
    }

    .error-message {
        color: #dc3545;
        background: #f8d7da;
        border: 1px solid #f5c6cb;
        border-radius: 0.375rem;
        padding: 1rem;
        margin-bottom: 1rem;
    }

    .warning-text {
        color: #856404;
        background: #fff3cd;
        border: 1px solid #ffeaa7;
        border-radius: 0.375rem;
        padding: 1rem;
        margin-bottom: 1.5rem;
        font-size: 0.9rem;
    }
</style>

<div class="container-fluid">
    <div class="row">
        <div class="col-12">
            <h4 class="mb-4">添加内网IP</h4>

            <!-- 成功消息 -->
            @if(isset($success_msg))
            <div class="success-message">
                <i class="fas fa-check-circle"></i> {{ $success_msg ?? '' }}
            </div>
            @endif

            <!-- 错误消息 -->
            @if(isset($error_msg))
            <div class="error-message">
                <i class="fas fa-exclamation-circle"></i> {{ $error_msg ?? '' }}
            </div>
            @endif

            <!-- 服务器信息 -->
            <div class="info-card">
                <h5 class="mb-3">服务器信息</h5>
                <div class="info-item">
                    <span class="info-label">实例ID:</span>
                    <span class="info-value">{{ $instance_id ?? '-' }}</span>
                </div>
                <div class="info-item">
                    <span class="info-label">主机IP:</span>
                    <span class="info-value">{{ $host_ip ?? '-' }}</span>
                </div>
                @if(isset($instance_info))
                <div class="info-item">
                    <span class="info-label">实例状态:</span>
                    <span class="info-value">{{ $instance_info['status'] ?? '-' }}</span>
                </div>
                <div class="info-item">
                    <span class="info-label">实例规格:</span>
                    <span class="info-value">{{ $instance_info['specification'] ?? '-' }}</span>
                </div>
                @endif
            </div>

            <!-- 操作说明 -->
            <div class="warning-text">
                <i class="fas fa-info-circle"></i>
                <strong>重要提示：</strong>
                <ul class="mb-0 mt-2">
                    <li>添加内网IP将为您的云服务器分配一个内网IP地址</li>
                    <li>内网IP可用于同一网络内的服务器之间通信</li>
                    <li>添加成功后需要重启服务器才能生效</li>
                    <li>此操作不可撤销，请确认后再执行</li>
                </ul>
            </div>

            <!-- 操作区域 -->
            <div class="action-section">
                @if(!isset($action_result) || $action_result != 'success')
                <div>
                    <h5 class="mb-3">确认添加内网IP</h5>
                    <p class="text-muted mb-4">点击下方按钮为您的云服务器添加内网IP地址</p>

                    <button type="button" class="btn btn-primary btn-lg" id="confirmAddIntranetIp">
                        <i class="fas fa-plus-circle"></i> 添加内网IP
                    </button>

                    <button type="button" class="btn btn-secondary btn-lg ml-3" onclick="history.back()">
                        <i class="fas fa-arrow-left"></i> 返回
                    </button>
                </div>
                @else
                <div>
                    <h5 class="mb-3 text-success">内网IP添加成功！</h5>
                    <p class="text-muted mb-4">您的云服务器已成功分配内网IP，请重启服务器使其生效</p>

                    <button type="button" class="btn btn-success btn-lg" onclick="location.reload()">
                        <i class="fas fa-sync-alt"></i> 刷新页面
                    </button>

                    <button type="button" class="btn btn-secondary btn-lg ml-3" onclick="history.back()">
                        <i class="fas fa-arrow-left"></i> 返回
                    </button>
                </div>
                @endif
            </div>
        </div>
    </div>
</div>

<script>
$(document).ready(function() {
    $('#confirmAddIntranetIp').click(function() {
        if(confirm('确定要为该实例添加内网IP吗？此操作不可撤销。')) {
            var $btn = $(this);
            $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> 处理中...');

            $.ajax({
                url: window.location.href,
                type: 'POST',
                data: {
                    action: 'add_intranet_ip'
                },
                dataType: 'json',
                success: function(response) {
                    if(response.status === 'success') {
                        alert('内网IP分配成功！页面将刷新以显示最新状态。');
                        location.reload();
                    } else {
                        alert('内网IP分配失败：' + (response.msg || '未知错误'));
                        $btn.prop('disabled', false).html('<i class="fas fa-plus-circle"></i> 添加内网IP');
                    }
                },
                error: function(xhr, status, error) {
                    alert('请求失败，请稍后重试。错误信息：' + error);
                    $btn.prop('disabled', false).html('<i class="fas fa-plus-circle"></i> 添加内网IP');
                }
            });
        }
    });
});
</script>
