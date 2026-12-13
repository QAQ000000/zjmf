<template>
<div class="box custom-tabs p-20">
  <el-tabs @tab-click="tabClick" v-model="tabActiveName">
    <el-tab-pane :label="$lang.rate_setting" name="rate">
      <el-form ref="invoiceForm" :model="invoiceFormData" label-position="top">
        <el-form-item :label="$lang.invoice_management" prop="custom_invoice_id_start">
          <el-switch active-value="1" inactive-value="0" :active-text="$lang.invoice_management_active" @change="managerChange" v-model="invoiceFormData.voucher_manager"></el-switch>
        </el-form-item>
        <el-form-item v-if='"1" === invoiceFormData.voucher_manager' :label="$lang.invoice_rate" prop="rate" :rules='{   required: true,   message: $lang.invoice_rate_error_tips,   trigger: "blur" }'>
          <span slot="label">&#32;{{ $lang.invoice_rate }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.invoice_rate_tips }}</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
          <el-input style="width: 260px" size="small" :placeholder="$lang.invoice_rate_error_tips" v-model="invoiceFormData.rate"></el-input>
        </el-form-item>
      </el-form>
      <el-button class="mt-40" size="small" type="primary" :loading="btnLoading" @click="setRateSubmit">{{ $lang.save }}</el-button>
    </el-tab-pane>
    <el-tab-pane :label="$lang.express_management" name="express">
      <div class="fz-12 color-999 mb-10">{{ $lang.express_management_tips }}</div>
      <el-button size="small" type="primary" icon="el-icon-plus" @click="dialogFormVisible = true">{{ $lang.express_add }}</el-button>
      <el-table class="mt-10 mb-20" :data="tableData" border="" stripe="" @sort-change="sortChange">
        <div slot="empty">
          <span v-if="!tableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
          <span v-if="!(tableData.length || tableLoading)">{{ $lang.no_data }}</span>
        </div>
        <el-table-column prop="id" label="ID" sortable="" align="center"></el-table-column>
        <el-table-column prop="name" :label="$lang.express_name" sortable="" align="center"></el-table-column>
        <el-table-column prop="price" :label="$lang.express_price" sortable="" align="center"></el-table-column>
        <el-table-column :label="$lang.operation" align="center">
          <template slot-scope="{ row: n }">
            <el-button class="span-primary" size="small" type="text" @click="editHandleClick(n)">{{ $lang.modification }}</el-button>
            <el-button class="span-danger" size="small" type="text" @click="deleteHandleClick(n)">{{ $lang.delete }}</el-button>
          </template>
        </el-table-column>
      </el-table>
      <el-pagination class="mt-10" :current-page="search.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="search.limit" layout="total, sizes, prev, pager, next, jumper" :total="total" @size-change="handleSizeChange" @current-change="getData" @update:currentPage='$set(search, "page", $event)' @update:current-page='$set(search, "page", $event)' @update:pageSize='$set(search, "limit", $event)' @update:page-size='$set(search, "limit", $event)'></el-pagination>
    </el-tab-pane>
  </el-tabs>
  <el-dialog :title="formData.id ? $lang.express_edit : $lang.express_add" :visible="dialogFormVisible" width="500px" @update:visible="dialogFormVisible = $event" @open="dialogOpen" @close="dialogClose">
    <el-form ref="elForm" :model="formData" :rules="rules" label-width="80px">
      <el-form-item :label="$lang.express_name" prop="name">
        <el-input :style='{   width: "80%" }' size="small" :placeholder="$lang.express_name_pla" clearable="" v-model="formData.name"></el-input>
      </el-form-item>
      <el-form-item :label="$lang.express_price" prop="price">
        <el-input-number :style='{   width: "80%" }' size="small" :controls="false" :min="0" v-model="formData.price"></el-input-number>
      </el-form-item>
    </el-form>
    <div class="dialog-footer" slot="footer">
      <el-button size="small" @click="dialogFormVisible = false">{{ $lang.cancel }}</el-button>
      <el-button size="small" type="primary" :loading="btnLoading" @click="submitForm">{{ $lang.confirm }}</el-button>
    </div>
  </el-dialog>
</div>
</template>

