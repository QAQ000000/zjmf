<!-- start: 二次验证 开启 -->
<div class="modal fade" id="toggleSecondVerifyModalOpen" tabindex="-1" role="dialog"
     aria-labelledby="exampleModalCenterTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">{{ $Lang['prompt'] ?? '' }}</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <div class="d-flex align-items-center">
                    <i class="fas fa-exclamation-circle fs-20 text-warning mr-2"></i>
                    {{ $Lang['determine_verification'] ?? '' }}                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-light" data-dismiss="modal">{{ $Lang['cancel'] ?? '' }}</button>
                <button type="button" class="btn btn-primary mr-2" id="toggleSecondVerifySubmitOpen"
                        onclick="toggleSecondVerifySubmitOpen()">{{ $Lang['determine'] ?? '' }}</button>
            </div>
        </div>
    </div>
</div>
