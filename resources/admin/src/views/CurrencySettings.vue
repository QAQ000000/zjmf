<template>
<div class="currency">
  <h5 class="mt-0">{{ $lang.currency_tips_text }}</h5>
  <el-button size="small" icon="el-icon-bottom" type="primary" plain="" :loading="rateLoading" @click="updateRate">{{ $lang.exchange_rate_update }}&#32;</el-button>
  <el-button size="small" icon="el-icon-bottom" type="success" plain="" :loading="priceLoading" @click="updataPrice">{{ $lang.price_update }}&#32;</el-button>
  <el-table class="mt-10" style="width: 100%" :data="tableData.filter(function (t) {   return !search || t.name.toLowerCase().includes(search.toLowerCase()); })" border="">
    <div slot="empty">
      <span v-if="!tableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
      <span v-if="!(tableData.length || tableLoading)">{{ $lang.no_data }}</span>
    </div>
    <el-table-column label="ID" prop="id" width="80" align="center"></el-table-column>
    <el-table-column :label="$lang.currency_code" prop="code" width="120" align="center"></el-table-column>
    <el-table-column :label="$lang.prefix_for_example" prop="prefix" width="150" align="center"></el-table-column>
    <el-table-column :label="$lang.suffix" prop="suffix" width="80" align="center"></el-table-column>
    <el-table-column :label="$lang.format" prop="format"></el-table-column>
    <el-table-column :label="$lang.exchange_rate" prop="rate"></el-table-column>
    <el-table-column :label="$lang.operation" width="325">
      <template slot-scope="t">
        <el-button class="span-success" size="small" type="text" icon="el-icon-edit" :disabled="1 === t.row.default" @click="setDefault(t.row)">{{ $lang.set_default_currency }}</el-button>
        <el-button class="span-primary" size="small" type="text" icon="el-icon-edit" @click="editCurrency(t.row)">&#32;{{ $lang.edit }}&#32;</el-button>
        <el-button class="span-danger" size="small" type="text" icon="el-icon-delete" :disabled="1 === t.row.default" @click="handleDelete(t.row)">{{ $lang.delete }}</el-button>
      </template>
    </el-table-column>
  </el-table>
  <el-dialog v-on="$listeners" v-bind="$attrs" :title="editFlag ? $lang.edit_currency : $lang.add_currency" :visible="dialogVisible" @open="onOpen" @close="onClose" @update:visible="dialogVisible = $event">
    <el-row>
      <el-form ref="elForm" :model="formData" :rules="rules" label-width="80px">
        <el-col :span="22">
          <el-row>
            <el-col :span="24">
              <el-form-item :label="$lang.currency_code" prop="code">
                <el-input :style='{   width: "100%" }' size="small" :placeholder="$lang.currency_code_pla" clearable="" v-model="formData.code"></el-input>
              </el-form-item>
            </el-col>
            <el-col :span="24">
              <el-form-item :label="$lang.prefix" prop="prefix">
                <el-input :style='{   width: "100%" }' size="small" :placeholder="$lang.prefix_pla" clearable="" v-model="formData.prefix"></el-input>
              </el-form-item>
            </el-col>
            <el-col :span="24">
              <el-form-item :label="$lang.suffix" prop="suffix">
                <el-input :style='{   width: "100%" }' size="small" :placeholder="$lang.suffix_pla" clearable="" v-model="formData.suffix"></el-input>
              </el-form-item>
            </el-col>
            <el-col :span="24">
              <el-form-item :label="$lang.exchange_rate" prop="rate">
                <el-input :style='{   width: "100%" }' size="small" :placeholder="$lang.exchange_rate_pla" clearable="" v-model="formData.rate"></el-input>
              </el-form-item>
            </el-col>
          </el-row>
        </el-col>
      </el-form>
    </el-row>
    <div slot="footer">
      <el-button size="small" @click="close">{{ $lang.cancel }}</el-button>
      <el-button size="small" type="primary" :loading="btnLoading" @click="submitDialog">{{ $lang.confirm }}</el-button>
    </div>
  </el-dialog>
</div>
</template>

