@if($Userinfo)
<div class="vertical-menu">
    <div data-simplebar class="h-100">
        <div id="sidebar-menu" class="menu-js">
            <ul class="metismenu list-unstyled" id="side-menu">
@if(($CustomDepot['MenuOpen'] ?? null) != '1')
@foreach(($Nav ?? []) as $nv)
                <li>
                    <a href="@if(($nv['child'] ?? null))javascript: ;@else{{ \think\View::safeUrl($nv['url'] ?? '', false) }}@endif" class="{{ !empty($nv['child']) ? 'has-arrow' : '' }} waves-effect">
@if(($nv['fa_icon'] ?? null))<i class="{{ $nv['fa_icon'] ?? '' }}"></i>@endif
@if((isset($nv['tag'])))
                        {{ $nv['tag'] ?? '' }}
@endif
<span>{{ $nv['name'] ?? '' }}</span>
                    </a>
@if(($nv['child'] ?? null))
                    <ul class="sub-menu mm-collapse" aria-expanded="false">
@foreach((($nv['child'] ?? null) ?? []) as $subnav)
                        <li>
                            <a href="@if(($subnav['child'] ?? null))javascript: ;@else{{ \think\View::safeUrl($subnav['url'] ?? '', false) }}@endif"
                               class="{{ !empty($subnav['child']) ? 'has-arrow' : '' }} waves-effect">
@if(($subnav['fa_icon'] ?? null))                            <i class="{{ $subnav['fa_icon'] ?? '' }}"></i>@endif
@if((isset($subnav['tag'])))
                                {{ $subnav['tag'] ?? '' }}
@endif
<span>{{ $subnav['name'] ?? '' }}</span>
                            </a>
@if(($subnav['child'] ?? null))
                            <ul class="sub-menu" aria-expanded="false">
@foreach((($subnav['child'] ?? null) ?? []) as $submenu)
                                <li>
                                    <a href="@if(($submenu['child'] ?? null))javascript: ;@else{{ \think\View::safeUrl($submenu['url'] ?? '', false) }}@endif"
                                       class="{{ !empty($submenu['child']) ? 'has-arrow' : '' }} waves-effect">
@if(($submenu['fa_icon'] ?? null))                                        <i class="{{ $submenu['fa_icon'] ?? '' }}"></i>@endif
@if((isset($submenu['tag'])))
                                        {{ $submenu['tag'] ?? '' }}
@endif
<span>{{ $submenu['name'] ?? '' }}</span>
                                    </a>
                                </li>
@endforeach
                            </ul>
@endif
                        </li>
@endforeach
                    </ul>
@endif
                </li>
@endforeach
@else
@foreach(($Nav ?? []) as $nv)
                <li>
                    @if(empty($nv['child']))<a href="{{ $nv['url'] ?? '' }}" class="waves-effect">@else<a>@endif

@if(empty($nv['child']) && !empty($nv['fa_icon']))<i class="{{ $nv['fa_icon'] }}"></i>@endif
@if((isset($nv['tag'])))
                        {{ $nv['tag'] ?? '' }}
@endif
<span>{{ $nv['name'] ?? '' }}</span>
                    </a>
@if(($nv['child'] ?? null))
@foreach((($nv['child'] ?? null) ?? []) as $subnav)
                        <li>
                            <a href="@if(($subnav['child'] ?? null))javascript: ;@else{{ \think\View::safeUrl($subnav['url'] ?? '', false) }}@endif"
                               class="{{ !empty($subnav['child']) ? 'has-arrow' : '' }} waves-effect">
@if(($subnav['fa_icon'] ?? null))                            <i class="{{ $subnav['fa_icon'] ?? '' }}"></i>@endif
@if((isset($subnav['tag'])))
                                {{ $subnav['tag'] ?? '' }}
@endif
<span>{{ $subnav['name'] ?? '' }}</span>
                            </a>
@if(($subnav['child'] ?? null))
@foreach((($subnav['child'] ?? null) ?? []) as $submenu)
                                <li>
                                    <a href="@if(($submenu['child'] ?? null))javascript: ;@else{{ \think\View::safeUrl($submenu['url'] ?? '', false) }}@endif"
                                       class="{{ !empty($submenu['child']) ? 'has-arrow' : '' }} waves-effect">
@if(($submenu['fa_icon'] ?? null))                                        <i class="{{ $submenu['fa_icon'] ?? '' }}"></i>@endif
@if((isset($submenu['tag'])))
                                        {{ $submenu['tag'] ?? '' }}
