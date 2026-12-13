<script>
// Baseline module 1fae in js/CustomerProductInnerpage~852bc656.b171e124.js:1:130
// Render 0 provenance: Vue compiler rejected template: duplicate attribute: v-if
export default function (e, t, a) {
  "use strict";

  // @include ./server-distribution/distribution-render.js
    l = [],
    o = (a("a9e3"), a("ac1f"), a("841c"), a("96cf"), a("1da1")),
    r = a("dc57"),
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
        refreshRow: function (e) {
          var t = this;
          return Object(o["a"])(regeneratorRuntime.mark(function a() {
            var s, l;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return e.loading = !0, a.next = 3, Object(i["A"])(e.id);
                case 3:
                  if (s = a.sent, l = s.data, 200 === l.status) {
                    a.next = 9;
                    break;
                  }
                  return t.$message.error(l.msg), e.loading = !1, a.abrupt("return");
                case 9:
                  e.loading = !1;
                case 10:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        dcimRefreshRow: function (e) {
          var t = this;
          return Object(o["a"])(regeneratorRuntime.mark(function a() {
            var s, l;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return e.loading = !0, a.next = 3, Object(i["i"])(e.id);
                case 3:
                  if (s = a.sent, l = s.data, 200 === l.status) {
                    a.next = 9;
                    break;
                  }
                  return t.$message.error(l.msg), e.loading = !1, a.abrupt("return");
                case 9:
                  e.loading = !1;
                case 10:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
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
        makeFree: function (e) {
          var t = this;
          return Object(o["a"])(regeneratorRuntime.mark(function a() {
            var s, l;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return a.next = 2, Object(n["b"])(e.id);
                case 2:
                  if (s = a.sent, l = s.data, 200 === l.status) {
                    a.next = 7;
                    break;
                  }
                  return t.$message.error(l.msg), a.abrupt("return");
                case 7:
                  t.$message.success(l.msg), t.distributionCb();
                case 9:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        distribution: function (e) {
          var t = this;
          return Object(o["a"])(regeneratorRuntime.mark(function a() {
            var s, l, o, r;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return s = t.$route.query.hid, l = {
                    id: e.id,
                    hid: s
                  }, a.next = 4, Object(n["a"])(l);
                case 4:
                  if (o = a.sent, r = o.data, 200 === r.status) {
                    a.next = 9;
                    break;
                  }
                  return t.$message.error(r.msg), a.abrupt("return");
                case 9:
                  t.$message.success(r.msg), t.distributionCb();
                case 11:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        handleSizeChange: function (e) {
          this.search.page = 1, this.getupperTable();
        },
        getupperTable: function () {
          var e = this;
          return Object(o["a"])(regeneratorRuntime.mark(function t() {
            var a, s, l, o;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.tableLoading = !0, t.next = 3, Object(n["d"])(e.search);
                case 3:
                  if (a = t.sent, s = a.data, 200 === s.status) {
                    t.next = 8;
                    break;
                  }
                  return e.$message.error(s.msg), t.abrupt("return");
                case 8:
                  for (l = 0; l < s.data.length; l++) o = s.data[l], o.loading = !1;
                  e.tableLoading = !1, e.tableData = s.data, e.total = s.total, e.supplierSelect = e.search.pid;
                case 13:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        getupperList: function () {
          var e = this;
          return Object(o["a"])(regeneratorRuntime.mark(function t() {
            var a, s, l;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return a = {
                    type: "all"
                  }, t.next = 3, Object(n["c"])(a);
                case 3:
                  if (s = t.sent, l = s.data, 200 === l.status) {
                    t.next = 8;
                    break;
                  }
                  return e.$message.error(l.msg), t.abrupt("return");
                case 8:
                  e.supplierOptions = l.data;
                case 9:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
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
