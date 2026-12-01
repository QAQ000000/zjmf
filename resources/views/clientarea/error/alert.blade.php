<!-- <div class="alert alert-danger mb-4">
<div class="alert-body">{{ $value ?? '[value]' }}</div>
</div> -->
<script type="text/javascript">
$(function () {
toastr.error('{!! \App\Services\Theme\ThemeOutput::jsFragment(e($value ?? '[value]')) !!}' , '{!! \App\Services\Theme\ThemeOutput::jsFragment((($Lang['alert'] ?? null) ?? null)) !!}');
});
</script>