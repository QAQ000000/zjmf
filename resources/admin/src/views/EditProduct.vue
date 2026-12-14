<template>
<div class="editproduct">
  <h2>{{ $lang.edit_commodity }}</h2>
  <el-divider></el-divider>
  <el-row class="topform_wrap pb-20">
    <el-form ref="editProductFormRef" :model="editProductFormData" :rules="editProductFormRules" :label-width="labelWidth">
      <el-tabs @tab-click="tabClick" v-model="activeName">
        <!-- @include ./edit-product/details-tab.html -->
        <!-- @include ./edit-product/pricing-tab.html -->
        <!-- @include ./edit-product/trial-tab.html -->
        <!-- @include ./edit-product/automation-tab.html -->
        <!-- @include ./edit-product/configuration-tab.html -->
        <!-- @include ./edit-product/upgrades-tab.html -->
        <!-- @include ./edit-product/custom-fields-tab.html -->
        <!-- @include ./edit-product/promotion-tab.html -->
        <el-tab-pane :label="$lang.file_download" name="serviceSupport">
          <h5 style="text-indent: 22px">{{ $lang.file_download_hint }}</h5>
          <service></service>
        </el-tab-pane>
        <el-tab-pane :label="$lang.link" name="link">
          <div class="url_msg">{{ $lang.conceal_hint }}</div>
          <el-row type="flex" justify="center">
            <el-col>
              <el-form-item class="item_wrapper" :label="$lang.quick_order_links">
                <el-input size="small" readonly="" :disabled='"zjmf_api" === savedApiType' v-model="editProductFormData.product_shopping_url"></el-input>
                <i v-clipboard="editProductFormData.product_shopping_url" v-clipboard:success="onCopy" v-clipboard:error="onError" class="el-icon-copy-document"></i>
              </el-form-item>
            </el-col>
            <el-col>
              <el-form-item class="item_wrapper" :label="$lang.product_group_links">
                <el-input size="small" readonly="" :disabled='"zjmf_api" === savedApiType' v-model="editProductFormData.product_group_url"></el-input>
                <i v-clipboard="editProductFormData.product_group_url" v-clipboard:success="onCopy" v-clipboard:error="onError" class="el-icon-copy-document"></i>
              </el-form-item>
            </el-col>
          </el-row>
        </el-tab-pane>
        <el-tab-pane label="公开介绍" name="publication">
          <catalog-publication-settings v-model="editProductFormData.publication" entity="product" :record-id="productId" />
        </el-tab-pane>
      </el-tabs>
    </el-form>
  </el-row>
  <div v-if='"configuration" !== activeName &amp;&amp; "serviceSupport" !== activeName' class="bottomOperationAdd">
    <el-button size="small" type="primary" :loading="saveLoading" @click="editProduct">&#32;{{ $lang.save_the_changes }}&#32;</el-button>
    <el-button size="small" @click="goBack">{{ $lang.get_back }}</el-button>
    <el-button size="small" @click="cancelSubmit">{{ $lang.cancel_changes }}</el-button>
  </div>
  <div class="addClass_dialog">
    <!-- @include ./edit-product/os-category-dialog.html -->
  </div>
  <div class="upload_dialog">
    <!-- @include ./edit-product/os-upload-dialog.html -->
  </div>
  <!-- @include ./edit-product/configuration-group-dialog.html -->
</div>
</template>

<script>
// Baseline module 00bc in js/EditProduct~3b812b8f.a200485a.js:1:92
export default function (module, exports, require) {
  "use strict";

  require.r(exports);
  const { a: editorOptions } = require("de58");
  require("c9e4");
  const { a: normalizeComponent } = require("2877");
  const component = normalizeComponent(editorOptions, __adminRender0, __adminStaticRenderFns0, !1, null, "02434afa", null);
  exports.default = component.exports;
}
</script>

