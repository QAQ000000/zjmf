@use('App\Services\Theme\ThemeOutput', 'Theme')

<!-- 救援系统弹窗 -->
<div class="modal fade" id="dcimModuleRescue" tabindex="-1" role="dialog" aria-labelledby="myLargeModalLabel"
  aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title mt-0">{{ $Lang['rescue_system'] ?? '' }}</h5>
        <button type="button" class="close" data-dismiss="modal" aria-label="Close">
          <span aria-hidden="true">&times;</span>
        </button>
      </div>
      <form>
        <div class="modal-body">
          <div class="form-group row mb-4">
            <label for="horizontal-firstname-input"
              class="col-md-3 col-form-label d-flex justify-content-end">{{ $Lang['system'] ?? '' }}</label>
            <div class="col-md-8">
              <select class="form-control" name="system">
                <option value="1">Linux</option>
                <option value="2">Windows</option>
              </select>
            </div>
          </div>
        </div>
        <input type="hidden" name="id" value="{{ $themeQuery['id'] ?? '' }}">
      </form>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-dismiss="modal">{{ $Lang['cancel'] ?? '' }}</button>
        <button type="button" class="btn btn-primary submit"
          onclick="dcimModuleRescue($(this), '{!! Theme::jsFragment(($themeQuery['id'] ?? null)) !!}')">{{ $Lang['determine'] ?? '' }}</button>
      </div>
    </div>
  </div>
</div>
