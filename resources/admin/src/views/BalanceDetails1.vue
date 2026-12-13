<template>
<div class="balance" style="padding: 20px">
  <h2>{{ $lang.balance_manage }}</h2>
  <h5>{{ $lang.balance_manage_tips_text }}</h5>
  <!-- userInfo starts empty and fills after the request; guard the header so the page renders before data arrives. -->
  <h5 v-if="userInfo && userInfo.username">{{ $lang.client }}: {{ userInfo.username }} ({{ $lang.cash_surplus }}: {{ userInfo.credit }}{{ userInfo.suffix }})</h5>
  <h5 v-else>{{ $lang.client }}: - </h5>
  <el-divider></el-divider>
  <el-row style="margin-bottom: 20px">
    <el-button size="small" plain="" type="primary" @click="czDialogVisible = true">{{ $lang.recharge }}</el-button>
    <el-button size="small" type="warning" @click="forceModify">{{ $lang.forced_modification_balance }}</el-button>
  </el-row>
  <el-table style="width: 100%" :data="tableData">
    <el-table-column prop="id" label="ID" width="80" align="center"></el-table-column>
    <el-table-column prop="create_time" :label="$lang.time" width="145" align="center">
      <template slot-scope="{ row: a }">
        <span>{{ a.create_time ? $moment(1e3 * a.create_time).format("YYYY-MM-DD HH:mm:ss") : "-" }}</span>
      </template>
    </el-table-column>
    <el-table-column prop="description" :label="$lang.describe">
      <template slot-scope="{ row: a }">
        <span style="white-space: pre-wrap">{{ a.description }}</span>
      </template>
    </el-table-column>
    <el-table-column prop="notes" :label="$lang.remark" :show-overflow-tooltip="true"></el-table-column>
    <el-table-column prop="amount" :label="$lang.sum" width="200"></el-table-column>
    <el-table-column prop="detailed" :label="$lang.remain_sum" width="200"></el-table-column>
    <el-table-column :label="$lang.operation" width="135" align="center">
      <template slot-scope="t">
        <el-button class="span-primary" size="small" type="text" icon="el-icon-edit" @click="editBalance(t.row)">&#32;{{ $lang.edit }}</el-button>
        <el-button class="span-danger" size="small" type="text" icon="el-icon-delete" @click="deleteBalance(t.row)">{{ $lang.delete }}</el-button>
      </template>
    </el-table-column>
  </el-table>
  <el-pagination :current-page="currentPage" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="limit" layout="total, sizes, prev, pager, next, jumper" :total="total" @size-change="handleSizeChange" @current-change="currentChange"></el-pagination>
  <el-dialog v-on="$listeners" v-bind="$attrs" :visible="dialogVisible" :title="modalTitle" width="40%" @close="onClose" @opened="onOpen">
    <el-row :gutter="15">
      <el-form ref="elForm" :model="formData" :rules="rules" label-width="150px">
        <el-col :span="23">
          <el-row :gutter="15">
            <el-col :span="24">
              <el-form-item :label="$lang.update_type" prop="selectOpeartion">
                <el-select :style='{   width: "100%" }' :placeholder="$lang.please_choose" :disabled="isEdit" v-model="formData.selectOpeartion">
                  <el-option v-for="(e, t) in opeartions" :key="t" :label="e.name" :value="e.id"></el-option>
                </el-select>
              </el-form-item>
            </el-col>
            <el-col :span="24">
              <el-form-item label="uid" prop="uid">
                <el-input :style='{   width: "100%" }' size="small" :placeholder="$lang.if_you_see_this" readonly="" v-model="formData.uid"></el-input>
              </el-form-item>
            </el-col>
            <el-col :span="24">
              <el-form-item :label="$lang.describe" prop="description">
                <el-input :style='{   width: "100%" }' size="small" type="textarea" :placeholder="$lang.enter_describe" :autosize="{   minRows: 4,   maxRows: 4 }" v-model="formData.description"></el-input>
              </el-form-item>
            </el-col>
            <el-col :span="24">
              <el-form-item :label="$lang.sum" prop="amount">
                <el-input-number :style='{   width: "100%" }' size="small" :controls="false" :precision="2" :disabled="isEdit" :placeholder="$lang.please_enter_sum" clearable="" v-model="formData.amount"></el-input-number>
              </el-form-item>
            </el-col>
          </el-row>
        </el-col>
      </el-form>
    </el-row>
    <div slot="footer">
      <el-button size="small" @click="close">{{ $lang.cancel }}</el-button>
      <el-button size="small" type="primary" :loading="subLoading" @click="handelConfirm">{{ $lang.confirm }}</el-button>
    </div>
  </el-dialog>
  <el-dialog :title="$lang.create_bill" :visible="czDialogVisible" width="30%" @close="onCloseCz" @update:visible="czDialogVisible = $event">
    <div>{{ $lang.balance_details_check_tip_text }}&#32;{{ $lang.balance_details_checkout_tip_text }}</div>
    <div class="mt-20">
      <label style="display: inline-block; width: 60px; text-align-last: justify">{{ $lang.input_amount }}: </label>
      <el-input-number class="ml-10" size="small" :controls="false" :precision="2" v-model="rechargeAmount"></el-input-number>
    </div>
    <div class="mt-20" style="display: flex">
      <label style="display: inline-block; width: 60px; text-align-last: justify">{{ $lang.remark }}: </label>
      <el-input class="ml-10" style="width: 260px" type="textarea" v-model="rechargeNotes"></el-input>
    </div>
    <div class="mt-20">
      <el-checkbox v-model="alreadyPayChecked">{{ $lang.automatic_entry }}</el-checkbox>
    </div>
    <span class="dialog-footer" slot="footer">
      <el-button size="small" @click="czDialogVisible = false">{{ $lang.cancel }}</el-button>
      <el-button size="small" type="primary" :loading="subLoading" @click="creatBillHandleClick">{{ $lang.confirm }}</el-button>
    </span>
  </el-dialog>
