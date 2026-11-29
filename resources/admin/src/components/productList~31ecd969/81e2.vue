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
      <template slot-scope="{ row: r }">
        <el-popover trigger="hover" placement="right">
          <el-row>
            <el-col v-if="r.cancel_list">
              <p style="marginTop: 9px; color: #ff6262">{{ $lang.disable_and_remove_product }}</p>
              <p style="font-size: 12px; marginTop: 0; marginBottom: 7px"><span style="color: #798494">{{ $lang.cancel_time }}：</span>&#32;{{ r.cancel_list.crtype }}&#32;</p>
              <p style="font-size: 12px; marginTop: 0; marginBottom: 7px"><span style="color: #798494">{{ $lang.cancel_reason }}：</span>&#32;{{ r.cancel_list.reason }}&#32;</p>
            </el-col>
            <el-col>
              <p style="font-size: 12px; marginTop: 0; marginBottom: 0px"><span style="color: #798494">{{ $lang.due_time }}：</span>&#32;{{ 0 === r.nextduedate ? $lang.no : $moment(1e3 * r.nextduedate).format("YYYY-MM-DD HH:mm") }}&#32;</p>
            </el-col>
          </el-row>
          <span slot="reference">&#32;{{ r.nextduedate ? $timeDiff(1e3 * r.nextduedate) : "-" }}&#32;<img v-if="r.cancel_list" style="vertical-align: middle" slot="reference" src="img/sigh.d14ddcca.svg" alt="" width="14px"></span>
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
// Baseline module 81e2 in js/productList~31ecd969.1a79e2e0.js:1:2788
export default function (e, t, a) {
  "use strict";

  var n = __adminRender0,
    r = __adminStaticRenderFns0,
    i = (a("a630"), a("c975"), a("d81d"), a("a9e3"), a("d3b7"), a("ac1f"), a("6062"), a("3ca3"), a("841c"), a("1276"), a("ddb0"), a("b85c")),
    l = (a("96cf"), a("1da1")),
    o = a("ade3"),
    s = a("0085"),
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
        }, Object(o["a"])(e, "btnLoading", !1), Object(o["a"])(e, "formData", {
          regate: null,
          amount: "",
          billingcycle: "",
          dedicatedip: "",
          assignedips: "",
          create_time: null
        }), Object(o["a"])(e, "rules", {}), Object(o["a"])(e, "editId", ""), Object(o["a"])(e, "dialogTitle", "添加供应商产品信息"), Object(o["a"])(e, "billingcycleList", [{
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
        }]), Object(o["a"])(e, "prefix", ""), e;
      },
      mounted: function () {
        var e = location.href.split("searchObj")[1] ? this.$arrangeUrl(encodeURI(location.href.split("searchObj")[1])) : void 0;
        e && (this.searchInput = JSON.parse(e)["searchInput"]), this.getlist();
      },
      methods: {
        countDown: function (e) {
          var t = this.now,
            a = 1e3 * e,
            n = this.$moment.duration(a - t, "ms"),
            r = n.get("hours");
          return r;
        },
        submit: function () {
          var e = this;
          return Object(l["a"])(regeneratorRuntime.mark(function t() {
            var a, n;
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
                  }, t.next = 4, Object(s["c"])(a);
                case 4:
                  n = t.sent, e.btnLoading = !1, e.dialogVisiable = !1, 200 == n.data.status ? (e.$message.success(n.data.msg), e.getlist()) : e.$message.error(n.data.msg);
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
          return Object(l["a"])(regeneratorRuntime.mark(function a() {
            var n, r, l, o, c, u, d, p;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return n = {
                    hostid: e
                  }, a.next = 3, Object(s["d"])(n);
                case 3:
                  if (r = a.sent, 200 == r.data.status) {
                    l = Object(i["a"])(r.data.data.upper_manual);
                    try {
                      for (l.s(); !(o = l.n()).done;) {
                        c = o.value, u = Object(i["a"])(t.tableList);
                        try {
                          for (u.s(); !(d = u.n()).done;) p = d.value, c.hid == p.id && (p.hostobj = c);
                        } catch (f) {
                          u.e(f);
                        } finally {
                          u.f();
                        }
                      }
                    } catch (f) {
                      l.e(f);
                    } finally {
                      l.f();
                    }
                  } else t.$message.error(r.data.msg);
                case 5:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        getTableTwo: function (e, t) {
          var a = this;
          return Object(l["a"])(regeneratorRuntime.mark(function n() {
            var r, l, o, c, u, d, p, f, m, h, b, g, _;
            return regeneratorRuntime.wrap(function (n) {
              while (1) switch (n.prev = n.next) {
                case 0:
                  return r = {
                    id: e,
                    hostid: t
                  }, n.next = 3, Object(s["f"])(a.$qs.stringify(r));
                case 3:
                  if (l = n.sent, 200 != l.data.status) {
                    n.next = 69;
                    break;
                  }
                  o = Object(i["a"])(l.data.data.hosts), n.prev = 6, o.s();
                case 8:
                  if ((c = o.n()).done) {
                    n.next = 59;
                    break;
                  }
                  u = c.value, u.currency = l.data.data.currency, null == u.dedicatedip && (u.dedicatedip = ""), d = Object(i["a"])(a.tableList), n.prev = 13, d.s();
                case 15:
                  if ((p = d.n()).done) {
                    n.next = 49;
                    break;
                  }
                  if (f = p.value, u.id != f.dcimid) {
                    n.next = 47;
                    break;
                  }
                  if (f.hostobj = u, m = [], h = [], Number(f.amount) < Number(u.amount) && m.push("供应商的续费金额高于本地续费金额"), f.dedicatedip != u.dedicatedip && f.port != u.port ? m.push("供应商分配的ip及端口与本地不一致") : f.dedicatedip != u.dedicatedip ? m.push("供应商分配的ip与本地不一致") : f.port != u.port && m.push("供应商分配的端口与本地不一致"), f.domainstatus != u.domainstatus && m.push("供应商产品状态与本地不一致"), f.initiative_renew != u.initiative_renew && (0 == u.initiative_renew ? m.push("供应商余额续费已关闭") : m.push("供应商余额续费已开启")), !f.assignedips) {
                    n.next = 43;
                    break;
                  }
                  b = Object(i["a"])(f.assignedips.split(",")), n.prev = 27, b.s();
                case 29:
                  if ((g = b.n()).done) {
                    n.next = 35;
                    break;
                  }
                  return _ = g.value, u.assignedips.indexOf(_) < 0 && h.push("供应商分配的其他ip与本地不一致"), n.abrupt("break", 35);
                case 33:
                  n.next = 29;
                  break;
                case 35:
                  n.next = 40;
                  break;
                case 37:
                  n.prev = 37, n.t0 = n["catch"](27), b.e(n.t0);
                case 40:
                  return n.prev = 40, b.f(), n.finish(40);
                case 43:
                  f.password != u.password && h.push("供应商的密码与本地不一致"), u.nextduedate < f.nextduedate && f.nextduedate - u.nextduedate > 30 && h.push("供应商产品到期时间比本地早"), f.hostobj.textArr = m, f.hostobj.textArr2 = h;
                case 47:
                  n.next = 15;
                  break;
                case 49:
                  n.next = 54;
                  break;
                case 51:
                  n.prev = 51, n.t1 = n["catch"](13), d.e(n.t1);
                case 54:
                  return n.prev = 54, d.f(), n.finish(54);
                case 57:
                  n.next = 8;
                  break;
                case 59:
                  n.next = 64;
                  break;
                case 61:
                  n.prev = 61, n.t2 = n["catch"](6), o.e(n.t2);
                case 64:
                  return n.prev = 64, o.f(), n.finish(64);
                case 67:
                  n.next = 70;
                  break;
                case 69:
                  a.$message.error(l.data.msg);
                case 70:
                case "end":
                  return n.stop();
              }
            }, n, null, [[6, 61, 64, 67], [13, 51, 54, 57], [27, 37, 40, 43]]);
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
          return Object(l["a"])(regeneratorRuntime.mark(function t() {
            var a, n, r, l, o, c, u, d, p, f, m, h, b, g, _, v, y, w, x, $, j, k, O, D;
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
                  }, e.id && (a.id = e.id), t.next = 6, Object(s["h"])(a);
                case 6:
                  if (n = t.sent, 200 == n.data.status) {
                    if (e.prefix = n.data.data.prefix, e.tableList = n.data.data.hosts.map(function (e) {
                      return null == e.dedicatedip && (e.dedicatedip = ""), e.hostobj = {}, e;
                    }), e.total = n.data.data.total, e.tableLoading = !1, e.id) {
                      r = [], l = [], o = Object(i["a"])(e.tableList);
                      try {
                        for (o.s(); !(c = o.n()).done;) u = c.value, "manual" == u.api_type ? r.push(u.id) : 0 != u.dcimid && l.push(u.dcimid);
                      } catch (z) {
                        o.e(z);
                      } finally {
                        o.f();
                      }
                      0 != r.length && e.getTable(r), 0 != l.length && e.getTableTwo(e.id, l);
                    } else {
                      d = [], p = [], f = Object(i["a"])(e.tableList);
                      try {
                        for (f.s(); !(m = f.n()).done;) h = m.value, "manual" == h.api_type ? p.push(h.id) : d.push(h.zjmf_api_id);
                      } catch (z) {
                        f.e(z);
                      } finally {
                        f.f();
                      }
                      0 != d.length && (d = Array.from(new Set(d))), b = [], g = Object(i["a"])(d);
                      try {
                        for (g.s(); !(_ = g.n()).done;) {
                          v = _.value, y = [], w = Object(i["a"])(e.tableList);
                          try {
                            for (w.s(); !(x = w.n()).done;) $ = x.value, v == $.zjmf_api_id && 0 != $.dcimid && y.push($.dcimid);
                          } catch (z) {
                            w.e(z);
                          } finally {
                            w.f();
                          }
                          j = {
                            didarr: y,
                            zjmfId: v
                          }, b.push(j);
                        }
                      } catch (z) {
                        g.e(z);
                      } finally {
                        g.f();
                      }
                      for (k = 0, O = b; k < O.length; k++) D = O[k], 0 != D.didarr.length && e.getTableTwo(D.zjmfId, D.didarr);
                      0 != p.length && e.getTable(p);
                    }
                  } else e.tableLoading = !1, e.$message.error(n.data.msg);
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
    p = Object(d["a"])(u, n, r, !1, null, null, null);
  t["a"] = p.exports;
}
</script>
