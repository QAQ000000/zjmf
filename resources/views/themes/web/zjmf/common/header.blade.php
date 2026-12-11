<!DOCTYPE html>
<html lang="zh-CN">
<head>@include('themes.shared.csrf')
  @php($documentTitle = ($title ?? '').' - '.($setting['company_name'] ?? ''))
  <meta charset="utf-8" />
  <title>{{ $documentTitle }}</title>
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="description" content="{{ $description ?? '' }}" />
  <meta name="keywords" content="{{ $keywords ?? '' }}" />
  @if(!empty($canonical))
  <link rel="canonical" href="{{ $canonical }}">
  <meta property="og:title" content="{{ $documentTitle }}">
  <meta property="og:description" content="{{ $description ?? '' }}">
  <meta property="og:url" content="{{ $canonical }}">
  @endif
  @if(!empty($documentUrl))
  <link rel="alternate" type="text/markdown" href="{{ $documentUrl }}">
  @endif
  @if(!empty($structuredJson))
  <script type="application/ld+json">{!! $structuredJson !!}</script>
  @endif
  <link href="@themeAsset('assets/css/all.min.css')" rel="stylesheet">
  <link href="@themeAsset('assets/css/base.css')" rel="stylesheet">
  <link href="@themeAsset('assets/css/fontawesome.css')" rel="stylesheet">
  <script src="@themeAsset('assets/js/jquery.min.js')"></script>
  <script src="@themeAsset('assets/js/scripts.min.js')"></script>
  <script type="text/javascript">
    $(function(){
      $(".menu_down").hover(function (){  
            $(this).find('ul').show();  
        },function (){  
            $(this).find('ul').hide();    
        }); 
    })
  </script>

</head>

<body>
   <div class="header hasBottom">
  <div class="container">
    <nav class="zjmf navbar navbar-default">
      <div class="row">
        <div class="navbar-header rel idx-1">
          <button type="button" class="navbar-toggle collapsed" data-toggle="collapse" data-target="#bs-example-navbar-collapse-1" aria-expanded="false">
            <span class="icon-bar"></span>
            <span class="icon-bar"></span>
            <span class="icon-bar"></span>
          </button>
          <a class="navbar-brand" style="background-image:url({{ $setting['web_logo'] ?? null }})" href="/"></a>
          <div class="login pull-right visible-xs-block">
            <ul>
              
              <li class="pull-left">
                <a href="{{ \App\Services\Theme\ThemeOutput::url($setting['web_url'] ?? null, false) }}/login">{{ $Lang['login'] ?? null }}</a>
              </li>
              <li class="pull-left">
                <a href="{{ \App\Services\Theme\ThemeOutput::url($setting['web_url'] ?? null, false) }}/register">{{ $Lang['register'] ?? null }}</a>
              </li>
              
            </ul>
          </div>
        </div>
        <div class="navbar-collapse collapse" id="bs-example-navbar-collapse-1" aria-expanded="false" style="height: 1px;">
          <ul class="nav navbar-nav">

            @foreach(($www_top ?? []) as $key =>$val)
              <li class="@if((in_array(($val['nav_type'] ?? null),[1,2]))) dropdown static @endif()">
              <!-- ------------一级菜单 ---start------------------- -->
              @if((!isset($val['son'])))
              <a href="{{ \App\Services\Theme\ThemeOutput::url($val['url'] ?? null, false) }}">{{ $val['name'] ?? null }}</a>
              @endif()

              @if((isset($val['son'])))
              <a href="#" data-toggle="dropdown" class="dropdown-toggle">{{ $val['name'] ?? null }}<span class="caret"></span></a>
              @endif()
              <!-- ------------一级菜单 ---end------------------- -->

              <!-- -----------二级菜单 ---start------------------- -->
              @if((isset($val['son'])))
                  @if((in_array(($val['nav_type'] ?? null),[1,2])))
                      <ul class="dropdown-menu fullwidth">
                        @foreach((($val['son'] ?? null) ?? []) as $k =>$v)
                        <li class="w{{ (count(($val['son'] ?? null)) ?? null) }}">
                          <dl>
                            <dt>{{ $v['name'] ?? null }}</dt>
                            <!-- 一级分组-商品分组 | 商品分组-商品  三级菜单 -->
                            @if((isset($v['son'])))
                            @foreach((($v['son'] ?? null) ?? []) as $vs_k => $vs_v)
                            <dd>
                              <a href="{{ \App\Services\Theme\ThemeOutput::url($vs_v['url'] ?? null, false) }}">{{ $vs_v['name'] ?? null }}</a>
                            </dd>
                            @endforeach()
                            @endif()
                          </dl>
                        </li>
                        @endforeach()
                      </ul>
                  @endif()

                  @if((!in_array(($val['nav_type'] ?? null),[1,2])))
                    <ul class="dropdown-menu fullwidth noLeft">
                      @foreach((($val['son'] ?? null) ?? []) as $k =>$v)
                        <li class="w50">
                          @if((!isset($v['son'])))
                            <a href="{{ \App\Services\Theme\ThemeOutput::url($v['url'] ?? null, false) }}" @if((isset($v['tag']))) {!! \App\Services\Theme\ThemeOutput::linkAttributes($v['tag'] ?? '') !!} @endif()>{{ $v['name'] ?? null }}</a>
                          @endif()

                          @if((isset($v['son'])))
                            <a href="#" @if((isset($v['tag']))) {!! \App\Services\Theme\ThemeOutput::linkAttributes($v['tag'] ?? '') !!} @endif()>{{ $v['name'] ?? null }}<span class="caret"></span></a>
                          @endif()

                          @if((isset($v['son'])))
                            <ul>
                              @foreach((($v['son'] ?? null) ?? []) as $vs_k => $vs_v)
                                  <li>
                                      <a href="{{ \App\Services\Theme\ThemeOutput::url($vs_v['url'] ?? null, false) }}" @if((isset($vs_v['tag']))) {!! \App\Services\Theme\ThemeOutput::linkAttributes($vs_v['tag'] ?? '') !!} @endif()>{{ $vs_v['name'] ?? null }}</a>
                                  </li>
                              @endforeach()
                            </ul>
                          @endif()
                        </li>
                      @endforeach()
                    </ul>
                  @endif()

              @endif()
              <!-- ------------二级菜单 ---end------------------- -->
            </li>
            @endforeach()
            
            
          </ul>
          <ul class="nav navbar-nav navbar-right visible-lg-block">
           
           @if($userInfo)
           <li class=""><a href="{{ \App\Services\Theme\ThemeOutput::url($setting['web_url'] ?? null, false) }}/clients.html#/user-center">控制台</a></li>
            <li class="register">
              <form action="/logout" method="post">@csrf<button class="btn btn-link" type="submit">退出账户</button></form>
            </li>
           @else()
            <li class=""><a href="{{ \App\Services\Theme\ThemeOutput::url($setting['web_url'] ?? null, false) }}/login">{{ $Lang['login'] ?? null }}</a></li>
            <li class="register">
              <a href="{{ \App\Services\Theme\ThemeOutput::url($setting['web_url'] ?? null, false) }}/register">{{ $Lang['register'] ?? null }}</a>
            </li>
           @endif()
          </ul>
        </div>
      </div>
    </nav>
  </div>
</div>
