<template>
  <el-dialog :visible="true" :title="$lang.product_list + ' #' + orderId"
    append-to-body custom-class="order-host-details" width="min(680px, calc(100vw - 24px))" @close="close">
    <div :aria-busy="loading ? 'true' : 'false'">
      <p v-if="loading" role="status"><i class="el-icon-loading" aria-hidden="true"></i> {{ $lang.loading }}</p>
      <div v-else-if="error" role="alert">
        {{ error }} <el-button type="text" @click="loadPage(page)">{{ $lang.search }}</el-button>
      </div>
      <el-table v-else :data="hosts" :empty-text="$lang.no_data" row-key="hostid" max-height="420" size="small">
        <el-table-column :label="$lang.product" min-width="100">
          <template slot-scope="{ row }">
            <router-link v-if="row.hostid > 0" :to='{ name: "productInnerpage", query: { id: row.uid, hid: row.hostid, fa: "product-list" } }'>
              <el-link>{{ row.name }}</el-link>
            </router-link>
            <span v-else>{{ row.name }}</span>
            <div v-if="row.domain" class="second-row">{{ row.domain }}</div>
          </template>
        </el-table-column>
        <el-table-column :label="$lang.sum" min-width="65">
          <template slot-scope="{ row }">
            <div>{{ row.firstpaymentamount }}</div>
            <small v-if="Number(row.initiative_renew) === 1">{{ $lang.automatic_renewal }}</small>
          </template>
        </el-table-column>
        <el-table-column :label="$lang.period" prop="billingcycle" min-width="65"></el-table-column>
        <el-table-column label="IP" prop="dedicatedip" min-width="80"></el-table-column>
      </el-table>
      <el-pagination v-if="count > 0" class="mt-10" :current-page="page" :page-size="limit" :total="count"
        layout="total, prev, pager, next" @current-change="loadPage"></el-pagination>
    </div>
  </el-dialog>
</template>

<script>
export default function (module, exports, requireModule) {
  requireModule.r(exports);
  const request = requireModule("a27e").a;

  exports.orderList = {
    data() {
      return { orderListRequest: 0, hostDetails: null };
    },
    beforeDestroy() {
      this.orderListRequest++;
    },
    methods: {
      setOrderRows(data) {
        this.orderTableData = (data.list || []).map(row => {
          const hosts = row.hosts || [];
          return { ...row, hosts: hosts.slice(0, 1), hosts_count: row.hosts_count ?? hosts.length, loading: true, sum: "" };
        });
        this.price = data.price_total_page ? Number(data.price_total_page).toFixed(2) : 0;
        this.totalPrice = data.price_total ? Number(data.price_total).toFixed(2) : 0;
      },
      async loadOrderCommission(load, params, requestId) {
        const rows = this.orderTableData;
        try {
          const { data } = await load(params);
          if (requestId !== this.orderListRequest) return;
          if (data.status !== 200) {
            this.$message.error(data.msg || this.$lang.request_failed);
            return;
          }
          const byId = new Map((data.list || []).map(row => [String(row.id), row]));
          for (const row of rows) {
            const commission = byId.get(String(row.id));
            if (commission) {
              const { sum, sum1, sum2, flag, ladder } = commission;
              Object.entries({ sum, sum1, sum2, flag, ladder }).forEach(([key, value]) => this.$set(row, key, value));
            }
          }
        } catch (error) {
          if (requestId === this.orderListRequest && !error?.__CANCEL__) this.$message.error(this.$lang.request_failed);
        } finally {
          if (requestId === this.orderListRequest) rows.forEach(row => { row.loading = false; });
        }
      },
      showOrderHosts(row) {
        this.hostDetails = row.id;
      },
      closeOrderHosts() {
        this.hostDetails = null;
      }
    }
  };

  exports.default = {
    props: {
      orderId: { type: [Number, String], required: true },
      supplier: Boolean,
      supplierId: [Number, String]
    },
    data() {
      return { requestId: 0, hosts: [], count: 0, page: 1, limit: 20, loading: true, error: "" };
    },
    created() {
      this.loadPage(1);
    },
    beforeDestroy() {
      this.requestId++;
    },
    methods: {
      async loadPage(page) {
        const requestId = ++this.requestId;
        this.page = page;
        this.hosts = [];
        this.loading = true;
        this.error = "";
        const params = { id: this.orderId, page, limit: this.limit };
        if (this.supplier && this.supplierId) params.zjmf_api_id = this.supplierId;
        try {
          const { data } = await request({
            url: this.supplier ? "zjmf_finance_api/order_hosts" : "order/hosts",
            params,
            localStatuses: [401, 403, 404, 422, 500]
          });
          if (requestId !== this.requestId) return;
          if (data.status === 200) {
            this.hosts = data.data.list;
            this.count = data.data.count;
          } else {
            this.error = data.msg || this.$lang.request_failed;
          }
        } catch (error) {
          if (requestId === this.requestId) this.error = this.$lang.request_failed;
        } finally {
          if (requestId === this.requestId) this.loading = false;
        }
      },
      close() {
        this.requestId++;
        this.$emit("close");
      }
    },
    render: __adminRender0,
    staticRenderFns: __adminStaticRenderFns0
  };
}
</script>
