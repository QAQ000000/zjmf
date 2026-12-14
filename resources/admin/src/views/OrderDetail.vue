<template>
<div class="box">
  <h2>{{ $lang.order_detail }}</h2>
  <el-divider></el-divider>
  <el-form class="mb-40" label-width="100px" label-position="left">
    <el-row style="max-width: 900px">
      <el-col class="formLeft formDiv" :sm="24" :md="12">
        <el-form-item class="mb-0" :label="$lang.client">
          <router-link class="order-info" :style='{   width: "95%" }' :to='{   path: "/customer-view/abstract",   query: {     id: orderDetail.uid   } }'>
            <el-link type="primary" :underline="false" @click="toCustomerDetail(orderDetail.uid)">{{ orderDetail.username }}</el-link>
          </router-link>
        </el-form-item>
        <el-form-item class="mb-0" :label="$lang.order_mark">
          <span class="order-info" :style='{   width: "95%" }'>{{ orderDetail.id }}</span>
        </el-form-item>
        <el-form-item class="mb-0" :label="$lang.time">
          <span class="order-info" :style='{   width: "95%" }'>{{ orderDetail.create_time ? $moment(1e3 * orderDetail.create_time).format("YYYY-MM-DD hh:mm") : "-" }}</span>
        </el-form-item>
        <el-form-item class="mb-0" :label="$lang.promotion_code">
          <span class="order-info" :style='{   width: "95%" }'>{{ orderDetail.promo_code || $lang.not_filled }}</span>
        </el-form-item>
        <el-form-item class="mb-0 cancelMb" :label="$lang.ip_address">
          <span class="order-info" :style='{   width: "95%" }'>{{ orderDetail.ip || $lang.not_filled }}</span>
        </el-form-item>
      </el-col>
      <el-col class="formDiv" :sm="24" :md="12">
        <el-form-item class="mb-0" :label="$lang.billing_info">
          <router-link v-if="orderDetail.invoiceid" class="order-info" :to='{   path: "/bill-detail",   query: {     id: orderDetail.invoiceid,     uid: orderDetail.uid   } }'>
            <el-link type="primary" :underline="false" @click="toBillDetail(orderDetail.invoiceid, orderDetail.uid)">{{ orderDetail.invoiceid_zh }}</el-link>
          </router-link>
          <span v-else class="order-info" style="width: 100%">{{ orderDetail.invoiceid_zh }}</span>
        </el-form-item>
        <el-form-item class="mb-0" :label="$lang.payment_term">
          <span class="order-info" :style='{   width: "95%" }'>{{ orderDetail.payment }}</span>
        </el-form-item>
        <el-form-item class="mb-0" :label="$lang.sum">
          <span class="order-info" :style='{   width: "95%" }'>{{ orderDetail.amount }}</span>
        </el-form-item>
        <el-form-item class="mb-0" :label="$lang.state">
          <el-select :style='{   width: "95%" }' size="small" clearable="" @change="changeStatus(ordersActiveForm.status)" v-model="ordersActiveForm.status">
            <el-option v-for="(status, code) in orderStatus" :key="code" :style="{   color: status.color }" :label="status.name" :value="code"></el-option>
          </el-select>
        </el-form-item>
        <el-form-item class="mb-0" :label="$lang.customer_remarks">
          <span class="order-info" style="line-height: 20px; padding-top: 10px">{{ orderDetail.order_notes || $lang.not_filled }}</span>
        </el-form-item>
      </el-col>
    </el-row>
  </el-form>
  <h3>{{ $lang.order_project }}</h3>
  <el-table style="width: 100%" :data="orderItemTableData" :summary-method="getSummaries">
    <el-table-column prop="id" label="ID" width="80"></el-table-column>
    <el-table-column prop="name" :label="$lang.clauses_subclauses">
      <template slot-scope="t">
        <router-link :to='{   path: "/customer-view/product-innerpage",   query: {     id: orderDetail.uid,     hid: t.row.id   } }'>
          <el-link @click="toProductDetail(t.row.id)">{{ t.row.name }}</el-link>
        </router-link>
      </template>
    </el-table-column>
    <el-table-column prop="description" :label="$lang.describe"></el-table-column>
    <el-table-column prop="billingcycle" :label="$lang.payment_period"></el-table-column>
    <el-table-column prop="amount" sortable="" :label="$lang.sum" width="200"></el-table-column>
    <el-table-column sortable="" :label="$lang.state" width="200">
      <template slot-scope="{ row: a }">
        <span v-if='"待审核" === a.domainstatus' style="color: red">{{ a.domainstatus }}</span>
        <span v-else-if='"已激活" === a.domainstatus' style="color: green">{{ a.domainstatus }}</span>
        <span v-else-if='"被取消" === a.domainstatus' style="color: gray">{{ a.domainstatus }}</span>
        <span v-else>{{ a.domainstatus }}</span>
      </template>
    </el-table-column>
    <el-table-column prop="invoice_id" sortable="" :label="$lang.payment_status" width="200">
      <template slot-scope="{ row: a }">
        <span :style="{   color: a.invoice_id.color }">{{ a.invoice_id.name }}</span>
      </template>
    </el-table-column>
    <el-table-column prop="" sortable="" :label="$lang.operation" width="300">
      <template slot-scope="{ row: row }">
        <el-form label-width="100px">
          <div v-if="0 === row.serverid">
            <el-form-item>
              <el-checkbox v-model="row.sendwolcome">{{ $lang.send_product_opening_email }}</el-checkbox>
            </el-form-item>
          </div>
          <div v-else>
            <el-form-item :label='$lang.servers + ":"'>
              <el-select size="small" clearable="" v-model="row.serverid">
                <el-option v-for="(server, index) in row.server_group" :key="index" :label="server.name" :value="server.id"></el-option>
              </el-select>
            </el-form-item>
            <el-form-item>
              <el-checkbox v-model="row.runcreate">{{ $lang.execute_automatic_opening_module }}</el-checkbox>
            </el-form-item>
            <el-form-item>
              <el-checkbox v-model="row.sendwolcome">{{ $lang.send_product_opening_email }}</el-checkbox>
            </el-form-item>
          </div>
        </el-form>
      </template>
    </el-table-column>
  </el-table>
  <el-row>
    <el-col class="tar subtotal" :span="24">{{ $lang.summation }}: {{ orderDetail.total }}</el-col>
  </el-row>
  <el-row>
    <el-col class="tac mt-20" :span="24">
      <el-button size="small" type="success" icon="el-icon-success" :loading="examLoading" @click="examPassHandleClick">{{ $lang.check_by }}</el-button>
      <el-button size="small" :loading="cancelLoading" @click="cancelOrderHandleClick">{{ $lang.cancellation_order }}</el-button>
      <el-button size="small" type="danger" :loading="deleteLoading" @click="deleteOrderHandleClick">{{ $lang.delete_order }}</el-button>
    </el-col>
  </el-row>
