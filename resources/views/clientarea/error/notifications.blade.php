<script type="text/javascript">
$(function () {
toastr.success('{!! \App\Services\Theme\ThemeOutput::jsFragment(e($value ?? '[value]')) !!}' , '{!! \App\Services\Theme\ThemeOutput::jsFragment((($Lang['alert'] ?? null) ?? null)) !!}');
setTimeout(function () {
var url = '{!! \App\Services\Theme\ThemeOutput::jsFragment(\App\Services\Theme\ThemeOutput::url($url ?? '[url]')) !!}'
if (url) {
location.href = url
}
}, 500);
});
</script>