<template>
<div class="sup">
  <div class="sup_left_main">
    <span class="sup_left_title">{{ $lang.the_available_document }}</span>
    <div class="sup_left">
      <el-tree :data="groupData.selectno" :props="defaultProps" default-expand-all="" @node-click="handleNodeClick">
        <span slot-scope="{ data: c }">
          <span v-if="0 === c.parentid">
            <span style="font-size: 14px; color: #333">{{ c.name }}</span>
          </span>
          <span v-else>
            <span class="left_file_name">{{ c.name }}</span>
          </span>
        </span>
      </el-tree>
    </div>
  </div>
  <span v-if="loading">
    <i class="el-icon-loading loadingIcon"></i>
  </span>
  <span v-else class="lrIcon">
    <i class="el-icon-arrow-left"></i>
    <i class="el-icon-arrow-right"></i>
  </span>
  <div class="sup_right_main">
    <span class="sup_left_title">{{ $lang.select_the_file }}</span>
    <div class="sup_right">
      <span v-if="!groupData.select.length" class="sup_right_empty">{{ $lang.no_data }}</span>
      <div class="right_list">
        <ul class="right_list_ul">
          <li v-for="(t, c) in groupData.select" :key="c" class="right_list_li" @click="delFile(t)">
            <span class="right_file_name">{{ t.title }}</span>
          </li>
        </ul>
      </div>
    </div>
  </div>
</div>
</template>

<script>
// Baseline module de58 in js/EditProduct~ca2dc83e.8e0820b5.js:1:156
export default function (module, exports, require) {
  "use strict";

  require("a4d3"), require("e01a"), require("99af"), require("4de4"), require("4160"), require("b0c0"), require("a9e3"), require("b680"), require("d3b7"), require("ac1f"), require("6062"), require("8a79"), require("3ca3"), require("5319"), require("2ca0"), require("159b"), require("ddb0");
  const { a: mergeObjects } = require("5530");
  const { a: toArray } = require("2909");
  const { f: fetchAvailableProducts, c: fetchProductEmailTemplates } = require("6a8e");
  const {
    t: fetchProductDetails,
    q: saveProductDetails,
    z: fetchUpstreamProducts,
    C: syncSupplierProduct,
    y: fetchUpstreamPricing,
    u: fetchModuleOptions,
    a: createDownloadCategory,
    k: deleteProductCustomField,
    A: updateProductDownloads,
    v: fetchProductDownloads
  } = require("f421");
  const {
    l: fetchConfigurationGroup,
    c: createConfigurationGroup,
    e: deleteConfigurationOption,
    d: deleteConfigurationGroup,
    k: saveConfigurationGroup
  } = require("33e2");
  const { b: fetchCommonSettings } = require("7ded");
  const
    // @include ./product-editor/product-downloads.js
    styleModule = (require("60f6"), require("2877")),
    downloadPicker = Object(styleModule["a"])(downloadPickerOptions, __adminRender0, __adminStaticRenderFns0, !1, null, "73039d3c", null),
    editorOptions = {
      inject: ["reload"],
      metaInfo: {
        title: window.zjmf_cw_lang.edit_commodity
      },
      components: {
        CatalogPublicationSettings: require("catalog-publication-settings").default,
        service: downloadPicker.exports
      },
      // @include ./product-editor/editor-state.js
      computed: {
        disablePayOntrialStatus: function () {
          return "normal" != this.savedApiType && (1 != this.zjmf_cw_license_type || !this.editProductFormData.upstream_ontrial_status);
        }
      },
      filters: {
        typeFilter: function (optionType) {
          switch (optionType) {
            case 1:
              return "下拉";
            case 2:
              return "单选";
            case 3:
              return "是否";
            case 4:
              return "数量";
            case 5:
              return "操作系统";
            case 6:
              return "cpu核心单选";
            case 7:
              return "cpu核心范围";
            case 8:
              return "内存单选";
            case 9:
              return "内存范围";
            case 10:
              return "带宽单选";
            case 11:
              return "带宽范围";
            case 12:
              return "数据中心";
            case 13:
              return "系统盘容量单选";
            case 14:
              return "系统盘容量范围";
            case 15:
              return "数量(阶段计费)";
            case 16:
              return "cpu核心范围(阶段计费)";
            case 17:
              return "内存范围(阶段计费)";
            case 18:
              return "带宽范围(阶段计费)";
            case 19:
              return "系统盘容量范围(阶段计费)";
            case 20:
              return "单选框-层级联动";
          }
        },
        openProRecommend: function (mode) {
          return 0 === mode ? "根据系统设置的推介比例进行提成。" : 1 === mode ? "自定义设置该商品的推介提成比例。" : 2 === mode ? "若不启用，则用户购买此商品后推荐人不会获得佣金。" : void 0;
        }
      },
      methods: {
        freeChange: function (enabled) {
          enabled || 0 != sessionStorage.getItem("zjmf_cw_license_type") || (this.editProductFormData.cancel_control = 1, this.$message.warning(this.$lang.free_version_this_feature_is_not_available));
        },
        getCommon: async function () {
          const { data } = await fetchCommonSettings();
          if (200 !== data.status) {
            this.$message.error(data.msg);
          }
        },
        onCopy: function () {
          this.$message({
            message: this.$lang.copy_success,
            type: "success"
          });
        },
        onError: function () {
          this.$message({
            message: this.$lang.copy_defeated,
            type: "error"
          });
        },
        // @include ./product-editor/pricing-plans.js
        getId: function () {
          this.productId = this.$route.query.id;
        },
        getTabName: function () {
          const savedTab = window.sessionStorage.getItem("tabName");
          this.activeName = savedTab || "details";
        },
        tabClick: function (tab) {
          window.sessionStorage.setItem("tabName", tab.name);
        },
        // @include ./product-editor/product-details.js
        // @include ./product-editor/supplier-and-module-settings.js
        // @include ./product-editor/save-product.js
        // @include ./product-editor/os-options.js
        cancelSubmit: function () {
          this.$refs.editProductFormRef.resetFields();
        },
        goBack: function () {
          this.$router.go(-1);
        },
        // @include ./product-editor/billing-cycle-changes.js
        // @include ./product-editor/configuration-groups.js
        getProductsList: async function () {
          const { data } = await fetchAvailableProducts(1, this.$route.query.id);
          if (200 !== data.status) {
            this.$message.error(data.msg);
            return;
          }
          this.upgradepackagesOptions = data.client_groups;
        },
        getEmailList: async function () {
          const { data } = await fetchProductEmailTemplates("product");
          if (200 !== data.status) {
            this.$message.error(data.msg);
            return;
          }
          this.upgradeemailOptions = data.email;
          this.welcomeemailOptions = data.email;
        }
      },
      created: function () {
        const editor = this;
        this.getId(), this.getData(), this.getProductsList(), this.getEmailList(), this.getCommon(), localStorage.removeItem("localProRatio"), this.zjmf_cw_license_type = sessionStorage.getItem("zjmf_cw_license_type"), 0 == this.zjmf_cw_license_type && this.$nextTick(function () {
          editor.editProductFormData.clientscount_rule = 0, editor.editProductFormData.pay_ontrial_num_rule = 0;
        });
      },
      mounted: function () {
        this.setRateNone();
      },
      watch: {
        pricePlan: function (plan) {
          "close" === plan && this.setRateNone();
        }
      },
      beforeRouteEnter: function (to, from, next) {
        next(function (editor) {
          "configurableOption" === from.name && (editor.activeName = "configuration"), localStorage.removeItem("priceTableData");
        });
      }
    };
  exports["a"] = editorOptions;
}
</script>

