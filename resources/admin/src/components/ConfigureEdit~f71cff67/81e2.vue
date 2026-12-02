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
    supplierApi = a("0085"),
    c = {
      data: function () {
        var e;
        return e = {
          now: this.$moment(),
          searchInput: "",
          btnLoading: !1,
          tableList: [],
          tableLoading: !1,
          listRequest: 0,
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
      beforeDestroy() {
        this.listRequest++;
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
                  }, t.next = 4, supplierApi.c(a);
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
        async getTable(hosts, request) {
          const response = await supplierApi.d({hostid: Array.from(hosts.values(), host => host.id)}).catch(() => null);
          if (!response || request !== this.listRequest) return;
          const {data} = response;
          if (data.status != 200) {
            this.$message.error(data.msg);
            return;
          }
          for (const manual of data.data.upper_manual) {
            const host = hosts.get(String(manual.hid));
            if (host) host.hostobj = manual;
          }
        },
        async getTableTwo(supplierId, hosts, request) {
          const hostid = Array.from(hosts.values(), matches => matches[0].dcimid);
          const response = await supplierApi.f(this.$qs.stringify({id: supplierId, hostid})).catch(() => null);
          if (!response || request !== this.listRequest) return;
          const {data} = response;
          if (data.status != 200) {
            this.$message.error(data.msg);
            return;
          }
          for (const upstream of data.data.hosts) {
            const matches = hosts.get(String(upstream.id));
            if (!matches) continue;
            for (const host of matches) {
              host.hostobj = this.compareUpstreamHost(host, {
                ...upstream,
                currency: data.data.currency,
                dedicatedip: upstream.dedicatedip ?? ""
              });
            }
          }
        },
        compareUpstreamHost(host, upstream) {
          const textArr = [];
          const textArr2 = [];
          if (Number(host.amount) < Number(upstream.amount)) textArr.push("供应商的续费金额高于本地续费金额");
          if (host.dedicatedip != upstream.dedicatedip && host.port != upstream.port) {
            textArr.push("供应商分配的ip及端口与本地不一致");
          } else if (host.dedicatedip != upstream.dedicatedip) {
            textArr.push("供应商分配的ip与本地不一致");
          } else if (host.port != upstream.port) {
            textArr.push("供应商分配的端口与本地不一致");
          }
          if (host.domainstatus != upstream.domainstatus) textArr.push("供应商产品状态与本地不一致");
          if (host.initiative_renew != upstream.initiative_renew) {
            textArr.push(upstream.initiative_renew == 0 ? "供应商余额续费已关闭" : "供应商余额续费已开启");
          }
          if (host.assignedips && !(upstream.assignedips || "").includes(host.assignedips.split(",", 1)[0])) {
            textArr2.push("供应商分配的其他ip与本地不一致");
          }
          if (upstream.password_mismatches?.[host.id] === true) textArr2.push("供应商的密码与本地不一致");
          if (host.nextduedate - upstream.nextduedate > 30) textArr2.push("供应商产品到期时间比本地早");
          return {...upstream, textArr, textArr2};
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
        async getlist() {
          const request = ++this.listRequest;
          this.$urlUpdate({searchInput: this.searchInput}, location.href, this.$route.query);
          this.tableLoading = true;
          const params = {
            page: this.search.page,
            limit: this.search.limit,
            order: "",
            sort: "DESC",
            keyword: this.searchInput
          };
          if (this.id) params.id = this.id;
          const response = await supplierApi.h(params).catch(() => null);
          if (request !== this.listRequest) return;
          this.tableLoading = false;
          if (!response) return;
          const {data} = response;
          if (data.status != 200) {
            this.$message.error(data.msg);
            return;
          }
          this.prefix = data.data.prefix;
          this.tableList = data.data.hosts.map(host => ({...host, dedicatedip: host.dedicatedip ?? "", hostobj: {}}));
          this.total = data.data.total;

          const manualHosts = new Map();
          const supplierHosts = new Map();
          for (const host of this.tableList) {
            if (host.api_type === "manual") {
              manualHosts.set(String(host.id), host);
              continue;
            }
            if (!Number(host.dcimid)) continue;
            const supplierId = String(this.id || host.zjmf_api_id);
            const hostId = String(host.dcimid);
            if (!supplierHosts.has(supplierId)) supplierHosts.set(supplierId, new Map());
            const hosts = supplierHosts.get(supplierId);
            if (!hosts.has(hostId)) hosts.set(hostId, []);
            hosts.get(hostId).push(host);
          }
          const updates = Array.from(supplierHosts, ([supplierId, hosts]) => this.getTableTwo(supplierId, hosts, request));
          if (manualHosts.size) updates.push(this.getTable(manualHosts, request));
          return Promise.all(updates);
        }
      }
    },
    u = c,
    d = a("2877"),
    m = Object(d["a"])(u, i, l, !1, null, null, null);
  t["a"] = m.exports;
}
</script>
