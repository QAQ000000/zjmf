<template>
<div>
  <el-button size="small" type="success" icon="el-icon-circle-plus-outline" @click="goToAddGroup">{{ $lang.the_new_grouping }}</el-button>
  <el-button v-if='!("zjmf_api" != $route.query.type &amp;&amp; $route.query.type)' size="small" type="success" icon="el-icon-plus" @click="goimport">{{ $lang.import_goods }}</el-button>
  <el-input class="ml-10" style="width: 320px" size="small" :placeholder="$lang.please_enter_product_keyword" @keyup.enter.native="getData" v-model="search.keywords">
    <i class="el-input__icon el-icon-search cursor-pointer" slot="suffix" @click="getData"></i>
  </el-input>
  <el-table class="mt-20" :data="tableList" border="" row-key="guid" :expand-row-keys="expandRows">
    <div slot="empty">
      <span v-if="!tableList.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
      <span v-if="!(tableList.length || tableLoading)">{{ $lang.no_data }}</span>
    </div>
    <el-table-column prop="name" :label="$lang.commodity_name" min-width="180">
      <template slot-scope="{ row: a }">
        <span v-if="a.groups || a.products">
          <span v-if="a.groups" :style='{   color: "#2c67ee" }'>{{ a.name }}</span>
          <span v-if="a.products" :style='{   color: "#333" }'>{{ a.name }}{{ a.hidden ? $lang.conceal_two : "" }}</span>
        </span>
        <span v-else class="color-999">
          <span class="mr-10 row_hover" style="display: inline-block; width: 2px; height: 2px; background: #999999; margin-bottom: 3px"></span>
          <span>{{ a.name }}</span>
        </span>
      </template>
    </el-table-column>
    <el-table-column prop="billingcycle_zh" :label="$lang.pricing" width="100" align="center">
      <template slot-scope="{ row: a }">
        <span>{{ "free" != a.billingcycle &amp;&amp; "onetime" != a.billingcycle &amp;&amp; a.billingcycle ? $lang.period : a.billingcycle_zh }}</span>
      </template>
    </el-table-column>
    <el-table-column prop="list" :label="$lang.inventory_local_upstream" align="center">
      <template slot-scope="t">
        <template v-if="0 != t.row.upstream_qty">
          <span>&#32;{{ t.row.upstream_qty }}</span>
        </template>
        <template v-else>
          <span>-</span>
        </template>
      </template>
    </el-table-column>
    <el-table-column prop="list" :label="$lang.available_total_quantity" align="center">
      <template slot-scope="t">
        <span>{{ t.row.host_active }}&#32;<span v-if="t.row.host_active &gt;= 0">/</span>&#32;{{ t.row.host_count }}&#32;</span>
      </template>
    </el-table-column>
    <el-table-column prop="list" :label="$lang.supplier" align="center">
      <template slot-scope="t">
        <span>{{ t.row.server_name }}</span>
      </template>
    </el-table-column>
    <el-table-column prop="list" :label="$lang.price_local_upstream" align="center">
      <template slot-scope="t">
        <span><span v-if="t.row.product_price">{{ prefix }}</span>{{ t.row.product_price }}</span>
      </template>
    </el-table-column>
    <el-table-column prop="list" :label="$lang.profit" align="center">
      <template slot-scope="t">
        <span v-if="t.row.profit">{{ prefix }}{{ t.row.profit }}</span>
      </template>
    </el-table-column>
    <el-table-column :label="$lang.operation" width="180">
      <template slot-scope="{ row: a }">
        <template v-if="!(a.groups || a.products)">
          <el-popover placement="top-start" width="100" trigger="hover">
            <div>
              <div v-if='"manual" != a.api_type'>
                <el-link type="primary" :href="a.upstream_product_shopping_url" target="blank">{{ $lang.the_upstream_commodity }}&gt;</el-link>
              </div>
              <div>
                <el-link v-if="a.product_shopping_url" type="primary" :href="a.product_shopping_url" target="blank">{{ $lang.downstream_products }}&gt;</el-link>
                <span v-else>{{ $lang.downstream_products }}</span>
              </div>
            </div>
            <span class="mr-10" style="color: #F59A23" slot="reference">{{ $lang.product_link }}</span>
          </el-popover>
          <el-button style="color: #ee5186" size="small" type="text" @click="deleteProduct(a.id)">{{ $lang.delete }}</el-button>
        </template>
      </template>
    </el-table-column>
  </el-table>
  <el-dialog :title="addGroupForm.id ? $lang.editing_group : $lang.the_new_grouping" :visible="addGroupVis" :append-to-body="true" @update:visible="addGroupVis = $event" @open="getGroupDialogData" @close="addGroupClose">
    <el-form ref="addGroupFormRef" :model="addGroupForm" label-width="auto" :rules="addGroupFormRules">
      <el-form-item :label="$lang.create_a_type" :placeholder="$lang.please_choose">
        <el-radio-group size="small" @change='handleCreateTypeChange("addGroupFormRef")' v-model="createType">
          <el-radio label="1">{{ $lang.commodity_grouping }}</el-radio>
          <el-radio label="2">{{ $lang.primary_group }}</el-radio>
        </el-radio-group>
      </el-form-item>
      <div v-if='"1" === createType'>
        <el-form-item :label="$lang.primary_group" prop="gid" :placeholder="$lang.please_choose">
          <el-select size="small" v-model="addGroupForm.gid">
            <el-option v-for="(e, t) in firstGroups" :key='"firstgroup" + t' :value="e.id" :label="e.name"></el-option>
          </el-select>
        </el-form-item>
        <el-form-item ref="nameFormItem" :label="$lang.commodity_group_name" prop="name">
          <el-input size="small" :placeholder="$lang.please_enter_commodity_group_name" v-model="addGroupForm.name"></el-input>
        </el-form-item>
        <el-form-item ref="headlineFormItem" :label="$lang.commodity_group_title" prop="headline">
          <el-input size="small" :placeholder="$lang.commodity_group_title_pla" v-model="addGroupForm.headline"></el-input>
        </el-form-item>
        <el-form-item ref="taglineFormItem" :label="$lang.merchandise_group_slogan" prop="tagline">
          <el-input size="small" :placeholder="$lang.such_as" v-model="addGroupForm.tagline"></el-input>
        </el-form-item>
        <el-form-item :label="$lang.access_to_the_alias" prop="bm">
          <el-col :span="22">
            <span>&#32;{{ originUrl }}</span>
            <el-input :style='{   width: "250px" }' size="small" :placeholder="$lang.please_enter_an_access_alias" clearable="" @blur="bmVerify" v-model="addGroupForm.alias"></el-input>
            <span class="ml-10">
              <i v-if="bmVerifyLoding" class="el-icon-loading"></i>
              <el-tooltip v-if="addGroupForm.alias &amp;&amp; !bmVerifyLoding &amp;&amp; 1 === isUsed" effect="light" :content="$lang.the_alias_available" placement="right">
                <i class="el-icon-circle-check yes-icon"></i>
              </el-tooltip>
              <el-tooltip v-if="addGroupForm.alias &amp;&amp; !bmVerifyLoding &amp;&amp; 0 === isUsed" effect="light" :content="$lang.alias_not_available" placement="right">
                <i class="el-icon-circle-close no-icon"></i>
              </el-tooltip>
            </span>
          </el-col>
        </el-form-item>
        <el-form-item :label="$lang.order_form_template_1">
          <el-radio-group v-model="addGroupForm.tpl_type">
            <el-radio label="default">{{ $lang.system_default }}</el-radio>
            <el-radio label="custom">{{ $lang.custom }}</el-radio>
          </el-radio-group>
        </el-form-item>
        <el-form-item v-if='"custom" === addGroupForm.tpl_type' label="" prop="order_frm_tpl">
          <el-radio-group @change="photoListFunc" v-model="addGroupForm.order_frm_tpl">
            <el-radio v-for="(t, a) in cart_themes" :key="a" :label="t">{{ t }}</el-radio>
          </el-radio-group>
        </el-form-item>
      </div>
      <div v-if='"2" === createType'>
        <el-form-item key="name" :label="$lang.grouping_name" prop="name">
          <el-input size="small" :placeholder="$lang.please_enter_commodity_group_name" v-model="addGroupForm.name"></el-input>
        </el-form-item>
      </div>
      <el-form-item :label="$lang.whether_to_hide">
        <el-radio :label="1" v-model="addGroupForm.hidden">{{ $lang.conceal }}</el-radio>
        <el-radio :label="0" v-model="addGroupForm.hidden">{{ $lang.no_conceal }}</el-radio>
        <div v-if="1 === addGroupForm.hidden" class="hideMsg">{{ $lang.conceal_hint }}</div>
      </el-form-item>
      <el-form-item v-if="addGroupForm.id" :label="$lang.visit_url">
        <div v-clipboard="calcUrl(addGroupForm.id,addGroupForm.gid)" v-clipboard:success="copySuc">&#32;{{ calcUrl(addGroupForm.id, addGroupForm.gid) }}&#32;<span class="urlCopy"><i class="el-icon-copy-document"></i></span></div>
      </el-form-item>
    </el-form>
    <div class="dialog-footer" slot="footer">
      <el-button size="small" type="primary" :loading="btnLoading" @click="editGroupSubmit">{{ $lang.confirm }}</el-button>
      <el-button size="small" @click="groupDialogCancel">{{ $lang.cancel }}</el-button>
    </div>
  </el-dialog>
  <ImportGoods></ImportGoods>
