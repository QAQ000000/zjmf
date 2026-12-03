<template>
<div class="box">
  <el-table class="mb-10" style="width: 100%" :data="hosts" border="" @sort-change="sortChange" @selection-change="selectionChange">
    <div slot="empty">
      <span v-if="!hosts.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.load_data }}&#32;</span>
      <span v-if="!(hosts.length || tableLoading)">{{ $lang.no_data }}</span>
    </div>
    <el-table-column type="selection" width="50" align="center"></el-table-column>
    <el-table-column prop="hid" label="ID" width="80" sortable="" align="center">
      <template slot-scope="{ row: r }">
        <router-link :to='{   name: "productInnerpage",   query: {     id: id,     hid: r.hid   } }'>
          <el-link @click="goToProduct(r.hid)">{{ r.hid }}</el-link>
        </router-link>
      </template>
    </el-table-column>
    <el-table-column prop="hostname" :label="$lang.product_service">
      <template slot-scope="{ row: r }">
        <router-link :to='{   name: "productInnerpage",   query: {     id: id,     hid: r.hid   } }'>
          <el-link :style="{   color: r.status_color }" @click="goToProduct(r.hid)">{{ r.name }}</el-link>
        </router-link>
        <div class="second-row">{{ r.domain }}</div>
      </template>
    </el-table-column>
    <el-table-column prop="dedicatedip" label="IP" sortable="" width="120"></el-table-column>
    <el-table-column prop="amount" :label="$lang.sum" sortable="">
      <template slot-scope="{ row: r }">
        <span v-if='"免费" === r.billingcycle'>{{ $lang.free_charge }}</span>
        <span v-else-if='"一次性" === r.billingcycle'>{{ r.amount + "/" + r.billingcycle }}</span>
        <span v-else>{{ r.amount }}</span>
      </template>
    </el-table-column>
    <el-table-column prop="host_type" :label="$lang.product_type"></el-table-column>
    <el-table-column prop="billingcycle" :label="$lang.payment_period" width="110" sortable=""></el-table-column>
    <el-table-column prop="regdate" :label="$lang.order_time" width="145" sortable="" align="center">
      <template slot-scope="{ row: n }">&#32;{{ n.regdate ? $moment(1e3 * n.regdate).format("YYYY-MM-DD HH:mm:ss") : "-" }}&#32;</template>
    </el-table-column>
    <el-table-column prop="nextduedate" :label="$lang.expire_date" width="145" sortable="" align="center">
      <template slot-scope="{ row: n }">&#32;{{ n.nextduedate ? $moment(1e3 * n.nextduedate).format("YYYY-MM-DD HH:mm:ss") : "-" }}&#32;</template>
    </el-table-column>
    <el-table-column prop="domainstatus" :label="$lang.state" width="100" sortable="" align="center">
      <template slot-scope="{ row: r }">
        <el-tag :style='{   "background-color": r.status_color,   color: "#ffff",   "border-color": r.status_color }' size="small" type="info">&#32;{{ r.domainstatus }}</el-tag>
      </template>
    </el-table-column>
    <el-table-column :label="$lang.operation" width="70">
      <template slot-scope="{ row: r }">
        <el-button class="span-primary" size="small" type="text" icon="el-icon-edit" @click="goToProduct(r.hid)">{{ $lang.edit }}&#32;</el-button>
      </template>
    </el-table-column>
  </el-table>
  <div>
    <el-button size="mini" type="primary" @click="renewHandleClick">{{ $lang.renew }}</el-button>
    <el-button size="mini" type="danger" :loading="delLoading" @click="delHandleClick">{{ $lang.batch_delete }}</el-button>
  </div>
  <el-pagination class="mt-10" :current-page="search.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="search.limit" :total="total" layout="total, sizes, prev, pager, next, jumper" @size-change="handleSizeChange" @current-change="handleCurrentChange" @update:currentPage='$set(search, "page", $event)' @update:current-page='$set(search, "page", $event)' @update:pageSize='$set(search, "limit", $event)' @update:page-size='$set(search, "limit", $event)'></el-pagination>
  <el-dialog v-on="$listeners" v-bind="$attrs" :visible="renewDialogVis" :title="$lang.renew" width="800px" @update:visible="renewDialogVis = $event" @open='getRenewData("init")'>
    <el-table class="mb-10" :data="renewData.hosts" border="" :height='renewData.hosts.length &gt; 9 ? "450" : ""'>
      <div slot="empty">
        <span v-if="!renewData.hosts.length &amp;&amp; renewLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.load_data }}&#32;</span>
        <span v-if="!(renewData.hosts.length || renewLoading)">{{ $lang.no_data }}</span>
      </div>
      <el-table-column prop="name" :label="$lang.product_service" sortable=""></el-table-column>
      <el-table-column prop="dedicatedip" label="IP" sortable="" width="110"></el-table-column>
      <el-table-column prop="nextduedate" :label="$lang.current_expiration_time" width="145" sortable="" align="center">
        <template slot-scope="{ row: n }">&#32;{{ n.nextduedate ? $moment(1e3 * n.nextduedate).format("YYYY-MM-DD HH:mm") : "-" }}&#32;</template>
      </el-table-column>
      <el-table-column prop="nextduedate_renew" :label="$lang.expiration_time_after_renewal" width="145" sortable="" align="center">
        <template slot-scope="{ row: n }">&#32;{{ n.nextduedate_renew ? $moment(1e3 * n.nextduedate_renew).format("YYYY-MM-DD HH:mm") : "-" }}&#32;</template>
      </el-table-column>
      <el-table-column prop="nextduedate_renew" :label="$lang.renewal_cycle" width="110" sortable="" align="center">
        <template slot-scope="{ row: row }">
          <el-select size="mini" @change="renewCycleChange(row)" v-model="row.billingcycle">
            <el-option v-for="(e, t) in row.allow_billingcycle" :key='t + "cycle"' :value="e.billingcycle" :label="e.billingcycle_zh"></el-option>
          </el-select>
        </template>
      </el-table-column>
      <el-table-column prop="amount" :label="$lang.sum" width="100" sortable="">
        <template slot-scope="{ row: row }">
          <el-input-number style="width: 100%" size="mini" :controls="false" :precision="2" @change="renewCycleChange" v-model="row.amount"></el-input-number>
        </template>
      </el-table-column>
    </el-table>
    <div class="tar">
      <span>{{ $lang.summation }}：{{ renewData.currency.prefix }}{{ renewData.total }}{{ renewData.currency.suffix }}</span>
    </div>
    <div class="mt-10">
      <el-radio-group :style='{   width: "100%" }' v-model="renewUseCredit">
        <el-radio v-if="renewData.credit &gt; 0" :label="1">{{ $lang.remain_sum }}{{ renewData.currency.prefix }}{{ renewData.credit }}{{ renewData.currency.suffix }}，{{ $lang.apply_to_bill }}</el-radio>
        <el-radio :label="2">{{ $lang.marked_paid_account }}</el-radio>
        <el-radio :label="3">{{ $lang.not_account_bill }}</el-radio>
      </el-radio-group>
    </div>
    <div slot="footer">
      <el-button size="small" @click="renewDialogVis = false">{{ $lang.cancel }}</el-button>
      <el-button size="small" type="primary" @click="renewSubmit">{{ $lang.confirm }}</el-button>
    </div>
  </el-dialog>
