@if((int) request()->attributes->get('contactid', 0) === 0)
<section id="bot-bindings" class="card mb-3" hidden data-testid="bot-bindings">
    <div class="card-body">
        <h4 class="card-title">机器人绑定</h4>
        <div data-bot-error class="alert alert-danger" role="alert" hidden></div>
        <div data-bot-channels></div>
    </div>
</section>
<div class="modal fade" id="botBindingModal" tabindex="-1" role="dialog" aria-labelledby="botBindingTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="botBindingTitle">绑定机器人</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="关闭"><span aria-hidden="true">&times;</span></button>
            </div>
            <div class="modal-body">
                <a data-bot-link class="btn btn-primary" target="_blank" rel="noopener noreferrer">打开机器人</a>
                <p data-bot-status class="mt-3 mb-1" aria-live="polite"></p>
                <p data-bot-account></p>
                <div data-bot-modal-error class="alert alert-danger" role="alert" hidden></div>
            </div>
            <div class="modal-footer">
                <button data-bot-confirm type="button" class="btn btn-primary" hidden>确认绑定</button>
                <button type="button" class="btn btn-light" data-dismiss="modal">关闭</button>
            </div>
        </div>
    </div>
</div>
<script src="{{ \App\Services\Theme\BladeRenderer::versionedAssetUrl($themeAssetRoot, 'assets/js/bot-bindings.js') }}"></script>
@endif
