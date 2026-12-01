<link type="text/css" href="{{ $Themes ?? '' }}/assets/libs/toastr/build/toastr.min.css" rel="stylesheet" />
<script src="{{ $Themes ?? '' }}/assets/libs/toastr/build/toastr.min.js"></script>
<script>
    $(function () {
        toastr.error(@js($value ?? ''), undefined, { escapeHtml: true });
    });
</script>
