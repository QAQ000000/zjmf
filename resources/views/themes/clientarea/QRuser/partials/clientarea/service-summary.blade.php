<section class="col-md-6 col-xl-6">
                <x-qruser.card class="card-body">
                    <h4 class="card-title mb-4">{{ $Lang['rebate'] ?? '' }}</h4>
                    <div class="app-overview-card__content">
                        <div class="_ov-disk-snapshot" style="background-image: url(&quot;@themeAsset('assets/static/images/cm.svg')&quot;);">
                            <div class="_ov-disk-snapshot__inner">
                                <h5 class="app-overview-mb-3n">{{ $Lang['consumptiony'] ?? '' }}</h5>
                                <p class="_ov-disk-snapshot__info">{{ $Lang['Become'] ?? '' }}{{ $Setting['company_name'] ?? '' }}{{ $Lang['messenger'] ?? '' }}，{{ $Lang['register_through_promotion'] ?? '' }}{{ $Lang['successful_promotion'] ?? '' }}</p>
                                <div class="_ov-disk-snapshot__op">
                                    <a class="app-overview-link-external" href="affiliates">{{ (($ClientArea['aff_msg']['affStatus'] ?? null) == 1) ? (($Lang['affyes'] ?? null)) : (($Lang['promoter_immediately'] ?? null)) }}</a>
                                </div>
                            </div>
                        </div>
                    </div>
                </x-qruser.card>
            </section>
