// Baseline module 114e in js/CustomerAbstractOld~f71cff67.bf42fcb2.js:1:189
export default function (t, e, n) {
  "use strict";

  n.r(e);
  var a = __adminRender0,
    r = __adminStaticRenderFns0,
    s = (n("a9e3"), n("96cf"), n("1da1")),
    o = n("f6b0"),
    i = n("78e3"),
    c = n("7ded"),
    l = {
      data: function () {
        return {
          id: this.$route.query.id,
          summary: {},
          invoices: {},
          intotal: "",
          outtotal: "",
          income: "",
          credit: "",
          host_server: {},
          other_info: {},
          hosts: [],
          certificationInfo: {},
          hasCertificationInfo: !1,
          dialogVisible: !1,
          rechargeAmount: 0
        };
      },
      filters: {
        statusFilter: function (t) {
          switch (t) {
            case 1:
              return "已认证";
            case 2:
              return "未通过";
            case 3:
              return "待审核";
            case 4:
              return "已提交资料";
          }
        }
      },
      methods: {
        getData: function () {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function e() {
            var n, a, r;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(o["t"])(t.id);
                case 2:
                  if (n = e.sent, a = n.data, 404 === a.status && (t.$message.error(a.msg), t.$router.push("/customer-list")), 200 === a.status) {
                    e.next = 7;
                    break;
                  }
                  return e.abrupt("return", !1);
                case 7:
                  for (r in t.summary = a.summary, a.invoices) "draft" !== r && "overdue" !== r && "collections" !== r && (t.invoices[r] = a.invoices[r]);
                  t.intotal = a.intotal, t.outtotal = a.outtotal, t.income = a.income, t.credit = a.credit, t.host_server = a.host_server, t.other_info = a.other_info, t.hosts = a.hosts ? a.hosts.reverse() : a.hosts, t.$store.dispatch("addcustomerInfo", a.summary);
                case 17:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        toShopping: function () {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function e() {
            var n, a;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(o["w"])(t.id);
                case 2:
                  n = e.sent, a = n.data, 200 !== a.status ? t.$message.error(a.msg) : localStorage.setItem("OrfLcI2IqQItv0vS", a.jwt);
                case 5:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        setToken: function () {},
        getCommon: function () {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function e() {
            var n, a;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(c["b"])();
                case 2:
                  n = e.sent, a = n.data, 200 !== a.status ? t.$message.error(a.msg) : localStorage.setItem("common", JSON.stringify(a.data));
                case 5:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        personDetail: function () {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function e() {
            var n, a;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(o["z"])(t.$route.query.id);
                case 2:
                  n = e.sent, a = n.data, 200 !== a.status ? (t.$message.error(a.msg), t.hasCertificationInfo = !1) : (t.certificationInfo = a.certifi_message, t.hasCertificationInfo = !0);
                case 5:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        addBillHandleClick: function () {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function e() {
            var n, a;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(o["c"])({
                    uid: t.id
                  });
                case 2:
                  n = e.sent, a = n.data, 200 !== a.status ? t.$message.error(a.msg) : (t.$message.success(a.msg), setTimeout(function () {
                    t.$router.push({
                      path: "/bill-detail",
                      query: {
                        id: a.invoice_id,
                        uid: t.id
                      }
                    });
                  }, 500));
                case 5:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        creatBillHandleClick: function () {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function e() {
            var n, a;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(o["b"])({
                    uid: Number(t.id),
                    amount: t.rechargeAmount
                  });
                case 2:
                  n = e.sent, a = n.data, 200 !== a.status ? t.$message.error(a.msg) : (t.$message.success(a.msg), t.dialogVisible = !1, t.$router.push({
                    path: "/customer-view/bill",
                    query: {
                      id: t.id
                    }
                  }));
                case 5:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        toBalance: function () {
          var t = this.$baseUrl + "/#/balance-details1?id=" + this.id;
          window.open(t, "balance", "height=800,width=1800,top=0,left=0,toolbar=no,menubar=no,scrollbars=no, resizable=no,location=yes, status=no");
        },
        goToProduct: function (t) {
          this.$router.push({
            name: "productInnerpage",
            query: {
              id: this.id,
              hid: t
            }
          });
        },
        closeCustomer: function () {
          var t = this;
          this.$confirm(this.$lang.close_account, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(Object(s["a"])(regeneratorRuntime.mark(function e() {
            var n, a;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(o["h"])(t.id);
                case 2:
                  if (n = e.sent, a = n.data, 200 === a.status) {
                    e.next = 6;
                    break;
                  }
                  return e.abrupt("return", !1);
                case 6:
                  t.$message({
                    type: "success",
                    message: t.$lang.close_success
                  });
                case 7:
                case "end":
                  return e.stop();
              }
            }, e);
          }))).catch(function () {
            t.$message({
              type: "info",
              message: "".concat(t.$lang.cancel_operation)
            });
          });
        },
        deleteCustomer: function () {
          var t = this;
          this.$confirm(this.$lang.delete_account, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(Object(s["a"])(regeneratorRuntime.mark(function e() {
            var n, a;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(o["m"])(t.id);
                case 2:
                  if (n = e.sent, a = n.data, 200 === a.status) {
                    e.next = 6;
                    break;
                  }
                  return e.abrupt("return", !1);
                case 6:
                  t.$message({
                    type: "success",
                    message: t.$lang.delete_success
                  }), t.$router.push({
                    name: "customerList"
                  });
                case 8:
                case "end":
                  return e.stop();
              }
            }, e);
          }))).catch(function () {
            t.$message({
              type: "info",
              message: t.$lang.cancel_operation
            });
          });
        },
        changeStatus: function () {
          var t = this,
            e = 2 === this.certificationInfo.status ? this.$lang.certified : this.$lang.not_pass;
          this.$confirm(e, this.$lang.update_realname_state, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(function () {
            Object(i["e"])({
              uid: t.id,
              type: t.certificationInfo.type,
              status: 2 === t.certificationInfo.status ? 1 : 2
            }).then(function (e) {
              200 !== e.data.status ? t.$message.error(e.data.msg) : (t.$message.success(e.data.msg), t.personDetail());
            });
          }).catch(function () {});
        }
      },
      created: function () {
        this.getData(), this.personDetail();
      }
    },
    u = l,
    _ = (n("06e7"), n("2877")),
    d = Object(_["a"])(u, a, r, !1, null, "2cf09ed4", null);
  e["default"] = d.exports;
}
