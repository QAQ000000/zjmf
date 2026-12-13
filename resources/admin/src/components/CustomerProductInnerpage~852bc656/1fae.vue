<script>
// Baseline module 1fae in js/CustomerProductInnerpage~852bc656.b171e124.js:1:130
// Render 0 provenance: Vue compiler rejected template: duplicate attribute: v-if
export default function (e, t, a) {
  "use strict";

  // @include ./server-distribution/distribution-render.js
    l = [],
    r = (a("a9e3"), a("ac1f"), a("841c"), a("dc57")),
    i = a("4e25"),
    n = a("8605"),
    c = {
      data: function () {
        return {
          tableLoading: !1,
          total: 0,
          search: {
            timer: null,
            pid: void 0,
            page: 1,
            limit: Number(localStorage.getItem("limit")) || 50,
            orderby: "id",
            sort: "desc",
            type: void 0,
            in_ip: ""
          },
          tableData: [],
          supplierOptions: [],
          manualInfo: {
            id: "",
            name: ""
          },
          supplierSelect: ""
        };
      },
      created: function () {
        var e = this;
        this.$eventBus.$on("busManualInfo", function (t) {
          e.manualInfo = t, e.search.pid = t.id;
        });
      },
      mounted: function () {},
      methods: {
        goIP: function (e) {
          this.$router.push({
            path: "/addOrEdit-resource",
            query: {
              id: e.id
            }
          });
        },
        refreshStatus: function (e) {
          "dcim_client" === e.control_mode ? this.dcimRefreshRow(e) : "ipmi" === e.control_mode ? this.refreshRow(e) : "not_support" === e.control_mode && this.$message.warning(this.$lang.refresh_not_supported);
        },
        async refreshRow(row) {
          row.loading = true;
          const {data} = await (0, i.A)(row.id);
          if (data.status !== 200) this.$message.error(data.msg);
          row.loading = false;
        },
        async dcimRefreshRow(row) {
          row.loading = true;
          const {data} = await (0, i.i)(row.id);
          if (data.status !== 200) this.$message.error(data.msg);
          row.loading = false;
        },
        goProduct: function (e) {
          var t = e.hostid;
          if (t === this.$route.query.hid) return this.$message.success(this.$lang.page_has_been), void (this.$parent.distributionVis = !1);
          this.$router.push({
            path: "/customer-view/product-innerpage",
            query: {
              id: e.uid,
              hid: t
            }
          });
        },
        distributionCb: function () {
          this.$emit("distribution-success", !0);
        },
        async makeFree(row) {
          const {data} = await (0, n.b)(row.id);
          if (data.status !== 200) {
            this.$message.error(data.msg);
            return;
          }
          this.$message.success(data.msg);
          this.distributionCb();
        },
        async distribution(row) {
          const hid = this.$route.query.hid;
          const {data} = await (0, n.a)({id: row.id, hid});
          if (data.status !== 200) {
            this.$message.error(data.msg);
            return;
          }
          this.$message.success(data.msg);
          this.distributionCb();
        },
        handleSizeChange: function (e) {
          this.search.page = 1, this.getupperTable();
        },
        async getupperTable() {
          this.tableLoading = true;
          const {data} = await (0, n.d)(this.search);
          if (data.status !== 200) {
            this.$message.error(data.msg);
            return;
          }
          for (let index = 0; index < data.data.length; index++) data.data[index].loading = false;
          this.tableLoading = false;
          this.tableData = data.data;
          this.total = data.total;
          this.supplierSelect = this.search.pid;
        },
        async getupperList() {
          const {data} = await (0, n.c)({type: "all"});
          if (data.status !== 200) {
            this.$message.error(data.msg);
            return;
          }
          this.supplierOptions = data.data;
        },
        changeSupplier: function (e) {
          this.search.pid = e, this.search.page = 1, this.tableData = [], this.getupperTable();
        },
        changeSupplierClear: function () {
          this.search.type = "all";
        },
        onOpen: function () {
          this.getupperList(), this.getupperTable();
        },
        onClose: function () {
          Object.assign(this, this.$options.data());
        },
        onCopy: Object(r["b"])(function (e) {
          this.$message.success(this.$lang.copy_IP_success);
        }),
        onError: Object(r["b"])(function () {
          this.$message.error(this.$lang.copy_IP_fail);
        })
      },
      computed: {},
      watch: {
        "search.in_ip": {
          handler: function () {
            var e = this;
            this.search.timer && clearTimeout(this.search.timer), this.search.timer = setTimeout(function () {
              e.getupperTable();
            }, 300);
          }
        }
      }
    },
    p = c,
    u = (a("92ef"), a("2877")),
    m = Object(u["a"])(p, s, l, !1, null, "fceb5584", null);
  t["a"] = m.exports;
}
</script>

<style scoped data-scope="data-v-fceb5584">
.selectLimit {
  width: 100%;
  min-height: 50px;
  -ms-flex-wrap: wrap;
  flex-wrap: wrap;
  -webkit-box-pack: end;
  -ms-flex-pack: end;
  justify-content: flex-end;
}
.selectLimit,::v-deep .el-dialog__header {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
}
::v-deep .el-dialog__header {
  background-color: #f5f4f7;
  border-bottom: 1px solid #ebeef6;
  padding: 0 22px;
  height: 50px;
  -webkit-box-sizing: border-box;
  box-sizing: border-box;
}
::v-deep .el-dialog__title {
  font-size: 14px;
  text-indent: 11px;
  position: relative;
}
::v-deep .el-dialog__title:before {
  content: "";
  display: block;
  width: 2px;
  height: 14px;
  background-color: #2f54ea;
  position: absolute;
  left: 0;
  top: 50%;
  -webkit-transform: translateY(-50%);
  transform: translateY(-50%);
}
</style>
