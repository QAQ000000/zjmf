<template>
<div class="sales">
  <h5 class="mt-0">&#32;{{ $lang.set_product_commission_ratio }}&#32;<el-link type="primary" href="https://www.idcsmart.com/wiki_list/660.html" target="blank">{{ $lang.help_document }}</el-link></h5>
  <el-tabs v-model="activeName">
    <!-- @include ./SalesManagement/product-commission.html -->
    <!-- @include ./SalesManagement/commission-ladders.html -->
    <!-- @include ./SalesManagement/staff-settings.html -->
    <!-- @include ./SalesManagement/sales-settings.html -->
  </el-tabs>
</div>
</template>

<script>
// Baseline module 8de4 in js/SalesManagement~f71cff67.48087607.js:1:160
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var r = __adminRender0,
    s = __adminStaticRenderFns0,
    n = (a("a9e3"), a("96cf"), a("1da1")),
    l = a("a27e");
  function i(e, t, a, r, s, n) {
    return Object(l["a"])({
      url: "salegroup",
      params: {
        page: e,
        limit: t,
        order: a,
        sort: r,
        group_name: s,
        bates: n
      }
    });
  }
  function o(e) {
    return Object(l["a"])({
      url: "sale/edit_salegrouppage",
      params: {
        id: e
      }
    });
  }
  function c() {
    return Object(l["a"])({
      url: "sale/add_salegrouppage"
    });
  }
  function u(e) {
    return Object(l["a"])({
      url: "sale/edit_salegroup",
      method: "post",
      data: e
    });
  }
  function d(e) {
    return Object(l["a"])({
      url: "sale/add_salegroup",
      method: "post",
      data: e
    });
  }
  function g(e) {
    return Object(l["a"])({
      url: "sale/del_salegroup",
      method: "delete",
      data: {
        id: e
      }
    });
  }
  function p(e, t, a, r) {
    return Object(l["a"])({
      url: "saleladder",
      params: {
        page: e,
        limit: t,
        order: a,
        sort: r
      }
    });
  }
  function m(e) {
    return Object(l["a"])({
      url: "sale/del_saleladder",
      method: "delete",
      data: {
        id: e
      }
    });
  }
  function _(e) {
    return Object(l["a"])({
      url: "sale/add_saleladder",
      method: "post",
      data: e
    });
  }
  function b(e) {
    return Object(l["a"])({
      url: "sale/edit_saleladderpage",
      params: {
        id: e
      }
    });
  }
  function f(e) {
    return Object(l["a"])({
      url: "sale/edit_saleladder",
      method: "post",
      data: e
    });
  }
  function v(e, t, a) {
    return Object(l["a"])({
      url: "sale/adminlist",
      params: {
        page: e,
        limit: t,
        search: a
      }
    });
  }
  function h(e) {
    return Object(l["a"])({
      url: "sale/edit_adminlist",
      method: "post",
      data: e
    });
  }
  function w(e) {
    return Object(l["a"])({
      url: "sale/sale_enble",
      method: "post",
      data: e
    });
  }
  function $() {
    return Object(l["a"])({
      url: "sale/get_sale_enble"
    });
  }
  var k = {
      metaInfo: {
        title: window.zjmf_cw_lang.sales_settings
      },
      data: function () {
        return {
          tableLoading03: !1,
          tableLoading02: !1,
          tableLoading: !1,
          labelWidth: window.document.body.clientWidth > 768 ? "130px" : null,
          settingsFormData: {
            sale_setting: void 0,
            sale_reg_setting: void 0,
            sale_auto_setting: void 0
          },
          settingsRules: {},
          activeName: "grouping",
          toData: [],
          title: [this.$lang.our_product, this.$lang.product_of_choice],
          dialogVis: !1,
          ladderVis: !1,
          isEdit: !1,
          isAdd: !1,
          isLadderEdit: !1,
          isLadderAdd: !1,
          tableData: [],
          tableData02: [],
          tableData03: [],
          total: 0,
          limit: Number(localStorage.getItem("limit")) || 50,
          currentPage: 1,
          total02: 0,
          limit02: 50,
          currentPage02: 1,
          total03: 0,
          limit03: 50,
          currentPage03: 1,
          formData: {
            id: void 0,
            group_name: void 0,
            bates: void 0,
            renew_bates: void 0,
            upgrade_bates: void 0,
            is_renew: !1,
            updategrade: !1,
            pids: []
          },
          ladderFormData: {
            turnover: void 0,
            bates: void 0,
            is_flag: !1
          },
          defaultProps: {
            label: "name",
            children: "children"
          },
          rules: {
            id: [],
            group_name: [{
              required: !0,
              message: this.$lang.enter_a_group_name,
              trigger: "blur"
            }],
            bates: [{
              required: !0,
              message: this.$lang.enter_scale,
              trigger: "blur"
            }],
            pids: [{
              required: !0,
              message: this.$lang.select_a_product_set,
              trigger: "change"
            }]
          },
          addRules: {
            turnover: [{
              required: !0,
              message: this.$lang.enter_turnover,
              trigger: "blur"
            }],
            bates: [{
              required: !0,
              message: this.$lang.enter_commission,
              trigger: "blur"
            }]
          },
          pidsOptions: [],
          btnLoading: !1,
          sale_settingOptions: [{
            label: this.$lang.not_assign,
            value: "0"
          }, {
            label: this.$lang.system_automatic_allocation,
            value: "1"
          }, {
            label: this.$lang.customer_choose,
            value: "2"
          }],
          sale_auto_settingOptions: [{
            label: this.$lang.random_assign,
            value: "1"
          }, {
            label: this.$lang.circulation_distribution,
            value: "2"
          }]
        };
      },
      methods: {
        getFourTabsData: function () {
          var e = this;
          return Object(n["a"])(regeneratorRuntime.mark(function t() {
            var a, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, $();
                case 2:
                  a = t.sent, r = a.data, e.settingsFormData = r.data.config_value;
                case 5:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        submitForm: function () {
          var e = this;
          this.$refs.settingsForm.validate(function () {
            var t = Object(n["a"])(regeneratorRuntime.mark(function t(a) {
              var r, s;
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (a) {
                      t.next = 2;
                      break;
                    }
                    return t.abrupt("return", !1);
                  case 2:
                    return t.next = 4, w(e.settingsFormData);
                  case 4:
                    r = t.sent, s = r.data, 200 !== s.status ? e.$message.error(s.msg) : (e.$message.success(s.msg), e.getFourTabsData());
                  case 7:
                  case "end":
                    return t.stop();
                }
              }, t);
            }));
            return function (e) {
              return t.apply(this, arguments);
            };
          }());
        },
        getData: function () {
          var e = this;
          return Object(n["a"])(regeneratorRuntime.mark(function t() {
            var a, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.tableLoading = !0, t.next = 3, i(e.currentPage, e.limit);
                case 3:
                  a = t.sent, r = a.data, 200 !== r.status ? e.$message.error(r.msg) : (e.total = r.total, e.tableData = r.list), e.tableLoading = !1;
                case 7:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        getLadder: function () {
          var e = this;
          return Object(n["a"])(regeneratorRuntime.mark(function t() {
            var a, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.tableLoading02 = !0, t.next = 3, p(e.currentPage02, e.limit02);
                case 3:
                  if (a = t.sent, r = a.data, 200 === r.status) {
                    t.next = 9;
                    break;
                  }
                  return e.$message.error(r.msg), e.tableLoading02 = !1, t.abrupt("return");
                case 9:
                  e.tableLoading02 = !1, e.tableData02 = r.list, e.total02 = r.total;
                case 12:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        getSetting: function () {
          var e = this;
          return Object(n["a"])(regeneratorRuntime.mark(function t() {
            var a, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.tableLoading03 = !0, t.next = 3, v(e.currentPage03, e.limit03);
                case 3:
                  if (a = t.sent, r = a.data, 200 === r.status) {
                    t.next = 9;
                    break;
                  }
                  return e.$message.error(r.msg), e.tableLoading03 = !1, t.abrupt("return");
                case 9:
                  e.tableLoading03 = !1, e.tableData03 = r.list, e.total03 = r.count;
                case 12:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        handleSizeChange: function (e) {
          var t = this;
          return Object(n["a"])(regeneratorRuntime.mark(function a() {
            var r, s;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return t.limit = e, a.next = 3, i(t.currentPage, t.limit);
                case 3:
                  if (r = a.sent, s = r.data, 200 === s.status) {
                    a.next = 8;
                    break;
                  }
                  return t.$message.error(s.msg), a.abrupt("return");
                case 8:
                  t.total = s.total, t.tableData = s.list;
                case 10:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        currentChange: function (e) {
          var t = this;
          return Object(n["a"])(regeneratorRuntime.mark(function a() {
            var r, s;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return t.currentPage = e, a.next = 3, i(t.currentPage, t.limit);
                case 3:
                  if (r = a.sent, s = r.data, 200 === s.status) {
                    a.next = 8;
                    break;
                  }
                  return t.$message.error(t.$lang.something_error), a.abrupt("return");
                case 8:
                  t.total = s.total, t.tableData = s.list;
                case 10:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        handleSizeChange02: function (e) {
          var t = this;
          return Object(n["a"])(regeneratorRuntime.mark(function a() {
            var r, s;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return t.limit02 = e, a.next = 3, p(t.currentPage02, t.limit02);
                case 3:
                  if (r = a.sent, s = r.data, 200 === s.status) {
                    a.next = 8;
                    break;
                  }
                  return t.$message.error(s.msg), a.abrupt("return");
                case 8:
                  t.total02 = s.total, t.tableData02 = s.list;
                case 10:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        currentChange02: function (e) {
          var t = this;
          return Object(n["a"])(regeneratorRuntime.mark(function a() {
            var r, s;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return t.currentPage02 = e, a.next = 3, p(t.currentPage02, t.limit02);
                case 3:
                  if (r = a.sent, s = r.data, 200 === s.status) {
                    a.next = 8;
                    break;
                  }
                  return t.$message.error(t.$lang.something_error), a.abrupt("return");
                case 8:
                  t.total02 = s.total, t.tableData02 = s.list;
                case 10:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        handleSizeChange03: function (e) {
          var t = this;
          return Object(n["a"])(regeneratorRuntime.mark(function a() {
            var r, s;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return t.limit03 = e, a.next = 3, v(t.currentPage03, t.limit03);
                case 3:
                  r = a.sent, s = r.data, 200 !== s.status && t.$message.error(s.msg), t.total03 = s.count, t.tableData03 = s.list;
                case 8:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        currentChange03: function (e) {
          var t = this;
          return Object(n["a"])(regeneratorRuntime.mark(function a() {
            var r, s;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return t.currentPage03 = e, a.next = 3, v(t.currentPage03, t.limit03);
                case 3:
                  if (r = a.sent, s = r.data, 200 === s.status) {
                    a.next = 8;
                    break;
                  }
                  return t.$message.error(t.$lang.something_error), a.abrupt("return");
                case 8:
                  t.total03 = s.count, t.tableData03 = s.list;
                case 10:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        // @include ./SalesManagement/sales-group-and-ladder-dialogs.js
        changeSettings: function (e) {
          var t = this;
          return Object(n["a"])(regeneratorRuntime.mark(function a() {
            var r, s, n;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return e.is_sale || (e.sale_is_use = 0, e.only_mine = 0, e.all_sale = 0, e.only_oneself_notice = 0), r = {
                    id: e.id,
                    is_sale: e.is_sale,
                    sale_is_use: e.sale_is_use,
                    only_mine: e.only_mine,
                    all_sale: e.all_sale,
                    only_oneself_notice: e.only_oneself_notice,
                    cat_ownerless: e.cat_ownerless
                  }, a.next = 4, h(r);
                case 4:
                  s = a.sent, n = s.data, 200 !== n.status ? (t.$message.error(n.msg), t.getSetting(t.currentPage03, t.limit03)) : (t.$message.success(n.msg), t.getSetting(t.currentPage03, t.limit03));
                case 7:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        }
      },
      created: function () {
        this.getData(), this.getLadder(), this.getSetting(), this.getFourTabsData();
      }
    },
    y = k,
    x = (a("6654"), a("2877")),
    D = Object(x["a"])(y, r, s, !1, null, "6f8689fc", null);
  t["default"] = D.exports;
}
</script>

<style scoped data-scope="data-v-6f8689fc" src="./SalesManagement/sales-management.css"></style>
