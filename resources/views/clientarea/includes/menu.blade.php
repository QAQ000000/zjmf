@use('App\Services\Theme\ThemeOutput', 'Theme')
@if($Userinfo)
<div class="vertical-menu">
    <div data-simplebar class="h-100">
        <div id="sidebar-menu" class="menu-js">
            <ul class="metismenu list-unstyled" id="side-menu">
@if(($CustomDepot['MenuOpen'] ?? null) != '1')
@foreach(($Nav ?? []) as $nv)
                <li>
                    <a href="{{ (($nv['child'] ?? null)) ? ('javascript: ;') : (Theme::url(($nv['url'] ?? null), false)) }}" class="{{ (($nv['child'] ?? null)) ? ('has-arrow') : '' }} waves-effect">
@if(($nv['fa_icon'] ?? null))<i class="{{ $nv['fa_icon'] ?? '' }}"></i>@endif()
@if((isset($nv['tag'])))
                        {{ $nv['tag'] ?? '' }}@endif()
<span>{{ $nv['name'] ?? '' }}</span>
                    </a>
@if(($nv['child'] ?? null))
                    <ul class="sub-menu mm-collapse" aria-expanded="false">
@foreach(($nv['child'] ?? []) as $subnav)
                        <li>
                            <a href="{{ (($subnav['child'] ?? null)) ? ('javascript: ;') : (Theme::url(($subnav['url'] ?? null), false)) }}"
                               class="{{ (($subnav['child'] ?? null)) ? ('has-arrow') : '' }} waves-effect">
@if(($subnav['fa_icon'] ?? null))                            <i class="{{ $subnav['fa_icon'] ?? '' }}"></i>@endif()
@if((isset($subnav['tag'])))
                                {{ $subnav['tag'] ?? '' }}@endif()
<span>{{ $subnav['name'] ?? '' }}</span>
                            </a>
@if(($subnav['child'] ?? null))
                            <ul class="sub-menu" aria-expanded="false">
@foreach(($subnav['child'] ?? []) as $submenu)
                                <li>
                                    <a href="{{ (($submenu['child'] ?? null)) ? ('javascript: ;') : (Theme::url(($submenu['url'] ?? null), false)) }}"
                                       class="{{ (($submenu['child'] ?? null)) ? ('has-arrow') : '' }} waves-effect">
@if(($submenu['fa_icon'] ?? null))                                        <i class="{{ $submenu['fa_icon'] ?? '' }}"></i>@endif()
@if((isset($submenu['tag'])))
                                        {{ $submenu['tag'] ?? '' }}@endif()
<span>{{ $submenu['name'] ?? '' }}</span>
                                    </a>
                                </li>
@endforeach()
                            </ul>
@endif()
                        </li>
@endforeach()
                    </ul>
@endif()
                </li>
@endforeach()
@else()
@foreach(($Nav ?? []) as $nv)
                <li>
                    <a @if(empty($nv['child']))href="{{ $nv['url'] ?? '' }}" class="waves-effect"@endif()>
@if(($nv['child'] ?? null))@else()@if(($nv['fa_icon'] ?? null))<i class="{{ $nv['fa_icon'] ?? '' }}"></i>@endif()@endif()
@if((isset($nv['tag'])))
                        {{ $nv['tag'] ?? '' }}@endif()
<span>{{ $nv['name'] ?? '' }}</span>
                    </a>
@if(($nv['child'] ?? null))
@foreach(($nv['child'] ?? []) as $subnav)
                        <li>
                            <a href="{{ (($subnav['child'] ?? null)) ? ('javascript: ;') : (Theme::url(($subnav['url'] ?? null), false)) }}"
                               class="{{ (($subnav['child'] ?? null)) ? ('has-arrow') : '' }} waves-effect">
@if(($subnav['fa_icon'] ?? null))                            <i class="{{ $subnav['fa_icon'] ?? '' }}"></i>@endif()
@if((isset($subnav['tag'])))
                                {{ $subnav['tag'] ?? '' }}@endif()
<span>{{ $subnav['name'] ?? '' }}</span>
                            </a>
@if(($subnav['child'] ?? null))
@foreach(($subnav['child'] ?? []) as $submenu)
                                <li>
                                    <a href="{{ (($submenu['child'] ?? null)) ? ('javascript: ;') : (Theme::url(($submenu['url'] ?? null), false)) }}"
                                       class="{{ (($submenu['child'] ?? null)) ? ('has-arrow') : '' }} waves-effect">
@if(($submenu['fa_icon'] ?? null))                                        <i class="{{ $submenu['fa_icon'] ?? '' }}"></i>@endif()
@if((isset($submenu['tag'])))
                                        {{ $submenu['tag'] ?? '' }}@endif()
