<section class="col-md-12 col-xl-12 b-1">
                <x-qruser.card class="card-body">
                    <h4 class="card-title mt-0">{{ $Lang['safety_center'] ?? '' }}</h4>
                    <div class=" align-items-center justify-content-between zduserlj mt-020">
                        <div class="app-overview-card__content">
                            <div class="app-overview-row app-overview-grid _ov-history">
                                <div class="app-overview-col app-overview-grid__item-6">
                                    <div class="app-overview-grid__box">
                                        <a class="_ov-block-item _ov-block-item--hover" href="/verified" data-toggle="tooltip" data-original-title="{{ (($Userinfo['user']['certifi']['status'] ?? null)!=1) ? (($Lang['mybd'] ?? null)) . (($Lang['smrz'] ?? null)) : (($Lang['yj'] ?? null)) . (($Lang['smrz'] ?? null)) }}">
                                            <i class="bx bx-id-card"></i>
                                            {{ (($Userinfo['user']['certifi']['status'] ?? null)!=1) ? (($Lang['mybd'] ?? null)) . (($Lang['smrz'] ?? null)) : (($Lang['yj'] ?? null)) . (($Lang['smrz'] ?? null)) }}
                                            <i class="app-overview-icon app-overview-icon-externallink" role="img" aria-label="externallink"></i>
                                        </a>
                                    </div>
                                </div>
                                <div class="app-overview-col app-overview-grid__item-6">
                                    <div class="app-overview-grid__box">
                                        <a class="_ov-block-item _ov-block-item--hover" href="security" data-toggle="tooltip" data-original-title="{{ (($Userinfo['user']['certifi']['status'] ?? null)==1) ? (($Lang['yj'] ?? null)) . (($Lang['setpwd'] ?? null)) : (($Lang['mybd'] ?? null)) . (($Lang['setpwd'] ?? null)) }}">
                                            <i class="bx bx-check-shield"></i>
                                            {{ (($Userinfo['user']['certifi']['status'] ?? null)==1) ? (($Lang['yj'] ?? null)) . (($Lang['setpwd'] ?? null)) : (($Lang['mybd'] ?? null)) . (($Lang['setpwd'] ?? null)) }}
                                            <i class="app-overview-icon app-overview-icon-externallink" role="img" aria-label="externallink"></i>
                                        </a>
                                    </div>
                                </div>
                                <div class="app-overview-col app-overview-grid__item-6">
                                    <div class="app-overview-grid__box">
                                        <a class="_ov-block-item _ov-block-item--hover" href="security" data-toggle="tooltip" data-original-title="{{ (($Userinfo['user']['phonenumber'] ?? null)) ? (($Lang['yj'] ?? null)) . (($Lang['bindphone'] ?? null)) : (($Lang['mybd'] ?? null)) . (($Lang['bindphone'] ?? null)) }}">
                                            <i class="bx bx-phone-call"></i>
                                            {{ (($Userinfo['user']['phonenumber'] ?? null)) ? (($Lang['yj'] ?? null)) . (($Lang['bindphone'] ?? null)) : (($Lang['mybd'] ?? null)) . (($Lang['bindphone'] ?? null)) }}
                                            <i class="app-overview-icon app-overview-icon-externallink" role="img" aria-label="externallink"></i>
                                        </a>
                                    </div>
                                </div>
                                <div class="app-overview-col app-overview-grid__item-6">
                                    <div class="app-overview-grid__box">
                                        <a class="_ov-block-item _ov-block-item--hover" href="security" data-toggle="tooltip" data-original-title="{{ (($Userinfo['user']['email'] ?? null)) ? (($Lang['yj'] ?? null)) . (($Lang['bindemail'] ?? null)) : (($Lang['mybd'] ?? null)) . (($Lang['bindemail'] ?? null)) }}">
                                            <i class="bx bx-mail-send"></i>
                                            {{ (($Userinfo['user']['email'] ?? null)) ? (($Lang['yj'] ?? null)) . (($Lang['bindemail'] ?? null)) : (($Lang['mybd'] ?? null)) . (($Lang['bindemail'] ?? null)) }}
                                            <i class="app-overview-icon app-overview-icon-externallink" role="img" aria-label="externallink"></i>
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </x-qruser.card>
            </section>
