<script>
// Baseline module 29d6 in js/commodityManagement~31ecd969.d223acdd.js:1:460
// Render 0 provenance: Recompiled render differs from baseline at component.render[3][1].elements[3][4]
export default function (t, e, r) {
  "use strict";

  r.r(e);
  // @include ./commodity-management/commodity-list-and-profit-render.js
        // @include ./commodity-management/new-group-render.js
    a = [],
    o = (r("4160"), r("b0c0"), r("ac1f"), r("841c"), r("159b"), r("96cf"), r("1da1")),
    u = r("2118"),
    i = r("db75"),
    s = r("f421"),
    c = r("6a8e"),
    l = {
      data: function () {
        return {
          search: {
            keywords: ""
          },
          id: "",
          tableList: [],
          tableLoading: !1,
          expandRows: [],
          DialogVisiable: !1,
          formData: {
            name: "qweqwe",
            profit: "",
            name2: ""
          },
          rules: {
            profit: [{
              required: !0,
              message: this.$lang.please_enter_the_percentage_of_profit,
              trigger: "blur"
            }, {
              pattern: /^([1-9]|[1-9]\d|100)$/,
              message: this.$lang.number1_100_tips
            }],
            name2: [{
              required: !0,
              message: "请输入本地商品名称",
              trigger: "blur"
            }]
          },
          btnloding: !1,
          agentTableList: [{
            name: 11,
            name2: 22,
            input: !1,
            loading: !1
          }],
          createType: "1",
          addGroupDialogVisible: !1,
          btnLoading: !1,
          addGroupForm: {
            type: 1,
            name: "",
            headline: "",
            tagline: "",
            order_frm_tpl: void 0,
            tpl_type: "default",
            hidden: 0,
            is_resource: 1,
            id: void 0,
            gid: void 0,
            alias: "",
            zjmf_api_id: void 0,
            zjfm_api_id: void 0
          },
          addGroupRules: {
            gid: [{
              required: !0,
              message: "请选择一级分组",
              trigger: "change"
            }],
            name: [{
              required: !0,
              message: "请输入商品名称",
              trigger: "blur"
            }]
          },
          bmVerifyLoding: !1,
          isUsed: null,
          resourceFirstGroups: [],
          cart_themes: [],
          resource: void 0
        };
      },
      computed: {
        getUrl: function () {
          return window.location.origin + "/buy/";
        }
      },
      mounted: function () {
        this.getlist();
      },
      methods: {
        getGroupDialogData: function () {
          var t = this;
          return Object(o["a"])(regeneratorRuntime.mark(function e() {
            var r, n;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(s["w"])();
                case 2:
                  if (r = e.sent, n = r.data, 200 === n.status) {
                    e.next = 6;
                    break;
                  }
                  return e.abrupt("return", t.$message.error(n.msg));
                case 6:
                  t.resourceFirstGroups = n.data.resourceFirstGroups, t.cart_themes = n.data.cart_themes, t.resource = n.data.resource;
                case 9:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        bmVerify: function () {
          var t = this;
          return Object(o["a"])(regeneratorRuntime.mark(function e() {
            var r, n, a;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  if (!t.addGroupForm.alias) {
                    e.next = 10;
                    break;
                  }
                  return t.bmVerifyLoding = !0, r = {}, r = "1" === t.createType ? {
                    alias: t.addGroupForm.alias,
                    id: t.addGroupForm.id
                  } : {
                    alias: t.addGroupForm.alias
                  }, e.next = 6, Object(c["a"])(r);
                case 6:
                  n = e.sent, a = n.data, 200 !== a.status ? t.$message.error(a.msg) : (t.isUsed = a.data, t.bmVerifyLoding = !1), t.bmVerifyLoding = !1;
                case 10:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        addGroupSubmit: function (t) {
          var e = this;
          return Object(o["a"])(regeneratorRuntime.mark(function r() {
            return regeneratorRuntime.wrap(function (r) {
              while (1) switch (r.prev = r.next) {
                case 0:
                  e.$refs[t].validate(function () {
                    var t = Object(o["a"])(regeneratorRuntime.mark(function t(r) {
                      var n, a, o, u;
                      return regeneratorRuntime.wrap(function (t) {
                        while (1) switch (t.prev = t.next) {
                          case 0:
                            if (r) {
                              t.next = 2;
                              break;
                            }
                            return t.abrupt("return", !1);
                          case 2:
                            if ("default" === e.addGroupForm.tpl_type && (e.addGroupForm.order_frm_tpl = "default"), "1" != e.createType) {
                              t.next = 16;
                              break;
                            }
                            return e.addGroupForm.zjfm_api_id = e.resource, e.addGroupForm.is_upstream = "1", e.btnLoading = !0, t.next = 9, Object(s["p"])(e.addGroupForm);
                          case 9:
                            if (n = t.sent, a = n.data, 200 === a.status) {
                              t.next = 13;
                              break;
                            }
                            return t.abrupt("return", e.$message.error(a.msg));
                          case 13:
                            e.$message.success(a.msg), t.next = 26;
                            break;
                          case 16:
                            return e.addGroupForm.zjmf_api_id = e.resource, e.addGroupForm.is_upstream = "1", e.btnLoading = !0, t.next = 21, Object(s["B"])(e.addGroupForm);
                          case 21:
                            if (o = t.sent, u = o.data, 200 === u.status) {
                              t.next = 25;
                              break;
                            }
                            return t.abrupt("return", e.$message.error(u.msg));
                          case 25:
                            e.$message.success(u.msg);
                          case 26:
                            e.getlist(), e.btnLoading = !1, e.addGroupDialogVisible = !1;
                          case 29:
                          case "end":
                            return t.stop();
                        }
                      }, t);
                    }));
                    return function (e) {
                      return t.apply(this, arguments);
                    };
                  }());
                case 1:
                case "end":
                  return r.stop();
              }
            }, r);
          }))();
        },
        addGroupClose: function (t) {
          this.isUsed = null, this.bmVerifyLoding = !1, this.createType = "1", this.addGroupForm.name = "", this.addGroupForm.alias = "", this.addGroupForm.zjmf_api_id = void 0, this.addGroupForm.zjfm_api_id = void 0, this.$refs[t].resetFields();
        },
        editProfit: function (t) {
          var e = /^([1-9]|[1-9]\d|100)$/;
          if (t.loading = !0, !e.test(t.name)) return this.$message.error(this.$lang.number1_100_tips), t.loading = !1, void (t.name = "");
        },
        submitForm: function () {
          this.$router.push({
            path: this.$route.path
          });
        },
        resetForm: function () {},
        getlist: function (t) {
          var e = this;
          return Object(o["a"])(regeneratorRuntime.mark(function r() {
            var n, a, o, s, c, l, d;
            return regeneratorRuntime.wrap(function (r) {
              while (1) switch (r.prev = r.next) {
                case 0:
                  return e.tableList = [], e.tableLoading = !0, n = {
                    keyword: e.search.keywords
                  }, e.id && (n.id = e.id), r.next = 6, Object(i["f"])(n);
                case 6:
                  if (a = r.sent, e.tableLoading = !1, o = [], 200 == a.data.status) {
                    for (s in e.prefix = a.data.data.prefix, a.data.data.products) {
                      for (l in c = {
                        name: s,
                        groups: []
                      }, a.data.data.products[s]) d = {
                        name: l,
                        products: a.data.data.products[s][l]
                      }, c.groups.push(d);
                      o.push(c);
                    }
                    o.forEach(function (r) {
                      r.children = r.groups, r.guid = Object(u["a"])(), e.expandRows.push(r.guid), (r.groups || []).forEach(function (n) {
                        n.children = n.products, n.guid = Object(u["a"])(), (r.groups.length <= 15 || n.id === t) && e.expandRows.push(n.guid), n.products.forEach(function (t) {
                          t.guid = Object(u["a"])();
                        });
                      });
                    }), e.tableList = o;
                  } else e.tableLoading = !1, e.$message.error(a.data.msg);
                case 10:
                case "end":
                  return r.stop();
              }
            }, r);
          }))();
        },
        getData: function () {
          this.getlist();
        },
        deleteProduct: function (t) {
          var e = this;
          this.$confirm(this.$lang.delete_the_goods_confirm, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(Object(o["a"])(regeneratorRuntime.mark(function r() {
            var n, a;
            return regeneratorRuntime.wrap(function (r) {
              while (1) switch (r.prev = r.next) {
                case 0:
                  return r.next = 2, Object(s["m"])(t);
                case 2:
                  n = r.sent, a = n.data, 200 !== a.status ? e.$message.error(a.msg) : (e.$message.success(a.msg), e.getData());
                case 5:
                case "end":
                  return r.stop();
              }
            }, r);
          }))).catch(function () {});
        }
      }
    },
    d = l,
    p = (r("706a"), r("2877")),
    m = Object(p["a"])(d, n, a, !1, null, "38b9b688", null);
  e["default"] = m.exports;
}
</script>

<style scoped data-scope="data-v-38b9b688">
.search_div {
  text-align: right;
}
@media screen and (max-width:768px) {
  .search_div {
    text-align: left;
  }
}
</style>
