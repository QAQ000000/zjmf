// Baseline module 50b8 in js/CustomerGroup~31ecd969.2f2be872.js:1:193
export default function (t, e, a) {
  "use strict";

  a.r(e);
  var r = __adminRender0,
    n = __adminStaticRenderFns0,
    s = (a("b0c0"), a("a9e3"), a("ac1f"), a("841c"), a("96cf"), a("1da1")),
    o = a("a27e");
  function i() {
    return Object(o["a"])({
      url: "client_group"
    });
  }
  function l(t) {
    return Object(o["a"])({
      url: "client_group",
      method: "post",
      data: t
    });
  }
  function u(t) {
    return Object(o["a"])({
      url: "client_group/" + t.group_id,
      method: "put",
      data: t
    });
  }
  function c(t) {
    return Object(o["a"])({
      url: "client_group/" + t,
      method: "delete"
    });
  }
  function d(t, e, a, r) {
    return Object(o["a"])({
      url: "product/productgroup",
      params: {
        page: t,
        limit: e,
        group_name: a,
        order: r,
        sort: "desc"
      }
    });
  }
  function p() {
    return Object(o["a"])({
      url: "product/add_productgrouppage"
    });
  }
  function m(t) {
    return Object(o["a"])({
      url: "product/add_productgroup",
      method: "post",
      data: t
    });
  }
  function g(t) {
    return Object(o["a"])({
      url: "product/del_productgroup",
      method: "delete",
      data: {
        id: t
      }
    });
  }
  function h(t) {
    return Object(o["a"])({
      url: "product/edit_productgrouppage",
      params: {
        id: t
      }
    });
  }
  function f(t) {
    return Object(o["a"])({
      url: "product/edit_productgroup",
      method: "post",
      data: t
    });
  }
  function b() {
    return Object(o["a"])({
      url: "product/zklist_page"
    });
  }
  function _(t) {
    return Object(o["a"])({
      url: "product/edit_userproductgroup",
      method: "post",
      data: t
    });
  }
  var v = {
      metaInfo: {
        title: window.zjmf_cw_lang.customer_grouping_and_discounts
      },
      data: function () {
        return {
          tableLoading02: !1,
          tableLoading: !1,
          scrollWidth: 0,
          loopTdWidth: "47%",
          isFirstEdit: !1,
          isFirstAdd: !1,
          customerGroupTableData: [],
          addCustomerArray: {
            id: "",
            name: "",
            color: "",
            discounts: "",
            immunity: !1,
            splitBill: !1
          },
          addDialogVisible: !1,
          btnLoading: !1,
          search: {
            input: ""
          },
          row: {},
          isAdd: !1,
          isEdit: !1,
          addProVis: !1,
          activeName: "first",
          tableData: [],
          formData: {
            group_name: null,
            pids: []
          },
          rules: {
            group_name: [{
              required: !0,
              message: this.$lang.enter_a_group_name,
              trigger: "blur"
            }],
            pids: [{
              required: !0,
              message: this.$lang.select_a_product_set,
              trigger: "change"
            }]
          },
          pidsOptions: [],
          total: 0,
          limit: Number(localStorage.getItem("limit")) || 50,
          currentPage: 1,
          type: null,
          header: [],
          discountData: [{
            child: []
          }],
          typeOptions: [{
            label: this.$lang.no,
            value: 0
          }, {
            label: this.$lang.percentage,
            value: 1
          }, {
            label: this.$lang.fixed_amount,
            value: 2
          }]
        };
      },
      methods: {
        openDoc: function () {
          open("https://www.idcsmart.com/wiki_list/661.html");
        },
        changeTypr: function (t, e) {
          var a = this;
          return Object(s["a"])(regeneratorRuntime.mark(function r() {
            var n, s, o;
            return regeneratorRuntime.wrap(function (r) {
              while (1) switch (r.prev = r.next) {
                case 0:
                  return 1 === t.type && t.bates >= 100 && (t.bates = 100), n = {
                    id: t.id,
                    type: t.type,
                    bates: null === t.bates ? 1 : t.bates,
                    products: e.products,
                    user: t.user
                  }, r.next = 4, _(n);
                case 4:
                  s = r.sent, o = s.data, 200 !== o.status ? (a.$message.error(o.msg), a.getDiscount()) : (a.$message.success(o.msg), a.getDiscount());
                case 7:
                case "end":
                  return r.stop();
              }
            }, r);
          }))();
        },
        getDiscount: function () {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function e() {
            var a, r;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, b();
                case 2:
                  a = e.sent, r = a.data, t.discountData = r.clientsgroup, t.header = r.clientsgroup1;
                case 6:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        handleSizeChange: function (t) {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function a() {
            var r, n;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return e.limit = t, a.next = 3, d(e.currentPage, e.limit);
                case 3:
                  if (r = a.sent, n = r.data, 200 === n.status) {
                    a.next = 8;
                    break;
                  }
                  return e.$message.error(n.msg), a.abrupt("return");
                case 8:
                  e.total = n.total, e.tableData = n.list;
                case 10:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        currentChange: function (t) {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function a() {
            var r, n;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return e.currentPage = t, a.next = 3, d(e.currentPage, e.limit);
                case 3:
                  if (r = a.sent, n = r.data, 200 === n.status) {
                    a.next = 8;
                    break;
                  }
                  return e.$message.error(e.$lang.something_error), a.abrupt("return");
                case 8:
                  e.total = n.total, e.tableData = n.list;
                case 10:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        editPro: function (t) {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function a() {
            var r, n;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return e.isEdit = !0, e.row = t, a.next = 4, h(t.id);
                case 4:
                  r = a.sent, n = r.data, e.pidsOptions = n.data.group, e.formData = n.data.spg, e.addProVis = !0;
                case 9:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        delPro: function (t) {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function a() {
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  e.$confirm(e.$lang.group_will_delete, e.$lang.hint, {
                    confirmButtonText: e.$lang.confirm,
                    cancelButtonText: e.$lang.cancel,
                    type: "warning"
                  }).then(function () {
                    g(t.id).then(function (t) {
                      200 !== t.data.status ? e.$message.error(t.data.msg) : (e.$message.success(e.$lang.group_has_been_deleted), e.getData(), e.getProduct(), e.getDiscount());
                    });
                  }).catch(function () {});
                case 1:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        onOpen: function () {},
        onClose: function () {
          this.addProVis = !1, this.isAdd = !1, this.isEdit = !1, this.$refs.elForm.resetFields(), this.formData = {
            group_name: null,
            pids: []
          };
        },
        close: function () {
          this.addProVis = !1, this.$emit("update:visible", !1), this.$refs.elForm.resetFields(), this.formData = {
            group_name: null,
            pids: []
          };
        },
        handelConfirm: function () {
          var t = this;
          this.isAdd ? this.$refs.elForm.validate(function () {
            var e = Object(s["a"])(regeneratorRuntime.mark(function e(a) {
              var r, n;
              return regeneratorRuntime.wrap(function (e) {
                while (1) switch (e.prev = e.next) {
                  case 0:
                    if (a) {
                      e.next = 2;
                      break;
                    }
                    return e.abrupt("return", !1);
                  case 2:
                    return e.next = 4, m(t.formData);
                  case 4:
                    r = e.sent, n = r.data, 200 !== n.status ? (t.$message.error(n.msg), t.getData(), t.getProduct(), t.getDiscount()) : (t.$message.success(n.msg), t.getData(), t.getProduct(), t.getDiscount(), t.onClose());
                  case 7:
                  case "end":
                    return e.stop();
                }
              }, e);
            }));
            return function (t) {
              return e.apply(this, arguments);
            };
          }()) : this.isEdit && this.$refs.elForm.validate(function () {
            var e = Object(s["a"])(regeneratorRuntime.mark(function e(a) {
              var r, n, s;
              return regeneratorRuntime.wrap(function (e) {
                while (1) switch (e.prev = e.next) {
                  case 0:
                    if (a) {
                      e.next = 2;
                      break;
                    }
                    return e.abrupt("return", !1);
                  case 2:
                    return r = {
                      id: t.row.id,
                      group_name: t.formData.group_name,
                      pids: t.formData.pids
                    }, e.next = 5, f(r);
                  case 5:
                    n = e.sent, s = n.data, 200 !== s.status ? (t.$message.error(s.msg), t.getData(), t.getProduct(), t.getDiscount()) : (t.$message.success(s.msg), t.getData(), t.getProduct(), t.getDiscount(), t.onClose(), t.row = {});
                  case 8:
                  case "end":
                    return e.stop();
                }
              }, e);
            }));
            return function (t) {
              return e.apply(this, arguments);
            };
          }()), this.getDiscount();
        },
        addProduct: function () {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function e() {
            var a, r;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return t.isAdd = !0, e.next = 3, p();
                case 3:
                  a = e.sent, r = a.data, t.pidsOptions = r.data.group, t.addProVis = !0;
                case 7:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        getProduct: function () {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function e() {
            var a, r;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return t.tableLoading02 = !0, e.next = 3, d(t.currentPage, t.limit);
                case 3:
                  a = e.sent, r = a.data, 200 !== r.status ? t.$message.error(r.msg) : (t.tableLoading02 = !1, t.total = r.total, t.tableData = r.list);
                case 6:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        onFirstOpen: function () {},
        addGroupVis: function () {
          this.isFirstAdd = !0, this.addDialogVisible = !0;
        },
        pickerColor: function (t) {
          this.addCustomerArray.color = t;
        },
        getData: function () {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function e() {
            var a, r;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return t.tableLoading = !0, e.next = 3, i();
                case 3:
                  if (a = e.sent, r = a.data, 200 === r.status) {
                    e.next = 9;
                    break;
                  }
                  return t.$message.error(r.msg), t.tableLoading = !1, e.abrupt("return");
                case 9:
                  t.tableLoading = !1, t.customerGroupTableData = r.data;
                case 11:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        groupEdit: function (t) {
          this.idFirstEdit = !0, this.addDialogVisible = !0, this.addCustomerArray.id = t.id, this.addCustomerArray.name = t.group_name, this.addCustomerArray.color = null === t.group_colour ? "" : t.group_colour, this.addCustomerArray.discounts = null === t.discount_percent ? "" : t.discount_percent, 1 === t.susptermexempt ? this.addCustomerArray.immunity = !0 : 0 !== t.susptermexempt && null !== t.susptermexempt || (this.addCustomerArray.immunity = !1), 1 === t.separateinvoices ? this.addCustomerArray.splitBill = !0 : 0 !== t.separateinvoices && null !== t.separateinvoices || (this.addCustomerArray.splitBill = !1);
        },
        deletePrompt: function (t) {
          var e = this,
            a = t.id;
          this.$confirm(this.$lang.whether_to_delete_group, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(Object(s["a"])(regeneratorRuntime.mark(function t() {
            var r, n;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, c(a);
                case 2:
                  r = t.sent, n = r.data, 200 === n.status ? (e.getData(), e.getProduct(), e.getDiscount(), e.$message.success(n.msg)) : e.$message.error(n.msg);
                case 5:
                case "end":
                  return t.stop();
              }
            }, t);
          }))).catch(function () {});
        },
        addGroup: function (t, e) {
          var a = this;
          return Object(s["a"])(regeneratorRuntime.mark(function r() {
            var n, s;
            return regeneratorRuntime.wrap(function (r) {
              while (1) switch (r.prev = r.next) {
                case 0:
                  return a.btnLoading = !0, r.next = 3, l(t);
                case 3:
                  n = r.sent, s = n.data, 201 === s.status && (a.$message({
                    message: a.$lang.add_group_success,
                    type: "success"
                  }), a.getData(), a.getProduct(), a.getDiscount(), a.addDialogVisible = !1, a.$refs[e].resetFields()), a.btnLoading = !1;
                case 7:
                case "end":
                  return r.stop();
              }
            }, r);
          }))();
        },
        eidGroup: function (t, e) {
          var a = this;
          return Object(s["a"])(regeneratorRuntime.mark(function r() {
            var n, s;
            return regeneratorRuntime.wrap(function (r) {
              while (1) switch (r.prev = r.next) {
                case 0:
                  return a.btnLoading = !0, r.next = 3, u(t);
                case 3:
                  n = r.sent, s = n.data, 203 === s.status && (a.$message({
                    message: a.$lang.modify_group_success,
                    type: "success"
                  }), a.getData(), a.getProduct(), a.getDiscount(), a.addDialogVisible = !1, a.$refs[e].resetFields()), a.btnLoading = !1;
                case 7:
                case "end":
                  return r.stop();
              }
            }, r);
          }))();
        },
        groupAdd: function (t) {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function a() {
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  e.$refs[t].validate(function (a) {
                    if (!a) return !1;
                    var r = {
                      group_id: "" === e.addCustomerArray.id ? void 0 : e.addCustomerArray.id,
                      group_name: e.addCustomerArray.name,
                      group_colour: e.addCustomerArray.color,
                      discount_percent: e.addCustomerArray.discounts,
                      susptermexempt: !0 === e.addCustomerArray.immunity ? 1 : 0,
                      separateinvoices: !0 === e.addCustomerArray.splitBill ? 1 : 0
                    };
                    "" === e.addCustomerArray.id ? e.addGroup(r, t) : e.eidGroup(r, t), e.getDiscount();
                  });
                case 1:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        cancel: function () {
          this.addDialogVisible = !1, this.isFirstEdit = !1, this.isFirstAdd = !1, this.addCustomerArray = {
            color: "",
            discounts: "",
            id: "",
            immunity: !1,
            name: "",
            splitBill: !1
          }, this.$refs.addCustomerArray.resetFields();
        },
        closed: function () {
          this.addDialogVisible = !1, this.addCustomerArray = {
            color: "",
            discounts: "",
            id: "",
            immunity: !1,
            name: "",
            splitBill: !1
          }, this.$refs.addCustomerArray.resetFields(), this.isFirstEdit = !1, this.isFirstAdd = !1;
        }
      },
      created: function () {
        this.getData(), this.getProduct(), this.getDiscount();
      },
      mounted: function () {
        var t = this;
        window.onresize = function () {
          return function () {
            t.scrollWidth = document.body.clientWidth;
          }();
        };
      },
      watch: {
        "search.input": {
          handler: function () {
            var t = this;
            this.search.timer && clearTimeout(this.search.timer), this.search.timer = setTimeout(Object(s["a"])(regeneratorRuntime.mark(function e() {
              var a, r;
              return regeneratorRuntime.wrap(function (e) {
                while (1) switch (e.prev = e.next) {
                  case 0:
                    return t.currentPage = 1, e.next = 3, d(t.currentPage, t.limit, t.search.input);
                  case 3:
                    a = e.sent, r = a.data, 200 !== r.status ? t.$message.error(r.msg) : (t.tableData = r.list, t.total = r.total);
                  case 6:
                  case "end":
                    return e.stop();
                }
              }, e);
            })), 200);
          },
          deep: !0
        },
        scrollWidth: {
          handler: function (t, e) {
            this.loopTdWidth = t > 786 ? "50%" : "100%";
          },
          immediate: !0
        }
      }
    },
    y = v,
    $ = (a("e22a"), a("2877")),
    w = Object($["a"])(y, r, n, !1, null, "4cbdc738", null);
  e["default"] = w.exports;
}
