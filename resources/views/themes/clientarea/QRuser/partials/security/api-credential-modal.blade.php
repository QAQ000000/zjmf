<!-- start: api -->
<template id="qruser-api-credential">{{ $Userinfo['user']['api_password'] ?? '' }}</template>
<div class="modal fade" id="getapiModal" tabindex="-1" role="dialog" aria-labelledby="exampleModalCenterTitle"
     aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">{{ $Lang['modify_key'] ?? '' }}</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <form>
                    <div class="form-group row">
                        <label class="col-sm-2 col-form-label">{{ $Lang['api_key'] ?? '' }}</label>
                        <div class="col-sm-9">
                            <div class="input-group">
                                <input id="copy-apiss" type="password" name="api"
                                       class="form-control api_passwordss"
                                       placeholder="{{ $Lang['please_enter_code'] ?? '' }}" />
                                <div class="input-group-append">
                                    <button type="button" class="btn btn-secondary btn-password">
                                        <i class="fas fa-eye"></i>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="form-group row mb-0">
                        <label class="col-sm-2"></label>
                        <div class="col-sm-8">
                            <button type="button" class="btn btn-default btn-sm btn-copies w-xs mr-1"
                                    data-clipboard-target="#copy-apiss" id="btn-copies" onclick="cpBtn()">
                                {{ $Lang['copy'] ?? '' }}                            </button>
                            <button type="button" onClick="getApiPwd()" class="btn btn-default btn-sm btn-random w-xs">
                                {{ $Lang['reset'] ?? '' }}                            </button>
                        </div>
                    </div>
                </form>
                <script src="@themeAsset('assets/libs/clipboard/clipboard.min.js')"></script>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-primary mr-2" id="getapiModalSubmit"
                        onclick="getapiModalCheckForm()">{{ $Lang['determine'] ?? '' }}</button>
                <button type="button" class="btn btn-outline-light" data-dismiss="modal">{{ $Lang['cancel'] ?? '' }}</button>
            </div>
        </div>
    </div>
</div>
