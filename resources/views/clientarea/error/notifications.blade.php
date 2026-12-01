@use('App\Services\Theme\ThemeOutput', 'Theme')
<script type="text/javascript">
$(function () {
toastr.success('{!! Theme::jsFragment(e($value ?? '[value]')) !!}' , '{!! Theme::jsFragment(($Lang['alert'] ?? null)) !!}');
setTimeout(function () {
var url = '{!! Theme::jsFragment(Theme::url($url ?? '[url]')) !!}'
if (url) {
location.href = url
}
}, 500);
});
</script>