@if($Userinfo)
<div class="vertical-menu">
    <div data-simplebar class="h-100">
        <div id="sidebar-menu" class="menu-js">
            <ul class="metismenu list-unstyled" id="side-menu">
@if(($CustomDepot['MenuOpen'] ?? null) != '1')
@foreach(($Nav ?? []) as $nv)
                <li>
                    <a href="@if(($nv['child'] ?? null))javascript: ;@else(){{ \App\Services\Theme\ThemeOutput::url((($nv['url'] ?? null) ?? null), false) }}@endif()" class="@if(($nv['child'] ?? null))has-arrow{{ '' }}@endif() waves-effect">
@if(($nv['fa_icon'] ?? null))<i class="{{ (($nv['fa_icon'] ?? null) ?? null) }}"></i>@endif()
@if((isset($nv['tag'])))
                        {{ (($nv['tag'] ?? null) ?? null) }}@endif()
<span>{{ (($nv['name'] ?? null) ?? null) }}</span>
                    </a>
@if(($nv['child'] ?? null))
                    <ul class="sub-menu mm-collapse" aria-expanded="false">
@foreach((($nv['child'] ?? null) ?? []) as $subnav)
                        <li>
                            <a href="@if(($subnav['child'] ?? null))javascript: ;@else(){{ \App\Services\Theme\ThemeOutput::url((($subnav['url'] ?? null) ?? null), false) }}@endif()"
                               class="@if(($subnav['child'] ?? null))has-arrow{{ '' }}@endif() waves-effect">
@if(($subnav['fa_icon'] ?? null))                            <i class="{{ (($subnav['fa_icon'] ?? null) ?? null) }}"></i>@endif()
@if((isset($subnav['tag'])))
                                {{ (($subnav['tag'] ?? null) ?? null) }}@endif()
<span>{{ (($subnav['name'] ?? null) ?? null) }}</span>
                            </a>
@if(($subnav['child'] ?? null))
                            <ul class="sub-menu" aria-expanded="false">
@foreach((($subnav['child'] ?? null) ?? []) as $submenu)
                                <li>
                                    <a href="@if(($submenu['child'] ?? null))javascript: ;@else(){{ \App\Services\Theme\ThemeOutput::url((($submenu['url'] ?? null) ?? null), false) }}@endif()"
                                       class="@if(($submenu['child'] ?? null))has-arrow{{ '' }}@endif() waves-effect">
@if(($submenu['fa_icon'] ?? null))                                        <i class="{{ (($submenu['fa_icon'] ?? null) ?? null) }}"></i>@endif()
@if((isset($submenu['tag'])))
                                        {{ (($submenu['tag'] ?? null) ?? null) }}@endif()
<span>{{ (($submenu['name'] ?? null) ?? null) }}</span>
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
                    <a{{ '' }}@if(($nv['child'] ?? null))@else() href="{{ (($nv['url'] ?? null) ?? null) }}" class="waves-effect"@endif()>
@if(($nv['child'] ?? null))@else()@if(($nv['fa_icon'] ?? null))<i class="{{ (($nv['fa_icon'] ?? null) ?? null) }}"></i>@endif()@endif()
@if((isset($nv['tag'])))
                        {{ (($nv['tag'] ?? null) ?? null) }}@endif()
<span>{{ (($nv['name'] ?? null) ?? null) }}</span>
                    </a>
@if(($nv['child'] ?? null))
@foreach((($nv['child'] ?? null) ?? []) as $subnav)
                        <li>
                            <a href="@if(($subnav['child'] ?? null))javascript: ;@else(){{ \App\Services\Theme\ThemeOutput::url((($subnav['url'] ?? null) ?? null), false) }}@endif()"
                               class="@if(($subnav['child'] ?? null))has-arrow{{ '' }}@endif() waves-effect">
@if(($subnav['fa_icon'] ?? null))                            <i class="{{ (($subnav['fa_icon'] ?? null) ?? null) }}"></i>@endif()
@if((isset($subnav['tag'])))
                                {{ (($subnav['tag'] ?? null) ?? null) }}@endif()
<span>{{ (($subnav['name'] ?? null) ?? null) }}</span>
                            </a>
@if(($subnav['child'] ?? null))
@foreach((($subnav['child'] ?? null) ?? []) as $submenu)
                                <li>
                                    <a href="@if(($submenu['child'] ?? null))javascript: ;@else(){{ \App\Services\Theme\ThemeOutput::url((($submenu['url'] ?? null) ?? null), false) }}@endif()"
                                       class="@if(($submenu['child'] ?? null))has-arrow{{ '' }}@endif() waves-effect">
