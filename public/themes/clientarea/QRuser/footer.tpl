{if $TplName != 'login' && $TplName != 'register' && $TplName != 'pwreset' && $TplName != 'bind' && $TplName != 'loginaccesstoken' }
            </div>
        </div>
    </div>
    <a class="pls-back2top" tabindex="0" data-toggle="tooltip" data-original-title="{$Lang.back_top}" aria-label="{$Lang.back_top}" style="transition: opacity 600ms ease-in-out 0s; opacity: 1;" id="tthetop">{$Lang.back_top}</a>
    {/if}
{if $CustomDepot.imenu != '1'}{if $TplName != 'product' && $TplName != 'configureproduct' && $TplName != 'viewcart' }{if $TplName != 'login' && $TplName != 'register' && $TplName != 'pwreset' }{if $CustomDepot.MenuOpen != '1'}
<footer class="footer">
	<div class="container-fluid">
		<div class="row">
			<div class="col-sm-6">
				<script>document.write(new Date().getFullYear())</script> &copy; {$Setting.company_name}.
			</div>
			<div class="col-sm-6">
			</div>
		</div>
	</div>
</footer>

{else/}{/if}{else/}{/if}{else/}{/if}{else/}{/if}

    <script src="/themes/clientarea/QRuser/assets/js/app.js"></script>
{php}$hooks=hook('client_area_footer_output');{/php}
{if $hooks}
{foreach $hooks as $item}
    {$item}
{/foreach}
{/if}
    <script type="text/javascript">
    $(function() {$("a").each(function() {$(this).text() === " Powered by ©樱花云" && $(this).remove();});});
    $(function() {$("a").each(function() {$(this).text() === " Powered by ©sakuraidc.cc" && $(this).remove();});});
    var tthetop = document.getElementById('tthetop');
    if (tthetop) tthetop.addEventListener('click', function () {
      var timer = setInterval(function () {
        var left = window.pageYOffset;
        var step = Math.ceil((left - 0) / 10);
        window.scroll(0, left - step);
        if (left == 0) {
          clearInterval(timer);
        }
      }, 30)
    })
{if $CustomDepot.MenuOpen != '1' }
{else/}
{assign name="Xt" value="1" /}
{/if}
{if $CustomDepot.imenu != '1' }
{else/}
{assign name="Xt" value="1" /}
{/if}
{if $Xt != '1' }
{else/}
    $(function(){
        $('.vertical-menu').hover(function() {
            $('body').removeClass('vertical-collpsed');
        }, function() {
            $('body').addClass('vertical-collpsed');
        });
    });
{/if}
    </script>
{if $CustomDepot.web_js}
    <script>
    {$CustomDepot.web_js}
    </script>
{else/}
{/if}

    </body>
</html>
