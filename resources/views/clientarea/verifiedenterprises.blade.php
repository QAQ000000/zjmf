@extends($themeLayout ?? 'clientarea.layouts.fragment')
@section('content')
<div class="card">
<div class="card-body p-5">
<div class="row justify-content-center">
<div class="col-10">

<div class="verified_not_certified">
<div class="not_certified_title">
{{ (($Lang['not_name_authentication'] ?? null) ?? null) }}</div>
<div class="not_certified_text">
{{ (($Lang['chinese_people_method'] ?? null) ?? null) }}</div>
<div class="row">
<div class="col-6">
<div class="type-item">
<div class="type-icon personal"></div>
<div class="type-title">{{ (($Lang['personal_certification'] ?? null) ?? null) }}</div>
<div class="type-desc">{{ (($Lang['personal_card'] ?? null) ?? null) }}</div>
<ul class="list-unstyled type-info">
<li><i class="fas fa-check-circle"></i> {{ (($Lang['examine_immediate'] ?? null) ?? null) }}</li>
<li><i class="fas fa-check-circle"></i> {{ (($Lang['upgrade_enterprise_user'] ?? null) ?? null) }}</li>
</ul>
<a href="#" class="btn btn-primary btn-block waves-effect waves-light">{{ (($Lang['certification_now'] ?? null) ?? null) }}</a>
</div>
</div>
<div class="col-6">
<div class="type-item">
<div class="type-icon enterprises"></div>
<div class="type-title">{{ (($Lang['enterprise_certification'] ?? null) ?? null) }}</div>
<div class="type-desc">{{ (($Lang['business_license_corporation'] ?? null) ?? null) }}</div>
<ul class="list-unstyled type-info">
<li><i class="fas fa-check-circle"></i> {{ (($Lang['examine_immediate'] ?? null) ?? null) }}</li>
<li><i class="fas fa-check-circle"></i> {{ (($Lang['application_enterprise_record'] ?? null) ?? null) }}</li>
</ul>
<a href="#" class="btn btn-primary btn-block waves-effect waves-light">{{ (($Lang['certification_now'] ?? null) ?? null) }}</a>
</div>
</div>
</div>
</div>

</div>
</div>
</div>
</div>
@endsection
