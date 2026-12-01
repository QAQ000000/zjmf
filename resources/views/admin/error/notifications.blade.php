<link type="text/css" href="{{ $Themes ?? '' }}/assets/libs/toastr/build/toastr.min.css" rel="stylesheet" />
<script src="{{ $Themes ?? '' }}/assets/libs/toastr/build/toastr.min.js"></script>
<script>
    $(function () {
        toastr.success(@js($value ?? ''), undefined, { escapeHtml: true });
        setTimeout(function () {
            const url = @js(\App\Services\Theme\ThemeOutput::url($url ?? ''));
            if (url) location.href = url;
        }, 500);
    });
</script>
