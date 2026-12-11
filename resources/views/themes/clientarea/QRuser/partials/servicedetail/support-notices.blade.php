<style>
  .qr-service-notice {
    margin-bottom: 15px;
    padding: 20px;
    border: 1px solid var(--qr-color-border, #e0e0e0);
    border-radius: var(--qr-radius-card, 12px);
    background: var(--qr-color-surface, #f9fbfd);
    box-shadow: var(--qr-shadow-card, 0 4px 6px rgba(0, 0, 0, .05));
    color: var(--qr-color-text, #444);
    font: 14px/1.6 'Segoe UI', Roboto, Oxygen, Ubuntu, Cantarell, sans-serif;
  }

  .qr-service-notice-title {
    display: block;
    margin-bottom: 10px;
    color: var(--qr-color-link, #2563eb);
    font-size: 15px;
  }

  .qr-service-notice-contact svg {
    margin-right: 8px;
    color: var(--qr-color-link, #2563eb);
    flex: none;
  }

  .qr-service-notice-contact a.text-primary {
    padding: 4px 8px;
    border-radius: 4px;
    color: var(--qr-color-link, #2563eb) !important;
    overflow-wrap: anywhere;
    font-weight: 500;
    text-decoration: none;
  }

  .qr-service-notice-contact a:is(:hover, :focus-visible) {
    background-color: var(--qr-color-surface-hover, #e0e7ff);
  }

  .qr-service-notice-hint {
    display: block;
    padding: 8px 10px;
    border-radius: var(--qr-radius-sm, 6px);
    background: var(--qr-color-surface-muted, #f0f4f8);
    color: var(--qr-color-muted, #666);
    font-size: 13px;
    line-height: 1.5;
  }

  .qr-service-notice-example {
    padding: 2px 6px;
    border-radius: 4px;
    background: var(--qr-color-danger-surface, #fcebea);
    color: var(--qr-color-danger, #b42318);
  }
</style>

<!-- 客服联系信息 -->
<div class="qr-service-notice">
    <strong class="qr-service-notice-title">联系客服</strong>
    <span class="d-block mb-2">客服联系方式：</span>

    <span class="qr-service-notice-contact d-flex align-items-center my-2">
      <svg width="16" height="16" viewBox="0 0 24 24" aria-hidden="true" fill="currentColor">
        <path d="M8 5H16V7H8V5ZM9 9H15V11H9V9ZM5.999 2C4.894 2 4 2.898 4 4V20C4 21.102 4.894 22 5.999 22H18.001C19.106 22 20 21.102 20 20V4C20 2.898 19.106 2 18.001 2H5.999ZM18 4V14H6V4H18ZM6 16H18V20H6V16Z"/>
      </svg>
      <a class="text-primary" href="https://qm.qq.com/q/1mzWqYKfWM&personal_qrcode_source=3"
         target="_blank" rel="noopener">QQ 3228696300</a>
    </span>

    <span class="qr-service-notice-contact d-flex align-items-center my-2">
      <svg width="16" height="16" viewBox="0 0 24 24" aria-hidden="true" fill="currentColor">
        <path d="M22 6C22 4.9 21.1 4 20 4H4C2.9 4 2 4.9 2 6V18C2 19.1 2.9 20 4 20H20C21.1 20 22 19.1 22 18V6ZM20 6L12 11L4 6H20ZM12 13L4 8V18H20V8L12 13Z"/>
      </svg>
      <a class="text-primary" href="mailto:admin@sakuraidc.cc"
         target="_blank" rel="noopener">邮箱 admin@sakuraidc.cc</a>
    </span>

    <span class="qr-service-notice-hint mt-3">
      以上方式均能快速联系客服，客服基本全天在线<br>
      (微信客服系统有问题，收不到通知，建议优先使用QQ或邮箱)<br>
      客服在线时间：上午11点～凌晨1点
    </span>
</div>
<div class="qr-service-notice">
    <strong class="qr-service-notice-title">系统重要提示</strong>

    <div class="mb-3">
      <div class="font-weight-bold mb-2">1. 新开的海外机器无法连接</div>
      <div class="ml-2">
        仅限海外新开的，因为是随机端口，请检查端口是否填写正确，如果填写正确，也连接不上就重装系统，端口会自动还原为默认的，重装完，然后刷新页面即可。
      </div>
    </div>

    <div>
      <div class="font-weight-bold mb-2">2. 服务器密码安全</div>
      <div class="ml-2">
        服务器上部署的所有服务，请勿使用弱密码，例如:
        <span class="qr-service-notice-example">123456</span>、
        <span class="qr-service-notice-example">admin</span>、
        <span class="qr-service-notice-example">admin123</span>
        我们建议使用密码管理器，随机生成密码，
      </div>
    </div>

    <div class="qr-service-notice-hint mt-3">
      注意：请务必遵循上述安全建议，以确保您的服务器安全可靠。
    </div>
</div>