</div>
</template>

<legacy-template index="1">
<div>
  <el-dialog :visible="importdialogVisible" :title="$lang.import_goods" width="500px" @update:visible="importdialogVisible = $event" @close="close">
    <el-form ref="importForm" :model="formData" :rules="rules" label-width="140px">
      <el-row :gutter="15">
        <el-col :xs="24">
          <el-form-item :label="$lang.select_localg_rouping" prop="grouping">
            <el-select :style='{   width: "100%" }' size="small" :placeholder="$lang.please_select_group" filterable="" clearable="" v-model="formData.grouping">
              <el-option v-for="(e, t) in localGroupingList" :key="t" :label="e.name" :value="e.id"></el-option>
            </el-select>
          </el-form-item>
        </el-col>
        <el-col :xs="24">
          <el-form-item v-if="!id" :label="$lang.select_the_upstream" prop="upperReaches">
            <el-select :style='{   width: "100%" }' size="small" :placeholder="$lang.please_select_upstream" filterable="" clearable="" @change="upperReachesChange" v-model="formData.upperReaches">
              <el-option v-for="(e, t) in upperReachesList" :key="t" :label="e.name" :value="e.id"></el-option>
            </el-select>
          </el-form-item>
        </el-col>
        <el-col :xs="24">
          <el-form-item :label="$lang.choose_upstream_products" prop="commodity">
            <el-select :style='{   width: "100%" }' size="small" multiple="" collapse-tags="" :placeholder="$lang.please_select_goods" filterable="" clearable="" :loading="optionLoading" v-model="formData.commodity">
              <el-option-group v-for="t in commodityList" :key="t.id" :label="t.name">
                <el-option v-for="(e, t) in t.products" :key="t" :label="e.name" :value="e.id"></el-option>
              </el-option-group>
            </el-select>
          </el-form-item>
        </el-col>
        <el-col :xs="24">
          <el-form-item :label="$lang.profit_percentage" prop="percentage">
            <span slot="label">&#32;{{ $lang.profit_percentage }}&#32;<el-popover placement="top-start" title="" width="220" trigger="hover"><el-row><el-col :span="24">{{ $lang.profit_arithmetic }}</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
            <el-input :style='{   width: "100%" }' size="small" :placeholder="$lang.please_enter_the_percentage_of_profit" v-model.number="formData.percentage"></el-input>
          </el-form-item>
        </el-col>
        <el-col :xs="24">
          <el-form-item :label="$lang.member_center_navigation_classification">
            <el-select :style='{   width: "100%" }' size="small" :placeholder="$lang.please_select_member_center_navigation_classification" filterable="" clearable="" v-model="formData.classification">
              <el-option v-for="(e, t) in classificationList" :key="t" :label="e.name" :value="e.id"></el-option>
            </el-select>
          </el-form-item>
        </el-col>
      </el-row>
    </el-form>
    <div class="dialog-footer" slot="footer">
      <el-button size="small" @click="importdialogVisible = false">{{ $lang.cancel }}</el-button>
      <el-button size="small" type="primary" :loading="btnLoading" @click="currencyDiff">{{ $lang.confirm }}</el-button>
    </div>
  </el-dialog>
