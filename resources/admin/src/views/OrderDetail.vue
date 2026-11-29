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
            <el-option v-for="(e, t) in orderStatus" :key="t" :style="{   color: e.color }" :label="e.name" :value="t"></el-option>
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
                <el-option v-for="(e, t) in row.server_group" :key="t" :label="e.name" :value="e.id"></el-option>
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
export default function (e, t, r) {
  "use strict";

  r.r(t);
  var a = __adminRender0,
    n = __adminStaticRenderFns0,
    s = (r("a623"), r("4160"), r("d81d"), r("13d5"), r("a9e3"), r("159b"), r("96cf"), r("1da1")),
    i = r("af9c"),
    o = {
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
        getOrderDetail: function () {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function t() {
            var r, a;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(i["k"])(e.id);
                case 2:
                  r = t.sent, a = r.data, 200 !== a.status ? e.$message.error(a.msg) : (e.orderDetail = a.data, e.orderItemTableData = a.data.server, e.ordersActiveForm.status = e.orderDetail.status, e.orderStatus = a.order_status);
                case 5:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        toBillDetail: function (e, t) {
          this.$router.push({
            path: "/bill-detail",
            query: {
              id: e,
              uid: t
            }
          });
        },
        toCustomerDetail: function (e) {
          this.$router.push({
            path: "/customer-view/abstract",
            query: {
              id: e
            }
          });
        },
        changeStatus: function (e) {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function r() {
            var a, n;
            return regeneratorRuntime.wrap(function (r) {
              while (1) switch (r.prev = r.next) {
                case 0:
                  return r.next = 2, Object(i["b"])({
                    id: t.id,
                    status: e
                  });
                case 2:
                  a = r.sent, n = a.data, 200 !== n.status ? t.$message.error(n.msg) : (t.$message.success(n.msg), t.getOrderDetail());
                case 5:
                case "end":
                  return r.stop();
              }
            }, r);
          }))();
        },
        toProductDetail: function (e) {
          this.$router.push({
            path: "/customer-view/product-innerpage",
            query: {
              id: this.orderDetail.uid,
              hid: e
            }
          });
        },
        getSummaries: function (e) {
          var t = this,
            r = e.columns,
            a = e.data,
            n = [];
          return r.forEach(function (e, r) {
            if (0 !== r) {
              if ("amount" === e.property) {
                var s = a.map(function (t) {
                  return Number(t[e.property]);
                });
                s.every(function (e) {
                  return isNaN(e);
                }) ? n[r] = "N/A" : (n[r] = s.reduce(function (e, t) {
                  var r = Number(t);
                  return isNaN(r) ? e : e + t;
                }, 0), n[r] += t.$lang.yuan);
              }
            } else n[r] = t.$lang.total;
          }), n;
        },
        examPassHandleClick: function () {
          var e = this;
          this.$confirm(this.$lang.audit_confirm, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(Object(s["a"])(regeneratorRuntime.mark(function t() {
            var r, a;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.ordersActiveForm.host = [], (e.orderItemTableData || []).forEach(function (t, r) {
                    e.ordersActiveForm.host.push({
                      id: t.id,
                      username: t.username,
                      password: t.password,
                      server: t.serverid,
                      runcreate: t.runcreate ? 1 : 0,
                      sendwolcome: t.sendwolcome ? 1 : 0
                    });
                  }), e.examLoading = !0, t.next = 5, Object(i["p"])(e.ordersActiveForm);
                case 5:
                  r = t.sent, a = r.data, 200 === a.status ? (e.getOrderDetail(), e.$message.success(a.msg)) : e.$message.warning(a.msg), e.examLoading = !1;
                case 9:
                case "end":
                  return t.stop();
              }
            }, t);
          }))).catch(function () {});
        },
        cancelOrderHandleClick: function () {
          var e = this;
          this.$confirm(this.$lang.determine_cancel_confirm, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(function () {
            e.cancelLoading = !0, Object(i["a"])({
              ids: e.id
            }).then(function (t) {
              200 === t.data.status ? (e.getOrderDetail(), e.$message.success(t.data.msg)) : e.$message.warning(t.data.msg), e.cancelLoading = !1;
            });
          }).catch(function () {});
        },
        cancelAndRefundHandleClick: function () {},
        setCheatHandleClick: function () {},
        resetToPendingHandleClick: function () {},
        deleteOrderHandleClick: function () {
          var e = this;
          this.$confirm(this.$lang.will_delete_data, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(Object(s["a"])(regeneratorRuntime.mark(function t() {
            var r, a;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.deleteLoading = !0, t.next = 3, Object(i["e"])({
                    ids: e.id
                  });
                case 3:
                  r = t.sent, a = r.data, 200 === a.status ? (e.$message.success(a.msg), e.$router.go(-1)) : e.$message.warning(a.msg), e.deleteLoading = !1;
                case 7:
                case "end":
                  return t.stop();
              }
            }, t);
          }))).catch(function () {});
        }
      },
      created: function () {
        this.getOrderDetail();
      }
    },
    l = o,
    c = (r("48dc"), r("2877")),
    u = Object(c["a"])(l, a, n, !1, null, "b808318a", null);
  t["default"] = u.exports;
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