<script>
// Baseline module f0e8 in js/InvoiceSetting~31ecd969.aea1c35e.js:1:4426
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var n = __adminRender0,
    r = __adminStaticRenderFns0;
  a("caad"), a("b0c0"), a("a9e3"), a("ac1f"), a("2532"), a("841c");
  var s = a("06c70"),
    o = a("7ded"),
    c = a("51bf"),
    u = {
      metaInfo: function () {
        return {
          title: window.zjmf_cw_lang.invoice_management
        };
      },
      data: function () {
        return {
          tabActiveName: "rate",
          invoiceFormData: {
            voucher_manager: "0",
            rate: ""
          },
          btnLoading: !1,
          tableLoading: !1,
          search: {
            page: 1,
            limit: Number(localStorage.getItem("limit")) || 50,
            order: "id",
            sort: "desc"
          },
          tableData: [],
          total: 0,
          dialogFormVisible: !1,
          formData: {
            id: void 0,
            name: "",
            price: 10
          },
          rules: {
            name: [{
              required: !0,
              message: this.$lang.express_name_pla,
              trigger: "blur"
            }],
            price: [{
              required: !0,
              message: this.$lang.please_enter_price,
              trigger: "blur"
            }]
          },
          professionalFunc: ["seniorConfig", "marketingPush", "InvoiceContract", "Oauth"],
          license_type: 1
        };
      },
      async created() {
        await this.getRate();
        await this.getCommon();
        const { data } = await Object(c["c"])();
        this.license_type = data.data.license_type;
        if (data.data.license_type == 0) this.invoiceFormData.voucher_manager = 0;
      },
      mounted: function () {},
      methods: {
        async getRate() {
          const { data } = await Object(s["e"])();
          if (data.status !== 200) {
            this.$message.error(data.msg);
          } else {
            this.invoiceFormData = data.data;
          }
        },
        setRateSubmit: function () {
          if (!this.professionalFunc.includes("InvoiceContract")) {
            this.$message.warning(this.$lang.free_version_this_feature_is_not_available);
            return;
          }
          this.$refs.invoiceForm.validate(async (valid) => {
            if (!valid) return false;
            this.btnLoading = true;
            const { data } = await Object(s["f"])(this.invoiceFormData);
            this.btnLoading = false;
            if (data.status !== 200) {
              this.$message.error(data.msg);
            } else {
              this.$message.success(data.msg);
              this.getRate();
            }
          });
        },
        async getData() {
          this.tableLoading = true;
          const { data } = await Object(s["b"])(this.search);
          if (data.status !== 200) {
            this.$message.error(data.msg);
          } else {
            this.tableData = data.data.express;
            this.total = data.data.total;
          }
          this.tableLoading = false;
        },
        handleSizeChange: function (e) {
          this.search.page = 1, this.getData();
        },
        sortChange: function (e, t, a) {
          this.search.order = e.prop, "ascending" === e.order ? this.search.sort = "asc" : this.search.sort = "desc", this.getData();
        },
        tabClick: function (e) {
          "rate" === e.name && this.getRate(), "express" === e.name && this.getData();
        },
        editHandleClick: function (e) {
          this.professionalFunc.includes("InvoiceContract") ? (this.formData.id = e.id, this.dialogFormVisible = !0) : this.$message.warning(this.$lang.free_version_this_feature_is_not_available);
        },
        deleteHandleClick(row) {
          if (!this.professionalFunc.includes("InvoiceContract")) {
            this.$message.warning(this.$lang.free_version_this_feature_is_not_available);
            return;
          }
          this.$confirm(this.$lang.sure_del, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(async () => {
            const { data } = await Object(s["a"])({ id: row.id });
            if (data.status !== 200) {
              this.$message.error(data.msg);
            } else {
              this.$message.success(data.msg);
              this.getData();
            }
          }).catch(function () {});
        },
        async dialogOpen() {
          const { data } = await Object(s["c"])({ id: this.formData.id });
          if (data.status !== 200) {
            this.$message.error(data.msg);
          } else {
            this.formData.name = data.data.express.name;
            this.formData.price = data.data.express.price;
          }
        },
        dialogClose: function () {
          this.$refs.elForm.resetFields(), this.formData.id = void 0, this.formData.name = "", this.formData.price = void 0;
        },
        submitForm: function () {
          if (!this.professionalFunc.includes("InvoiceContract")) {
            this.$message.warning(this.$lang.free_version_this_feature_is_not_available);
            return;
          }
          this.$refs.elForm.validate(async (valid) => {
            if (!valid) return false;
            this.btnLoading = true;
            const { data } = await Object(s["d"])(this.formData);
            this.btnLoading = false;
            if (data.status !== 200) {
              this.$message.error(data.msg);
            } else {
              this.$message.success(data.msg);
              this.dialogFormVisible = false;
              this.getData();
            }
          });
        },
        async getCommon() {
          const { data } = await Object(o["b"])();
          if (data.status !== 200) this.$message.error(data.msg);
        },
        managerChange: function () {
          1 == this.invoiceFormData.voucher_manager && 0 == this.license_type && (this.$message.warning(this.$lang.free_version_this_feature_is_not_available), this.invoiceFormData.voucher_manager = 0);
        }
      },
      computed: {},
      watch: {}
    },
    l = u,
    m = (a("f024"), a("2877")),
    d = Object(m["a"])(l, n, r, !1, null, "d79147d4", null);
  t["default"] = d.exports;
}
</script>

<style scoped data-scope="data-v-d79147d4">
.box::v-deep .el-form--label-top .el-form-item__label {
  height: 30px;
}
.box::v-deep .el-form--label-top .el-form-item {
  margin-bottom: 20px !important;
}
.box::v-deep .el-tabs__active-bar,.box::v-deep .el-tabs__item {
  width: 200px;
}
</style>
