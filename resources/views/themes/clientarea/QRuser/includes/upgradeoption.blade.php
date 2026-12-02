@use('Illuminate\Support\Js', 'Js')
@use('App\Services\Theme\ThemeOutput', 'Theme')

@if($ErrorMsg)
@include('theme::partials.page-script', ['qrScript' => 'qruser-upgrade-config-error', 'qrScriptConfig' => [
    'error' => (is_scalar($ErrorMsg ?? null) ? (string) ($ErrorMsg) : ''),
]])
@elseif(($Action ?? null) == "upgrade_configoption_page")
@include('theme::partials.upgrade.configuration-selection')
@else
@include('theme::partials.upgrade.configuration-settlement')
@endif
<style>
.focus-button:disabled{
background: #DFDFDF;
border: 0;
width: 56px;
color: #fff;
cursor: no-drop;
}
.tips-text{
position: absolute;
font-size: 12px;
transform: scale(0.5);
top: -4px;
left: 0px;
color: #999999;
display: none;
}
.clear-icon {
position: absolute;
width: 13px;
height: 13px;
left: 88px;
top: 11px;
cursor: pointer;
display: none;
}
.error-text {
position: absolute;
bottom: 0px;
font-size: 12px;
color: #ff0000;
display: none;
}
.tips-div{
width: 70%;
height: auto;
background: #FDF6EC;
border: 1px solid #FFD89F;
opacity: 1;
border-radius: 2px;
color: #E6A23C;
font-size: 12px;
padding-left: 2px;
position: relative;
display: flex;
align-items: center;
padding: 6px 0px;
margin-top: 10px;
}
.tips-div img {
width: 13.5px;
height: 13.5px;
margin-left: 16px;
margin-right: 5px;
}
.tips-div font {
position: absolute;
right: 13px;
top: 4px;
font-size: 12px;
cursor: pointer;
}
.yhm-flex{
display: flex;
place-items: flex-end;
padding-bottom: 10px;
}
/* 重写进度条 */
input[type='range'] {
background: #F1F3F8;
outline: none;
-webkit-appearance: none; /*清除系统默认样式*/
height: 4px; /*横条的高度*/
border-radius: 3px;
}
input[type="range"]::-webkit-slider-thumb {
 -webkit-appearance: none;
 width: 10px;
 height: 23px;
 background-color: #fff;
 /*box-shadow: 0 0 2px rgba(0, 0, 0, 0.3),
 0 3px 5px rgba(0, 0, 0, 0.2);*/
 cursor: pointer;
 border: 4px solid #2948DF;
 border-top-width: 5px;
 border-bottom-width: 5px;
 border-radius: 2px;
 }
 input[type="range"]::-moz-range-thumb {
  -webkit-appearance: none;
  width: 2px;
  height: 15px;
  background-color: #fff;
  /*box-shadow: 0 0 2px rgba(0, 0, 0, 0.3),
  0 3px 5px rgba(0, 0, 0, 0.2);*/
  cursor: pointer;
  border: 4px solid #2948DF;
  border-top-width: 5px;
  border-bottom-width: 5px;
  border-radius: 2px;
  }
.range_none{
position: absolute;
height: 3px;
display: block;
background: #DEDEDE;
cursor: not-allowed
}
</style>
<!-- 滑块禁用区域 -->
@include('theme::partials.page-script', ['qrScript' => 'qruser-upgrade-config-quantity'])
