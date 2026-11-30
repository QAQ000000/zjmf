<?php echo \App\Services\Theme\BladeRenderer::GENERATED_PREFIX; ?>
<?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.header'); ?>
@if($Userinfo)
<div class="vertical-menu">
    <div data-simplebar class="h-100">
        <div id="sidebar-menu" class="menu-js">
            <ul class="metismenu list-unstyled" id="side-menu">
@if(($CustomDepot['MenuOpen'] ?? null) != '1')
@foreach(($Nav ?? []) as $nv)
                <li>
                    <a href="@if(($nv['child'] ?? null))javascript: ;@else{{ \App\Services\Theme\BladeRenderer::text(\think\View::safeUrl((($nv['url'] ?? null) ?? null), false)) }}@endif" class="@if(($nv['child'] ?? null))has-arrow<?php ?>@endif waves-effect">
@if(($nv['fa_icon'] ?? null))<i class="{{ \App\Services\Theme\BladeRenderer::text((($nv['fa_icon'] ?? null) ?? null)) }}"></i>@endif
@if((isset($nv['tag'])))
                        {{ \App\Services\Theme\BladeRenderer::text((($nv['tag'] ?? null) ?? null)) }}@endif
<span>{{ \App\Services\Theme\BladeRenderer::text((($nv['name'] ?? null) ?? null)) }}</span>
                    </a>
@if(($nv['child'] ?? null))
                    <ul class="sub-menu mm-collapse" aria-expanded="false">
@foreach((($nv['child'] ?? null) ?? []) as $subnav)
                        <li>
                            <a href="@if(($subnav['child'] ?? null))javascript: ;@else{{ \App\Services\Theme\BladeRenderer::text(\think\View::safeUrl((($subnav['url'] ?? null) ?? null), false)) }}@endif"
                               class="@if(($subnav['child'] ?? null))has-arrow<?php ?>@endif waves-effect">
@if(($subnav['fa_icon'] ?? null))                            <i class="{{ \App\Services\Theme\BladeRenderer::text((($subnav['fa_icon'] ?? null) ?? null)) }}"></i>@endif
@if((isset($subnav['tag'])))
                                {{ \App\Services\Theme\BladeRenderer::text((($subnav['tag'] ?? null) ?? null)) }}@endif
<span>{{ \App\Services\Theme\BladeRenderer::text((($subnav['name'] ?? null) ?? null)) }}</span>
                            </a>
@if(($subnav['child'] ?? null))
                            <ul class="sub-menu" aria-expanded="false">
@foreach((($subnav['child'] ?? null) ?? []) as $submenu)
                                <li>
                                    <a href="@if(($submenu['child'] ?? null))javascript: ;@else{{ \App\Services\Theme\BladeRenderer::text(\think\View::safeUrl((($submenu['url'] ?? null) ?? null), false)) }}@endif"
                                       class="@if(($submenu['child'] ?? null))has-arrow<?php ?>@endif waves-effect">
@if(($submenu['fa_icon'] ?? null))                                        <i class="{{ \App\Services\Theme\BladeRenderer::text((($submenu['fa_icon'] ?? null) ?? null)) }}"></i>@endif
@if((isset($submenu['tag'])))
                                        {{ \App\Services\Theme\BladeRenderer::text((($submenu['tag'] ?? null) ?? null)) }}@endif
<span>{{ \App\Services\Theme\BladeRenderer::text((($submenu['name'] ?? null) ?? null)) }}</span>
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
                    <a<?php ?>@if(($nv['child'] ?? null))@else href="{{ \App\Services\Theme\BladeRenderer::text((($nv['url'] ?? null) ?? null)) }}" class="waves-effect"@endif>
@if(($nv['child'] ?? null))@else<?php ?>@if(($nv['fa_icon'] ?? null))<i class="{{ \App\Services\Theme\BladeRenderer::text((($nv['fa_icon'] ?? null) ?? null)) }}"></i>@endif<?php ?>@endif
@if((isset($nv['tag'])))
                        {{ \App\Services\Theme\BladeRenderer::text((($nv['tag'] ?? null) ?? null)) }}@endif