<script>
// Baseline module faa5 in js/CurrencySettings~31ecd969.4a501589.js:1:965
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var r = __adminRender0,
    n = __adminStaticRenderFns0,
    unused = (a("99af"), a("a9e3")),
    l = a("a27e");
  function s(e, t) {
    return Object(l["a"])({
      url: "currency/currency_list",
      params: {
        limit: e,
        page: t
      }
    });
  }
  function o(e) {
    return Object(l["a"])({
      url: "currency/add_currency",
      method: "post",
      data: e
    });
  }
  function i(e) {
    return Object(l["a"])({
      url: "currency/delete_currency/".concat(e),
      method: "delete"
    });
  }
  function u(e) {
    return Object(l["a"])({
      url: "currency/edit_currency/".concat(e)
    });
  }
  function d(e) {
    return Object(l["a"])({
      url: "currency/edit_currency_post",
      method: "post",
      data: e
    });
  }
  function f() {
    return Object(l["a"])({
      url: "currency/update_rate",
      method: "post"
    });
  }
  function g() {
    return Object(l["a"])({
      url: "currency/update_price",
      method: "post"
    });
  }
  function m(e) {
    return Object(l["a"])({
      url: "currency/default_currency/".concat(e),
      method: "post"
    });
  }
  var p = {
      inject: ["reload"],
      metaInfo: {
        title: window.zjmf_cw_lang.currency_allocation
      },
      data: function () {
        return {
          tableLoading: !1,
          rateLoading: !1,
          priceLoading: !1,
          tableData: [],
          search: "",
          dialogVisible: !1,
          addData: {},
          editFlag: !1,
          formData: {
            code: void 0,
            prefix: void 0,
            suffix: void 0,
            format: void 0,
            rate: void 0,
            editRow: void 0
          },
          rules: {
            code: [{
              required: !0,
              message: this.$lang.currency_code_pla,
              trigger: "blur"
            }],
            prefix: [],
            suffix: [],
            format: [],
            rate: []
          },
          formatOptions: [{
            label: "1234.56",
            value: "1234.56"
          }, {
            label: "1,234.56",
            value: "1,234.56"
          }, {
            label: "1.234,56",
            value: "1.234,56"
          }, {
            label: "1,234",
            value: "1,234"
          }],
          btnLoading: !1
        };
      },
      methods: {
        editCurrency: async function (e) {
          this.editFlag = !0;
          var t = await u(e.id), a = t.data.currency;
          if (!a) return this.$message.error(this.$lang.there_an_error);
          this.formData = a;
          this.dialogVisible = !0;
        },
        handleDelete: function (e) {
          var t = this;
          t.$confirm(t.$lang.del_currency_go_on, t.$lang.hint, {
                    confirmButtonText: t.$lang.confirm,
                    cancelButtonText: t.$lang.cancel,
                    type: "warning"
                  }).then(function () {
                    i(e.id).then(function (e) {
                      200 !== e.data.status ? t.$message.error(e.data.msg) : (t.$message.success(t.$lang.stream_has_been_deleted), t.reload());
                    });
                  }).catch(function () {
                    t.reload();
                  });
        },
        getCurrencyList: async function () {
          this.tableLoading = !0;
          var e = await s(), t = e.data;
          200 !== t.status ? this.$message.error(this.$lang.request_failed) : this.tableData = t.currencies;
          this.tableLoading = !1;
        },
        setDefault: function (e) {
          var t = this;
                  t.$confirm("".concat(t.$lang.yaoba).concat(e.code).concat(t.$lang.setting_default_curreny_go_on), t.$lang.hint, {
                    confirmButtonText: t.$lang.confirm,
                    cancelButtonText: t.$lang.cancel,
                    type: "warning"
                  }).then(function () {
                    m(e.id).then(function (e) {
                      200 !== e.data.status ? t.$message.error(e.data.msg) : (t.$message.success(e.data.msg), t.reload());
                    });
                  }).catch(function () {});
        },
        onOpen: function () {},
        onClose: function () {
          this.$refs.elForm.resetFields(), this.editFlag = !1, this.formData = {};
        },
        close: function () {
          this.dialogVisible = !1, this.editFlag = !1, this.formData = {};
        },
        submitDialog: function () {
          var e = this;
          if (this.editFlag) return this.$refs.elForm.validate(async function (t) {
            if (!t) return e.$message.error(e.$lang.please_fill_the_content_correctly);
            var a = await d(e.formData);
            if (200 === a.status) {
              e.$message.success(e.$lang.update_success);
              e.getCurrencyList();
              setTimeout(function () { e.close(); }, 500);
            } else e.$message.error(a.msg);
          });
          return this.$refs.elForm.validate(async function (t) {
            if (!t) return e.$message.error(e.$lang.please_fill_the_content_correctly);
            e.addData.code = e.formData.code;
            e.addData.prefix = e.formData.prefix;
            e.addData.suffix = e.formData.suffix;
            e.addData.format = e.formData.format;
            e.addData.rate = Number(e.formData.rate);
            e.btnLoading = !0;
            var a = await o(e.formData);
            if (200 !== a.data.status) e.$message.error(a.data.msg);
            else {
              e.$message.success(e.$lang.successfully_added);
              setTimeout(function () { e.getCurrencyList(); }, 800);
            }
            e.btnLoading = !1;
            e.close();
          });
        },
        updateRate: async function () {
          this.rateLoading = !0;
          var e = await f();
          if (200 !== e.data.status) this.$message.error(e.data.msg);
          else {
            var a = this;
            for (var t = 0; t < e.data.data.length; t++) {
              var r = e.data.data[t];
              setTimeout(function (message) { return function () { a.$message.success(message.msg); }; }(r), 800);
            }
            this.reload();
          }
          this.rateLoading = !1;
        },
        updataPrice: async function () {
          this.priceLoading = !0;
          var e = await g();
          200 !== e.data.status ? this.$message.error(e.data.msg) : (this.$message.success(e.data.msg), this.reload());
          this.priceLoading = !1;
        }
      },
      created: function () {
        this.getCurrencyList();
      }
    },
    b = p,
    h = a("2877"),
    _ = Object(h["a"])(b, r, n, !1, null, null, null);
  t["default"] = _.exports;
}
</script>
