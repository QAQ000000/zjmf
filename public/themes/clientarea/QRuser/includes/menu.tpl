{if $Userinfo}
<div class="vertical-menu">
    <div data-simplebar class="h-100">
        <div id="sidebar-menu" class="menu-js">
            <ul class="metismenu list-unstyled" id="side-menu">
{if $CustomDepot.MenuOpen != '1'}
{foreach $Nav as $nv}
                <li>
                    <a href="{if $nv.child}javascript: ;{else}{$nv.url}{/if}" class="{if $nv.child}has-arrow{/if} waves-effect">
{if $nv.fa_icon}<i class="{$nv.fa_icon}"></i>{/if}
{if (isset($nv.tag))}
                        {$nv.tag}
{/if}
<span>{$nv.name}</span>
                    </a>
{if $nv.child}
                    <ul class="sub-menu mm-collapse" aria-expanded="false">
{foreach $nv.child as $subnav}
                        <li>
                            <a href="{if $subnav.child}javascript: ;{else}{$subnav.url}{/if}"
                               class="{if $subnav.child}has-arrow{/if} waves-effect">
{if $subnav.fa_icon}                            <i class="{$subnav.fa_icon}"></i>{/if}
{if (isset($subnav.tag))}
                                {$subnav.tag}
{/if}
<span>{$subnav.name}</span>
                            </a>
{if $subnav.child}
                            <ul class="sub-menu" aria-expanded="false">
{foreach $subnav.child as $submenu}
                                <li>
                                    <a href="{if $submenu.child}javascript: ;{else}{$submenu.url}{/if}"
                                       class="{if $submenu.child}has-arrow{/if} waves-effect">
{if $submenu.fa_icon}                                        <i class="{$submenu.fa_icon}"></i>{/if}
{if (isset($submenu.tag))}
                                        {$submenu.tag}
{/if}
<span>{$submenu.name}</span>
                                    </a>
                                </li>
{/foreach}
                            </ul>
{/if}
                        </li>
{/foreach}
                    </ul>
{/if}
                </li>
{/foreach}
{else/}
{foreach $Nav as $nv}
                <li>
                    <a{if $nv.child}{else} href="{$nv.url}" class="waves-effect"{/if}>
{if $nv.child}{else}{if $nv.fa_icon}<i class="{$nv.fa_icon}"></i>{/if}{/if}
{if (isset($nv.tag))}
                        {$nv.tag}
{/if}
<span>{$nv.name}</span>
                    </a>
{if $nv.child}
{foreach $nv.child as $subnav}
                        <li>
                            <a href="{if $subnav.child}javascript: ;{else}{$subnav.url}{/if}"
                               class="{if $subnav.child}has-arrow{/if} waves-effect">
{if $subnav.fa_icon}                            <i class="{$subnav.fa_icon}"></i>{/if}
{if (isset($subnav.tag))}
                                {$subnav.tag}
{/if}
<span>{$subnav.name}</span>
                            </a>
{if $subnav.child}
{foreach $subnav.child as $submenu}
                                <li>
                                    <a href="{if $submenu.child}javascript: ;{else}{$submenu.url}{/if}"
                                       class="{if $submenu.child}has-arrow{/if} waves-effect">
{if $submenu.fa_icon}                                        <i class="{$submenu.fa_icon}"></i>{/if}
{if (isset($submenu.tag))}
                                        {$submenu.tag}
{/if}
<span>{$submenu.name}</span>
                                    </a>
                                </li>
{/foreach}
{/if}
                        </li>
{/foreach}
{/if}
                </li>
{/foreach}
{/if}
{if $CustomDepot.LeftImage != '1'}{else/}
                <li>
                    <a href="#" class="waves-effect">
                       <img src="{if $CustomDepot.LeftImages}{$CustomDepot.LeftImages}{else/}{$Setting.web_logo}{/if}" width="{if $CustomDepot.LeftWeightI}{$CustomDepot.LeftWeightI}{else/}150{/if}" height="{if $CustomDepot.LeftHeightI}{$CustomDepot.LeftHeightI}{else/}150{/if}">
                    </a>
                </li>
{/if}
            </ul>
        </div>
    </div>
</div>
{else/}
<div class="vertical-menu menu-js">
    <div data-simplebar class="h-100">
        <div id="sidebar-menu" class="menu-js">
            <ul class="metismenu list-unstyled" id="side-menu">
                <li>
                    <a href="/clientarea" class="waves-effect">
                        <i class="bx bx-customize bx-tada"></i>
                        <span>{if $TplName != 'product' && $TplName != 'configureproduct' && $TplName != 'viewcart' }{$Lang.syea}{else/}
                        {$Lang.home}
                        {/if}</span>
                    </a>
                </li>
                <li>
                    <a href="/login" class="waves-effect">
                        <i class="bx bx-user"></i>
                        <span>{if $TplName != 'product' && $TplName != 'configureproduct' && $TplName != 'viewcart' }{$Lang.loginn}{else/}
                        {$Lang.sign_in}
                        {/if}</span>
                    </a>
                </li>
                <li>
                    <a href="/register" class="waves-effect">
                        <i class="bx bx-user"></i>
                        <span>{if $TplName != 'product' && $TplName != 'configureproduct' && $TplName != 'viewcart' }{$Lang.reg}{else/}
                        
                        {$Lang.register}
                        
                        {/if}</span>
                    </a>
                </li>
                <li>
                    <a href="/cart" class="waves-effect">
                        <i class="bx bx-cart-alt"></i>
                        <span>{if $TplName != 'product' && $TplName != 'configureproduct' && $TplName != 'viewcart' }{$Lang.ordpro}{else/}{$Lang.ordering_products}
{/if}</span>
                    </a>
                </li>
                <li>
                    <a href="/news" class="waves-effect">
                        <i class="bx bx-detail"></i>
                        <span>{if $TplName != 'product' && $TplName != 'configureproduct' && $TplName != 'viewcart' }{$Lang.newscenter}{else/}{$Lang.title_news}{/if}</span>
                    </a>
                </li>
                <li>
                    <a href="/knowledgebase" class="waves-effect">
                        <i class="bx bx-detail"></i>
                        <span>{if $TplName != 'product' && $TplName != 'configureproduct' && $TplName != 'viewcart' }{$Lang.helcenter}{else/}{$Lang.title_knowledgebase}{/if}</span>
                    </a>
                </li>
                <li>
                    <a href="/downloads" class="waves-effect">
                        <i class="bx bx-download"></i>
                        <span>{if $TplName != 'product' && $TplName != 'configureproduct' && $TplName != 'viewcart' }{$Lang.resourcedown}{else/}{$Lang.title_downloads}{/if}</span>
                    </a>
                </li>
{if $CustomDepot.LeftImage != '1'}{else/}
                <li>
                    <a href="#" class="waves-effect">
                       <img src="{if $CustomDepot.LeftImages}{$CustomDepot.LeftImages}{else/}{$Setting.web_logo}{/if}" width="{if $CustomDepot.LeftWeightI}{$CustomDepot.LeftWeightI}{else/}150{/if}" height="{if $CustomDepot.LeftHeightI}{$CustomDepot.LeftHeightI}{else/}150{/if}">
                    </a>
                </li>
{/if}
            </ul>
        </div>
    </div>
</div>
{/if}