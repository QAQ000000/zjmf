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
export default function (module, exports, require) {
  "use strict";

  require.r(exports);
  require("4de4"), require("4160"), require("d81d"), require("a9e3"), require("ac1f"), require("841c"), require("159b");
  const {
    v: fetchCustomerProducts,
    A: fetchBatchRenewalQuote,
    B: createBatchRenewalInvoice,
    e: applyAccountCredit,
    x: markInvoicePaid
  } = require("f6b0");
  const { d: deleteCustomerProducts } = require("6e81");
  const componentOptions = {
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
        async getData() {
          this.tableLoading = true;
          const { data } = await fetchCustomerProducts(this.search);
          this.hosts = data.hosts;
          if (data.status !== 200) {
            this.$message.error(data.msg);
          } else {
            this.hosts = data.hosts;
            this.total = data.total;
          }
          this.tableLoading = false;
        },
        goToProduct: function (hostId) {
          this.$router.push({
            name: "productInnerpage",
            query: {
              id: this.id,
              hid: hostId
            }
          });
        },
        sortChange: function ({ prop, order }) {
          this.search.order = prop, "ascending" === order ? this.search.sort = "asc" : this.search.sort = "desc", this.getData();
        },
        handleSizeChange: function () {
          this.search.page = 1, this.getData();
        },
        handleCurrentChange: function () {
          this.getData();
        },
        selectionChange: function (selectedRows) {
          this.selectedData = selectedRows;
        },
        renewHandleClick: function () {
          this.selectedData.length ? (this.renewSearch.host_ids = this.selectedData.filter(function (host) {
            return "Active" === host.domainstatus_en || "Suspended" === host.domainstatus_en || "free" === host.domainstatus_en || "onetime" === host.domainstatus_en;
          }).map(function (host) {
            return host.hid;
          }), this.renewDialogVis = !0) : this.$message.warning(this.$lang.select_product_renewed);
        },
        async getRenewData(mode) {
          if (mode === "init") this.renewData.hosts = [];
          this.renewData.total = 0;
          this.renewData.credit = 0;
          this.renewLoading = true;
          const { data } = await fetchBatchRenewalQuote(this.$qs.stringify(this.renewSearch));
          this.renewLoading = false;
          if (data.status !== 200) {
            this.$message.error(data.msg);
          } else {
            this.renewData = data.data;
            if (data.data.credit <= 0) this.renewUseCredit = 2;
          }
        },
        async renewCycleChange(host) {
          if (host) {
            (host.allow_billingcycle || []).forEach(cycle => {
              if (host.billingcycle === cycle.billingcycle) host.amount = cycle.amount;
            });
          }
          this.renewSearch.cycles = [];
          this.renewSearch.amount = [];
          (this.renewData.hosts || []).forEach(host => {
            this.renewSearch.cycles[host.id] = host.billingcycle;
            this.renewSearch.amount[host.id] = host.amount;
          });
          this.getRenewData();
        },
        renewSubmit() {
          if (this.renewUseCredit === 1 && parseFloat(this.renewData.credit) < parseFloat(this.renewData.total)) {
            this.$confirm(this.$lang.balance_less_than_total_amount, this.$lang.hint, {
              confirmButtonText: this.$lang.confirm,
              cancelButtonText: this.$lang.cancel,
              type: "warning"
            }).then(async () => {
              this.createBill();
            }).catch(() => {});
          } else {
            this.createBill();
          }
        },
        delHandleClick() {
          this.$confirm(this.$lang.sure_delete_bulk, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(async () => {
            this.delLoading = true;
            const { data } = await deleteCustomerProducts({ hostid: this.selectedData.map(host => host.hid) });
            this.delLoading = false;
            if (data.status !== 200) {
              this.$message.error(data.msg);
            } else {
              this.$message.success(data.msg);
              this.getData();
            }
          }).catch(() => {});
        },
        async createBill() {
          const payload = { uid: this.id, host_ids: [], cycles: [], amount: [] };
          (this.renewData.hosts || []).forEach(host => {
            payload.host_ids.push(host.id);
            payload.cycles[host.id] = host.billingcycle;
            payload.amount[host.id] = host.amount;
          });
          const { data } = await createBatchRenewalInvoice(this.$qs.stringify(payload));
          if (data.status !== 200) {
            this.$message.error(data.msg);
            return;
          }
          this.getData();
          this.$message.success(data.msg);
          this.renewDialogVis = false;
          if (this.renewUseCredit === 1) {
            this.useCredit(data.data.invoice_id);
            if (parseFloat(this.renewData.credit) < parseFloat(this.renewData.total)) {
              this.markPaid(data.data.invoice_id);
            }
          } else if (this.renewUseCredit === 2) {
            this.markPaid(data.data.invoice_id);
          }
        },
        async useCredit(invoiceId) {
          const { data } = await applyAccountCredit({ invoiceid: invoiceId, uid: this.id });
          if (data.status !== 200 && data.status !== 1001) this.$message.error(data.msg);
          else this.$message.success(data.msg);
        },
        async markPaid(invoiceId) {
          const { data } = await markInvoicePaid({ ids: invoiceId });
          if (data.status !== 200) this.$message.error(data.msg);
          else this.$message.success(data.msg);
        }
      },
      created: function () {
        this.getData();
      }
    };
  require("6cc4");
  const { a: normalizeComponent } = require("2877");
  const component = normalizeComponent(componentOptions, __adminRender0, __adminStaticRenderFns0, !1, null, "fd7646c6", null);
  exports.default = component.exports;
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
