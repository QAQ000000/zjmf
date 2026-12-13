<template>
<div class="box">
  <el-row v-for="(e, r) in totalMoneyArr" :key="r" class="mb-20" :gutter="15">
    <el-col :span="6" :xs="24" :sm="12" :md="6">
      <el-card class="tac">
        <div class="count">{{ e.amount_in || "0" }}</div>
        <div>{{ $lang.total_income }}</div>
      </el-card>
    </el-col>
    <el-col :span="6" :xs="24" :sm="12" :md="6">
      <el-card class="tac mtxs-20">
        <div class="count">{{ e.fees || "0" }}</div>
        <div>{{ $lang.total_commission_charge }}</div>
      </el-card>
    </el-col>
    <el-col :span="6" :xs="24" :sm="12" :md="6">
      <el-card class="tac mtsm-20">
        <div class="count ">{{ e.amount_out || "0" }}</div>
        <div>{{ $lang.total_spend }}</div>
      </el-card>
    </el-col>
    <el-col :span="6" :xs="24" :sm="12" :md="6">
      <el-card class="tac mtsm-20">
        <div class="count">{{ e.surplus || "0" }}</div>
        <div>{{ $lang.cash_surplus }}</div>
      </el-card>
    </el-col>
  </el-row>
  <el-button class="mt-20" size="small" type="success" icon="el-icon-plus" @click="DialogVisiable = true">{{ $lang.add_transaction_record }}&#32;</el-button>
  <el-table class="mt-20" style="width: 100%" :data="tableData" border="" @sort-change="sortChange">
    <div slot="empty">
      <span v-if="!tableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.load_data }}&#32;</span>
      <span v-if="!(tableData.length || tableLoading)">{{ $lang.no_data }}</span>
    </div>
    <el-table-column prop="id" label="ID" width="70" sortable="" align="center"></el-table-column>
    <el-table-column prop="trans_id" :label="$lang.transaction_record_number"></el-table-column>
    <el-table-column prop="create_time" :label="$lang.transaction_record_date" width="135" align="center">
      <template slot-scope="{ row: a }">&#32;{{ 0 === a.pay_time ? "-" : $moment(1e3 * a.pay_time).format("YYYY-MM-DD HH:mm") }}&#32;</template>
    </el-table-column>
    <el-table-column prop="gateway" :label="$lang.payment_term" min-width="110"></el-table-column>
    <el-table-column prop="description" :label="$lang.describe"></el-table-column>
    <el-table-column prop="amount_in" :label="$lang.income" width="110"></el-table-column>
    <el-table-column prop="fees" :label="$lang.poundage" width="110"></el-table-column>
    <el-table-column prop="amount_out" :label="$lang.spend" width="110"></el-table-column>
    <el-table-column :label="$lang.operation" width="135" align="center">
      <template slot-scope="{ row: r }">
        <el-button class="span-primary" size="small" type="text" icon="el-icon-edit" @click="editHandleClick(r.id)">&#32;{{ $lang.edit }}&#32;</el-button>
        <el-button class="span-danger" size="small" type="text" icon="el-icon-delete" @click="deleteHandleClick(r.id)">{{ $lang.delete }}</el-button>
      </template>
    </el-table-column>
  </el-table>
  <el-pagination class="mt-10" :current-page="search.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="search.limit" layout="total, sizes, prev, pager, next, jumper" :total="total" @size-change="handleSizeChange" @current-change="handleCurrentChange" @update:currentPage='$set(search, "page", $event)' @update:current-page='$set(search, "page", $event)' @update:pageSize='$set(search, "limit", $event)' @update:page-size='$set(search, "limit", $event)'></el-pagination>
  <el-dialog :title="formData.id ? $lang.edit_transaction_record : $lang.add_transaction_record" :visible="DialogVisiable" @update:visible="DialogVisiable = $event" @open="getAddPageInfo" @closed="resetForm">
    <el-form ref="elForm" :model="formData" :rules="addrules" label-width="100px">
      <el-row :gutter="15">
        <el-col :span="12" :xs="24" :sm="24" :md="12">
          <el-form-item :label="$lang.payment_time" prop="pay_time">
            <el-date-picker :style='{   width: "100%" }' size="small" format="yyyy-MM-dd" value-format="timestamp" :placeholder="$lang.select_time" clearable="" v-model="formData.pay_time"></el-date-picker>
          </el-form-item>
        </el-col>
        <el-col :span="12" :xs="24" :sm="24" :md="12">
          <el-form-item :label="$lang.describe" prop="description">
            <el-input :style='{   width: "100%" }' size="small" :placeholder="$lang.enter_describe" clearable="" v-model="formData.description"></el-input>
          </el-form-item>
        </el-col>
        <el-col :span="12" :xs="24" :sm="24" :md="12">
          <el-form-item :label="$lang.payment_account_number" prop="trans_id">
            <el-input :style='{   width: "100%" }' size="small" :placeholder="$lang.enter_pay_account_number" clearable="" v-model="formData.trans_id"></el-input>
          </el-form-item>
        </el-col>
        <el-col :span="12" :xs="24" :sm="24" :md="12">
          <el-form-item :label="$lang.bill_number" prop="invoice_id">
            <el-select :style='{   width: "100%" }' size="small" :placeholder="$lang.select_bill_number" filterable="" clearable="" v-model="formData.invoice_id">
              <el-option v-for="(t, e) in invoiceOptions" :key="e" :label="t" :value="t"></el-option>
            </el-select>
          </el-form-item>
        </el-col>
        <el-col :span="12" :xs="24" :sm="24" :md="12">
          <el-form-item :label="$lang.payment_term" prop="gateway">
            <el-select :style='{   width: "100%" }' size="small" :placeholder="$lang.select_payment_term" clearable="" v-model="formData.gateway">
              <el-option v-for="(t, e) in gatewayOptions" :key="e" :label="t.title" :value="t.name" :disabled="t.disabled"></el-option>
            </el-select>
          </el-form-item>
        </el-col>
        <el-col :span="12" :xs="24" :sm="24" :md="12">
          <el-form-item :label="$lang.income" prop="amount_in">
            <el-input-number :style='{   width: "100%" }' size="small" :controls="false" :precision="2" :placeholder="$lang.enter_income" clearable="" v-model="formData.amount_in"></el-input-number>
          </el-form-item>
        </el-col>
        <el-col :span="12" :xs="24" :sm="24" :md="12">
          <el-form-item :label="$lang.spend" prop="amount_out">
            <el-input-number :style='{   width: "100%" }' size="small" :controls="false" :precision="2" :placeholder="$lang.enter_spend" clearable="" v-model="formData.amount_out"></el-input-number>
          </el-form-item>
        </el-col>
        <el-col :span="12" :xs="24" :sm="24" :md="12">
          <el-form-item :label="$lang.poundage" prop="fees">
            <el-input-number :style='{   width: "100%" }' size="small" :controls="false" :precision="2" :placeholder="$lang.enter_poundage" clearable="" v-model="formData.fees"></el-input-number>
          </el-form-item>
        </el-col>
        <el-col v-if="!formData.id" :span="12" :xs="24" :sm="24" :md="12">
          <el-form-item :label="$lang.currency_type" prop="currency">
            <el-select :style='{   width: "100%" }' size="small" :placeholder="$lang.select_currency_type" clearable="" v-model="formData.currency">
              <el-option v-for="(t, e) in currencyOptions" :key="e" :label="t.code" :value="t.code" :disabled="t.disabled"></el-option>
            </el-select>
          </el-form-item>
        </el-col>
      </el-row>
    </el-form>
    <div class="dialog-footer" slot="footer">
      <el-button size="small" @click="DialogVisiable = false">{{ $lang.cancel }}</el-button>
      <el-button size="small" type="primary" @click="submitForm">{{ $lang.confirm }}</el-button>
    </div>
  </el-dialog>
  <el-dialog :title="$lang.edit_transaction_record" :visible="editDialogVisiable" @update:visible="editDialogVisiable = $event" @open="getAddPageInfo(true)" @closed="resetForm">
    <el-form ref="elForm" :model="formData" :rules="addrules" label-width="100px">
      <el-row :gutter="15">
        <el-col :md="23" :lg="12" :xl="12">
          <el-form-item :label="$lang.payment_time" prop="pay_time">
            <el-date-picker :style='{   width: "100%" }' size="small" format="yyyy-MM-dd" value-format="timestamp" :placeholder="$lang.select_time" clearable="" v-model="formData.pay_time"></el-date-picker>
          </el-form-item>
        </el-col>
        <el-col :md="23" :lg="12" :xl="12">
          <el-form-item :label="$lang.describe" prop="description">
            <el-input :style='{   width: "100%" }' size="small" :placeholder="$lang.enter_describe" clearable="" v-model="formData.description"></el-input>
          </el-form-item>
        </el-col>
        <el-col :md="23" :lg="12" :xl="12">
          <el-form-item :label="$lang.payment_account_number" prop="trans_id">
            <el-input :style='{   width: "100%" }' size="small" :placeholder="$lang.enter_pay_account_number" clearable="" v-model="formData.trans_id"></el-input>
          </el-form-item>
        </el-col>
        <el-col :md="23" :lg="12" :xl="12">
          <el-form-item :label="$lang.bill_number" prop="invoice_id">
            <el-select :style='{   width: "100%" }' size="small" :placeholder="$lang.select_bill_number" filterable="" clearable="" v-model="formData.invoice_id">
              <el-option v-for="(t, e) in invoiceOptions" :key="e" :label="t" :value="t"></el-option>
            </el-select>
          </el-form-item>
        </el-col>
        <el-col :md="23" :lg="12" :xl="12">
          <el-form-item :label="$lang.payment_term" prop="gateway">
            <el-select :style='{   width: "100%" }' size="small" :placeholder="$lang.select_payment_term" clearable="" v-model="formData.gateway">
              <el-option v-for="(t, e) in gatewayOptions" :key="e" :label="t.title" :value="t.name" :disabled="t.disabled"></el-option>
            </el-select>
          </el-form-item>
        </el-col>
        <el-col :md="23" :lg="12" :xl="12">
          <el-form-item :label="$lang.income" prop="amount_in">
            <el-input-number :style='{   width: "100%" }' size="small" :controls="false" :precision="2" :placeholder="$lang.enter_income" clearable="" v-model="formData.amount_in"></el-input-number>
          </el-form-item>
        </el-col>
        <el-col :md="23" :lg="12" :xl="12">
          <el-form-item :label="$lang.spend" prop="amount_out">
            <el-input-number :style='{   width: "100%" }' size="small" :controls="false" :precision="2" :placeholder="$lang.enter_spend" clearable="" v-model="formData.amount_out"></el-input-number>
          </el-form-item>
        </el-col>
        <el-col :md="23" :lg="12" :xl="12">
          <el-form-item :label="$lang.poundage" prop="fees">
            <el-input-number :style='{   width: "100%" }' size="small" :controls="false" :precision="2" :placeholder="$lang.enter_poundage" clearable="" v-model="formData.fees"></el-input-number>
          </el-form-item>
        </el-col>
      </el-row>
    </el-form>
    <div class="dialog-footer" slot="footer">
      <el-button size="small" @click="editDialogVisiable = false">{{ $lang.cancel }}</el-button>
      <el-button size="small" type="primary" @click="submitForm">{{ $lang.confirm }}</el-button>
    </div>
  </el-dialog>