<style scoped data-scope="data-v-73039d3c">
.sup_left_title {
  font-size: 14px;
  color: #2f54ea;
  margin-bottom: 20px;
}
::v-deep {
  -webkit-box-sizing: border-box;
  box-sizing: border-box;
}
::-webkit-scrollbar {
  width: 6px;
  height: 6px;
}
::-webkit-scrollbar-thumb {
  background-image: -webkit-gradient(linear,left bottom,left top,from(#ddd),to(#ddd));
  background-image: linear-gradient(0deg,#ddd 0,#ddd);
  -webkit-box-shadow: none;
}
::-webkit-scrollbar-track {
  border-radius: 10px;
  background-color: none;
  -webkit-box-shadow: none;
}
.sup {
  margin: 20px;
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  width: 720px;
  min-height: 490px;
  padding: 39px 60px 57px;
  -webkit-box-shadow: 0 4px 20px 2px #eef2f9;
  box-shadow: 0 4px 20px 2px #eef2f9;
  position: relative;
}
.sup::v-deep .el-tree-node__expand-icon.expanded {
  -webkit-transform: rotate(0deg);
  transform: rotate(0deg);
  -webkit-transition: all .2s;
  transition: all .2s;
}
.sup::v-deep .el-icon-caret-right:before {
  content: "\e791";
  font-size: 18px;
}
.sup::v-deep .el-tree-node__expand-icon.expanded.el-icon-caret-right:before {
  content: "\e790";
  font-size: 18px;
}
.sup::v-deep .el-tree {
  background-color: #f5f4f7;
  color: #999;
  margin-top: 20px;
  height: 327px;
  overflow-y: scroll;
}
.sup::v-deep .el-tree-node__content {
  padding-left: 0 !important;
}
.sup::v-deep .el-tree-node__content:hover {
  background-color: transparent;
  color: #2f54ea;
}
.sup .sup_left,.sup .sup_right {
  width: 270px;
  height: 360px;
  background-color: #f5f4f7;
  padding-bottom: 26px;
}
.sup .sup_left .left_file_name,.sup .sup_right .left_file_name {
  font-size: 12px;
}
.sup .sup_left .right_file_name,.sup .sup_right .right_file_name {
  display: inline-block;
  margin-left: 11px;
  text-indent: 20px;
}
.sup .sup_left .right_list_li:hover .right_file_name,.sup .sup_right .right_list_li:hover .right_file_name {
  -webkit-box-shadow: inset 2px 0 #2e53e9;
  box-shadow: inset 2px 0 #2e53e9;
  color: #2f54ea;
}
.sup .sup_left .right_list_ul,.sup .sup_right .right_list_ul {
  margin: 0;
  padding: 0;
  margin-top: 20px;
  list-style: none;
}
.sup .sup_left .right_list_ul .right_list_li,.sup .sup_right .right_list_ul .right_list_li {
  font-size: 12px;
  line-height: 26px;
  width: 100%;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
  cursor: pointer;
}
.sup .sup_right {
  overflow-y: scroll;
  position: relative;
}
.sup_right_main {
  margin-left: 49px;
}
.sup_left_main,.sup_right_main {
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
}
.loadingIcon,.lrIcon {
  position: absolute;
  left: 48%;
  top: 50%;
  -webkit-transform: translate(-50%,-50%);
  transform: translate(-50%,-50%);
}
.lrIcon {
  left: 49.5%;
}
.sup_right_empty {
  display: inline-block;
  position: absolute;
  left: 50%;
  top: 50%;
  -webkit-transform: translate(-50%,-50%);
  transform: translate(-50%,-50%);
}
</style>
