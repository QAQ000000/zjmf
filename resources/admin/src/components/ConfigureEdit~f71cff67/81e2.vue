<template>
<div>
  <el-input class="mr-10" :style='{   width: "150px" }' size="small" :placeholder="$lang.input_key_words" clearable="" @keyup.enter.native="searchClick" v-model="searchInput"></el-input>
  <el-button size="small" type="primary" icon="el-icon-search" :loading="btnLoading" @click="searchClick">{{ $lang.search }}</el-button>
  <el-table class="mt-20" :data="tableList" border="">
    <div slot="empty">
      <span v-if="!tableList.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
      <span v-if="!(tableList.length || tableLoading)">{{ $lang.no_data }}</span>
    </div>
    <el-table-column prop="id" label="ID" width="80" align="center"></el-table-column>
    <el-table-column prop="name" :label="$lang.product_name_host_name" width="190" align="left">
      <template slot-scope="t">
        <div class="flex-between">
          <div>
            <div class="flex">
              <el-popover placement="right" width="280" trigger="hover">
                <div>
                  <div v-for="(t, a) in t.row.hostobj.textArr" :key="a" style="display: flex; align-items: center">
                    <div style="width: 8px; height: 8px; background: #FF3D00; border-radius: 50%"></div>
                    <span class="ml-5">{{ t }}</span>
                  </div>
                  <div v-for="(t, a) in t.row.hostobj.textArr2" :key="t + a" style="display: flex; align-items: center">
                    <div style="width: 8px; height: 8px; background: #FCA426; border-radius: 50%"></div>
                    <span class="ml-5">{{ t }}</span>
                  </div>
                </div>
                <div slot="reference">
                  <i v-if='!("zjmf_api" != t.row.api_type || $valIsNull(t.row.hostobj.textArr) &amp;&amp; $valIsNull(t.row.hostobj.textArr2))' class="el-icon-warning" :style='($valIsNull(t.row.hostobj.textArr) || $valIsNull(t.row.hostobj.textArr2)) &amp;&amp; $valIsNull(t.row.hostobj.textArr) ? "color:#FCA426" : "color:#FF3D00;"'></i>
                </div>
              </el-popover>
              <router-link :to='{   name: "productInnerpage",   query: {     id: t.row.uid,     hid: t.row.id   } }'>
                <el-link>&#32;{{ t.row.name }}&#32;</el-link>
              </router-link>
            </div>
            <div :style='"zjmf_api" != t.row.api_type || $valIsNull(t.row.hostobj.textArr) &amp;&amp; $valIsNull(t.row.hostobj.textArr2) ? "" : "padding-left:15px;"'>{{ t.row.domain }}</div>
          </div>
          <div v-if='"manual" == t.row.api_type'>
            <i class="el-icon-edit-outline" @click="edit(t.row)"></i>
          </div>
        </div>
      </template>
    </el-table-column>
    <el-table-column prop="server_name" :label="$lang.supplier" width="120" align="center"></el-table-column>
    <el-table-column prop="username" :label="$lang.client" width="140">
      <template slot-scope="t">
        <div>
          <router-link :to='{   path: "/customer-view/abstract",   query: {     id: t.row.uid   } }'>
            <el-link @click="goToView(t.row.uid)">{{ t.row.username }}</el-link>
          </router-link>
        </div>
        <div>
          <span>{{ t.row.companyname }}</span>
        </div>
      </template>
    </el-table-column>
    <el-table-column prop="dedicatedip" label="IP" align="center" min-width="140"></el-table-column>
    <el-table-column prop="type_zh" :label="$lang.type" min-width="130" align="center"></el-table-column>
    <el-table-column prop="create_time" :label="$lang.purchasing_date" align="center" width="150">
      <template slot-scope="t">
        <div>&#32;{{ 0 === t.row.create_time ? "-" : $moment(1e3 * t.row.create_time).format("YYYY-MM-DD HH:mm:ss") }}&#32;</div>
        <div v-if="!$valIsNull(t.row.hostobj)" style="color: #999999">&#32;{{ 0 === t.row.hostobj.create_time || "0" == t.row.hostobj.create_time ? "" : $moment(1e3 * t.row.hostobj.create_time).format("YYYY-MM-DD HH:mm:ss") }}&#32;</div>
      </template>
    </el-table-column>
    <el-table-column prop="nextduedate" :label="$lang.expire_date" align="center" width="150">
      <template slot-scope="{ row: l }">
        <el-popover trigger="hover" placement="right">
          <el-row>
            <el-col v-if="l.cancel_list">
              <p style="marginTop: 9px; color: #ff6262">{{ $lang.disable_and_remove_product }}</p>
              <p style="font-size: 12px; marginTop: 0; marginBottom: 7px"><span style="color: #798494">{{ $lang.cancel_time }}：</span>&#32;{{ l.cancel_list.crtype }}&#32;</p>
              <p style="font-size: 12px; marginTop: 0; marginBottom: 7px"><span style="color: #798494">{{ $lang.cancel_reason }}：</span>&#32;{{ l.cancel_list.reason }}&#32;</p>
            </el-col>
            <el-col>
              <p style="font-size: 12px; marginTop: 0; marginBottom: 0px"><span style="color: #798494">{{ $lang.due_time }}：</span>&#32;{{ 0 === l.nextduedate ? $lang.no : $moment(1e3 * l.nextduedate).format("YYYY-MM-DD HH:mm") }}&#32;</p>
            </el-col>
          </el-row>
          <span slot="reference">&#32;{{ l.nextduedate ? $timeDiff(1e3 * l.nextduedate) : "-" }}&#32;<img v-if="l.cancel_list" style="vertical-align: middle" slot="reference" src="img/sigh.d14ddcca.svg" alt="" width="14px"></span>
        </el-popover>
      </template>
    </el-table-column>
    <el-table-column prop="amount" :label='$lang.renew_the_price + "/" + $lang.period' align="center" width="120">
      <template slot-scope="t">
        <div>&#32;{{ prefix }}{{ t.row.amount }}/{{ t.row.billingcycle_zh }}&#32;</div>
      </template>
    </el-table-column>
    <el-table-column prop="credit" :label="$lang.profit" align="center" width="120">
      <template slot-scope="t">&#32;{{ prefix }}{{ t.row.profit }}&#32;</template>
    </el-table-column>
    <el-table-column prop="saler" :label="$lang.sell" align="center" width="100"></el-table-column>
    <el-table-column prop="domainstatus_zh" :label="$lang.state" width="120" align="center">
      <template slot-scope="t">
        <span :style='"color:" + t.row.domainstatus_zh.color'>{{ t.row.domainstatus_zh.name }}</span>
      </template>
    </el-table-column>
  </el-table>
  <el-pagination :current-page="search.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="search.limit" layout="total, sizes, prev, pager, next, jumper" :total="total" @size-change="handleSizeChange" @current-change="getlist" @update:currentPage='$set(search, "page", $event)' @update:current-page='$set(search, "page", $event)' @update:pageSize='$set(search, "limit", $event)' @update:page-size='$set(search, "limit", $event)'></el-pagination>
  <el-dialog :visible="dialogVisiable" :title="dialogTitle" width="500px" @update:visible="dialogVisiable = $event" @close="dialogClose">
    <el-form ref="elForm" :model="formData" :rules="rules" label-width="auto">
      <el-form-item :label="$lang.supplier_expiration_time">
        <el-date-picker style="width: 100%" size="small" type="datetime" :placeholder="$lang.option_date" v-model="formData.regate"></el-date-picker>
      </el-form-item>
      <el-form-item :label="$lang.renew_the_price" prop="name">
        <el-input size="small" v-model="formData.amount"></el-input>
      </el-form-item>
      <el-form-item :label="$lang.period" prop="name">
        <el-select style="width: 100%" size="small" clearable="" placeholder="请选择" v-model="formData.billingcycle">
          <el-option v-for="e in billingcycleList" :key="e.value" :label="e.label" :value="e.label"></el-option>
        </el-select>
      </el-form-item>
      <el-form-item label="IP" prop="name">
        <el-input size="small" v-model="formData.dedicatedip"></el-input>
      </el-form-item>
      <el-form-item :label="$lang.append_ip" prop="name">
        <el-input size="small" type="textarea" v-model="formData.assignedips"></el-input>
      </el-form-item>
      <el-form-item :label="$lang.opening_time">
        <el-date-picker style="width: 100%" size="small" type="datetime" :placeholder="$lang.option_date" v-model="formData.create_time"></el-date-picker>
      </el-form-item>
    </el-form>
    <div slot="footer">
      <el-button size="small" @click="dialogVisiable = false">{{ $lang.cancel }}</el-button>
      <el-button size="small" type="primary" :loading="btnLoading" @click="submit">{{ $lang.confirm }}</el-button>
    </div>
  </el-dialog>
