<?php echo \App\Services\Theme\BladeRenderer::GENERATED_PREFIX; ?>
@if($TplName != 'login' && $TplName != 'register' && $TplName != 'pwreset' && $TplName != 'bind' && $TplName != 'loginaccesstoken')
            </div>
        </div>
    </div>
    <a class="pls-back2top" tabindex="0" data-toggle="tooltip" data-original-title="{{ \App\Services\Theme\BladeRenderer::text((($Lang['back_top'] ?? null) ?? null)) }}" aria-label="{{ \App\Services\Theme\BladeRenderer::text((($Lang['back_top'] ?? null) ?? null)) }}" style="transition: opacity 600ms ease-in-out 0s; opacity: 1;" id="tthetop">{{ \App\Services\Theme\BladeRenderer::text((($Lang['back_top'] ?? null) ?? null)) }}</a>
    @endif
@if(($CustomDepot['imenu'] ?? null) != '1')@if($TplName != 'product' && $TplName != 'configureproduct' && $TplName != 'viewcart')@if($TplName != 'login' && $TplName != 'register' && $TplName != 'pwreset')@if(($CustomDepot['MenuOpen'] ?? null) != '1')
<footer class="footer">
	<div class="container-fluid">
		<div class="row">
			<div class="col-sm-6">
				<script>document.write(new Date().getFullYear())</script> &copy; {{ \App\Services\Theme\BladeRenderer::text((($Setting['company_name'] ?? null) ?? null)) }}.
			</div>
			<div class="col-sm-6">
			</div>
		</div>
	</div>
</footer>

@else<?php ?>@endif<?php ?>@else<?php ?>@endif<?php ?>@else<?php ?>@endif<?php ?>@else<?php ?>@endif

    <script src="@themeAsset('assets/js/app.js')"></script>
<?php $hooks=hook('client_area_footer_output'); ?>
@if($hooks)
@foreach(($hooks ?? []) as $item)
    {{ \App\Services\Theme\BladeRenderer::text(($item ?? null)) }}@endforeach
@endif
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
@if(($CustomDepot['MenuOpen'] ?? null) != '1')
@else
<?php $Xt = '1'; ?>
@endif
@if(($CustomDepot['imenu'] ?? null) != '1')
@else
<?php $Xt = '1'; ?>
@endif
@if($Xt != '1')
@else
    $(function(){
        $('.vertical-menu').hover(function() {
            $('body').removeClass('vertical-collpsed');
        }, function() {
            $('body').addClass('vertical-collpsed');
        });
    });
@endif
    </script>
@if(($CustomDepot['web_js'] ?? null))
    <script>
    {!! \think\View::scriptJson((($CustomDepot['web_js'] ?? null) ?? null)) !!}    </script>
@else
@endif

    </body>
</html>
