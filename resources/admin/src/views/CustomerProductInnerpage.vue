<template>
<div class="inner">
  <div v-if="dataLoading" class="tac" style="font-size: 14px"><i class="el-icon-loading"></i>&#32;{{ $lang.load_data }}&#32;</div>
  <div v-if="!(hasProduct || dataLoading)" class="tac">
    <div class="mb-20">{{ noProductMsg }}</div>
    <el-button size="small" type="primary" icon="el-icon-plus" @click="creatOrderHandleClick">&#32;{{ $lang.add_new_order }}</el-button>
  </div>
  <!-- @include ./customer-product-details/product-form.html -->
  <div class="bottomOperation">
    <el-col style="width: max-content; marginRight: 10px">
      <el-button size="small" type="primary" @click="submitForm">{{ $lang.save_the_changes }}</el-button>
      <el-button size="small" @click="cancel">{{ $lang.cancel_changes }}</el-button>
    </el-col>
    <el-col style="width: max-content">
      <el-button class="mr-10" size="small" type="danger" :loading="delLoading" @click="del">{{ $lang.delete_record }}&#32;</el-button>
    </el-col>
  </div>
  <!-- @include ./customer-product-details/transfer-dialog.html -->
  <!-- @include ./customer-product-details/server-dialogs.html -->
  <!-- @include ./customer-product-details/send-message-dialog.html -->
  <distributionDia ref="distributionDia" :visible="distributionVis" :title="$lang.distribution" @update:visible="distributionVis = $event" @distribution-success="distributionSuccess"></distributionDia>
  <Reinstall ref="reinstallDia" :visible="reinstallVis" :title="$lang.reinstall_the_system" @update:visible="reinstallVis = $event" @reinstall-success="reinstallDcimSuc"></Reinstall>
  <Crackpass ref="crackpassDia" :visible="crackPassVis" :title="$lang.cracking_password" @update:visible="crackPassVis = $event" @crackpass-success="crackpassDcimSuc"></Crackpass>
  <!-- @include ./customer-product-details/renewal-dialog.html -->
  <div class="refundbox">
    <!-- @include ./customer-product-details/refund-dialog.html -->
    <!-- @include ./customer-product-details/push-message-dialog.html -->
    <!-- @include ./customer-product-details/cloud-rescue-dialog.html -->
  </div>
</div>
</template>

<script>
// Baseline module 538f in js/CustomerProductInnerpage~852bc656.b171e124.js:1:11405
export default function (module, exports, requireModule) {
  "use strict";

  requireModule.d(exports, "a", function () {
    return s;
  }), requireModule.d(exports, "b", function () {
    return l;
  });
  var s = __adminRender0,
    l = __adminStaticRenderFns0;
}
</script>

<style scoped data-scope="data-v-fb095eb0">
.creakInputRandom {
  position: absolute;
  top: 50%;
  right: 30px;
  -webkit-transform: translateY(-50%);
  transform: translateY(-50%);
  width: 18px;
  cursor: pointer;
}
.inner {
  padding-top: 8px;
  -webkit-box-sizing: border-box;
  box-sizing: border-box;
  overflow-y: auto;
  overflow-x: hidden;
  height: calc(100vh - 220px) !important;
  padding-bottom: 50px;
}
.wrapper__from.h40 {
  padding-top: 40px;
}
.wrapper__from.h40:after {
  height: 40px;
}
.product_btnGroup {
  position: absolute;
  right: 10px;
  top: 7px;
  z-index: 11;
}
.product_btnGroup button {
  height: 26px;
  padding: 0 17px;
  border: 1px solid #2f54ea;
  color: #2f54ea;
}
.popover_table_th1 {
  width: 200px;
  border-bottom: 1px solid #ebeef5;
  padding: 8px 0;
}
.dcim_a {
  color: #409eff !important;
}
.pro {
  display: inline-block;
}
.mypopper {
  height: 400px;
}
.reinstall {
  height: 60px;
  color: #3699ff;
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
  -webkit-box-pack: start;
  -ms-flex-pack: start;
  justify-content: flex-start;
}
.Active,.Active::v-deep .el-input__inner {
  color: #3fbf70 !important;
}
.Cancelled,.Cancelled::v-deep .el-input__inner {
  color: #959799 !important;
}
.Deleted,.Deleted::v-deep .el-input__inner {
  color: #2d2d2d !important;
}
.Fraud,.Fraud::v-deep .el-input__inner {
  color: red !important;
}
.Pending,.Pending::v-deep .el-input__inner {
  color: #fca426 !important;
}
.Suspended,.Suspended::v-deep .el-input__inner {
  color: #e31519 !important;
}
.inner::v-deep .el-form-item__content {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
}
.configbox::v-deep .el-form-item__label {
  color: #aaa;
}
@media screen and (max-width:768px) {
  .inner .finance::v-deep .el-form-item__content {
    -webkit-box-align: start;
    -ms-flex-align: start;
    align-items: flex-start;
    -webkit-box-orient: vertical;
    -webkit-box-direction: normal;
    -ms-flex-direction: column;
    flex-direction: column;
  }
  .reinstall {
    -webkit-box-pack: end !important;
    -ms-flex-pack: end !important;
    justify-content: flex-end !important;
  }
  .from_adaptation .wrapper__from.h40 {
    padding-top: 70px !important;
  }
  .from_adaptation .wrapper__from.h40 .product_btnGroup {
    top: 25px;
  }
  .from_adaptation .wrapper__from.h40 .product_btnGroup .el-button {
    padding: 0 10px !important;
  }
  .from_adaptation .wrapper__from.h40 .product_btnGroup .el-button+.el-button {
    margin-left: 5px !important;
  }
  .from_adaptation .wrapper__from.h40:after {
    height: 60px;
    -webkit-box-align: start;
    -ms-flex-align: start;
    align-items: flex-start;
    padding-top: 5px;
  }
}
.force_off_tips {
  border: 1px solid #fde3e3;
  border-radius: 4px;
  background: #fff1f1;
  color: #f66e6e;
  padding: 20px;
  margin-top: 15px;
}
.force_off_item label {
  display: inline-block;
  width: 80px;
  padding-right: 12px;
}
.refundbox::v-deep .el-form-item__content {
  min-height: 40px;
}
::v-deep .el-alert__content {
  padding-right: 30px;
}
</style>