@if(($submenu['fa_icon'] ?? null))                                        <i class="{{ (($submenu['fa_icon'] ?? null) ?? null) }}"></i>@endif()
@if((isset($submenu['tag'])))
                                        {{ (($submenu['tag'] ?? null) ?? null) }}@endif()
<span>{{ (($submenu['name'] ?? null) ?? null) }}</span>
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
                       <img src="@if(($CustomDepot['LeftImages'] ?? null)){{ \App\Services\Theme\ThemeOutput::url((($CustomDepot['LeftImages'] ?? null) ?? null), true) }}@else(){{ \App\Services\Theme\ThemeOutput::url((($Setting['web_logo'] ?? null) ?? null), true) }}@endif()" width="@if(($CustomDepot['LeftWeightI'] ?? null)){{ (($CustomDepot['LeftWeightI'] ?? null) ?? null) }}@else()150{{ '' }}@endif()" height="@if(($CustomDepot['LeftHeightI'] ?? null)){{ (($CustomDepot['LeftHeightI'] ?? null) ?? null) }}@else()150{{ '' }}@endif()">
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
                        <span>@if($TplName != 'product' && $TplName != 'configureproduct' && $TplName != 'viewcart'){{ (($Lang['syea'] ?? null) ?? null) }}@else()
                        {{ (($Lang['home'] ?? null) ?? null) }}                        @endif()</span>
                    </a>
                </li>
                <li>
                    <a href="/login" class="waves-effect">
                        <i class="bx bx-user"></i>
                        <span>@if($TplName != 'product' && $TplName != 'configureproduct' && $TplName != 'viewcart'){{ (($Lang['loginn'] ?? null) ?? null) }}@else()
                        {{ (($Lang['sign_in'] ?? null) ?? null) }}                        @endif()</span>
                    </a>
                </li>
                <li>
                    <a href="/register" class="waves-effect">
                        <i class="bx bx-user"></i>
                        <span>@if($TplName != 'product' && $TplName != 'configureproduct' && $TplName != 'viewcart'){{ (($Lang['reg'] ?? null) ?? null) }}@else()
                        
                        {{ (($Lang['register'] ?? null) ?? null) }}                        
                        @endif()</span>
                    </a>
                </li>
                <li>
                    <a href="/cart" class="waves-effect">
                        <i class="bx bx-cart-alt"></i>
                        <span>@if($TplName != 'product' && $TplName != 'configureproduct' && $TplName != 'viewcart'){{ (($Lang['ordpro'] ?? null) ?? null) }}@else(){{ (($Lang['ordering_products'] ?? null) ?? null) }}@endif()</span>
                    </a>
                </li>
                <li>
                    <a href="/news" class="waves-effect">
                        <i class="bx bx-detail"></i>
                        <span>@if($TplName != 'product' && $TplName != 'configureproduct' && $TplName != 'viewcart'){{ (($Lang['newscenter'] ?? null) ?? null) }}@else(){{ (($Lang['title_news'] ?? null) ?? null) }}@endif()</span>
                    </a>
                </li>
                <li>
                    <a href="/knowledgebase" class="waves-effect">
                        <i class="bx bx-detail"></i>
                        <span>@if($TplName != 'product' && $TplName != 'configureproduct' && $TplName != 'viewcart'){{ (($Lang['helcenter'] ?? null) ?? null) }}@else(){{ (($Lang['title_knowledgebase'] ?? null) ?? null) }}@endif()</span>
                    </a>
                </li>
                <li>
                    <a href="/downloads" class="waves-effect">
                        <i class="bx bx-download"></i>
                        <span>@if($TplName != 'product' && $TplName != 'configureproduct' && $TplName != 'viewcart'){{ (($Lang['resourcedown'] ?? null) ?? null) }}@else(){{ (($Lang['title_downloads'] ?? null) ?? null) }}@endif()</span>
                    </a>
                </li>
@if(($CustomDepot['LeftImage'] ?? null) != '1')@else()
                <li>
                    <a href="#" class="waves-effect">
                       <img src="@if(($CustomDepot['LeftImages'] ?? null)){{ \App\Services\Theme\ThemeOutput::url((($CustomDepot['LeftImages'] ?? null) ?? null), true) }}@else(){{ \App\Services\Theme\ThemeOutput::url((($Setting['web_logo'] ?? null) ?? null), true) }}@endif()" width="@if(($CustomDepot['LeftWeightI'] ?? null)){{ (($CustomDepot['LeftWeightI'] ?? null) ?? null) }}@else()150{{ '' }}@endif()" height="@if(($CustomDepot['LeftHeightI'] ?? null)){{ (($CustomDepot['LeftHeightI'] ?? null) ?? null) }}@else()150{{ '' }}@endif()">
                    </a>
                </li>
@endif()
            </ul>
        </div>
    </div>
</div>
@endif()