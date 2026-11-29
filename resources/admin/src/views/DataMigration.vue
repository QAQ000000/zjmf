<template>
<div>
  <div class="title">{{ $lang.upport_migration }}</div>
  <div class="content mt-20">
    <div class="content_item fl flexc-v">
      <div class="content_item_inner">
        <div class="item_inner_left fl">
          <img src="data:image/png;base64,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" alt="">
        </div>
        <div class="item_inner_right fl">
          <div class="fz-14 font-bold">{{ $lang.whmcs_data_migration }}</div>
          <div class="fz-12 color-999">{{ $lang.download_whmcs_tool }}</div>
          <div class="fz-12 color-999">
            <el-link type="primary" href="https://license.soft13.idcsmart.com/download/whmcstoolV2.1.0.zip"><i class="el-icon-download"></i>{{ $lang.click_download }}</el-link>
          </div>
        </div>
      </div>
    </div>
    <div class="content_item fl flexc-v">
      <div class="content_item_inner">
        <div class="item_inner_left fl">
          <img src="data:image/png;base64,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" alt="">
        </div>
        <div class="item_inner_right fl">
          <div class="fz-14 font-bold">{{ $lang.xwkj_data_migration }}</div>
          <div class="fz-12 color-999">{{ $lang.data_migration_hint }}</div>
          <div class="fz-12 color-999">{{ $lang.please_contact_business_qq }}: <span class="inner_right_qq">3004717323</span></div>
        </div>
      </div>
    </div>
    <div class="content_item fl flexc-v">
      <div class="content_item_inner">
        <div class="item_inner_left fl">
          <img src="img/yungu.2cdf6401.png" alt="">
        </div>
        <div class="item_inner_right fl">
          <div class="fz-14 font-bold">{{ $lang.ygkj_data_migration }}</div>
          <div class="fz-12 color-999">{{ $lang.data_migration_hint }}</div>
          <div class="fz-12 color-999">{{ $lang.please_contact_business_qq }}: <span class="inner_right_qq">3004717323</span></div>
        </div>
      </div>
    </div>
  </div>
</div>
</template>

<script>
// Baseline module b38b in js/DataMigration~f71cff67.f290d5b7.js:1:3022
export default function (t, i, s) {
  "use strict";

  s.r(i);
  var a = __adminRender0,
    n = __adminStaticRenderFns0,
    e = {
      metaInfo: {
        title: window.zjmf_cw_lang.data_migration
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
    l = e,
    c = (s("8714"), s("2877")),
    r = Object(c["a"])(l, a, n, !1, null, "30a647c0", null);
  i["default"] = r.exports;
}
</script>

<style scoped data-scope="data-v-30a647c0">
.title {
  font-size: 12px;
  letter-spacing: 1px;
  color: #798494;
}
.content .content_item {
  width: 460px;
  height: 120px;
  background-color: #fbfbfc;
  -webkit-box-shadow: 0 4px 20px 2px rgba(6,75,179,.08);
  box-shadow: 0 4px 20px 2px rgba(6,75,179,.08);
  border-radius: 4px;
  margin-right: 30px;
  margin-bottom: 30px;
}
.content .content_item .content_item_inner {
  height: 60px;
  width: 100%;
}
.content .content_item .content_item_inner .item_inner_left {
  width: 60px;
  height: 60px;
  margin: 0 30px;
  background-color: #fff;
  -webkit-box-shadow: 0 4px 20px 2px rgba(6,75,179,.08);
  box-shadow: 0 4px 20px 2px rgba(6,75,179,.08);
  border-radius: 4px;
}
.content .content_item .content_item_inner .item_inner_right {
  width: calc(100% - 120px);
  height: 100%;
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-orient: vertical;
  -webkit-box-direction: normal;
  -ms-flex-direction: column;
  flex-direction: column;
  -webkit-box-pack: justify;
  -ms-flex-pack: justify;
  justify-content: space-between;
}
.content .content_item .content_item_inner .item_inner_right .inner_right_qq {
  color: #2f52df;
  font-weight: 700;
}
@media screen and (max-width:768px) {
  .content_item {
    width: 100% !important;
  }
  .item_inner_right {
    width: calc(100% - 80px);
  }
}
</style>
