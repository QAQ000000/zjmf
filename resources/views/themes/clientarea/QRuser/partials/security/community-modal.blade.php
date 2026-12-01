<!-- start: interflow -->
<div class="modal fade" id="interflowModal" tabindex="-1" role="dialog" aria-labelledby="exampleModalCenterTitle"
     aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">{{ $Lang['seting_license'] ?? '' }}</h5>

                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <form id="accountbind-form">

                    <div class="form-group row">
                        <label class="col-sm-2 col-form-label" name="i_type">
                        </label>
                        <div class="col-sm-9">
                            <div class="input-group">
                                <input id="copy-apiss" name="qq" class="form-control" />
                            </div>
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
