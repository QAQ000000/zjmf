@if(request()->hasSession())<meta name="csrf-token" content="{{ csrf_token() }}"><script src="/browser-csrf.js"></script>@endif
