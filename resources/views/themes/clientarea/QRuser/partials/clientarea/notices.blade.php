@use('App\Services\Theme\ThemeOutput', 'Theme')

<section class="col-md-6 col-xl-6">
                <x-qruser.card class="card-body">
                    <h4 class="card-title mb-4">{{ $Lang['tjserve'] ?? '' }}</h4>
                    <div class="app-overview-card__content">
                        <div class="app-overview-row app-overview-grid _ov-history">
                            <div class="app-overview-grid__item-12">
                                <div class="app-overview-grid__box">
                                    <a href="news" target="_self" class="_ov-block-item _ov-block-item--hover">
                                        <div class="_ov-block-item__inner">{{ $Lang['title_news'] ?? '' }}
                                            <i class="app-overview-icon app-overview-icon-externallink" role="img" aria-label="externallink"></i>
                                        </div>
                                    </a>
                                </div>
                            </div>
                            <div class="app-overview-grid__item-12">
                                <div class="app-overview-grid__box">
                                    <a href="knowledgebase" target="_blank" class="_ov-block-item _ov-block-item--hover">
                                        <div class="_ov-block-item__inner">{{ $Lang['title_knowledgebase'] ?? '' }}
                                            <i class="app-overview-icon app-overview-icon-externallink" role="img" aria-label="externallink"></i>
                                        </div>
                                    </a>
                                </div>
                            </div>
                            <div class="app-overview-grid__item-12">
                                <div class="app-overview-grid__box">
                                    <a href="{{ Theme::url(($Setting['web_tos_url'] ?? null), false) }}" target="_blank" class="_ov-block-item _ov-block-item--hover">
                                        <div class="_ov-block-item__inner">{{ $Lang['terms_service'] ?? '' }}
                                            <i class="app-overview-icon app-overview-icon-externallink" role="img" aria-label="externallink"></i>
                                        </div>
                                    </a>
                                </div>
                            </div>
                            <div class="app-overview-grid__item-12">
                                <div class="app-overview-grid__box">
                                    <a href="downloads" target="_blank" class="_ov-block-item _ov-block-item--hover">
                                        <div class="_ov-block-item__inner">{{ $Lang['file_download'] ?? '' }}
                                            <i class="app-overview-icon app-overview-icon-externallink" role="img" aria-label="externallink"></i>
                                        </div>
                                    </a>
                                </div>
                            </div>
                            <div class="app-overview-grid__item-24">
                                <div class="app-overview-grid__box">
                                    <a href="affiliates" target="_blank" class="_ov-block-item _ov-block-item--hover">
                                        <div class="_ov-block-item__inner">{{ $Lang['title_affiliates'] ?? '' }}：({{ (($ClientArea['aff_msg']['affStatus'] ?? null) == 1) ? (($Lang['isactive'] ?? null)) : (($Lang['noactive'] ?? null)) }})
                                            <i class="app-overview-icon app-overview-icon-externallink" role="img" aria-label="externallink"></i>
                                        </div>
                                    </a>
                                </div>
                            </div>
                            <div class="app-overview-grid__item-24">
                                <div class="app-overview-grid__box">
                                    <a href="apimanage" target="_blank" class="_ov-block-item _ov-block-item--hover">
                                        <div class="_ov-block-item__inner">{{ $Lang['API_management'] ?? '' }}：({{ (($Userinfo['user']['api_open'] ?? null) == 1) ? (($Lang['isactive'] ?? null)) : (($Lang['noactive'] ?? null)) }})
                                            <i class="app-overview-icon app-overview-icon-externallink" role="img" aria-label="externallink"></i>
                                        </div>
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                </x-qruser.card>
            </section>