</div>
</template>

<script>
// Baseline module bc20 in js/CustomerProductList~31ecd969.c2931c5c.js:1:2259
export default function (e, t, n) {
  "use strict";

  n.r(t);
  var r = __adminRender0,
    a = __adminStaticRenderFns0,
    i = (n("4de4"), n("4160"), n("d81d"), n("a9e3"), n("ac1f"), n("841c"), n("159b"), n("96cf"), n("1da1")),
    c = n("f6b0"),
    s = n("6e81"),
    o = {
      data: function () {
        return {
          tableLoading: !1,
          id: this.$route.query.id,
          hosts: [],
          search: {
            uid: this.$route.query.id,
            currency: this.$route.query.currency_id || this.$route.query.currencyId,
            order: "",
            sort: "desc",
            limit: Number(localStorage.getItem("limit")) || 50,
            page: 1
          },
          total: 0,
          selectedData: [],
          renewDialogVis: !1,
          renewData: {
            currency: {},
            hosts: []
          },
          renewLoading: !1,
          renewSearch: {
            uid: this.$route.query.id,
            host_ids: [],
            cycles: [],
            amount: []
          },
          renewUseCredit: 1,
          delLoading: !1
        };
      },
      methods: {
        getData: function () {
          var e = this;
          return Object(i["a"])(regeneratorRuntime.mark(function t() {
            var n, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.tableLoading = !0, t.next = 3, Object(c["v"])(e.search);
                case 3:
                  n = t.sent, r = n.data, e.hosts = r.hosts, 200 !== r.status ? e.$message.error(r.msg) : (e.hosts = r.hosts, e.total = r.total), e.tableLoading = !1;
                case 8:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        goToProduct: function (e) {
          this.$router.push({
            name: "productInnerpage",
            query: {
              id: this.id,
              hid: e
            }
          });
        },
        sortChange: function (e, t, n) {
          this.search.order = e.prop, "ascending" === e.order ? this.search.sort = "asc" : this.search.sort = "desc", this.getData();
        },
        handleSizeChange: function (e) {
          this.search.page = 1, this.getData();
        },
        handleCurrentChange: function (e) {
          this.getData();
        },
        selectionChange: function (e) {
          this.selectedData = e;
        },
        renewHandleClick: function () {
          this.selectedData.length ? (this.renewSearch.host_ids = this.selectedData.filter(function (e) {
            return "Active" === e.domainstatus_en || "Suspended" === e.domainstatus_en || "free" === e.domainstatus_en || "onetime" === e.domainstatus_en;
          }).map(function (e) {
            return e.hid;
          }), this.renewDialogVis = !0) : this.$message.warning(this.$lang.select_product_renewed);
        },
        getRenewData: function (e) {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function n() {
            var r, a;
            return regeneratorRuntime.wrap(function (n) {
              while (1) switch (n.prev = n.next) {
                case 0:
                  return "init" === e && (t.renewData.hosts = []), t.renewData.total = 0, t.renewData.credit = 0, t.renewLoading = !0, n.next = 6, Object(c["A"])(t.$qs.stringify(t.renewSearch));
                case 6:
                  r = n.sent, a = r.data, t.renewLoading = !1, 200 !== a.status ? t.$message.error(a.msg) : (t.renewData = a.data, a.data.credit <= 0 && (t.renewUseCredit = 2));
                case 10:
                case "end":
                  return n.stop();
              }
            }, n);
          }))();
        },
        renewCycleChange: function (e) {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function n() {
            return regeneratorRuntime.wrap(function (n) {
              while (1) switch (n.prev = n.next) {
                case 0:
                  e && (e.allow_billingcycle || []).forEach(function (t) {
                    e.billingcycle === t.billingcycle && (e.amount = t.amount);
                  }), t.renewSearch.cycles = [], t.renewSearch.amount = [], (t.renewData.hosts || []).forEach(function (e) {
                    t.renewSearch.cycles[e.id] = e.billingcycle, t.renewSearch.amount[e.id] = e.amount;
                  }), t.getRenewData();
                case 5:
                case "end":
                  return n.stop();
              }
            }, n);
          }))();
        },
        renewSubmit: function () {
          var e = this;
          1 === this.renewUseCredit && parseFloat(this.renewData.credit) < parseFloat(this.renewData.total) ? this.$confirm(this.$lang.balance_less_than_total_amount, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(Object(i["a"])(regeneratorRuntime.mark(function t() {
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  e.createBill();
                case 1:
                case "end":
                  return t.stop();
              }
            }, t);
          }))).catch(function () {}) : this.createBill();
        },
        delHandleClick: function () {
          var e = this;
          this.$confirm(this.$lang.sure_delete_bulk, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(Object(i["a"])(regeneratorRuntime.mark(function t() {
            var n, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.delLoading = !0, t.next = 3, Object(s["d"])({
                    hostid: e.selectedData.map(function (e) {
                      return e.hid;
                    })
                  });
                case 3:
                  n = t.sent, r = n.data, e.delLoading = !1, 200 !== r.status ? e.$message.error(r.msg) : (e.$message.success(r.msg), e.getData());
                case 7:
                case "end":
                  return t.stop();
              }
            }, t);
          }))).catch(function () {});
        },
        createBill: function () {
          var e = this;
          return Object(i["a"])(regeneratorRuntime.mark(function t() {
            var n, r, a;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return n = {
                    uid: e.id,
                    host_ids: [],
                    cycles: [],
                    amount: []
                  }, (e.renewData.hosts || []).forEach(function (e) {
                    n.host_ids.push(e.id), n.cycles[e.id] = e.billingcycle, n.amount[e.id] = e.amount;
                  }), t.next = 4, Object(c["B"])(e.$qs.stringify(n));
                case 4:
                  r = t.sent, a = r.data, 200 !== a.status ? e.$message.error(a.msg) : (e.getData(), e.$message.success(a.msg), e.renewDialogVis = !1, 1 === e.renewUseCredit ? (e.useCredit(a.data.invoice_id), parseFloat(e.renewData.credit) < parseFloat(e.renewData.total) && e.markPaid(a.data.invoice_id)) : 2 === e.renewUseCredit && e.markPaid(a.data.invoice_id));
                case 7:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        useCredit: function (e) {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function n() {
            var r, a;
            return regeneratorRuntime.wrap(function (n) {
              while (1) switch (n.prev = n.next) {
                case 0:
                  return n.next = 2, Object(c["e"])({
                    invoiceid: e,
                    uid: t.id
                  });
                case 2:
                  r = n.sent, a = r.data, 200 !== a.status && 1001 !== a.status ? t.$message.error(a.msg) : t.$message.success(a.msg);
                case 5:
                case "end":
                  return n.stop();
              }
            }, n);
          }))();
        },
        markPaid: function (e) {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function n() {
            var r, a;
            return regeneratorRuntime.wrap(function (n) {
              while (1) switch (n.prev = n.next) {
                case 0:
                  return n.next = 2, Object(c["x"])({
                    ids: e
                  });
                case 2:
                  r = n.sent, a = r.data, 200 !== a.status ? t.$message.error(a.msg) : t.$message.success(a.msg);
                case 5:
                case "end":
                  return n.stop();
              }
            }, n);
          }))();
        }
      },
      created: function () {
        this.getData();
      }
    },
    u = o,
    l = (n("6cc4"), n("2877")),
    d = Object(l["a"])(u, r, a, !1, null, "fd7646c6", null);
  t["default"] = d.exports;
}
</script>

<style scoped data-scope="data-v-fd7646c6">
.box::v-deep .el-table td {
  height: 45px !important;
  padding: 0 !important;
}
.box::v-deep .el-table .not_first_group td {
  padding: 0 !important;
}
</style>
