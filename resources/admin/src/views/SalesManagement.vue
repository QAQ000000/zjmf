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
    l = (a("a9e3"), a("a27e"));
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
        async getFourTabsData() {
          const { data } = await $();
          this.settingsFormData = data.data.config_value;
        },
        submitForm: function () {
          this.$refs.settingsForm.validate(async valid => {
            if (!valid) return false;
            const { data } = await w(this.settingsFormData);
            if (data.status !== 200) {
              this.$message.error(data.msg);
            } else {
              this.$message.success(data.msg);
              this.getFourTabsData();
            }
          });
        },
        async getData() {
          this.tableLoading = true;
          const { data } = await i(this.currentPage, this.limit);
          if (data.status !== 200) {
            this.$message.error(data.msg);
          } else {
            this.total = data.total;
            this.tableData = data.list;
          }
          this.tableLoading = false;
        },
        async getLadder() {
          this.tableLoading02 = true;
          const { data } = await p(this.currentPage02, this.limit02);
          if (data.status !== 200) {
            this.$message.error(data.msg);
            this.tableLoading02 = false;
            return;
          }
          this.tableLoading02 = false;
          this.tableData02 = data.list;
          this.total02 = data.total;
        },
        async getSetting() {
          this.tableLoading03 = true;
          const { data } = await v(this.currentPage03, this.limit03);
          if (data.status !== 200) {
            this.$message.error(data.msg);
            this.tableLoading03 = false;
            return;
          }
          this.tableLoading03 = false;
          this.tableData03 = data.list;
          this.total03 = data.count;
        },
        async handleSizeChange(limit) {
          this.limit = limit;
          const { data } = await i(this.currentPage, this.limit);
          if (data.status !== 200) {
            this.$message.error(data.msg);
            return;
          }
          this.total = data.total;
          this.tableData = data.list;
        },
        async currentChange(page) {
          this.currentPage = page;
          const { data } = await i(this.currentPage, this.limit);
          if (data.status !== 200) {
            this.$message.error(this.$lang.something_error);
            return;
          }
          this.total = data.total;
          this.tableData = data.list;
        },
        async handleSizeChange02(limit) {
          this.limit02 = limit;
          const { data } = await p(this.currentPage02, this.limit02);
          if (data.status !== 200) {
            this.$message.error(data.msg);
            return;
          }
          this.total02 = data.total;
          this.tableData02 = data.list;
        },
        async currentChange02(page) {
          this.currentPage02 = page;
          const { data } = await p(this.currentPage02, this.limit02);
          if (data.status !== 200) {
            this.$message.error(this.$lang.something_error);
            return;
          }
          this.total02 = data.total;
          this.tableData02 = data.list;
        },
        async handleSizeChange03(limit) {
          this.limit03 = limit;
          const { data } = await v(this.currentPage03, this.limit03);
          if (data.status !== 200) this.$message.error(data.msg);
          this.total03 = data.count;
          this.tableData03 = data.list;
        },
        async currentChange03(page) {
          this.currentPage03 = page;
          const { data } = await v(this.currentPage03, this.limit03);
          if (data.status !== 200) {
            this.$message.error(this.$lang.something_error);
            return;
          }
          this.total03 = data.count;
          this.tableData03 = data.list;
        },
        // @include ./SalesManagement/sales-group-and-ladder-dialogs.js
        async changeSettings(row) {
          if (!row.is_sale) {
            row.sale_is_use = 0;
            row.only_mine = 0;
            row.all_sale = 0;
            row.only_oneself_notice = 0;
          }
          const settings = {
            id: row.id,
            is_sale: row.is_sale,
            sale_is_use: row.sale_is_use,
            only_mine: row.only_mine,
            all_sale: row.all_sale,
            only_oneself_notice: row.only_oneself_notice,
            cat_ownerless: row.cat_ownerless
          };
          const { data } = await h(settings);
          if (data.status !== 200) {
            this.$message.error(data.msg);
          } else {
            this.$message.success(data.msg);
          }
          this.getSetting(this.currentPage03, this.limit03);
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
