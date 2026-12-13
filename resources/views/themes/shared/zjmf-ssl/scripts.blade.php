  <script type="text/javascript">
    $(function() {
      // tab切换
      $('.configure .config-box .config-tab span').click(function() {
        var index = $(this).index();
        $(this).addClass('active').siblings().removeClass('active');
        $('.configure .config-box .config-detail').eq(index).show().siblings('.config-detail').hide();
      })
      $('.pro-service .service-tab span').click(function() {
        var index = $(this).index();
        $(this).addClass('active').siblings().removeClass('active');
        $('.pro-service .service-con').eq(index).show().siblings('.service-con').hide();
      })
    })
    jQuery(function($) {
      $(document).ready(function() {
        $('.Pro_Anchor').stickUp({
          parts: {
            0: 'pro-model',
            1: 'pro-advantage',
            2: 'pro-func',
            3: 'pro-config',
            4: 'pro-service',
            5: 'pro-help'
          },
          itemClass: 'menuItem',
          itemHover: 'active',
          topMargin: "auto"
        });
      });
    });
  </script>
