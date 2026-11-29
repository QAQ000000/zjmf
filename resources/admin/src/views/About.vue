<template>
<div class="about">
  <div class="about_main">
    <div class="about_main_title">
      <h2>{{ $lang.special_thanks }}</h2>
    </div>
    <div class="about_main_text">
      <span>{{ $lang.special_thanks_hint }}</span>
    </div>
    <div class="about_main_thanks">
      <div class="development">{{ $lang.development_credit }}</div>
      <div class="development_name">
        <span>Phlege</span>
        <span>Flybird</span>
        <span>洛郁</span>
        <span>红尘</span>
        <span>乔巴先生</span>
        <span>Lainbo</span>
        <span>Bruce</span>
        <span>JQM</span>
        <span>十一连全R的非洲人</span>
        <span>伤心猪大肠</span>
      </div>
      <div class="test">{{ $lang.test_thanks }}</div>
      <div class="test_name">
        <span>Petit</span>
        <span>Shang</span>
        <span>Mylove</span>
        <span>暧佳芜嶵</span>
        <span>古韵阿熊</span>
        <span>冰柠</span>
        <span>加速云</span>
        <span>Pamper</span>
        <span>淡若如初</span>
        <span>北芦少年</span>
        <span>乡下人</span>
        <span>永远隐身</span>
        <span>简云</span>
        <span>dream</span>
      </div>
      <div class="sponsor">&#32;{{ $lang.special_sponsorship }}&#32;</div>
      <div style="display: flex">
        <div class="sponsor_name">金峰云</div>
        <div class="sponsor_name">创梦</div>
        <div class="sponsor_name">彩虹数据</div>
      </div>
    </div>
    <div class="introduction">
      <div class="logo">
        <img src="img/logo.c2154f69.png" alt="" height="46px">
      </div>
      <span>{{ $lang.company_profile }}</span>
    </div>
  </div>
</div>
</template>

<script>
// Baseline module 4c5e in js/About~f71cff67.4007a8c1.js:1:86
export default function (s, a, t) {
  "use strict";

  t.r(a);
  var n = __adminRender0,
    e = __adminStaticRenderFns0,
    i = {
      metaInfo: {
        title: window.zjmf_cw_lang.about
      },
      data: function () {
        return {};
      },
      created: function () {},
      mounted: function () {},
      methods: {},
      computed: {},
      watch: {}
    },
    _ = i,
    c = (t("c738"), t("2877")),
    v = Object(c["a"])(_, n, e, !1, null, "686a1c30", null);
  a["default"] = v.exports;
}
</script>

<style scoped data-scope="data-v-686a1c30">
.about_main {
  font-size: 14px;
  line-height: 1;
  max-width: 1176px;
  margin: 0 auto;
}
.about_main .about_main_title {
  text-align: center;
}
.about_main .about_main_title h2 {
  font-weight: 400;
}
.about_main .about_main_text {
  text-align: center;
  line-height: 24px;
  font-size: 16px;
}
.about_main .about_main_thanks {
  width: 100%;
  background-color: #f7fafd;
  margin-top: 31px;
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-orient: vertical;
  -webkit-box-direction: normal;
  -ms-flex-direction: column;
  flex-direction: column;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
  padding: 29px 0 53px 0;
  -webkit-box-sizing: border-box;
  box-sizing: border-box;
}
.about_main .about_main_thanks .development {
  margin-bottom: 30px;
}
.about_main .about_main_thanks .development_name {
  margin-bottom: 60px;
}
.about_main .about_main_thanks .development_name span {
  margin-left: 20px;
  margin-right: 20px;
}
.about_main .about_main_thanks .test {
  margin-bottom: 30px;
}
.about_main .about_main_thanks .test_name {
  margin-bottom: 59px;
}
.about_main .about_main_thanks .test_name span {
  margin-left: 15px;
  margin-right: 15px;
}
.about_main .about_main_thanks .sponsor {
  margin-bottom: 29px;
}
.about_main .about_main_thanks .sponsor_name {
  margin-left: 20px;
  margin-right: 20px;
  font-size: 16px;
  font-weight: 500;
}
.about_main .introduction {
  border: 1px solid #dcdfe6;
  -webkit-box-sizing: border-box;
  box-sizing: border-box;
  padding: 30px 105px 40px;
  line-height: 24px;
  margin-top: 30px;
}
.about_main .logo {
  text-align: center;
  margin-bottom: 29px;
}
@media screen and (max-width:600px) {
  .introduction {
    padding: 15px !important;
  }
  .about_main_thanks {
    padding: 10px !important;
  }
  .test_name {
    display: grid;
    grid-template-columns: repeat(3,1fr);
    grid-gap: 20px 0;
  }
  .development_name {
    display: grid;
    grid-template-columns: 1fr 1fr 1fr;
    grid-gap: 15px 0;
  }
}
</style>
