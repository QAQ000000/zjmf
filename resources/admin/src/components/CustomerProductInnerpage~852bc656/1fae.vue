<script>
// Baseline module 1fae in js/CustomerProductInnerpage~852bc656.b171e124.js:1:130
// Render 0 provenance: Vue compiler rejected template: duplicate attribute: v-if
export default function (e, t, a) {
  "use strict";

  var s = function () {
      var e = this,
        t = e.$createElement,
        a = e._self._c || t;
      return a("div", {}, [a("el-dialog", e._g(e._b({
        attrs: {
          width: "1100px"
        },
        on: {
          open: e.onOpen,
          close: e.onClose
        }
      }, "el-dialog", e.$attrs, !1), e.$listeners), [a("div", {
        staticClass: "selectLimit "
      }, [a("el-input", {
        staticClass: "mb-10",
        style: {
          width: "230px"
        },
        attrs: {
          size: "small",
          clearable: "",
          placeholder: e.$lang.IP_search
        },
        on: {
          clear: e.getupperTable
        },
        model: {
          value: e.search.in_ip,
          callback: function (t) {
            e.$set(e.search, "in_ip", t);
          },
          expression: "search.in_ip"
        }
      }), a("el-select", {
        staticClass: "mb-10 ml-10",
        staticStyle: {
          width: "200px"
        },
        attrs: {
          size: "small",
          placeholder: e.$lang.supplier,
          filterable: "",
          clearable: ""
        },
        on: {
          clear: e.changeSupplierClear,
          change: e.changeSupplier
        },
        model: {
          value: e.supplierSelect,
          callback: function (t) {
            e.supplierSelect = t;
          },
          expression: "supplierSelect"
        }
      }, e._l(e.supplierOptions, function (e, t) {
        return a("el-option", {
          key: t,
          attrs: {
            label: e.name,
            value: e.id
          }
        });
      }), 1)], 1), a("el-row", {
        attrs: {
          gutter: 15
        }
      }, [[a("el-table", {
        staticStyle: {
          width: "100%"
        },
        attrs: {
          data: e.tableData
        }
      }, [a("div", {
        attrs: {
          slot: "empty"
        },
        slot: "empty"
      }, [!e.tableData.length && e.tableLoading ? a("span", [a("i", {
        staticClass: "el-icon-loading"
      }), e._v(" " + e._s(e.$lang.load_data) + " ")]) : e._e(), e.tableData.length || e.tableLoading ? e._e() : a("span", [e._v(e._s(e.$lang.no_data))])]), a("el-table-column", {
        attrs: {
          prop: "power_status",
          label: e.$lang.power_supply,
          width: "50px",
          align: "center"
        },
        scopedSlots: e._u([{
          key: "default",
          fn: function (t) {
            var s = t.row;
            return [s.loading ? a("span", [a("i", {
              staticClass: "el-icon-loading"
            })]) : e._e(), s.loading ? e._e() : a("span", {
              staticStyle: {
                cursor: "pointer"
              },
              on: {
                click: function (t) {
                  return e.refreshStatus(s);
                }
              }
            }, ["on" === s.power_status ? a("span", [a("el-tooltip", {
              staticClass: "item",
              attrs: {
                transition: "el-zoom-in-top",
                effect: "light",
                content: e.$lang.starting_up,
                placement: "bottom"
              }
            }, [a("svg", {
              staticClass: "icon",
              staticStyle: {
                width: "16px",
                height: "16px"
              },
              attrs: {
                "aria-hidden": "true"
              }
            }, [a("use", {
              attrs: {
                "xlink:href": "#icon-kaiji"
              }
            })])])], 1) : "off" === s.power_status ? a("span", [a("el-tooltip", {
              staticClass: "item",
              attrs: {
                transition: "el-zoom-in-top",
                effect: "light",
                content: e.$lang.shutdown,
                placement: "bottom"
              }
            }, [a("svg", {
              staticClass: "icon",
              staticStyle: {
                width: "16px",
                height: "16px"
              },
              attrs: {
                "aria-hidden": "true"
              }
            }, [a("use", {
              attrs: {
                "xlink:href": "#icon-guanji"
              }
            })])])], 1) : "error" === s.power_status ? a("span", [a("el-tooltip", {
              staticClass: "item",
              attrs: {
                transition: "el-zoom-in-top",
                effect: "light",
                content: e.$lang.mistake,
                placement: "bottom"
              }
            }, [a("svg", {
              staticClass: "icon",
              staticStyle: {
                width: "16px",
                height: "16px"
              },
              attrs: {
                "aria-hidden": "true"
              }
            }, [a("use", {
              attrs: {
                "xlink:href": "#icon-cuowu"
              }
            })])])], 1) : a("span", [a("el-tooltip", {
              staticClass: "item",
              attrs: {
                transition: "el-zoom-in-top",
                effect: "light",
                content: e.$lang.unknown,
                placement: "bottom"
              }
            }, [a("svg", {
              staticClass: "icon",
              staticStyle: {
                width: "16px",
                height: "16px"
              },
              attrs: {
                "aria-hidden": "true"
              }
            }, [a("use", {
              attrs: {
                "xlink:href": "#icon-weizhi-copy"
              }
            })])])], 1)])];
          }
        }])
      }), a("el-table-column", {
        attrs: {
          prop: "ip",
          label: "IP",
          width: "110"
        },
        scopedSlots: e._u([{
          key: "default",
          fn: function (t) {
            return [t.row.ips ? a("el-popover", {
              attrs: {
                placement: "bottom",
                trigger: "hover"
              }
            }, [e._l(t.row.ip, function (t, s) {
              return a("div", {
                key: s,
                staticStyle: {
                  display: "flex",
                  "justify-content": "center"
                }
              }, [a("span", [e._v(e._s(t.ip))]), a("span", {
                directives: [{
                  name: "clipboard",
                  rawName: "v-clipboard",
                  value: t.ip,
                  expression: "item.ip"
                }, {
                  name: "clipboard",
                  rawName: "v-clipboard:success",
                  value: e.onCopy,
                  expression: "onCopy",
                  arg: "success"
                }, {
                  name: "clipboard",
                  rawName: "v-clipboard:error",
                  value: e.onError,
                  expression: "onError",
                  arg: "error"
                }],
                staticClass: "el-icon-copy-document copyIp"
              })]);
            }), a("span", {
              attrs: {
                slot: "reference"
              },
              slot: "reference"
            }, [a("el-link", {
              on: {
                click: function (a) {
                  return e.goIP(t.row);
                }
              }
            }, [e._v(e._s(t.row.in_ip + "(" + t.row.ipcount + ")"))])], 1)], 2) : a("span", [t.row.ipcount > 1 ? a("span", [e._v(e._s(t.row.in_ip + "(" + t.row.ipcount + ")"))]) : a("el-link", {
              on: {
                click: function (a) {
                  return e.goIP(t.row);
                }
              }
            }, [e._v(e._s("" + t.row.in_ip))])], 1)];
          }
        }])
      }), a("el-table-column", {
        attrs: {
          prop: "pz",
          label: e.$lang.configuration
        }
      }), a("el-table-column", {
        attrs: {
          prop: "root",
          label: e.$lang.user_name_password,
          width: "140"
        },
        scopedSlots: e._u([{
          key: "default",
          fn: function (t) {
            var s = t.row;
            return [a("span", [e._v(" " + e._s(s.username) + e._s(s.username ? "/" + s.password : "-") + " ")])];
          }
        }])
      }), a("el-table-column", {
        attrs: {
          prop: "uname",
          label: e.$lang.upstream
        }
      }), a("el-table-column", {
        attrs: {
          prop: "ipmi",
          label: "IPMI"
        }
      }), a("el-table-column", {
        attrs: {
          prop: "ipmijq",
          label: e.$lang.IPMI_authentication
        }
      }), a("el-table-column", {
        attrs: {
          prop: "total",
          label: e.$lang.cost,
          width: "80px"
        }
      }), a("el-table-column", {
        attrs: {
          prop: "names",
          label: e.$lang.affiliated_customer_product,
          sortable: "",
          width: "200px"
        },
        scopedSlots: e._u([{
          key: "default",
          fn: function (t) {
            var s = t.row;
            return [s.name ? (s.cname + s.name).toString().length < 14 ? a("el-link", {
              style: {
                color: s.domainstatus.color
              },
              on: {
                click: function (t) {
                  return e.goProduct(s);
                }
              }
            }, [a("span", [e._v(" " + e._s(s.cname) + " " + e._s(s.name ? "-" + s.name : "") + " ")])]) : a("el-tooltip", {
              staticClass: "item",
              attrs: {
                transition: "el-zoom-in-center",
                effect: "light",
                placement: "right"
              }
            }, [a("div", {
              attrs: {
                slot: "content"
              },
              slot: "content"
            }, [e._v(e._s(s.cname)), a("br"), a("br"), e._v(e._s(s.name ? "" + s.name : ""))]), a("el-link", {
              style: {
                color: s.domainstatus.color
              },
              on: {
                click: function (t) {
                  return e.goProduct(s);
                }
              }
            }, [a("span", [e._v(" " + e._s((s.cname + (s.name ? "-" + s.name : "")).substring(0, 14)) + "... ")])])], 1) : a("span", [e._v("-")])];
          }
        }])
      }), a("el-table-column", {
        attrs: {
          prop: "nextduedate",
          label: e.$lang.due_time,
          width: "90px",
          align: "center"
        },
        scopedSlots: e._u([{
          key: "default",
          fn: function (t) {
            return [a("span", [e._v(e._s(t.row.paid_time ? e.$moment(1e3 * t.row.paid_time).format("YYYY-MM-DD") : "-"))])];
          }
        }])
      }), a("el-table-column", {
        attrs: {
          label: e.$lang.operate,
          width: "70",
          align: "center"
        },
        scopedSlots: e._u([{
          key: "default",
          fn: function (t) {
            var s = t.row;
            return [s.names ? a("span", [a("el-button", {
              staticClass: "span-danger",
              attrs: {
                size: "mini",
                type: "text"
              },
              on: {
                click: function (t) {
                  return e.makeFree(s);
                }
              }
            }, [e._v(e._s(e.$lang.free))])], 1) : a("span", [a("el-button", {
              staticClass: "span-primary",
              attrs: {
                size: "mini",
                type: "text"
              },
              on: {
                click: function (t) {
                  return e.distribution(s);
                }
              }
            }, [e._v(e._s(e.$lang.distribution))])], 1)];
          }
        }])
      })], 1), a("el-pagination", {
        attrs: {
          "current-page": e.search.page,
          "page-sizes": [10, 15, 20, 25, 50, 100],
          "page-size": e.search.limit,
          layout: "total, sizes, prev, pager, next, jumper",
          total: e.total
        },
        on: {
          "size-change": e.handleSizeChange,
          "current-change": e.getupperTable,
          "update:currentPage": function (t) {
            return e.$set(e.search, "page", t);
          },
          "update:current-page": function (t) {
            return e.$set(e.search, "page", t);
          },
          "update:pageSize": function (t) {
            return e.$set(e.search, "limit", t);
          },
          "update:page-size": function (t) {
            return e.$set(e.search, "limit", t);
          }
        }
      })]], 2)], 1)], 1);
    },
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
