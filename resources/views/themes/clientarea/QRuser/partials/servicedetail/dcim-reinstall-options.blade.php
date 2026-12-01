<div class="row" id="dcimModuleReinstallDisk" style="display:none;">
  <label for="horizontal-firstname-input"
    class="col-md-2 col-form-label d-flex justify-content-end">{{ $Lang['disk'] ?? '' }}</label>
  <div class="col-md-6">
    <select class="form-control" name="disk">
      <option value="0">disk0</option>
    </select>
  </div>
</div>
<div class="row">
  <div class="col-md-2 offset-md-2 d-flex align-items-center justify-content-end">
    <div class="custom-control custom-checkbox mb-4">
      <input type="checkbox" class="custom-control-input" id="dcimModuleReinstallConfirm" value="1"
        onchange="dcimReinstallConfirm($(this))">
      <label class="custom-control-label" for="dcimModuleReinstallConfirm">{{ $Lang['finished_backup'] ?? '' }}</label>
    </div>
  </div>
</div>