</div>
</template>

<script>
// Baseline module 2e73 in js/CustomerTransactions~31ecd969.94003894.js:1:1053
export default function (t, e, a) {
  "use strict";

  a.r(e);
  var r = __adminRender0,
    n = __adminStaticRenderFns0,
    l = (a("a9e3"), a("d3b7"), a("ac1f"), a("25f0"), a("841c"), a("5530"));
  a("a4d3"), a("c975"), a("b64b");
  function s(t, e) {
    if (null == t) return {};
    var a,
      r,
      n = {},
      l = Object.keys(t);
    for (r = 0; r < l.length; r++) a = l[r], e.indexOf(a) >= 0 || (n[a] = t[a]);
    return n;
  }
  function i(t, e) {
    if (null == t) return {};
    var a,
      r,
      n = s(t, e);
    if (Object.getOwnPropertySymbols) {
      var l = Object.getOwnPropertySymbols(t);
      for (r = 0; r < l.length; r++) a = l[r], e.indexOf(a) >= 0 || Object.prototype.propertyIsEnumerable.call(t, a) && (n[a] = t[a]);
    }
    return n;
  }
  var c = a("19d6"),
    u = {
      data: function () {
        return {
          tableLoading: !1,
          id: this.$route.query.id,
          totalMoneyArr: {
            CNY: {
              amount_in: "",
              amount_out: "",
              fees: "",
              surplus: ""
            }
          },
          tableData: [],
          total: 0,
          usernameOptions: [],
          pay_statusOptions: [],
          paymentOptions: [],
          search: {
            uid: Number(this.$route.query.id),
            hid: this.$route.query.hid || undefined,
            page: 1,
            limit: Number(localStorage.getItem("limit")) || 50,
            order: "id",
            sort: "DESC",
            payment: void 0,
            status: void 0,
            create_time: void 0,
            due_time: void 0,
            paid_time: void 0,
            subtotal_small: void 0,
            subtotal_big: void 0
          },
          DialogVisiable: !1,
          formData: {
            uid: Number(this.$route.query.id),
            pay_time: null,
            description: void 0,
            trans_id: void 0,
            invoice_id: "无",
            gateway: void 0,
            amount_in: 0,
            amount_out: 0,
            fees: 0,
            currency: void 0,
            refund: !1,
            id: void 0
          },
          addrules: {
            uid: [],
            pay_time: [{
              required: !0,
              message: this.$lang.select_time,
              trigger: "change"
            }],
            description: [{
              required: !1,
              message: this.$lang.enter_describe,
              trigger: "change"
            }],
            trans_id: [],
            invoice_id: [{
              required: !1,
              message: this.$lang.select_bill_number,
              trigger: "change"
            }],
            gateway: [],
            amount_in: [],
            amount_out: [],
            currency: [],
            fees: []
          },
          invoiceOptions: [],
          gatewayOptions: [],
          currencyOptions: [],
          isEdit: !1,
          editDialogVisiable: !1
        };
      },
      methods: {
        resetForm: function () {
          this.isEdit = !1, this.formData.id = void 0, this.$refs.elForm.resetFields();
        },
        async getTableData() {
          if (JSON.stringify(this.$store.state.flowList) !== "{}") {
            this.tableData = this.$store.state.flowList.data;
            this.total = this.$store.state.flowList.page.total;
            this.totalMoneyArr = this.$store.state.flowList.count;
            return;
          }
          this.tableLoading = true;
          const { data } = await Object(c["g"])(this.search);
          if (data.status !== 200) {
            this.$message.error(data.msg);
            return false;
          }
          this.tableData = data.data;
          this.total = data.page.total;
          this.totalMoneyArr = data.count;
          this.tableLoading = false;
        },
        sortChange: function (t, e, a) {
          this.search.order = t.prop, "ascending" === t.order ? this.search.sort = "AESC" : this.search.sort = "DESC", this.getTableData();
        },
        handleSizeChange: function () {
          this.getTableData();
        },
        handleCurrentChange: function () {
          this.getTableData();
        },
        async getAddPageInfo(isEdit = false) {
          const { data } = await Object(c["e"])(this.id);
          if (data.status !== 200) {
            this.$message.error(data.msg);
            return;
          }
          this.invoiceOptions = data.data.users.length ? data.data.users[0].invoices : [];
          this.gatewayOptions = data.data.gateways;
          this.currencyOptions = data.data.currency;
          if (!isEdit) {
            this.formData.pay_time = Number(new Date().getTime().toString().substr(0, 10) + "000");
            this.formData.currency = data.data.currency.length ? data.data.currency[0].code : undefined;
          }
        },
        submitForm: function () {
          this.$refs.elForm.validate(async (valid) => {
            if (!valid) return false;
            if (!this.formData.id) {
              const response = await Object(c["a"])(this.formData);
              if (response.data.status === 200) {
                this.getTableData();
                this.$message.success(response.data.msg);
                this.DialogVisiable = false;
              } else {
                this.$message.error(response.data.msg);
              }
            } else {
              const response = await Object(c["d"])(this.formData.id, this.formData);
              if (response.status !== 200) {
                this.$message.error(response.data.msg);
              } else {
                this.getTableData();
                this.$message.success(response.data.msg);
                this.editDialogVisiable = false;
              }
            }
          });
        },
        async editHandleClick(id) {
          this.isEdit = true;
          this.editDialogVisiable = true;
          const response = await Object(c["c"])(id);
          if (response.status !== 200) {
            this.$message.error(response.data.msg);
            return;
          }
          const row = response.data.list;
          const payTime = row.pay_time;
          const fields = i(row, ["pay_time"]);
          this.formData = Object(l["a"])({}, fields, {
            pay_time: String(payTime).length === 10 ? 1e3 * payTime : payTime
          });
        },
        deleteHandleClick: function (t) {
          var e = this;
          this.$confirm(this.$lang.will_delete_flow_record, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(function () {
            Object(c["b"])(t).then(function (t) {
              200 !== t.data.status ? e.$message.error(t.data.msg) : (e.$message.success(t.data.msg), e.getTableData());
            });
          }).catch(function () {});
        }
      },
      created: function () {
        this.getTableData(), this.$store.commit("setFlow", {});
      }
    },
    m = u,
    d = (a("1ce0"), a("2877")),
    p = Object(d["a"])(m, r, n, !1, null, "e3e8f242", null);
  e["default"] = p.exports;
}
</script>

<style scoped data-scope="data-v-e3e8f242">
.box::v-deep .el-input-number .el-input__inner {
  text-align: left;
}
.count {
  font-size: 2rem;
}
</style>