<span>{{ $submenu['name'] ?? '' }}</span>
                                    </a>
                                </li>
@endforeach()
@endif()
                        </li>
@endforeach()
@endif()
                </li>
@endforeach()
@endif()
@if(($CustomDepot['LeftImage'] ?? null) != '1')@else()
                <li>
                    <a href="#" class="waves-effect">
                       <img src="{{ (($CustomDepot['LeftImages'] ?? null)) ? (Theme::url(($CustomDepot['LeftImages'] ?? null), true)) : (Theme::url(($Setting['web_logo'] ?? null), true)) }}" width="{{ (($CustomDepot['LeftWeightI'] ?? null)) ? (($CustomDepot['LeftWeightI'] ?? null)) : ('150') }}" height="{{ (($CustomDepot['LeftHeightI'] ?? null)) ? (($CustomDepot['LeftHeightI'] ?? null)) : ('150') }}">
                    </a>
                </li>
@endif()
            </ul>
        </div>
    </div>
</div>
@else()
<div class="vertical-menu menu-js">
    <div data-simplebar class="h-100">
        <div id="sidebar-menu" class="menu-js">
            <ul class="metismenu list-unstyled" id="side-menu">
                <li>
                    <a href="/clientarea" class="waves-effect">
                        <i class="bx bx-customize bx-tada"></i>
                        <span>@if($TplName != 'product' && $TplName != 'configureproduct' && $TplName != 'viewcart'){{ $Lang['syea'] ?? '' }}@else()
                        {{ $Lang['home'] ?? '' }}                        @endif()</span>
                    </a>
                </li>
                <li>
                    <a href="/login" class="waves-effect">
                        <i class="bx bx-user"></i>
                        <span>@if($TplName != 'product' && $TplName != 'configureproduct' && $TplName != 'viewcart'){{ $Lang['loginn'] ?? '' }}@else()
                        {{ $Lang['sign_in'] ?? '' }}                        @endif()</span>
                    </a>
                </li>
                <li>
                    <a href="/register" class="waves-effect">
                        <i class="bx bx-user"></i>
                        <span>@if($TplName != 'product' && $TplName != 'configureproduct' && $TplName != 'viewcart'){{ $Lang['reg'] ?? '' }}@else()
                        
                        {{ $Lang['register'] ?? '' }}                        
                        @endif()</span>
                    </a>
                </li>
                <li>
                    <a href="/cart" class="waves-effect">
                        <i class="bx bx-cart-alt"></i>
                        <span>{{ ($TplName != 'product' && $TplName != 'configureproduct' && $TplName != 'viewcart') ? (($Lang['ordpro'] ?? null)) : (($Lang['ordering_products'] ?? null)) }}</span>
                    </a>
                </li>
                <li>
                    <a href="/news" class="waves-effect">
                        <i class="bx bx-detail"></i>
                        <span>{{ ($TplName != 'product' && $TplName != 'configureproduct' && $TplName != 'viewcart') ? (($Lang['newscenter'] ?? null)) : (($Lang['title_news'] ?? null)) }}</span>
                    </a>
                </li>
                <li>
                    <a href="/knowledgebase" class="waves-effect">
                        <i class="bx bx-detail"></i>
                        <span>{{ ($TplName != 'product' && $TplName != 'configureproduct' && $TplName != 'viewcart') ? (($Lang['helcenter'] ?? null)) : (($Lang['title_knowledgebase'] ?? null)) }}</span>
                    </a>
                </li>
                <li>
                    <a href="/downloads" class="waves-effect">
                        <i class="bx bx-download"></i>
                        <span>{{ ($TplName != 'product' && $TplName != 'configureproduct' && $TplName != 'viewcart') ? (($Lang['resourcedown'] ?? null)) : (($Lang['title_downloads'] ?? null)) }}</span>
                    </a>
                </li>
@if(($CustomDepot['LeftImage'] ?? null) != '1')@else()
                <li>
                    <a href="#" class="waves-effect">
                       <img src="{{ (($CustomDepot['LeftImages'] ?? null)) ? (Theme::url(($CustomDepot['LeftImages'] ?? null), true)) : (Theme::url(($Setting['web_logo'] ?? null), true)) }}" width="{{ (($CustomDepot['LeftWeightI'] ?? null)) ? (($CustomDepot['LeftWeightI'] ?? null)) : ('150') }}" height="{{ (($CustomDepot['LeftHeightI'] ?? null)) ? (($CustomDepot['LeftHeightI'] ?? null)) : ('150') }}">
                    </a>
                </li>
@endif()
            </ul>
        </div>
    </div>
</div>
@endif()