<template>
<div>
  <el-button size="small" type="primary" @click="openDialog">{{ $lang.add_class_name }}</el-button>
  <el-row class="mt-20">
    <el-col>
      <el-table style="width: 100%" :data="tableData">
        <div slot="empty">
          <span v-if="!tableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.load_data }}&#32;</span>
          <span v-if="!(tableData.length || tableLoading)">{{ $lang.no_data }}</span>
        </div>
        <el-table-column prop="level_name" :label="$lang.class_name" width="80" show-overflow-tooltip="" tooltip-effect="light"></el-table-column>
        <el-table-column prop="expense" :label="$lang.income">
          <template slot-scope="{ row: n }">
            <template v-if="n.expense.min || n.expense.max">&#32;{{ n.expense.min + " &lt; " + $lang.income }}&#32;{{ n.expense.max ? " ≤ " + n.expense.max : "" }}&#32;</template>
            <span v-else>-</span>
          </template>
        </el-table-column>
        <el-table-column prop="buy_num" :label="$lang.pay_good_num">
          <template slot-scope="{ row: n }">
            <template v-if="n.buy_num.min || n.buy_num.max">&#32;{{ n.buy_num.min + " &lt; " + $lang.pay_good_num }}&#32;{{ n.buy_num.max ? " ≤ " + n.buy_num.max : "" }}&#32;</template>
            <span v-else>-</span>
          </template>
        </el-table-column>
        <el-table-column prop="login_times" :label="$lang.accumulated_login_time">
          <template slot-scope="{ row: n }">
            <template v-if="n.login_times.min || n.login_times.max">&#32;{{ n.login_times.min + " &lt; " + $lang.accumulated_login_time }}&#32;{{ n.login_times.max ? " ≤ " + n.login_times.max : "" }}&#32;</template>
            <span v-else>-</span>
          </template>
        </el-table-column>
        <el-table-column prop="login_times" :label="$lang.recent_Login">
          <template slot-scope="{ row: n }">
            <template v-if="n.last_login_times.min || n.last_login_times.max">&#32;{{ n.last_login_times.min + " &lt; " + $lang.recent + n.last_login_times.day + $lang.login_time_day }}&#32;{{ n.last_login_times.max ? " ≤ " + n.last_login_times.max : "" }}&#32;</template>
            <span v-else>-</span>
          </template>
        </el-table-column>
        <el-table-column prop="renew_times" :label="$lang.renewal_number">
          <template slot-scope="{ row: n }">
            <template v-if="n.renew_times.min || n.renew_times.max">&#32;{{ n.renew_times.min + " &lt; " + $lang.renewal_number }}&#32;{{ n.renew_times.max ? " ≤ " + n.renew_times.max : "" }}&#32;</template>
            <span v-else>-</span>
          </template>
        </el-table-column>
        <el-table-column prop="last_renew_times" :label="$lang.recent_renewal_time">
          <template slot-scope="{ row: n }">
            <template v-if="n.last_renew_times.min || n.last_renew_times.max">&#32;{{ n.last_renew_times.min + " &lt; " + $lang.recent + n.last_renew_times.day + $lang.renew_time }}&#32;{{ n.last_renew_times.max ? " ≤ " + n.last_renew_times.max : "" }}&#32;</template>
            <span v-else>-</span>
          </template>
        </el-table-column>
        <el-table-column :label="$lang.operation" width="135" align="center">
          <template slot-scope="{ row: n }">
            <el-button class="span-primary" icon="el-icon-edit" type="text" @click='openDialog("edit", n.id)'>{{ $lang.edit }}&#32;</el-button>
            <el-button class="span-danger" icon="el-icon-circle-close" type="text" @click="delRow(n.id)">{{ $lang.delete }}&#32;</el-button>
          </template>
        </el-table-column>
      </el-table>
      <el-pagination :current-page="search.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="search.limit" layout="total, sizes, prev, pager, next, jumper" :total="total" @size-change="handleSizeChange" @current-change="getUserLevel" @update:currentPage='$set(search, "page", $event)' @update:current-page='$set(search, "page", $event)' @update:pageSize='$set(search, "limit", $event)' @update:page-size='$set(search, "limit", $event)'></el-pagination>
    </el-col>
  </el-row>
  <addEditDia ref="addEditeDialog" :visible="dialogVis" @update:visible="dialogVis = $event" @submit-success="getUserLevel"></addEditDia>