</div>
</template>

<script>
// Baseline module 6c3c in js/OrderDetail~31ecd969.c813d511.js:1:424
export default function (module, exports, requireModule) {
  "use strict";

  requireModule.r(exports);
  requireModule("a623");
  requireModule("4160");
  requireModule("d81d");
  requireModule("13d5");
  requireModule("a9e3");
  requireModule("159b");
  const { k: loadOrder, b: changeOrderStatus, p: activateOrder, a: cancelOrder, e: deleteOrder } = requireModule("af9c");
  const orderDetail = {
      metaInfo: {
        title: window.zjmf_cw_lang.order_detail
      },
      data: function () {
        return {
          examLoading: !1,
          cancelLoading: !1,
          deleteLoading: !1,
          id: Number(this.$route.query.id),
          orderDetail: "undefined",
          orderItemTableData: [],
          orderStatus: {},
          ordersActiveForm: {
            id: Number(this.$route.query.id),
            status: "",
            host: [{
              id: "",
              username: "",
              password: "",
              server: "",
              runcreate: !0,
              sendwolcome: !0
            }]
          }
        };
      },
      methods: {
        async getOrderDetail() {
          const { data } = await loadOrder(this.id);
          if (data.status !== 200) {
            this.$message.error(data.msg);
            return;
          }
          this.orderDetail = data.data;
          this.orderItemTableData = data.data.server;
          this.ordersActiveForm.status = this.orderDetail.status;
          this.orderStatus = data.order_status;
        },
        toBillDetail(invoiceId, customerId) {
          this.$router.push({
            path: "/bill-detail",
            query: {
              id: invoiceId,
              uid: customerId
            }
          });
        },
        toCustomerDetail(customerId) {
          this.$router.push({
            path: "/customer-view/abstract",
            query: {
              id: customerId
            }
          });
        },
        async changeStatus(status) {
          const { data } = await changeOrderStatus({ id: this.id, status });
          if (data.status !== 200) {
            this.$message.error(data.msg);
            return;
          }
          this.$message.success(data.msg);
          this.getOrderDetail();
        },
        toProductDetail(hostId) {
          this.$router.push({
            path: "/customer-view/product-innerpage",
            query: {
              id: this.orderDetail.uid,
              hid: customerId
            }
          });
        },
        getSummaries({ columns, data }) {
          const summary = [];
          columns.forEach((column, index) => {
            if (index === 0) {
              summary[index] = this.$lang.total;
            } else if (column.property === "amount") {
              const amounts = data.map(row => Number(row[column.property]));
              summary[index] = amounts.every(Number.isNaN) ? "N/A"
                : amounts.reduce((sum, amount) => Number.isNaN(amount) ? sum : sum + amount, 0) + this.$lang.yuan;
            }
          });
          return summary;
        },
        examPassHandleClick() {
          this.$confirm(this.$lang.audit_confirm, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(async () => {
            this.ordersActiveForm.host = [];
            (this.orderItemTableData || []).forEach(item => {
              this.ordersActiveForm.host.push({
                id: item.id,
                username: item.username,
                server: item.serverid,
                runcreate: item.runcreate ? 1 : 0,
                sendwolcome: item.sendwolcome ? 1 : 0
              });
            });
            this.examLoading = true;
            const { data } = await activateOrder(this.ordersActiveForm);
            if (data.status === 200) {
              this.getOrderDetail();
              this.$message.success(data.msg);
            } else {
              this.$message.warning(data.msg);
            }
            this.examLoading = false;
          }).catch(() => {});
        },
        cancelOrderHandleClick() {
          this.$confirm(this.$lang.determine_cancel_confirm, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(() => {
            this.cancelLoading = true;
            cancelOrder({ ids: this.id }).then(({ data }) => {
              if (data.status === 200) {
                this.getOrderDetail();
                this.$message.success(data.msg);
              } else {
                this.$message.warning(data.msg);
              }
              this.cancelLoading = false;
            });
          }).catch(() => {});
        },
        cancelAndRefundHandleClick: function () {},
        setCheatHandleClick: function () {},
        resetToPendingHandleClick: function () {},
        deleteOrderHandleClick() {
          this.$confirm(this.$lang.will_delete_data, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(async () => {
            this.deleteLoading = true;
            const { data } = await deleteOrder({ ids: this.id });
            if (data.status === 200) {
              this.$message.success(data.msg);
              this.$router.go(-1);
            } else {
              this.$message.warning(data.msg);
            }
            this.deleteLoading = false;
          }).catch(() => {});
        }
      },
      created: function () {
        this.getOrderDetail();
      }
    };
  requireModule("48dc");
  const { a: normalizeComponent } = requireModule("2877");
  exports.default = normalizeComponent(orderDetail, __adminRender0, __adminStaticRenderFns0, !1, null, "b808318a", null).exports;
}
</script>

<style scoped data-scope="data-v-b808318a">
.order-info {
  display: inline-block;
  padding: 0 10px;
  line-height: 30px;
  height: 30px;
}
.box::v-deep .el-form-item {
  margin-bottom: 0;
}
.subtotal {
  height: 49px;
  line-height: 49px;
  background-color: #f5f7fa;
  color: #606266;
  padding-right: 10px;
}
::v-deep .el-form-item__label {
  color: #999;
}
.formDiv {
  padding-left: 50px !important;
}
.formLeft {
  border-right: 1px solid #dcdfe6;
}
::v-deep .cancelMb {
  margin-bottom: 0 !important;
}
@media screen and (max-width:1024px) {
  .formLeft {
    border-right: 0;
  }
}
</style>
