<div class="card">
<div class="card-body p-5">

<div class="verified_not_certified">
<div class="not_certified_title">
{{ (($Lang['promoter_immediately'] ?? null) ?? null) }} 
</div>
<div class="not_certified_text text-center">
{{ (($Lang['register_through_promotion'] ?? null) ?? null) }}<br/>
{{ (($Lang['successful_promotion'] ?? null) ?? null) }}</div>
<div class="border text-center">
<div class="row">
<div class="col-sm-4 mt-5">
<div class="affiliates-item">
<div class="affiliates-item-icon mb-3">
<img src="{{ \App\Services\Theme\ThemeOutput::url((($Setting['system_url'] ?? null) ?? null), true) }}@themeAsset('assets/images/promote1.png')" alt="">
</div>
<div class="affiliates-item-info">
<h4 class="affiliates-item-title">{{ (($Lang['apply_promoter'] ?? null) ?? null) }}</h4>
<div class="affiliates-item-text">{{ (($Lang['get_your_personal_link'] ?? null) ?? null) }}</div>
</div>
</div>
</div>
<div class="col-sm-4 mt-5">
<div class="affiliates-item">
<div class="affiliates-item-icon mb-3">
<img src="{{ \App\Services\Theme\ThemeOutput::url((($Setting['system_url'] ?? null) ?? null), true) }}@themeAsset('assets/images/promote2.png')" alt="">
</div>
<div class="affiliates-item-info">
<h4 class="affiliates-item-title">{{ (($Lang['share_promotion_links'] ?? null) ?? null) }}</h4>
<div class="affiliates-item-text">{{ (($Lang['share_promotion_links_tip'] ?? null) ?? null) }}</div>
</div>
</div>
</div>
<div class="col-sm-4 mt-5">
<div class="affiliates-item">
<div class="affiliates-item-icon mb-3">
<img src="{{ \App\Services\Theme\ThemeOutput::url((($Setting['system_url'] ?? null) ?? null), true) }}@themeAsset('assets/images/promote3.png')" alt="">
</div>
<div class="affiliates-item-info">
<h4 class="affiliates-item-title">{{ (($Lang['get_rgbate'] ?? null) ?? null) }}</h4>
<div class="affiliates-item-text">{{ (($Lang['get_rgbate_tip'] ?? null) ?? null) }}</div>
</div>
</div>
</div>
<div class="col-12 mt-5 mb-5">
<a href="javascript:;" class="btn btn-primary w-lg activation">{{ (($Lang['apply_now'] ?? null) ?? null) }}</a>
</div>
</div>
</div>
</div>

</div>
</div>