</div>
</template>

<legacy-template index="1">
<div class="level_dia">
  <el-dialog v-on="$listeners" v-bind="$attrs" width="680px" :title="isAdd ? $lang.add : $lang.edit" @open="onOpen" @close="onClose">
    <Loading v-if="pageLoading"></Loading>
    <el-form v-else ref="elForm" :label-position='isPhone ? "top" : "left"' :inline="!isPhone" :model="formData" :rules="rules" size="small" label-width="140px">
      <el-row :gutter="15">
        <el-form-item class="normalErr" :label="$lang.class_name" prop="level_name" :rules='{   required: true,   message: $lang.enter_class_name,   trigger: "blur" }'>
          <el-input :style='{   width: isPhone ? "100%" : "277px" }' :placeholder="$lang.enter_class_name" v-model="formData.level_name"></el-input>
        </el-form-item>
        <el-row>
          <el-form-item :label="$lang.income" prop="expense_min">
            <span class="mr-10">{{ $lang.greater_than }}</span>
            <el-input-number :style="{   width: inputWidth }" :min="0" :controls="false" :placeholder="$lang.income_greater_than" v-model="formData.expense_min"></el-input-number>
          </el-form-item>
          <el-form-item label="" prop="expense_max">
            <span class="mr-10">{{ $lang.Less_or_equal }}</span>
            <el-input-number :style="{   width: inputWidth }" :min="0" :controls="false" :placeholder="$lang.income_less" v-model="formData.expense_max"></el-input-number>
          </el-form-item>
          <span class="last_text">
            <template>{{ formData.expense_min ? formData.expense_min + " &lt; " : "" }}</template>
            <template v-if="formData.expense_min || formData.expense_max">{{ $lang.income }}</template>
            <template>{{ formData.expense_max ? " ≤ " + formData.expense_max : "" }}</template>
          </span>
        </el-row>
        <el-row>
          <el-form-item :label="$lang.pay_good_num" prop="buy_num_min">
            <span class="mr-10">{{ $lang.greater_than }}</span>
            <el-input-number :style="{   width: inputWidth }" :min="0" :controls="false" :placeholder="$lang.num_greater_than" v-model="formData.buy_num_min"></el-input-number>
          </el-form-item>
          <el-form-item label="" prop="buy_num_max">
            <span class="mr-10">{{ $lang.Less_or_equal }}</span>
            <el-input-number :style="{   width: inputWidth }" :min="0" :controls="false" :placeholder="$lang.num_less" v-model="formData.buy_num_max"></el-input-number>
          </el-form-item>
          <span class="last_text">
            <template>{{ formData.buy_num_min ? formData.buy_num_min + " &lt; " : "" }}</template>
            <template v-if="formData.buy_num_min || formData.buy_num_max">{{ $lang.pay_good_num }}</template>
            <template>{{ formData.buy_num_max ? " ≤ " + formData.buy_num_max : "" }}</template>
          </span>
        </el-row>
        <el-row>
          <el-form-item :label="$lang.accumulated_login_time" prop="login_times_min">
            <span class="mr-10">{{ $lang.greater_than }}</span>
            <el-input-number :style="{   width: inputWidth }" :min="0" :controls="false" :placeholder="$lang.time_greater_than" v-model="formData.login_times_min"></el-input-number>
          </el-form-item>
          <el-form-item label="" prop="login_times_max">
            <span class="mr-10">{{ $lang.Less_or_equal }}</span>
            <el-input-number :style="{   width: inputWidth }" :min="0" :controls="false" :placeholder="$lang.time_less" v-model="formData.login_times_max"></el-input-number>
          </el-form-item>
          <span class="last_text">
            <template>{{ formData.login_times_min ? formData.login_times_min + " &lt; " : "" }}</template>
            <template v-if="formData.login_times_min || formData.login_times_max">{{ $lang.accumulated_login }}</template>
            <template>{{ formData.login_times_max ? " ≤ " + formData.login_times_max : "" }}</template>
          </span>
        </el-row>
        <el-row>
          <el-form-item style="margin-right: 0" :label="$lang.x_day" prop="last_login_times_day">
            <span slot="label">&#32;{{ $lang.recent }}<el-input-number class="padding_thin" :style='{   width: "30px",   padding: "0px 10px" }' :min="0" :max="99" :controls="false" v-model="formData.last_login_times_day"></el-input-number>{{ $lang.login_time_day }}&#32;</span>
          </el-form-item>
          <el-form-item label="" prop="last_login_times_min">
            <span class="mr-10">{{ $lang.greater_than }}</span>
            <el-input-number :style="{   width: inputWidth }" :min="0" :controls="false" :placeholder="$lang.time_greater_than" v-model="formData.last_login_times_min"></el-input-number>
          </el-form-item>
          <el-form-item label="" prop="last_login_times_max">
            <span class="mr-10">{{ $lang.Less_or_equal }}</span>
            <el-input-number :style="{   width: inputWidth }" :min="0" :controls="false" :placeholder="$lang.time_less" v-model="formData.last_login_times_max"></el-input-number>
          </el-form-item>
          <span class="last_text">
            <template>{{ formData.last_login_times_min ? formData.last_login_times_min + " &lt; " : "" }}</template>
            <template v-if="formData.last_login_times_min || formData.last_login_times_max">{{ $lang.recent_login }}</template>
            <template>{{ formData.last_login_times_max ? " ≤ " + formData.last_login_times_max : "" }}</template>
          </span>
        </el-row>
        <el-row>
          <el-form-item :label="$lang.renewal_number" prop="renew_times_min">
            <span class="mr-10">{{ $lang.greater_than }}</span>
            <el-input-number :style="{   width: inputWidth }" :min="0" :controls="false" :placeholder="$lang.time_greater_than" v-model="formData.renew_times_min"></el-input-number>
          </el-form-item>
          <el-form-item label="" prop="renew_times_max">
            <span class="mr-10">{{ $lang.Less_or_equal }}</span>
            <el-input-number :style="{   width: inputWidth }" :min="0" :controls="false" :placeholder="$lang.time_greater_than" v-model="formData.renew_times_max"></el-input-number>
          </el-form-item>
          <span class="last_text">
            <template>{{ formData.renew_times_min ? formData.renew_times_min + " &lt; " : "" }}</template>
            <template v-if="formData.renew_times_min || formData.renew_times_max">{{ $lang.renewal_number }}</template>
            <template>{{ formData.renew_times_max ? " ≤ " + formData.renew_times_max : "" }}</template>
          </span>
        </el-row>
        <el-row>
          <el-form-item style="margin-right: 0" :label="$lang.x_day_recent" prop="last_renew_times_day">
            <span slot="label">&#32;{{ $lang.recent }}<el-input-number class="padding_thin" :style='{   width: "30px" }' :min="0" :max="99" :controls="false" placeholder="" v-model="formData.last_renew_times_day"></el-input-number>{{ $lang.renew_time }}&#32;</span>
          </el-form-item>
          <el-form-item label="" prop="last_renew_times_min">
            <span class="mr-10">{{ $lang.greater_than }}</span>
            <el-input-number :style="{   width: inputWidth }" :min="0" :controls="false" :placeholder="$lang.time_greater_than" v-model="formData.last_renew_times_min"></el-input-number>
          </el-form-item>
          <el-form-item label="" prop="last_renew_times_max">
            <span class="mr-10">{{ $lang.Less_or_equal }}</span>
            <el-input-number :style="{   width: inputWidth }" :min="0" :controls="false" :placeholder="$lang.time_less" v-model="formData.last_renew_times_max"></el-input-number>
          </el-form-item>
          <span class="last_text">
            <template>{{ formData.last_renew_times_min ? formData.last_renew_times_min + " &lt; " : "" }}</template>
            <template v-if="formData.last_renew_times_min || formData.last_renew_times_max">{{ $lang.recent_renewal }}</template>
            <template>{{ formData.last_renew_times_max ? " ≤ " + formData.last_renew_times_max : "" }}</template>
          </span>
        </el-row>
      </el-row>
    </el-form>
    <div slot="footer">
      <el-button @click="close">{{ $lang.cancel }}</el-button>
      <el-button type="primary" @click="handelConfirm">{{ $lang.confirm }}</el-button>
    </div>
  </el-dialog>
