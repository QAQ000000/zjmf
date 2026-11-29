<template>
<div class="box custom-tabs p-20">
  <el-tabs v-model="search.status">
    <el-tab-pane :label="$lang.all" name=""></el-tab-pane>
    <el-tab-pane :label="$lang.to_audit" name="Pending"></el-tab-pane>
    <el-tab-pane :label="$lang.rejected" name="Reject"></el-tab-pane>
    <el-tab-pane :label="$lang.issued" name="Send"></el-tab-pane>
    <el-tab-pane :label="$lang.to_be_paid" name="Unpaid"></el-tab-pane>
  </el-tabs>
  <el-table class="mt-10" :data="tableData" border="" stripe="" @sort-change="sortChange">
    <div slot="empty">
      <span v-if="!tableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
      <span v-if="!(tableData.length || tableLoading)">{{ $lang.no_data }}</span>
    </div>
    <el-table-column prop="id" :label="$lang.invoice_id" sortable="" align="center" width="90"></el-table-column>
    <el-table-column prop="username" :label="$lang.user_name" align="center" width="100"></el-table-column>
    <el-table-column prop="title" :label="$lang.invoice_title" align="center"></el-table-column>
    <el-table-column prop="issue_type_zh" :label="$lang.issue_type" align="center" width="110"></el-table-column>
    <el-table-column prop="amount" :label="$lang.invoice_amount" sortable="" align="center"></el-table-column>
    <el-table-column prop="name" :label="$lang.mailing_addr" align="center">
      <template slot-scope="{ row: a }">{{ a.province + a.city + a.region + a.detail }}</template>
    </el-table-column>
    <el-table-column prop="create_time" :label="$lang.apply_time" sortable="" align="center" width="140">
      <template slot-scope="{ row: a }">{{ $moment(1e3 * a.create_time).format("YYYY-MM-DD HH:mm") }}</template>
    </el-table-column>
    <el-table-column prop="check_time" :label="$lang.audit_time" sortable="" align="center" width="140">
      <template slot-scope="{ row: a }">{{ a.check_time ? $moment(1e3 * a.check_time).format("YYYY-MM-DD HH:mm") : "-" }}</template>
    </el-table-column>
    <el-table-column prop="status_zh" :label="$lang.state" sortable="" align="center" width="90"></el-table-column>
    <el-table-column :label="$lang.operation" align="center" width="100">
      <template slot-scope="{ row: i }">
        <el-button class="span-primary" size="small" type="text" @click="getInvoiceDetail(i.id)">{{ $lang.to_view }}</el-button>
        <el-button v-if='"Pending" === i.status || "Unpaid" === i.status' class="span-success" size="small" type="text" @click="optHandleClick(i)">{{ $lang.operation }}</el-button>
      </template>
    </el-table-column>
  </el-table>
  <el-pagination class="mt-10" :current-page="search.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="search.limit" layout="total, sizes, prev, pager, next, jumper" :total="total" @size-change="handleSizeChange" @current-change="getData" @update:currentPage='$set(search, "page", $event)' @update:current-page='$set(search, "page", $event)' @update:pageSize='$set(search, "limit", $event)' @update:page-size='$set(search, "limit", $event)'></el-pagination>
  <el-dialog :title="$lang.invoice_audit" :visible="checkDialogVis" width="500px" @update:visible="checkDialogVis = $event" @close="checkDialogClose">
    <el-form ref="elForm" :model="formData" :rules="rules" label-width="80px">
      <el-form-item :label="$lang.state" prop="status">
        <el-select :style='{   width: "100%" }' size="small" v-model="formData.status">
          <el-option :label="$lang.reject" value="Reject"></el-option>
          <el-option :label="$lang.pass" value="Send"></el-option>
        </el-select>
      </el-form-item>
      <el-form-item :label="$lang.comments" prop="notes">
        <el-input :style='{   width: "100%" }' size="small" type="textarea" :placeholder="$lang.comments_pla" clearable="" v-model="formData.notes"></el-input>
      </el-form-item>
    </el-form>
    <div class="dialog-footer" slot="footer">
      <el-button size="small" @click="checkDialogVis = false">{{ $lang.cancel }}</el-button>
      <el-button size="small" type="primary" :loading="btnLoading" @click="submitForm">{{ $lang.confirm }}</el-button>
    </div>
  </el-dialog>
  <el-dialog :visible="invoiceDetailDialog" :title="$lang.invoice_detail" width="700px" @update:visible="invoiceDetailDialog = $event">
    <div class="custom_body">
      <div class="mb-10">
        <label class="color-999">{{ $lang.issue_type }}：</label>
        <span class="ml-10">{{ invoiceDetail.voucher.issue_type_zh }}</span>
      </div>
      <div v-if='"company" == invoiceDetail.voucher.issue_type' class="mb-10 clearfix">
        <div class="fl" style="width: calc(50% - 20px)">
          <label class="color-999">{{ $lang.invoice_type }}：</label>
          <span class="ml-10">{{ invoiceDetail.voucher.voucher_type_zh }}</span>
        </div>
      </div>
      <div class="mb-10 clearfix">
        <div class="fl" style="width: calc(50% - 20px)">
          <label class="color-999">{{ $lang.invoice_title_info }}：</label>
          <span class="ml-10">{{ invoiceDetail.voucher.title }}</span>
        </div>
        <div v-if='"company" == invoiceDetail.voucher.issue_type' class="fl ml-20" style="width: calc(50% - 20px)">
          <label class="color-999">{{ $lang.tax_registration_no }}：</label>
          <span class="ml-10">{{ invoiceDetail.voucher.tax_id }}</span>
        </div>
      </div>
      <div v-if='"company" == invoiceDetail.voucher.issue_type' class="mb-10 clearfix">
        <div class="fl" style="width: calc(50% - 20px)">
          <label class="color-999">{{ $lang.deposit_bank_name }}：</label>
          <span class="ml-10">{{ invoiceDetail.voucher.bank }}</span>
        </div>
        <div class="fl ml-20" style="width: calc(50% - 20px)">
          <label class="color-999">{{ $lang.deposit_bank_no }}：</label>
          <span class="ml-10">{{ invoiceDetail.voucher.account }}</span>
        </div>
      </div>
      <div v-if='"company" == invoiceDetail.voucher.issue_type' class="mb-10 clearfix">
        <div class="fl" style="width: calc(50% - 20px)">
          <label class="color-999">{{ $lang.company_addr }}：</label>
          <span class="ml-10">{{ invoiceDetail.voucher.address }}</span>
        </div>
        <div class="fl ml-20" style="width: calc(50% - 20px)">
          <label class="color-999">{{ $lang.contact_number }}：</label>
          <span class="ml-10">{{ invoiceDetail.voucher.phone }}</span>
        </div>
      </div>
      <div class="mb-10 mt-20 clearfix">
        <div class="fl" style="width: calc(50% - 20px)">
          <label class="color-999">{{ $lang.express_info }}：</label>
          <span class="ml-10">{{ invoiceDetail.voucher.name }}</span>
        </div>
        <div class="fl ml-20" style="width: calc(50% - 20px)">
          <label class="color-999">{{ $lang.mailing_addr }}：</label>
          <span class="ml-10">{{ invoiceDetail.voucher.province }}{{ invoiceDetail.voucher.city }}{{ invoiceDetail.voucher.region }}{{ invoiceDetail.voucher.detail }}</span>
        </div>
      </div>
      <div class="mb-20">
        <label class="color-999">{{ $lang.order_no }}：</label>
        <router-link class="ml-10" :to='{   path: "/bill-detail",   query: {     id: invoiceDetail.invoice_id,     uid: invoiceDetail.uid   } }' target="_blank">
          <el-link>{{ invoiceDetail.invoice_id ? "#" + invoiceDetail.invoice_id : "" }}</el-link>
        </router-link>
      </div>
      <el-table :data="invoiceDetail.invoices" height="300" border="" header-row-class-name="innerTableHeader" row-class-name="innerTableRowClass" cell-class-name="innerTableCellClass" @sort-change="sortChange">
        <div slot="empty">
          <span v-if="!invoiceDetail.invoices.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
          <span v-if="!(invoiceDetail.invoices.length || tableLoading)">{{ $lang.no_data }}</span>
        </div>
        <el-table-column prop="description" :label="$lang.product_name">
          <template slot-scope="{ row: i }">
            <pre v-for="(e, i) in i.items" :key='i + "subitem"' class="color-999">{{ e.description }}</pre>
          </template>
        </el-table-column>
        <el-table-column prop="subtotal" :label="$lang.sum" align="center" width="100">
          <template slot-scope="{ row: a }">¥{{ parseFloat(a.subtotal).toFixed(2) }}</template>
        </el-table-column>
        <el-table-column prop="taxed" :label="$lang.tax_rate" align="center" width="80"></el-table-column>
        <el-table-column prop="taxed_amount" :label="$lang.tax_amount" align="center" width="100">
          <template slot-scope="{ row: a }">¥{{ parseFloat(a.taxed_amount).toFixed(2) }}</template>
        </el-table-column>
      </el-table>
      <div class="flex-between mt-20">
        <div>{{ $lang.tax_deduction_for_invice }}：¥{{ parseFloat(invoiceDetail.voucher_amount).toFixed(2) }} + {{ $lang.express_fee_for_invoice_mailing }}¥{{ invoiceDetail.voucher.price }}</div>
        <div>
          <el-button size="small" @click="invoiceDetailDialog = false">{{ $lang.shut_down }}</el-button>
          <el-button v-if='"Pending" === invoiceDetail.voucher.status' type="primary" size="small" @click="checkHandleClick">{{ $lang.audit }}</el-button>
        </div>
      </div>
    </div>
  </el-dialog>