</div>
</template>

<script>
// Baseline module 65e9 in js/BalanceDetails1~f71cff67.b350549b.js:1:96
export default function (e, t, n) {
  "use strict";

  n.r(t);
  n("a4d3");
  n("e01a");
  n("a9e3");
  var a = __adminRender0,
    r = __adminStaticRenderFns0,
    o = n("8879"),
    c = n("f6b0"),
    s = n("a27e");
  function u(e, t, n) {
    return Object(s["a"])({
      url: "credit",
      params: {
        uid: e,
        page: t,
        size: n
      }
    });
  }
  function l(e) {
    return Object(s["a"])({
      url: "credit",
      method: "post",
      data: e
    });
  }
  function d(e) {
    return Object(s["a"])({
      url: "credit/reduce",
      method: "post",
      data: e
    });
  }
  function m(e) {
    return Object(s["a"])({
      url: "credit/".concat(e)
    });
  }
  function f(e) {
    return Object(s["a"])({
      url: "credit/".concat(e.id),
      method: "put",
      data: e
    });
  }
  function p(e) {
    return Object(s["a"])({
      url: "credit/".concat(e),
      method: "delete",
      params: {
        id: e
      }
    });
  }
  var g = {
      metaInfo: {
        title: window.zjmf_cw_lang.balance_manage
      },
      data: function () {
        return {
          subLoading: !1,
          invoiceid: void 0,
          opeartions: [{
            name: this.$lang.add_balance,
            id: 1
          }, {
            name: this.$lang.decrease_balance,
            id: 2
          }],
          selectedTableDataIds: [],
          alreadyPayChecked: !0,
          rechargeAmount: 0,
          rechargeNotes: "",
          czDialogVisible: !1,
          tableData: [],
          total: 0,
          limit: Number(localStorage.getItem("limit")) || 50,
          currentPage: 1,
          userInfo: {},
          dialogVisible: !1,
          modalTitle: this.$lang.forced_modification_balance,
          isAdd: !1,
          isDel: !1,
          isEdit: !1,
          name: "",
          credit: "",
          suffix: "",
          temp: {},
          formData: {
            selectOpeartion: 1,
            uid: this.$route.query.id,
            description: void 0,
            amount: void 0
          },
          rules: {
            selectOpeartion: [{
              required: !0,
              message: this.$lang.select_type,
              trigger: "change"
            }],
            uid: [],
            description: [],
            amount: [{
              required: !0,
              message: this.$lang.amount_must_greater_than_zero,
              trigger: "blur",
              pattern: /^(?!(0[0-9]{0,}$))[0-9]{1,}[.]{0,}[0-9]{0,}$/
            }]
          }
        };
      },
      methods: {
        onCloseCz: function () {
          this.rechargeAmount = 0;
        },
        getList: async function () {
          const response = await u(this.$route.query.id, this.currentPage, this.limit);
          this.userInfo = response.data.user;
          this.total = response.data.count;
          this.tableData = response.data.data;
        },
        markPaidHandleClick: async function () {
          const {data} = await Object(o["p"])({ids: [this.invoiceid]});
          if (data.status === 200) {
            this.czDialogVisible = false;
            this.getList();
            this.$message.success(data.msg);
          } else {
            this.$message.warning(data.msg);
          }
        },
        creatBillHandleClick: async function () {
          this.subLoading = true;
          const {data} = await Object(c["b"])({
            uid: Number(this.$route.query.id),
            amount: this.rechargeAmount,
            notes: this.rechargeNotes
          });
          if (data.status !== 200) {
            this.$message.error(data.msg);
          } else if (this.alreadyPayChecked === true) {
            this.invoiceid = data.invoiceid;
            this.$message.success(data.msg);
            this.markPaidHandleClick();
          } else {
            this.$router.push({path: "/customer-view/bill", query: {id: this.$route.query.id}});
            this.$message.success(data.msg);
            this.czDialogVisible = false;
          }
          this.subLoading = false;
        },
        handleSizeChange: async function (limit) {
          this.limit = limit;
          const response = await u(this.$route.query.id, this.currentPage, this.limit);
          if (response.status !== 200) {
            this.$message.error(response.msg);
            return;
          }
          this.userInfo = response.data.user;
          this.total = response.data.count;
          this.tableData = response.data.data;
        },
        currentChange: async function (page) {
          this.currentPage = page;
          const response = await u(this.$route.query.id, this.currentPage, this.limit);
          if (response.status !== 200) {
            this.$message.error(this.$lang.something_error);
            return;
          }
          this.userInfo = response.data.user;
          this.total = response.data.count;
          this.tableData = response.data.data;
        },
        forceModify: function () {
          this.modalTitle = this.$lang.forced_modification_balance, this.dialogVisible = !0, this.isDel = !0;
        },
        editBalance: async function (row) {
          this.modalTitle = this.$lang.edit;
          this.isEdit = true;
          this.dialogVisible = true;
          const {data} = await m(row.id);
          this.formData = data.data;
          this.$set(this.formData, "selectOpeartion", Number(row.amount) >= 0 ? 1 : 2);
        },
        deleteBalance: async function (row) {
          this.$confirm(this.$lang.del_this_amount_tips_text, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(() => {
            p(row.id).then(({data}) => {
              if (data.status !== 200) {
                this.$message.error(data.msg);
              } else {
                this.$message.success(data.msg);
              }
              this.getList();
            });
          }).catch(function () {});
        },
        onClose: function () {
          this.$refs.elForm.resetFields(), this.dialogVisible = !1, this.isAdd = !1, this.isDel = !1, this.isEdit = !1;
        },
        onOpen: function () {},
        close: function () {
          this.$emit("update:visible", !1), this.dialogVisible = !1, this.isAdd = !1, this.isDel = !1, this.isEdit = !1;
        },
        handelConfirm: async function () {
          if (this.isEdit) {
            this.temp.id = this.formData.id;
            this.temp.description = this.formData.description;
            this.subLoading = true;
            const {data} = await f(this.temp);
            if (data.status !== 200) {
              this.$message.error(data.msg);
              this.getList();
              this.subLoading = false;
            } else {
              this.$message.success(data.msg);
              this.getList();
              this.close();
              this.subLoading = false;
              this.isEdit = false;
            }
            return;
          }
          this.$refs.elForm.validate(async valid => {
            if (!valid) return false;
            if (this.formData.selectOpeartion === 1) {
              this.subLoading = true;
              const response = await l(this.formData);
              if (response.data.status !== 200) {
                this.$message.error(response.msg);
              } else {
                this.$message.success(response.data.msg);
                this.getList();
                this.isAdd = false;
                this.close();
              }
              this.subLoading = false;
            } else if (this.formData.selectOpeartion === 2) {
              this.subLoading = true;
              const {data} = await d(this.formData);
              if (data.status !== 200) {
                this.$message.error(data.msg);
                this.getList();
              } else {
                this.$message.success(data.msg);
                this.getList();
                this.close();
                this.isDel = false;
              }
              this.subLoading = false;
            }
          });
        }
      },
      created: function () {
        this.getList();
      }
    },
    b = g,
    h = n("2877"),
    _ = Object(h["a"])(b, a, r, !1, null, "1767fe89", null);
  t["default"] = _.exports;
}
</script>