<span>{{ \App\Services\Theme\BladeRenderer::text((($nv['name'] ?? null) ?? null)) }}</span>
                    </a>
@if(($nv['child'] ?? null))
@foreach((($nv['child'] ?? null) ?? []) as $subnav)
                        <li>
                            <a href="@if(($subnav['child'] ?? null))javascript: ;@else{{ \App\Services\Theme\BladeRenderer::text(\think\View::safeUrl((($subnav['url'] ?? null) ?? null), false)) }}@endif"
                               class="@if(($subnav['child'] ?? null))has-arrow<?php ?>@endif waves-effect">
@if(($subnav['fa_icon'] ?? null))                            <i class="{{ \App\Services\Theme\BladeRenderer::text((($subnav['fa_icon'] ?? null) ?? null)) }}"></i>@endif
@if((isset($subnav['tag'])))
                                {{ \App\Services\Theme\BladeRenderer::text((($subnav['tag'] ?? null) ?? null)) }}@endif
<span>{{ \App\Services\Theme\BladeRenderer::text((($subnav['name'] ?? null) ?? null)) }}</span>
                            </a>
@if(($subnav['child'] ?? null))
@foreach((($subnav['child'] ?? null) ?? []) as $submenu)
                                <li>
                                    <a href="@if(($submenu['child'] ?? null))javascript: ;@else{{ \App\Services\Theme\BladeRenderer::text(\think\View::safeUrl((($submenu['url'] ?? null) ?? null), false)) }}@endif"
                                       class="@if(($submenu['child'] ?? null))has-arrow<?php ?>@endif waves-effect">
@if(($submenu['fa_icon'] ?? null))                                        <i class="{{ \App\Services\Theme\BladeRenderer::text((($submenu['fa_icon'] ?? null) ?? null)) }}"></i>@endif
@if((isset($submenu['tag'])))
                                        {{ \App\Services\Theme\BladeRenderer::text((($submenu['tag'] ?? null) ?? null)) }}@endif