</div>
</legacy-template>

<script>
// Baseline module d1c8 in js/ConfigureEdit~commodityList~31ecd969.b9829884.js:1:3724
export default function (e, t, r) {
  "use strict";

  var a = __adminRender0,
    n = __adminStaticRenderFns0,
    o = (r("4160"), r("b0c0"), r("ac1f"), r("841c"), r("1276"), r("159b"), r("5530")),
    i = (r("96cf"), r("1da1")),
    s = r("0085"),
    c = r("2118"),
    l = r("6a8e"),
    u = r("f421"),
    d = __adminRender1,
    p = __adminStaticRenderFns1,
    m = (r("a9e3"), r("b85c")),
    f = {
      data: function () {
        return {
          id: this.$route.query.id,
          importdialogVisible: !1,
          btnLoading: !1,
          optionLoading: !1,
          formData: {
            grouping: "",
            upperReaches: "",
            commodity: [],
            percentage: "",
            classification: ""
          },
          rules: {
            grouping: [{
              required: !0,
              message: this.$lang.please_select_group,
              trigger: "change"
            }],
            upperReaches: [{
              required: !0,
              message: this.$lang.please_select_upstream,
              trigger: "change"
            }],
            commodity: [{
              type: "array",
              required: !0,
              message: this.$lang.please_select_goods,
              trigger: "change"
            }],
            percentage: [{
              required: !0,
              message: this.$lang.please_enter_the_percentage_of_profit,
              trigger: "blur"
            }, {
              pattern: /^([1-9]|[1-9]\d|100)$/,
              message: this.$lang.number1_100_tips
            }]
          },
          localGroupingList: [],
          upperReachesList: [],
          commodityList: [],
          classificationList: [],
          currencyForm: {
            currency: "",
            upstream_currency: "",
            rate: ""
          }
        };
      },
      created: function () {
        var e = this,
          t = this;
        this.$eventBus.$on("importGoods", function (r) {
          e.importdialogVisible = r, e.getList(), t.$refs.importForm && e.$refs.importForm.clearValidate();
        });
      },
      mounted: function () {
        var e = this;
        return Object(i["a"])(regeneratorRuntime.mark(function t() {
          var r;
          return regeneratorRuntime.wrap(function (t) {
            while (1) switch (t.prev = t.next) {
              case 0:
                if (!e.id) {
                  t.next = 13;
                  break;
                }
                return e.formData.upperReaches = e.id, e.optionLoading = !0, t.next = 5, Object(s["k"])({
                  id: e.formData.upperReaches
                });
              case 5:
                if (r = t.sent, e.optionLoading = !1, 200 == r.data.status) {
                  t.next = 9;
                  break;
                }
                return t.abrupt("return", e.$message.error(r.data.msg));
              case 9:
                e.commodityList = r.data.data, e.currencyForm.currency = r.data.currency, e.currencyForm.upstream_currency = r.data.upstream_currency, e.currencyForm.rate = r.data.rate;
              case 13:
                e.getList();
              case 14:
              case "end":
                return t.stop();
            }
          }, t);
        }))();
      },
      methods: {
        close: function () {
          this.formData = {
            grouping: "",
            upperReaches: "",
            commodity: [],
            percentage: "",
            classification: ""
          }, this.id && (this.formData.upperReaches = this.id), this.importdialogVisible = !1, this.$refs.importForm.clearValidate();
        },
        currencyDiff: function () {
          var e = this;
          this.$refs.importForm.validate(function () {
            var t = Object(i["a"])(regeneratorRuntime.mark(function t(r) {
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    r && (e.currencyForm.upstream_currency !== e.currencyForm.currency ? e.$prompt(e.$createElement("div", [
                      e.$lang.local_currency_store_tips, e.$createElement("br"),
                      e.$lang.local_currency_store_tips1 + ": ", e.$createElement("strong", [e.currencyForm.currency]), e.$createElement("br"),
                      e.$lang.local_currency_store_tips2 + ": ", e.$createElement("strong", [e.currencyForm.upstream_currency]), e.$createElement("br"),
                      e.$lang.local_currency_store_tips3 + ": ", e.$lang.local_currency_store_tips4
                    ]), e.$lang.hint, {
                      confirmButtonText: e.$lang.confirm,
                      cancelButtonText: e.$lang.cancel,
                      type: "",
                      inputType: "number",
                      inputValue: e.currencyForm.rate == null ? "" : String(e.currencyForm.rate)
                    }).then(function (result) {
                      e.submitForm(result.value);
                    }).catch(function () {}) : e.submitForm());
                  case 1:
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
        submitForm: function (e) {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function r() {
            var a, n, o, i, c, l, u, d, p, f, g, _;
            return regeneratorRuntime.wrap(function (r) {
              while (1) switch (r.prev = r.next) {
                case 0:
                  t.btnLoading = !0, a = new FormData(), a.append("gid", t.formData.grouping), a.append("upstream_price_value", Number(t.formData.percentage) + 100), a.append("ptype", t.formData.classification), a.append("zjmf_finance_api_id", t.formData.upperReaches), e && a.append("rate", e), n = Object(m["a"])(t.formData.commodity);
                  try {
                    for (n.s(); !(o = n.n()).done;) {
                      i = o.value, c = Object(m["a"])(t.commodityList);
                      try {
                        for (c.s(); !(l = c.n()).done;) {
                          u = l.value, d = Object(m["a"])(u.products);
                          try {
                            for (d.s(); !(p = d.n()).done;) f = p.value, f.id == i && (g = "productnames[" + f.id + "]", a.append(g, f.name));
                          } catch (b) {
                            d.e(b);
                          } finally {
                            d.f();
                          }
                        }
                      } catch (b) {
                        c.e(b);
                      } finally {
                        c.f();
                      }
                    }
                  } catch (b) {
                    n.e(b);
                  } finally {
                    n.f();
                  }
                  return r.next = 11, Object(s["b"])(a);
                case 11:
                  if (_ = r.sent, t.btnLoading = !1, 200 == _.data.status) {
                    r.next = 15;
                    break;
                  }
                  return r.abrupt("return", t.$message.error(_.data.msg));
                case 15:
                  t.$message.success(_.data.msg), t.importdialogVisible = !1, t.$eventBus.$emit("commodity_List");
                case 18:
                case "end":
                  return r.stop();
              }
            }, r);
          }))();
        },
        upperReachesChange: function () {
          var e = this;
          return Object(i["a"])(regeneratorRuntime.mark(function t() {
            var r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.commodityList = [], e.formData.commodity = [], e.optionLoading = !0, t.next = 5, Object(s["k"])({
                    id: e.formData.upperReaches
                  });
                case 5:
                  if (r = t.sent, e.optionLoading = !1, 200 == r.data.status) {
                    t.next = 9;
                    break;
                  }
                  return t.abrupt("return", e.$message.error(r.data.msg));
                case 9:
                  e.commodityList = r.data.data, e.currencyForm.currency = r.data.currency, e.currencyForm.upstream_currency = r.data.upstream_currency, e.currencyForm.rate = r.data.rate;
                case 13:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        getList: function () {
          var e = this;
          return Object(i["a"])(regeneratorRuntime.mark(function t() {
            var r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(s["g"])();
                case 2:
                  if (r = t.sent, 200 == r.data.status) {
                    t.next = 5;
                    break;
                  }
                  return t.abrupt("return", e.$message.error(r.data.msg));
                case 5:
                  e.localGroupingList = r.data.data.groupdata, e.upperReachesList = r.data.data.apis, e.classificationList = r.data.data.ptype;
                case 8:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        }
      }
    },
    g = f,
    _ = r("2877"),
    b = Object(_["a"])(g, d, p, !1, null, null, null),
    h = b.exports,
    y = {
      components: {
        ImportGoods: h
      },
      data: function () {
        return {
          originUrl: "",
          id: this.$route.query.id,
          tableList: [],
          tableLoading: !1,
          search: {
            keywords: ""
          },
          expandRows: [],
          addGroupVis: !1,
          addGroupForm: {
            type: 1,
            name: "",
            headline: "",
            tagline: "",
            order_frm_tpl: void 0,
            tpl_type: "default",
            hidden: 0,
            id: void 0,
            gid: void 0,
            alias: ""
          },
          cart_themes: [],
          createType: "1",
          firstGroups: [],
          addGroupFormRules: {
            name: [{
              required: !0,
              message: this.$lang.please_enter_a_group_name,
              trigger: "blur"
            }],
            gid: [{
              required: !0,
              message: this.$lang.please_select_group,
              trigger: "change"
            }]
          },
          btnLoading: !1,
          bmVerifyLoding: !1,
          isUsed: null,
          baseAdd: sessionStorage.getItem("domain"),
          prefix: ""
        };
      },
      created: function () {
        var e = this;
        this.$eventBus.$on("commodity_List", function () {
          e.getData();
        });
      },
      methods: {
        goimport: function () {
          this.$eventBus.$emit("importGoods", !0);
        },
        tableRowClassName: function (e) {
          var t = e.row;
          e.rowIndex;
          if (!t.groups) return "not_first_group";
        },
        headerRowClassName: function () {
          return "hearder_row_class";
        },
        getData: function () {
          this.getlist();
        },
        calcUrl: function (e, t) {
          var r = this.baseAdd + "/cart?",
            a = "";
          return e && (a += "gid=" + e), t && (a += a ? "&first_gid=" + t : "first_gid=" + t), r + a;
        },
        bmVerify: function () {
          var e = this;
          return Object(i["a"])(regeneratorRuntime.mark(function t() {
            var r, a, n;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  if (!e.addGroupForm.alias) {
                    t.next = 10;
                    break;
                  }
                  return e.bmVerifyLoding = !0, r = {}, r = "1" === e.createType ? {
                    alias: e.addGroupForm.alias,
                    id: e.addGroupForm.id
                  } : {
                    alias: e.addGroupForm.alias
                  }, t.next = 6, Object(l["a"])(r);
                case 6:
                  a = t.sent, n = a.data, 200 !== n.status ? e.$message.error(n.msg) : (e.isUsed = n.data, e.bmVerifyLoding = !1), e.bmVerifyLoding = !1;
                case 10:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        goToAddGroup: function () {
          this.originUrl = window.location.origin + "/buy/", this.addGroupVis = !0;
        },
        getGroupDialogData: function () {
          var e = this;
          return Object(i["a"])(regeneratorRuntime.mark(function t() {
            var r, a, n, o, i, s;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  if (!e.addGroupForm.id) {
                    t.next = 23;
                    break;
                  }
                  if ("1" !== e.createType) {
                    t.next = 13;
                    break;
                  }
                  return t.next = 4, Object(u["w"])(e.addGroupForm.id);
                case 4:
                  if (r = t.sent, a = r.data, 200 === a.status) {
                    t.next = 8;
                    break;
                  }
                  return t.abrupt("return", !1);
                case 8:
                  e.addGroupForm = a.data.productgroup, e.firstGroups = a.data.firstGroups, e.cart_themes = a.data.cart_themes, t.next = 21;
                  break;
                case 13:
                  return t.next = 15, Object(u["o"])({
                    id: e.addGroupForm.id
                  });
                case 15:
                  if (n = t.sent, o = n.data, 200 === o.status) {
                    t.next = 19;
                    break;
                  }
                  return t.abrupt("return", !1);
                case 19:
                  e.addGroupForm.name = o.data.productfirstgroup.name, e.addGroupForm.hidden = o.data.productfirstgroup.hidden;
                case 21:
                  t.next = 32;
                  break;
                case 23:
                  return t.next = 25, Object(u["w"])();
                case 25:
                  if (i = t.sent, s = i.data, 200 === s.status) {
                    t.next = 29;
                    break;
                  }
                  return t.abrupt("return", !1);
                case 29:
                  e.firstGroups = s.data.firstGroups, e.addGroupForm.gid = s.data.firstGroups.length ? s.data.firstGroups[0].id : void 0, e.cart_themes = s.data.cart_themes;
                case 32:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        editGroupSubmit: function () {
          var e = this;
          this.$refs.addGroupFormRef.validate(function () {
            var t = Object(i["a"])(regeneratorRuntime.mark(function t(r) {
              var a, n, i, s, c, l;
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (r) {
                      t.next = 2;
                      break;
                    }
                    return t.abrupt("return", !1);
                  case 2:
                    if ("1" !== e.createType) {
                      t.next = 16;
                      break;
                    }
                    return "default" === e.addGroupForm.tpl_type && (e.addGroupForm.order_frm_tpl = "default"), e.btnLoading = !0, a = Object(o["a"])({}, e.addGroupForm), e.$route.query.id && (a.zjmf_api_id = e.$route.query.id), a.is_upstream = 1, t.next = 10, Object(u["p"])(a);
                  case 10:
                    n = t.sent, i = n.data, 200 !== i.status ? e.$message.error(i.msg) : (e.getData(), e.$message.success(i.msg), e.addGroupVis = !1), e.btnLoading = !1, t.next = 26;
                    break;
                  case 16:
                    return e.btnLoading = !0, s = Object(o["a"])({}, e.addGroupForm), e.$route.query.id && (s.zjmf_api_id = e.$route.query.id), s.is_upstream = 1, t.next = 22, Object(u["B"])(s);
                  case 22:
                    c = t.sent, l = c.data, 200 !== l.status ? e.$message.error(l.msg) : (e.getData(), e.$message.success(l.msg), e.addGroupVis = !1), e.btnLoading = !1;
                  case 26:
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
        groupDialogCancel: function () {
          this.addGroupVis = !1;
        },
        addGroupClose: function () {
          this.addGroupForm.alias = "", this.isUsed = null, this.bmVerifyLoding = !1, this.createType = "1", this.addGroupForm.id = void 0, this.addGroupForm.name = "", this.$refs.headlineFormItem.resetField(), this.$refs.taglineFormItem.resetField(), this.$refs.addGroupFormRef.clearValidate();
        },
        deleteProduct: function (e) {
          var t = this;
          this.$confirm(this.$lang.delete_the_goods_confirm, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(Object(i["a"])(regeneratorRuntime.mark(function r() {
            var a, n;
            return regeneratorRuntime.wrap(function (r) {
              while (1) switch (r.prev = r.next) {
                case 0:
                  return r.next = 2, Object(u["m"])(e);
                case 2:
                  a = r.sent, n = a.data, 200 !== n.status ? t.$message.error(n.msg) : (t.$message.success(n.msg), t.getData());
                case 5:
                case "end":
                  return r.stop();
              }
            }, r);
          }))).catch(function () {});
        },
        getlist: function (e) {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function r() {
            var a, n, o, i, l, u, d;
            return regeneratorRuntime.wrap(function (r) {
              while (1) switch (r.prev = r.next) {
                case 0:
                  return t.$urlUpdate(t.search, location.href, t.$route.query), t.tableList = [], t.tableLoading = !0, a = {
                    keyword: t.search.keywords
                  }, t.id && (a.id = t.id), r.next = 7, Object(s["j"])(a);
                case 7:
                  if (n = r.sent, t.tableLoading = !1, o = [], 200 == n.data.status) {
                    for (i in t.prefix = n.data.data.prefix, n.data.data.products) {
                      for (u in l = {
                        name: i,
                        groups: []
                      }, n.data.data.products[i]) d = {
                        name: u,
                        products: n.data.data.products[i][u]
                      }, l.groups.push(d);
                      o.push(l);
                    }
                    o.forEach(function (r) {
                      r.children = r.groups, r.guid = Object(c["a"])(), t.expandRows.push(r.guid), (r.groups || []).forEach(function (a) {
                        a.children = a.products, a.guid = Object(c["a"])(), (r.groups.length <= 15 || a.id === e) && t.expandRows.push(a.guid), a.products.forEach(function (e) {
                          e.guid = Object(c["a"])();
                        });
                      });
                    }), t.tableList = o;
                  } else t.tableLoading = !1, t.$message.error(n.data.msg);
                case 11:
                case "end":
                  return r.stop();
              }
            }, r);
          }))();
        },
        handleCreateTypeChange: function (e) {
          1 == this.createType && this.$refs[e].clearValidate("name");
        }
      },
      mounted: function () {
        var e = location.href.split("searchObj")[1] ? this.$arrangeUrl(encodeURI(location.href.split("searchObj")[1])) : void 0;
        if (e) for (var t in JSON.parse(e)) this.search[t] = JSON.parse(e)[t];
        this.getData();
      }
    },
    v = y,
    $ = (r("03f5"), Object(_["a"])(v, a, n, !1, null, "41f88a6a", null));
  t["a"] = $.exports;
}
</script>

<style scoped data-scope="data-v-41f88a6a">
::v-deep .el-table__expand-icon {
  float: right;
}
::v-deep .el-table__placeholder {
  width: 0;
}
::v-deep .el-table td {
  padding: 0 !important;
}
::v-deep .el-table .not_first_group {
  background: #f9f9fb;
}
::v-deep .el-table .not_first_group td {
  padding: 0 !important;
}
::v-deep .el-table--enable-row-hover .el-table__body tr:hover>td .cursor-grabbing {
  opacity: 1 !important;
}
::v-deep .el-table__expand-icon--expanded {
  color: #2c67ee !important;
}
::v-deep .hearder_row_class {
  background: #dbe1ed !important;
  font-size: 14px;
}
::v-deep .hearder_row_class th {
  background-color: #dbe1ed !important;
  text-align: center;
  height: 35px;
}
::v-deep .el-table thead {
  color: #666;
}
::v-deep .el-table__expand-icon:after {
  content: "";
  width: 1400px;
  height: 1400px;
  position: absolute;
  top: 0;
  right: 0;
}
</style>