<style scoped data-scope="data-v-02434afa">
.item_wrapper {
  position: relative;
}
.item_wrapper .el-icon-copy-document {
  position: absolute;
  top: 50%;
  -webkit-transform: translateY(-50%);
  transform: translateY(-50%);
  right: 5px;
  cursor: pointer;
}
.editproduct::v-deep .el-message-box__status.el-icon-warning {
  display: none !important;
}
.editproduct::v-deep .el-table--enable-row-hover .el-table__body tr:hover>td {
  background-color: transparent !important;
  color: #333 !important;
  -webkit-transition: all .2s !important;
  transition: all .2s !important;
}
.editproduct::v-deep .el-table--border tr:hover>td {
  -webkit-transition: all .2s !important;
  transition: all .2s !important;
  border-right: 1px solid #ebeef5 !important;
}
.editproduct::v-deep .el-button:focus {
  border-color: transparent !important;
}
.custom_item {
  border: 3px solid #eee;
  padding: 5px;
  margin-bottom: 10px;
  -webkit-box-sizing: border-box;
  box-sizing: border-box;
}
.tablebox,.tableinput {
  height: 40px;
  line-height: 40px;
  border-bottom: 1px solid #ebeef5;
}
.tablebox-mobile-cycle {
  line-height: 86px;
}
.tablebox-mobile-cycle,.tablebox-mobile-price {
  height: 86px;
  border-bottom: 1px solid #ebeef5;
}
.tableinput .el-input-number {
  width: 90px;
}
.day_table,.onetime_table {
  margin-bottom: 0;
}
.day_table::v-deep tr.el-table__row td:nth-of-type(2),.day_table::v-deep tr.el-table__row td:nth-of-type(2) .cell,.day_table::v-deep tr.el-table__row td:nth-of-type(3),.day_table::v-deep tr.el-table__row td:nth-of-type(3) .cell,.onetime_table::v-deep tr.el-table__row td:nth-of-type(2),.onetime_table::v-deep tr.el-table__row td:nth-of-type(2) .cell,.onetime_table::v-deep tr.el-table__row td:nth-of-type(3),.onetime_table::v-deep tr.el-table__row td:nth-of-type(3) .cell,.recurring_table::v-deep tr.el-table__row td:nth-of-type(2),.recurring_table::v-deep tr.el-table__row td:nth-of-type(2) .cell,.recurring_table::v-deep tr.el-table__row td:nth-of-type(3),.recurring_table::v-deep tr.el-table__row td:nth-of-type(3) .cell,.recurring_table::v-deep tr.el-table__row td:nth-of-type(4),.recurring_table::v-deep tr.el-table__row td:nth-of-type(4) .cell,.recurring_table::v-deep tr.el-table__row td:nth-of-type(5),.recurring_table::v-deep tr.el-table__row td:nth-of-type(5) .cell,.recurring_table::v-deep tr.el-table__row td:nth-of-type(6),.recurring_table::v-deep tr.el-table__row td:nth-of-type(6) .cell,.recurring_table::v-deep tr.el-table__row td:nth-of-type(7),.recurring_table::v-deep tr.el-table__row td:nth-of-type(7) .cell,.recurring_table::v-deep tr.el-table__row td:nth-of-type(8),.recurring_table::v-deep tr.el-table__row td:nth-of-type(8) .cell,.recurring_table::v-deep tr.el-table__row td:nth-of-type(9),.recurring_table::v-deep tr.el-table__row td:nth-of-type(9) .cell,.recurring_table::v-deep tr.el-table__row td:nth-of-type(10),.recurring_table::v-deep tr.el-table__row td:nth-of-type(10) .cell,.recurring_table::v-deep tr.el-table__row td:nth-of-type(11),.recurring_table::v-deep tr.el-table__row td:nth-of-type(11) .cell,.recurring_table::v-deep tr.el-table__row td:nth-of-type(12),.recurring_table::v-deep tr.el-table__row td:nth-of-type(12) .cell,.recurring_table::v-deep tr.el-table__row td:nth-of-type(13),.recurring_table::v-deep tr.el-table__row td:nth-of-type(13) .cell,.recurring_table::v-deep tr.el-table__row td:nth-of-type(14),.recurring_table::v-deep tr.el-table__row td:nth-of-type(14) .cell,.recurring_table::v-deep tr.el-table__row td:nth-of-type(15),.recurring_table::v-deep tr.el-table__row td:nth-of-type(15) .cell {
  padding: 0;
}
.product_transfer {
  width: 100%;
  -webkit-box-sizing: border-box;
  box-sizing: border-box;
  padding: 5px;
  border: 1px solid #eee;
}
.product_transfer p {
  color: #ccc;
}
.product_transfer .tree-transfer {
  margin: 10px 0;
}
.url_msg {
  margin-left: 10px;
  margin-bottom: 20px;
  background-color: rgba(46,83,233,.1);
  color: #798494;
  border-left: 4px solid #2e53e9;
  font-size: 12px;
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
  width: 100%;
  height: 20px;
  text-indent: 20px;
}
.ontrial-box::v-deep .el-input--small,.ontrial-box::v-deep .el-input-number--small,.pricing-box::v-deep .el-input--small,.pricing-box::v-deep .el-input-number--small {
  max-width: 88px;
}
.ontrial-box::v-deep .try-tip,.pricing-box::v-deep .try-tip {
  font-size: 12px;
  color: #333;
  line-height: 40px;
  padding: 0 !important;
  margin-left: -10%;
  margin-top: 12px;
}
.ontrial-box::v-deep .el-table .cell,.pricing-box::v-deep .el-table .cell {
  padding: 0 !important;
}
.dayhour {
  text-align: left;
  padding-left: 5px;
}
.dayhour::v-deep .el-input-number.is-without-controls .el-input__inner {
  padding: 0 5px;
}
@media screen and (min-width:1721px) and (max-width:1919px) {
  .setup-options .el-radio-group {
    margin-top: 0;
  }
}
@media screen and (max-width:600px) {
  .alertHint {
    width: 100% !important;
  }
  ::v-deep .el-checkbox__label {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: pre-line;
    vertical-align: text-top;
    width: calc(100% - 30px);
  }
  .pay_type::v-deep .el-radio-group {
    vertical-align: text-top;
  }
  .pay_type::v-deep .el-radio-group /dep/ .el-radio {
    margin-top: 3px;
  }
  .condition-options::v-deep .el-checkbox {
    margin: 10px 0;
    line-height: 20px;
  }
  .condition-options::v-deep .el-checkbox /deep/ .el-checkbox__input.is-disabled+span.el-checkbox__label {
    min-width: 60px;
  }
  .other-settings::v-deep .el-checkbox {
    margin-right: 10px;
  }
  .other-settings::v-deep .el-checkbox /deep/ .el-checkbox__label {
    min-width: 100px;
  }
}
.form-item-tip {
  padding: 0;
  margin: 0;
  line-height: 20px;
}
.pl-150 {
  padding-left: 150px;
}
.pl-150::v-deep .el-form-item__label {
  width: 85px !important;
}
.pl-150::v-deep .el-form-item__content {
  margin-left: 85px !important;
}
.use-rules::v-deep .el-input--small {
  max-width: 220px;
}
.alertHint {
  width: 400px;
  line-height: 14px;
}
</style>
