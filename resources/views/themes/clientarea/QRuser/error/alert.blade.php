@use('App\Services\Theme\ThemeOutput', 'Theme')
<!-- <div class="alert alert-danger mb-4">
<div class="alert-body">{{ $value ?? '[value]' }}</div>
</div> -->
<script type="text/javascript">
$(function () {
toastr.error('{!! Theme::jsFragment(e($value ?? '[value]')) !!}' , '{!! Theme::jsFragment(($Lang['alert'] ?? null)) !!}');
});
</script>