</div>
</template>

<script>
// Baseline module 81e2 in js/ConfigureEdit~f71cff67.689ec9c8.js:1:204
export default function (e, t, a) {
  "use strict";

  var i = __adminRender0,
    l = __adminStaticRenderFns0,
    s = (a("a630"), a("c975"), a("d81d"), a("a9e3"), a("d3b7"), a("ac1f"), a("6062"), a("3ca3"), a("841c"), a("1276"), a("ddb0"), a("b85c")),
    r = (a("96cf"), a("1da1")),
    n = a("ade3"),
    o = a("0085"),
    c = {
      data: function () {
        var e;
        return e = {
          now: this.$moment(),
          searchInput: "",
          btnLoading: !1,
          tableList: [],
          tableLoading: !1,
          search: {
            page: 1,
            limit: Number(localStorage.getItem("limit")) || 50
          },
          id: this.$route.query.id,
          total: 0,
          dialogVisiable: !1
        }, Object(n["a"])(e, "btnLoading", !1), Object(n["a"])(e, "formData", {
          regate: null,
          amount: "",
          billingcycle: "",
          dedicatedip: "",
          assignedips: "",
          create_time: null
        }), Object(n["a"])(e, "rules", {}), Object(n["a"])(e, "editId", ""), Object(n["a"])(e, "dialogTitle", "添加供应商产品信息"), Object(n["a"])(e, "billingcycleList", [{
          value: "free",
          label: this.$lang.free_charge
        }, {
          label: this.$lang.onetime,
          value: "onetime"
        }, {
          label: this.$lang.hour,
          value: "hour"
        }, {
          label: this.$lang.day,
          value: "day"
        }, {
          label: this.$lang.on_trial,
          value: "ontrial"
        }, {
          label: this.$lang.month,
          value: "monthly"
        }, {
          label: this.$lang.season,
          value: "quarterly"
        }, {
          label: this.$lang.half_year,
          value: "semiannually"
        }, {
          label: this.$lang.year,
          value: "annually"
        }, {
          label: this.$lang.two_years_limit,
          value: "biennially"
        }, {
          label: this.$lang.three_years_limit,
          value: "triennially"
        }, {
          label: this.$lang.four_years_limit,
          value: "fourly"
        }, {
          label: this.$lang.five_years_limit,
          value: "fively"
        }, {
          label: this.$lang.six_years_limit,
          value: "sixly"
        }, {
          label: this.$lang.seven_years_limit,
          value: "sevenly"
        }, {
          label: this.$lang.eight_year_limit,
          value: "eightly"
        }, {
          label: this.$lang.nine_year_limit,
          value: "ninely"
        }, {
          label: this.$lang.ten_year_limit,
          value: "tenly"
        }]), Object(n["a"])(e, "prefix", ""), e;
      },
      mounted: function () {
        var e = location.href.split("searchObj")[1] ? this.$arrangeUrl(encodeURI(location.href.split("searchObj")[1])) : void 0;
        e && (this.searchInput = JSON.parse(e)["searchInput"]), this.getlist();
      },
      methods: {
        countDown: function (e) {
          var t = this.now,
            a = 1e3 * e,
            i = this.$moment.duration(a - t, "ms"),
            l = i.get("hours");
          return l;
        },
        submit: function () {
          var e = this;
          return Object(r["a"])(regeneratorRuntime.mark(function t() {
            var a, i;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.btnLoading = !0, a = {
                    hid: e.editId,
                    regate: e.$moment(e.formData.regate).unix(),
                    amount: e.formData.amount,
                    billingcycle: e.formData.billingcycle,
                    assignedips: e.formData.assignedips,
                    dedicatedip: e.formData.dedicatedip,
                    create_time: e.$moment(e.formData.create_time).unix()
                  }, t.next = 4, Object(o["c"])(a);
                case 4:
                  i = t.sent, e.btnLoading = !1, e.dialogVisiable = !1, 200 == i.data.status ? (e.$message.success(i.data.msg), e.getlist()) : e.$message.error(i.data.msg);
                case 8:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        dialogClose: function () {
          this.editId = "", this.formData.regate = null, this.formData.amount = "", this.formData.billingcycle = "", this.formData.assignedips = "", this.formData.dedicatedip = "", this.formData.create_time = null, this.dialogTitle = this.$lang.add_supplier_product_information;
        },
        edit: function (e) {
          this.$valIsNull(e.hostobj) || (this.formData.regate = this.$moment(1e3 * Number(e.hostobj.regate)), this.formData.amount = e.hostobj.amount, this.formData.dedicatedip = e.hostobj.dedicatedip, this.formData.assignedips = e.hostobj.assignedips, this.formData.billingcycle = e.hostobj.billingcycle, this.formData.create_time = "0" != e.hostobj.create_time && "" != e.hostobj.create_time ? this.$moment(1e3 * Number(e.hostobj.create_time)) : null, this.dialogTitle = this.$lang.edit_supplier_product_information), this.editId = e.id, this.dialogVisiable = !0;
        },
        getTable: function (e) {
          var t = this;
          return Object(r["a"])(regeneratorRuntime.mark(function a() {
            var i, l, r, n, c, u, d, m;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return i = {
                    hostid: e
                  }, a.next = 3, Object(o["d"])(i);
                case 3:
                  if (l = a.sent, 200 == l.data.status) {
                    r = Object(s["a"])(l.data.data.upper_manual);
                    try {
                      for (r.s(); !(n = r.n()).done;) {
                        c = n.value, u = Object(s["a"])(t.tableList);
                        try {
                          for (u.s(); !(d = u.n()).done;) m = d.value, c.hid == m.id && (m.hostobj = c);
                        } catch (p) {
                          u.e(p);
                        } finally {
                          u.f();
                        }
                      }
                    } catch (p) {
                      r.e(p);
                    } finally {
                      r.f();
                    }
                  } else t.$message.error(l.data.msg);
                case 5:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        getTableTwo: function (e, t) {
          var a = this;
          return Object(r["a"])(regeneratorRuntime.mark(function i() {
            var l, r, n, c, u, d, m, p, h, g, f, b, _;
            return regeneratorRuntime.wrap(function (i) {
              while (1) switch (i.prev = i.next) {
                case 0:
                  return l = {
                    id: e,
                    hostid: t
                  }, i.next = 3, Object(o["f"])(a.$qs.stringify(l));
                case 3:
                  if (r = i.sent, 200 != r.data.status) {
                    i.next = 69;
                    break;
                  }
                  n = Object(s["a"])(r.data.data.hosts), i.prev = 6, n.s();
                case 8:
                  if ((c = n.n()).done) {
                    i.next = 59;
                    break;
                  }
                  u = c.value, u.currency = r.data.data.currency, null == u.dedicatedip && (u.dedicatedip = ""), d = Object(s["a"])(a.tableList), i.prev = 13, d.s();
                case 15:
                  if ((m = d.n()).done) {
                    i.next = 49;
                    break;
                  }
                  if (p = m.value, u.id != p.dcimid) {
                    i.next = 47;
                    break;
                  }
                  if (p.hostobj = u, h = [], g = [], Number(p.amount) < Number(u.amount) && h.push("供应商的续费金额高于本地续费金额"), p.dedicatedip != u.dedicatedip && p.port != u.port ? h.push("供应商分配的ip及端口与本地不一致") : p.dedicatedip != u.dedicatedip ? h.push("供应商分配的ip与本地不一致") : p.port != u.port && h.push("供应商分配的端口与本地不一致"), p.domainstatus != u.domainstatus && h.push("供应商产品状态与本地不一致"), p.initiative_renew != u.initiative_renew && (0 == u.initiative_renew ? h.push("供应商余额续费已关闭") : h.push("供应商余额续费已开启")), !p.assignedips) {
                    i.next = 43;
                    break;
                  }
                  f = Object(s["a"])(p.assignedips.split(",")), i.prev = 27, f.s();
                case 29:
                  if ((b = f.n()).done) {
                    i.next = 35;
                    break;
                  }
                  return _ = b.value, u.assignedips.indexOf(_) < 0 && g.push("供应商分配的其他ip与本地不一致"), i.abrupt("break", 35);
                case 33:
                  i.next = 29;
                  break;
                case 35:
                  i.next = 40;
                  break;
                case 37:
                  i.prev = 37, i.t0 = i["catch"](27), f.e(i.t0);
                case 40:
                  return i.prev = 40, f.f(), i.finish(40);
                case 43:
                  p.password != u.password && g.push("供应商的密码与本地不一致"), u.nextduedate < p.nextduedate && p.nextduedate - u.nextduedate > 30 && g.push("供应商产品到期时间比本地早"), p.hostobj.textArr = h, p.hostobj.textArr2 = g;
                case 47:
                  i.next = 15;
                  break;
                case 49:
                  i.next = 54;
                  break;
                case 51:
                  i.prev = 51, i.t1 = i["catch"](13), d.e(i.t1);
                case 54:
                  return i.prev = 54, d.f(), i.finish(54);
                case 57:
                  i.next = 8;
                  break;
                case 59:
                  i.next = 64;
                  break;
                case 61:
                  i.prev = 61, i.t2 = i["catch"](6), n.e(i.t2);
                case 64:
                  return i.prev = 64, n.f(), i.finish(64);
                case 67:
                  i.next = 70;
                  break;
                case 69:
                  a.$message.error(r.data.msg);
                case 70:
                case "end":
                  return i.stop();
              }
            }, i, null, [[6, 61, 64, 67], [13, 51, 54, 57], [27, 37, 40, 43]]);
          }))();
        },
        goToView: function (e) {
          this.$router.push({
            path: "/customer-view/abstract",
            query: {
              id: e
            }
          });
        },
        searchClick: function () {
          this.search.page = 1, this.getlist();
        },
        handleSizeChange: function () {
          this.search.page = 1, this.getlist();
        },
        getlist: function () {
          var e = this;
          return Object(r["a"])(regeneratorRuntime.mark(function t() {
            var a, i, l, r, n, c, u, d, m, p, h, g, f, b, _, v, y, $, w, x, D, k, j, C;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.$urlUpdate({
                    searchInput: e.searchInput
                  }, location.href, e.$route.query), e.tableLoading = !0, a = {
                    page: e.search.page,
                    limit: e.search.limit,
                    order: "",
                    sort: "DESC",
                    keyword: e.searchInput
                  }, e.id && (a.id = e.id), t.next = 6, Object(o["h"])(a);
                case 6:
                  if (i = t.sent, 200 == i.data.status) {
                    if (e.prefix = i.data.data.prefix, e.tableList = i.data.data.hosts.map(function (e) {
                      return null == e.dedicatedip && (e.dedicatedip = ""), e.hostobj = {}, e;
                    }), e.total = i.data.data.total, e.tableLoading = !1, e.id) {
                      l = [], r = [], n = Object(s["a"])(e.tableList);
                      try {
                        for (n.s(); !(c = n.n()).done;) u = c.value, "manual" == u.api_type ? l.push(u.id) : 0 != u.dcimid && r.push(u.dcimid);
                      } catch (z) {
                        n.e(z);
                      } finally {
                        n.f();
                      }
                      0 != l.length && e.getTable(l), 0 != r.length && e.getTableTwo(e.id, r);
                    } else {
                      d = [], m = [], p = Object(s["a"])(e.tableList);
                      try {
                        for (p.s(); !(h = p.n()).done;) g = h.value, "manual" == g.api_type ? m.push(g.id) : d.push(g.zjmf_api_id);
                      } catch (z) {
                        p.e(z);
                      } finally {
                        p.f();
                      }
                      0 != d.length && (d = Array.from(new Set(d))), f = [], b = Object(s["a"])(d);
                      try {
                        for (b.s(); !(_ = b.n()).done;) {
                          v = _.value, y = [], $ = Object(s["a"])(e.tableList);
                          try {
                            for ($.s(); !(w = $.n()).done;) x = w.value, v == x.zjmf_api_id && 0 != x.dcimid && y.push(x.dcimid);
                          } catch (z) {
                            $.e(z);
                          } finally {
                            $.f();
                          }
                          D = {
                            didarr: y,
                            zjmfId: v
                          }, f.push(D);
                        }
                      } catch (z) {
                        b.e(z);
                      } finally {
                        b.f();
                      }
                      for (k = 0, j = f; k < j.length; k++) C = j[k], 0 != C.didarr.length && e.getTableTwo(C.zjmfId, C.didarr);
                      0 != m.length && e.getTable(m);
                    }
                  } else e.tableLoading = !1, e.$message.error(i.data.msg);
                case 8:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        }
      }
    },
    u = c,
    d = a("2877"),
    m = Object(d["a"])(u, i, l, !1, null, null, null);
  t["a"] = m.exports;
}
</script>