@endif
<span>{{ $submenu['name'] ?? '' }}</span>
                                    </a>
                                </li>
@endforeach
@endif
                        </li>
@endforeach
@endif
                </li>
@endforeach
@endif
@if(($CustomDepot['LeftImage'] ?? null) == '1')
                <li>
                    <a href="#" class="waves-effect">
                       <img src="@if(($CustomDepot['LeftImages'] ?? null)){{ \think\View::safeUrl($CustomDepot['LeftImages'] ?? '', true) }}@else{{ \think\View::safeUrl($Setting['web_logo'] ?? '', true) }}@endif" width="{{ ($CustomDepot['LeftWeightI'] ?? null) ?: 150 }}" height="{{ ($CustomDepot['LeftHeightI'] ?? null) ?: 150 }}">
                    </a>
                </li>
@endif
            </ul>
        </div>
    </div>
</div>
@else
<div class="vertical-menu menu-js">
    <div data-simplebar class="h-100">
        <div id="sidebar-menu" class="menu-js">
            <ul class="metismenu list-unstyled" id="side-menu">
                <li>
                    <a href="/clientarea" class="waves-effect">
                        <i class="bx bx-customize bx-tada"></i>
                        <span>@if($TplName != 'product' && $TplName != 'configureproduct' && $TplName != 'viewcart'){{ $Lang['syea'] ?? '' }}@else
                        {{ $Lang['home'] ?? '' }}
                        @endif</span>
                    </a>
                </li>
                <li>
                    <a href="/login" class="waves-effect">
                        <i class="bx bx-user"></i>
                        <span>@if($TplName != 'product' && $TplName != 'configureproduct' && $TplName != 'viewcart'){{ $Lang['loginn'] ?? '' }}@else
                        {{ $Lang['sign_in'] ?? '' }}
                        @endif</span>
                    </a>
                </li>
                <li>
                    <a href="/register" class="waves-effect">
                        <i class="bx bx-user"></i>
                        <span>@if($TplName != 'product' && $TplName != 'configureproduct' && $TplName != 'viewcart'){{ $Lang['reg'] ?? '' }}@else
{{ '                        ' }}
                        {{ $Lang['register'] ?? '' }}{{ '                        ' }}
                        @endif</span>
                    </a>
                </li>
                <li>
                    <a href="/cart" class="waves-effect">
                        <i class="bx bx-cart-alt"></i>
                        <span>@if($TplName != 'product' && $TplName != 'configureproduct' && $TplName != 'viewcart'){{ $Lang['ordpro'] ?? '' }}@else{{ $Lang['ordering_products'] ?? '' }}
@endif</span>
                    </a>
                </li>
                <li>
                    <a href="/news" class="waves-effect">
                        <i class="bx bx-detail"></i>
                        <span>@if($TplName != 'product' && $TplName != 'configureproduct' && $TplName != 'viewcart'){{ $Lang['newscenter'] ?? '' }}@else{{ $Lang['title_news'] ?? '' }}@endif</span>
                    </a>
                </li>
                <li>
                    <a href="/knowledgebase" class="waves-effect">
                        <i class="bx bx-detail"></i>
                        <span>@if($TplName != 'product' && $TplName != 'configureproduct' && $TplName != 'viewcart'){{ $Lang['helcenter'] ?? '' }}@else{{ $Lang['title_knowledgebase'] ?? '' }}@endif</span>
                    </a>
                </li>
                <li>
                    <a href="/downloads" class="waves-effect">
                        <i class="bx bx-download"></i>
                        <span>@if($TplName != 'product' && $TplName != 'configureproduct' && $TplName != 'viewcart'){{ $Lang['resourcedown'] ?? '' }}@else{{ $Lang['title_downloads'] ?? '' }}@endif</span>
                    </a>
                </li>
@if(($CustomDepot['LeftImage'] ?? null) == '1')
                <li>
                    <a href="#" class="waves-effect">
                       <img src="@if(($CustomDepot['LeftImages'] ?? null)){{ \think\View::safeUrl($CustomDepot['LeftImages'] ?? '', true) }}@else{{ \think\View::safeUrl($Setting['web_logo'] ?? '', true) }}@endif" width="{{ ($CustomDepot['LeftWeightI'] ?? null) ?: 150 }}" height="{{ ($CustomDepot['LeftHeightI'] ?? null) ?: 150 }}">
                    </a>
                </li>
@endif
            </ul>
        </div>
    </div>
</div>
@endif