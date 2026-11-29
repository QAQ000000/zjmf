<script type="text/javascript">
	$(function () {
		toastr.success('{$value|js}');
		setTimeout(function () {
			var url = '{$url|url|js}'
			if (url) {
				location.href = url
			}
		}, 500);
	});
</script>