<span>{{ \App\Services\Theme\BladeRenderer::text((($submenu['name'] ?? null) ?? null)) }}</span>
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
@if(($CustomDepot['LeftImage'] ?? null) != '1')@else
                <li>
                    <a href="#" class="waves-effect">
                       <img src="@if(($CustomDepot['LeftImages'] ?? null)){{ \App\Services\Theme\BladeRenderer::text(\think\View::safeUrl((($CustomDepot['LeftImages'] ?? null) ?? null), true)) }}@else{{ \App\Services\Theme\BladeRenderer::text(\think\View::safeUrl((($Setting['web_logo'] ?? null) ?? null), true)) }}@endif" width="@if(($CustomDepot['LeftWeightI'] ?? null)){{ \App\Services\Theme\BladeRenderer::text((($CustomDepot['LeftWeightI'] ?? null) ?? null)) }}@else<?php ?>150<?php ?>@endif" height="@if(($CustomDepot['LeftHeightI'] ?? null)){{ \App\Services\Theme\BladeRenderer::text((($CustomDepot['LeftHeightI'] ?? null) ?? null)) }}@else<?php ?>150<?php ?>@endif">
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
                        <span>@if($TplName != 'product' && $TplName != 'configureproduct' && $TplName != 'viewcart'){{ \App\Services\Theme\BladeRenderer::text((($Lang['syea'] ?? null) ?? null)) }}@else
                        {{ \App\Services\Theme\BladeRenderer::text((($Lang['home'] ?? null) ?? null)) }}                        @endif</span>
                    </a>
                </li>
                <li>
                    <a href="/login" class="waves-effect">
                        <i class="bx bx-user"></i>
                        <span>@if($TplName != 'product' && $TplName != 'configureproduct' && $TplName != 'viewcart'){{ \App\Services\Theme\BladeRenderer::text((($Lang['loginn'] ?? null) ?? null)) }}@else
                        {{ \App\Services\Theme\BladeRenderer::text((($Lang['sign_in'] ?? null) ?? null)) }}                        @endif</span>
                    </a>
                </li>
                <li>
                    <a href="/register" class="waves-effect">
                        <i class="bx bx-user"></i>
                        <span>@if($TplName != 'product' && $TplName != 'configureproduct' && $TplName != 'viewcart'){{ \App\Services\Theme\BladeRenderer::text((($Lang['reg'] ?? null) ?? null)) }}@else
                        
                        {{ \App\Services\Theme\BladeRenderer::text((($Lang['register'] ?? null) ?? null)) }}                        
                        @endif</span>
                    </a>
                </li>
                <li>
                    <a href="/cart" class="waves-effect">
                        <i class="bx bx-cart-alt"></i>
                        <span>@if($TplName != 'product' && $TplName != 'configureproduct' && $TplName != 'viewcart'){{ \App\Services\Theme\BladeRenderer::text((($Lang['ordpro'] ?? null) ?? null)) }}@else{{ \App\Services\Theme\BladeRenderer::text((($Lang['ordering_products'] ?? null) ?? null)) }}@endif</span>
                    </a>
                </li>
                <li>
                    <a href="/news" class="waves-effect">
                        <i class="bx bx-detail"></i>
                        <span>@if($TplName != 'product' && $TplName != 'configureproduct' && $TplName != 'viewcart'){{ \App\Services\Theme\BladeRenderer::text((($Lang['newscenter'] ?? null) ?? null)) }}@else{{ \App\Services\Theme\BladeRenderer::text((($Lang['title_news'] ?? null) ?? null)) }}@endif</span>
                    </a>
                </li>
                <li>
                    <a href="/knowledgebase" class="waves-effect">
                        <i class="bx bx-detail"></i>
                        <span>@if($TplName != 'product' && $TplName != 'configureproduct' && $TplName != 'viewcart'){{ \App\Services\Theme\BladeRenderer::text((($Lang['helcenter'] ?? null) ?? null)) }}@else{{ \App\Services\Theme\BladeRenderer::text((($Lang['title_knowledgebase'] ?? null) ?? null)) }}@endif</span>
                    </a>
                </li>
                <li>
                    <a href="/downloads" class="waves-effect">
                        <i class="bx bx-download"></i>
                        <span>@if($TplName != 'product' && $TplName != 'configureproduct' && $TplName != 'viewcart'){{ \App\Services\Theme\BladeRenderer::text((($Lang['resourcedown'] ?? null) ?? null)) }}@else{{ \App\Services\Theme\BladeRenderer::text((($Lang['title_downloads'] ?? null) ?? null)) }}@endif</span>
                    </a>
                </li>
@if(($CustomDepot['LeftImage'] ?? null) != '1')@else
                <li>
                    <a href="#" class="waves-effect">
                       <img src="@if(($CustomDepot['LeftImages'] ?? null)){{ \App\Services\Theme\BladeRenderer::text(\think\View::safeUrl((($CustomDepot['LeftImages'] ?? null) ?? null), true)) }}@else{{ \App\Services\Theme\BladeRenderer::text(\think\View::safeUrl((($Setting['web_logo'] ?? null) ?? null), true)) }}@endif" width="@if(($CustomDepot['LeftWeightI'] ?? null)){{ \App\Services\Theme\BladeRenderer::text((($CustomDepot['LeftWeightI'] ?? null) ?? null)) }}@else<?php ?>150<?php ?>@endif" height="@if(($CustomDepot['LeftHeightI'] ?? null)){{ \App\Services\Theme\BladeRenderer::text((($CustomDepot['LeftHeightI'] ?? null) ?? null)) }}@else<?php ?>150<?php ?>@endif">
                    </a>
                </li>
@endif
            </ul>
        </div>
    </div>
</div>
@endif<?php ?><?php if ($themeAutoInclude ?? false) include \App\Services\Theme\BladeRenderer::compiledLayout('clientarea.footer'); ?>