</div>
</template>

<script>
// Baseline module dde9 in js/InvoiceAudit~31ecd969.7416113a.js:1:1682
export default function (t, e, a) {
  "use strict";

  a.r(e);
  var i = __adminRender0,
    s = __adminStaticRenderFns0,
    l = (a("a9e3"), a("ac1f"), a("841c"), a("96cf"), a("1da1")),
    n = a("06c70"),
    r = {
      metaInfo: function () {
        return {
          title: window.zjmf_cw_lang.invoice_list
        };
      },
      data: function () {
        return {
          tableLoading: !1,
          search: {
            page: 1,
            limit: Number(localStorage.getItem("limit")) || 50,
            order: "id",
            sort: "desc",
            status: ""
          },
          tableData: [],
          total: 0,
          btnLoading: !1,
          checkDialogVis: !1,
          formData: {
            id: void 0,
            status: void 0,
            notes: ""
          },
          rules: {
            status: [{
              required: !0,
              message: this.$lang.select_state,
              trigger: "change"
            }],
            notes: [{
              required: !1,
              message: this.$lang.enter_remarks,
              trigger: "blur"
            }]
          },
          invoiceDetailDialog: !1,
          invoiceDetail: {
            voucher: {},
            invoices: []
          }
        };
      },
      created: function () {
        this.getData();
      },
      mounted: function () {},
      methods: {
        getData: function () {
          var t = this;
          return Object(l["a"])(regeneratorRuntime.mark(function e() {
            var a, i;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return t.tableData = [], t.tableLoading = !0, e.next = 4, Object(n["h"])(t.search);
                case 4:
                  a = e.sent, i = a.data, 200 !== i.status ? t.$message.error(i.msg) : (t.tableData = i.data.voucher, t.total = i.data.total), t.tableLoading = !1;
                case 8:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        handleSizeChange: function (t) {
          this.search.page = 1, this.getData();
        },
        sortChange: function (t, e, a) {
          this.search.order = t.prop, "ascending" === t.order ? this.search.sort = "asc" : this.search.sort = "desc", this.getData();
        },
        optHandleClick: function (t) {
          this.checkDialogVis = !0, this.formData.id = t.id;
        },
        submitForm: function () {
          var t = this;
          this.$refs.elForm.validate(function () {
            var e = Object(l["a"])(regeneratorRuntime.mark(function e(a) {
              var i, s;
              return regeneratorRuntime.wrap(function (e) {
                while (1) switch (e.prev = e.next) {
                  case 0:
                    if (a) {
                      e.next = 2;
                      break;
                    }
                    return e.abrupt("return", !1);
                  case 2:
                    return t.btnLoading = !0, e.next = 5, Object(n["i"])(t.formData);
                  case 5:
                    i = e.sent, s = i.data, t.btnLoading = !1, 200 !== s.status ? t.$message.error(s.msg) : (t.$message.success(s.msg), t.getData(), t.checkDialogVis = !1);
                  case 9:
                  case "end":
                    return e.stop();
                }
              }, e);
            }));
            return function (t) {
              return e.apply(this, arguments);
            };
          }());
        },
        checkDialogClose: function () {
          this.$refs.elForm.resetFields();
        },
        getInvoiceDetail: function (t) {
          var e = this;
          return Object(l["a"])(regeneratorRuntime.mark(function a() {
            var i, s;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return e.formData.id = t, e.invoiceDetailDialog = !0, e.tableLoading = !0, a.next = 5, Object(n["g"])({
                    id: t
                  });
                case 5:
                  i = a.sent, s = i.data, e.tableLoading = !1, 200 !== s.status ? e.$message.error(s.msg) : e.invoiceDetail = s.data;
                case 9:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        checkHandleClick: function () {
          this.invoiceDetailDialog = !1, this.checkDialogVis = !0;
        }
      },
      computed: {},
      watch: {
        "search.status": {
          handler: function (t) {
            this.getData();
          },
          deep: !0
        }
      }
    },
    o = r,
    c = a("2877"),
    u = Object(c["a"])(o, i, s, !1, null, "0c1600fe", null);
  e["default"] = u.exports;
}
</script>