</div>
</legacy-template>

<legacy-template index="2">
<div>
  <svg style="margin: auto; background: #fff; display: block" xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="121px" height="121px" viewBox="0 0 100 100" preserveAspectRatio="xMidYMid">
    <path d="M10 50A40 40 0 0 0 90 50A40 43 0 0 1 10 50" fill="#2f54ea" stroke="none">
      <animateTransform attributeName="transform" type="rotate" dur="1s" repeatCount="indefinite" keyTimes="0;1" values="0 50 51.5;360 50 51.5"></animateTransform>
    </path>
  </svg>
</div>
</legacy-template>

<script>
// Baseline module c184 in js/CustomerLevel~31ecd969.e279bdd9.js:1:1598
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var n = __adminRender0,
    s = __adminStaticRenderFns0,
    r = (a("a9e3"), a("ac1f"), a("841c"), a("96cf"), a("1da1")),
    i = __adminRender1,
    l = __adminStaticRenderFns1,
    o = (a("4de4"), a("caad"), a("b64b"), a("2532"), __adminRender2),
    m = __adminStaticRenderFns2,
    _ = {
      data: function () {
        return {};
      },
      created: function () {},
      mounted: function () {},
      methods: {},
      computed: {},
      watch: {}
    },
    u = _,
    c = a("2877"),
    d = Object(c["a"])(u, o, m, !0, null, "84f30556", null),
    g = d.exports,
    f = a("a27e");
  function p(e) {
    return Object(f["a"])({
      url: "user_level/list",
      params: e
    });
  }
  function h(e) {
    return Object(f["a"])({
      url: "user_level/level",
      method: "post",
      params: e
    });
  }
  function x(e) {
    return Object(f["a"])({
      url: "user_level/levelpage",
      params: {
        id: e
      }
    });
  }
  function b(e) {
    return Object(f["a"])({
      url: "user_level/level",
      method: "delete",
      params: {
        id: e
      }
    });
  }
  var v = {
      components: {
        Loading: g
      },
      data: function () {
        var e = this,
          t = function (t, a, n) {
            a < e.formData.expense_min ? n(new Error(e.$lang.value_greater_than)) : n();
          },
          a = function (t, a, n) {
            a < e.formData.buy_num_min ? n(new Error(e.$lang.value_greater_than)) : n();
          },
          n = function (t, a, n) {
            a < e.formData.login_times_min ? n(new Error(e.$lang.value_greater_than)) : n();
          },
          s = function (t, a, n) {
            a < e.formData.last_login_times_min ? n(new Error(e.$lang.value_greater_than)) : n();
          },
          r = function (t, a, n) {
            a < e.formData.renew_times_min ? n(new Error(e.$lang.value_greater_than)) : n();
          },
          i = function (t, a, n) {
            a < e.formData.last_renew_times_min ? n(new Error(e.$lang.value_greater_than)) : n();
          };
        return {
          inputWidth: "100px",
          isPhone: !1,
          clentWidth: document.body.clientWidth,
          pageLoading: !1,
          isAdd: !1,
          isEdit: !1,
          formData: {
            id: "",
            level_name: "",
            expense_min: 0,
            expense_max: 0,
            buy_num_min: 0,
            buy_num_max: 0,
            login_times_min: 0,
            login_times_max: 0,
            last_login_times_day: 10,
            last_login_times_min: 0,
            last_login_times_max: 0,
            renew_times_min: 0,
            renew_times_max: 0,
            last_renew_times_min: 0,
            last_renew_times_max: 0,
            last_renew_times_day: 10
          },
          rules: {
            expense_min: [],
            expense_max: [{
              validator: t,
              trigger: "blur"
            }],
            buy_num_min: [],
            buy_num_max: [{
              validator: a,
              trigger: "blur"
            }],
            login_times_min: [],
            login_times_max: [{
              validator: n,
              trigger: "blur"
            }],
            last_login_times_day: [],
            last_login_times_min: [],
            last_login_times_max: [{
              validator: s,
              trigger: "blur"
            }],
            renew_times_min: [],
            renew_times_max: [{
              validator: r,
              trigger: "blur"
            }],
            last_renew_times_min: [],
            last_renew_times_max: [{
              validator: i,
              trigger: "blur"
            }],
            last_renew_times_day: []
          }
        };
      },
      created: function () {},
      mounted: function () {
        var e = this;
        window.addEventListener("resize", this.resize), this.$once("hook:beforeDestroy", function () {
          window.removeEventListener("resize", e.resize);
        });
      },
      methods: {
        resize: function () {
          this.clentWidth = document.body.clientWidth;
        },
        onOpen: function () {
          var e = this;
          return Object(r["a"])(regeneratorRuntime.mark(function t() {
            var a, n, s, r, i, l, o;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  if (!e.formData.id) {
                    t.next = 19;
                    break;
                  }
                  return e.pageLoading = !0, t.next = 4, x(e.formData.id);
                case 4:
                  if (a = t.sent, n = a.data, 200 === n.status) {
                    t.next = 9;
                    break;
                  }
                  return e.$message.error(n.msg), t.abrupt("return");
                case 9:
                  for (s = n.data.level_rule, e.formData.level_name = s.level_name, e.formData.last_login_times_day = s.last_login_times.day, e.formData.last_renew_times_day = s.last_renew_times.day, r = ["id", "level_name", "create_time", "update_time"], i = Object.keys(s).filter(function (e) {
                    return !r.includes(e);
                  }), l = 0; l < i.length; l++) o = i[l], e.formData[o + "_min"] = s[o].min, e.formData[o + "_max"] = s[o].max;
                  e.pageLoading = !1, t.next = 20;
                  break;
                case 19:
                  Object.assign(e.$data.formData, e.$options.data().formData);
                case 20:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        onClose: function () {
          var e = this;
          this.$nextTick(function () {
            e.$refs.elForm.resetFields();
          }), Object.assign(this.$data.formData, this.$options.data().formData), this.isAdd = !1, this.isEdit = !1;
        },
        close: function () {
          var e = this;
          this.$nextTick(function () {
            e.$refs.elForm.resetFields();
          }), this.$emit("update:visible", !1), Object.assign(this.$data.formData, this.$options.data().formData), this.isAdd = !1, this.isEdit = !1;
        },
        handelConfirm: function () {
          var e = this;
          this.$refs.elForm.validate(function () {
            var t = Object(r["a"])(regeneratorRuntime.mark(function t(a) {
              var n, s;
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (a) {
                      t.next = 2;
                      break;
                    }
                    return t.abrupt("return");
                  case 2:
                    return e.isAdd && delete e.formData.id, t.next = 5, h(e.formData);
                  case 5:
                    if (n = t.sent, s = n.data, 200 === s.status) {
                      t.next = 10;
                      break;
                    }
                    return e.$message.error(s.msg), t.abrupt("return");
                  case 10:
                    e.$message.success(s.msg), e.$emit("submit-success", !0), e.close();
                  case 13:
                  case "end":
                    return t.stop();
                }
              }, t);
            }));
            return function (e) {
              return t.apply(this, arguments);
            };
          }());
        }
      },
      computed: {},
      watch: {
        clentWidth: {
          handler: function (e) {
            this.isPhone = e < 600, this.inputWidth = e < 600 ? "100%" : "100px";
          },
          immediate: !0
        }
      }
    },
    w = v,
    $ = (a("e309"), Object(c["a"])(w, i, l, !1, null, "247c313f", null)),
    D = $.exports,
    y = {
      components: {
        addEditDia: D
      },
      metaInfo: {
        title: window.zjmf_cw_lang.class_name
      },
      data: function () {
        return {
          tableLoading: !1,
          dialogVis: !1,
          tableData: [],
          total: 0,
          search: {
            page: 1,
            limit: Number(localStorage.getItem("limit")) || 50,
            orderby: "id",
            sorting: "desc"
          }
        };
      },
      created: function () {
        this.getUserLevel();
      },
      mounted: function () {},
      methods: {
        handleSizeChange: function () {
          var e = this;
          return Object(r["a"])(regeneratorRuntime.mark(function t() {
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  e.search.page = 1, e.getUserLevel();
                case 2:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        openDialog: function (e, t) {
          "edit" === e ? (this.$refs.addEditeDialog.isEdit = !0, this.$refs.addEditeDialog.formData.id = t) : this.$refs.addEditeDialog.isAdd = !0, this.dialogVis = !0;
        },
        getUserLevel: function () {
          var e = this;
          return Object(r["a"])(regeneratorRuntime.mark(function t() {
            var a, n;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.tableLoading = !0, t.next = 3, p(e.search);
                case 3:
                  if (a = t.sent, n = a.data, 200 === n.status) {
                    t.next = 9;
                    break;
                  }
                  return e.$message.error(n.msg), e.tableLoading = !1, t.abrupt("return");
                case 9:
                  e.tableLoading = !1, e.tableData = n.data.list, e.total = n.data.total;
                case 12:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        delRow: function (e) {
          var t = this;
          this.$confirm(this.$lang.delete_class_name, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(function () {
            b(e).then(function (e) {
              200 !== e.data.status ? t.$message.error(e.data.msg) : (t.$message.success(e.data.msg), t.getUserLevel());
            });
          }).catch(function () {});
        }
      },
      computed: {},
      watch: {}
    },
    k = y,
    C = Object(c["a"])(k, n, s, !1, null, "1ec9f9ec", null);
  t["default"] = C.exports;
}
</script>

<style scoped data-scope="data-v-247c313f">
.last_text {
  display: -webkit-inline-box;
  display: -ms-inline-flexbox;
  display: inline-flex;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
  height: 32px;
  text-indent: 15px;
  width: -webkit-max-content;
  width: -moz-max-content;
  width: max-content;
}
@media screen and (max-width:600px) {
  .last_text {
    text-indent: 0;
  }
  .level_dia::v-deep .el-dialog__body {
    height: 50vh;
    overflow-y: auto;
  }
}
::v-deep .el-form-item__error {
  margin-left: 34px;
}
.normalErr::v-deep .el-form-item__error {
  margin-left: 0;
}
.padding_thin::v-deep .el-input__inner {
  padding-left: 5px;
  padding-right: 5px;
}
.fade-transform-enter-active,.fade-transform-leave-active {
  -webkit-transition: all .1s;
  transition: all .1s;
}
.fade-transform-enter {
  opacity: 0;
  -webkit-transform: translateX(-30px);
  transform: translateX(-30px);
}
.fade-transform-leave-to {
  opacity: 0;
  -webkit-transform: translateX(30px);
  transform: translateX(30px);
}
</style>
