<script type="text/javascript">
$(function () {
toastr.success('[value]' , '{$Lang.alert}');
setTimeout(function () {
var url = '[url]'
if (url) {
location.href = url
}
}, 500);
});
</script>