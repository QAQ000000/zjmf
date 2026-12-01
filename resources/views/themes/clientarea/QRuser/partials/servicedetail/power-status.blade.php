<div class="mr-3 pointer">
  @if(($Detail['module_power_status'] ?? null) == '1')
  <div class="powerimg d-flex justify-content-center align-items-center" id="powerBox">
<span id="powerStatusIcon" class="bx bx-loader" data-toggle="popover" data-trigger="hover" title=""
  data-content="{{ $Lang['loading'] ?? '' }}..."></span>
  </div>
  @else
  <div class="powerimg d-flex justify-content-center align-items-center" id="statusBox"></div>
  @endif
</div>
