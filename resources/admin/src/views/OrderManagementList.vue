<template>
<div class="custom-tabs">
  <el-tabs v-model="activeName">
    <el-tab-pane label="订单" name="first">
      <OrderDetail v-if='"first" == activeName'></OrderDetail>
    </el-tab-pane>
    <el-tab-pane label="续费订单" name="second">
      <RenewOrder v-if='"second" == activeName'></RenewOrder>
    </el-tab-pane>
  </el-tabs>
</div>
</template>

<legacy-template index="1">
<!-- @include ./OrderManagementList/orders.html -->
</legacy-template>

<legacy-template index="2">
<!-- @include ./OrderManagementList/renewals.html -->
</legacy-template>

<script>
// @include ./OrderManagementList/orders-and-renewals.js
</script>

<style scoped data-scope="data-v-5ef01862">
.list_header {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-pack: justify;
  -ms-flex-pack: justify;
  justify-content: space-between;
}
::v-deep .el-form-item__label {
  margin-bottom: 10px;
}
@media screen and (max-width:768px) {
  .list_header {
    display: block;
  }
  .list_header div {
    margin-bottom: 5px;
  }
}
</style>

<style scoped data-scope="data-v-06b441b3">
::v-deep .el-form-item__label {
  margin-bottom: 10px;
}
</style>
