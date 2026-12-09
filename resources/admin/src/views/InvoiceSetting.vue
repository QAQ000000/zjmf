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
    r = __adminStaticRenderFns0,
    i = (a("caad"), a("b0c0"), a("a9e3"), a("ac1f"), a("2532"), a("841c"), a("96cf"), a("1da1")),
    s = a("06c70"),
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
      created: function () {
        var e = this;
        return Object(i["a"])(regeneratorRuntime.mark(function t() {
          var a, n;
          return regeneratorRuntime.wrap(function (t) {
            while (1) switch (t.prev = t.next) {
              case 0:
                return t.next = 2, e.getRate();
              case 2:
                return t.next = 4, e.getCommon();
              case 4:
                return t.next = 6, Object(c["c"])();
              case 6:
                a = t.sent, n = a.data, e.license_type = n.data.license_type, 0 == n.data.license_type && (e.invoiceFormData.voucher_manager = 0);
              case 10:
              case "end":
                return t.stop();
            }
          }, t);
        }))();
      },
      mounted: function () {},
      methods: {
        getRate: function () {
          var e = this;
          return Object(i["a"])(regeneratorRuntime.mark(function t() {
            var a, n;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(s["e"])();
                case 2:
                  a = t.sent, n = a.data, 200 !== n.status ? e.$message.error(n.msg) : e.invoiceFormData = n.data;
                case 5:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        setRateSubmit: function () {
          var e = this;
          this.professionalFunc.includes("InvoiceContract") ? this.$refs.invoiceForm.validate(function () {
            var t = Object(i["a"])(regeneratorRuntime.mark(function t(a) {
              var n, r;
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (a) {
                      t.next = 2;
                      break;
                    }
                    return t.abrupt("return", !1);
                  case 2:
                    return e.btnLoading = !0, t.next = 5, Object(s["f"])(e.invoiceFormData);
                  case 5:
                    n = t.sent, r = n.data, e.btnLoading = !1, 200 !== r.status ? e.$message.error(r.msg) : (e.$message.success(r.msg), e.getRate());
                  case 9:
                  case "end":
                    return t.stop();
                }
              }, t);
            }));
            return function (e) {
              return t.apply(this, arguments);
            };
          }()) : this.$message.warning(this.$lang.free_version_this_feature_is_not_available);
        },
        getData: function () {
          var e = this;
          return Object(i["a"])(regeneratorRuntime.mark(function t() {
            var a, n;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.tableLoading = !0, t.next = 3, Object(s["b"])(e.search);
                case 3:
                  a = t.sent, n = a.data, 200 !== n.status ? e.$message.error(n.msg) : (e.tableData = n.data.express, e.total = n.data.total), e.tableLoading = !1;
                case 7:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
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
        deleteHandleClick: function (e) {
          var t = this;
          this.professionalFunc.includes("InvoiceContract") ? this.$confirm(this.$lang.sure_del, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(Object(i["a"])(regeneratorRuntime.mark(function a() {
            var n, r;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return a.next = 2, Object(s["a"])({
                    id: e.id
                  });
                case 2:
                  n = a.sent, r = n.data, 200 !== r.status ? t.$message.error(r.msg) : (t.$message.success(r.msg), t.getData());
                case 5:
                case "end":
                  return a.stop();
              }
            }, a);
          }))).catch(function () {}) : this.$message.warning(this.$lang.free_version_this_feature_is_not_available);
        },
        dialogOpen: function () {
          var e = this;
          return Object(i["a"])(regeneratorRuntime.mark(function t() {
            var a, n;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(s["c"])({
                    id: e.formData.id
                  });
                case 2:
                  a = t.sent, n = a.data, 200 !== n.status ? e.$message.error(n.msg) : (e.formData.name = n.data.express.name, e.formData.price = n.data.express.price);
                case 5:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        dialogClose: function () {
          this.$refs.elForm.resetFields(), this.formData.id = void 0, this.formData.name = "", this.formData.price = void 0;
        },
        submitForm: function () {
          var e = this;
          this.professionalFunc.includes("InvoiceContract") ? this.$refs.elForm.validate(function () {
            var t = Object(i["a"])(regeneratorRuntime.mark(function t(a) {
              var n, r;
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (a) {
                      t.next = 2;
                      break;
                    }
                    return t.abrupt("return", !1);
                  case 2:
                    return e.btnLoading = !0, t.next = 5, Object(s["d"])(e.formData);
                  case 5:
                    n = t.sent, r = n.data, e.btnLoading = !1, 200 !== r.status ? e.$message.error(r.msg) : (e.$message.success(r.msg), e.dialogFormVisible = !1, e.getData());
                  case 9:
                  case "end":
                    return t.stop();
                }
              }, t);
            }));
            return function (e) {
              return t.apply(this, arguments);
            };
          }()) : this.$message.warning(this.$lang.free_version_this_feature_is_not_available);
        },
        getCommon: function () {
          var e = this;
          return Object(i["a"])(regeneratorRuntime.mark(function t() {
            var a, n;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(o["b"])();
                case 2:
                  a = t.sent, n = a.data, 200 !== n.status ? e.$message.error(n.msg) : void 0;
                case 5:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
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
