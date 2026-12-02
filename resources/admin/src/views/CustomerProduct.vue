<template>
<div class="productlist">
  <h5 class="mt-0">{{ $lang.all_products_sold_system }}<el-link @click="openDoc">{{ $lang.help_document }}</el-link></h5>
  <el-tabs type="card" @tab-click="tabsStatusClick" v-model="activeName">
    <el-tab-pane v-for="(t, e) in domainstatusOptions" :key="e" :label="t" :name="e"></el-tab-pane>
  </el-tabs>
  <div>
    <div class="search_limit">
      <el-row class="search">
        <el-select :style='{   width: "110px",   marginRight: "8px" }' size="small" filterable="" :placeholder="$lang.select_category" clearable="" @change="changeQuery" v-model="condition.queryConditions">
          <el-option v-for="(t, e) in queryOption" :key="e" :label="t.name" :value="t.value"></el-option>
        </el-select>
        <template v-if='"" === condition.queryConditions'>
          <el-input :style='{   width: "130px",   marginRight: "8px" }' size="small" clearable="" v-model="aaa"></el-input>
        </template>
        <template v-if='"payment" === condition.queryConditions'>
          <el-select :style='{   width: "130px",   marginRight: "8px" }' size="small" filterable="" :placeholder="$lang.select_payment" clearable="" v-model="condition.payment">
            <el-option v-for="(t, e) in productBase.gateway_list" :key="e" :label="t.title" :value="t.name"></el-option>
          </el-select>
        </template>
        <template v-if='"product_type" === condition.queryConditions'>
          <el-select :style='{   width: "130px",   marginRight: "8px" }' size="small" filterable="" :placeholder="$lang.select_product_type" clearable="" v-model="condition.product_type">
            <el-option v-for="(t, e) in productBase.product_type" :key="e" :label="t" :value="e"></el-option>
          </el-select>
        </template>
        <template v-if='"domainstatus" === condition.queryConditions'>
          <el-select :style='{   width: "130px",   marginRight: "8px" }' size="small" filterable="" :placeholder="$lang.select_host_status" clearable="" v-model="condition.domainstatus">
            <el-option v-for="(t, e) in productBase.domainstatus" :key="e" :label="t" :value="e"></el-option>
          </el-select>
        </template>
        <template v-if='"billingcycle" === condition.queryConditions'>
          <el-select :style='{   width: "130px",   marginRight: "8px" }' size="small" filterable="" :placeholder="$lang.select_payment_period" clearable="" v-model="condition.billingcycle">
            <el-option v-for="(t, e) in productBase.billingcycle" :key="e" :label="t" :value="e"></el-option>
          </el-select>
        </template>
        <template v-if='"uid" === condition.queryConditions'>
          <el-autocomplete :style='{   width: "250px",   marginRight: "8px" }' :trigger-on-focus="true" size="small" :fetch-suggestions="querySearchAsync" :placeholder="$lang.please_enter_user_name" @input="clearUid" @select="handleSelect" v-model="condition.username">
            <template slot-scope="{ item: n }">
              <el-row>
                <el-col :span="24">
                  <span style="font-size: 14px">{{ n.username }}</span>
                  <span>{{ n.companyname ? " (" + n.companyname + ")" : "" }}</span>
                  <span>{{ n.id ? " - #" + n.id : "" }}</span>
                </el-col>
                <el-col style="margin-top: -10px" :span="24">
                  <span style="font-size: 12px; color: #999">{{ n.email }}</span>
                </el-col>
              </el-row>
            </template>
          </el-autocomplete>
        </template>
        <template v-if='"domain" === condition.queryConditions'>
          <el-input :style='{   width: "130px",   marginRight: "8px" }' size="small" :placeholder="$lang.enter_host_name" clearable="" @keyup.enter.native="searchHandeClick" v-model="condition.domain"></el-input>
        </template>
        <template v-if='"ip" === condition.queryConditions'>
          <el-input :style='{   width: "130px",   marginRight: "8px" }' size="small" :placeholder="$lang.please_ip" clearable="" @keyup.enter.native="searchHandeClick" v-model="condition.ip"></el-input>
        </template>
        <template v-if='"nextduedate" === condition.queryConditions'>
          <el-select :style='{   width: "130px",   marginRight: "8px" }' size="small" :placeholder="$lang.please_choose" clearable="" v-model="condition.nextduedate">
            <el-option v-for="(t, e) in searchSelOptions" :key="e" :label="t.name" :value="t.nextduedate"></el-option>
          </el-select>
        </template>
        <el-date-picker v-if="5 === condition.nextduedate" :style='{   width: "370px",   marginRight: "8px" }' popper-class="ywlbDate" size="small" type="datetimerange" value-format="timestamp" :start-placeholder="$lang.start_date" :end-placeholder="$lang.date_closed" :range-separator="$lang.go" clearable="" v-model="condition.start_time_show"></el-date-picker>
        <el-button size="small" type="primary" :loading="btnLoading" @click="searchHandeClick">&#32;{{ $lang.search }}</el-button>
      </el-row>
      <el-row class="ad_search">
        <el-col>
          <el-button :style='{   marginRight: "8px" }' size="small" @click="showSearchArea = !showSearchArea">&#32;{{ showSearchArea ? $lang.pack_up_the_search : $lang.advanced_search }}&#32;</el-button>
        </el-col>
      </el-row>
    </div>
    <el-form v-if="showSearchArea" ref="elForm" class="mt-10 mb-20 unfold-search" inline="" :model="condition" label-width="auto">
      <el-form-item :label="$lang.product_type">
        <el-select :style='{   width: "160px" }' size="small" filterable="" :placeholder="$lang.select_product_type" clearable="" v-model="condition.product_type">
          <el-option v-for="(t, e) in productBase.product_type" :key="e" :label="t" :value="e"></el-option>
        </el-select>
      </el-form-item>
      <el-form-item :label="$lang.host_state">
        <el-select :style='{   width: "160px" }' size="small" filterable="" :placeholder="$lang.select_host_status" clearable="" v-model="condition.domainstatus">
          <el-option v-for="(t, e) in productBase.domainstatus" :key="e" :label="t" :value="e"></el-option>
        </el-select>
      </el-form-item>
      <el-form-item :label="$lang.payment_period">
        <el-select :style='{   width: "160px" }' size="small" filterable="" :placeholder="$lang.select_payment_period" clearable="" v-model="condition.billingcycle">
          <el-option v-for="(t, e) in productBase.billingcycle" :key="e" :label="t" :value="e"></el-option>
        </el-select>
      </el-form-item>
      <el-form-item :label="$lang.host_name">
        <el-input :style='{   width: "160px" }' size="small" :placeholder="$lang.enter_host_name" clearable="" @keyup.enter.native="searchHandeClick" v-model="condition.domain"></el-input>
      </el-form-item>
      <el-form-item label="ip">
        <el-input :style='{   width: "160px" }' size="small" :placeholder="$lang.please_ip" clearable="" @keyup.enter.native="searchHandeClick" v-model="condition.ip"></el-input>
      </el-form-item>
      <el-form-item :label="$lang.client">
        <el-autocomplete :style='{   width: "160px" }' :trigger-on-focus="true" size="small" :fetch-suggestions="querySearchAsync" :placeholder="$lang.please_enter_user_name" @input="clearUid" @select="handleSelect" v-model="condition.username">
          <template slot-scope="{ item: n }">
            <el-row>
              <el-col :span="24">
                <span style="font-size: 14px">{{ n.username }}</span>
                <span>{{ n.companyname ? " (" + n.companyname + ")" : "" }}</span>
                <span>{{ n.id ? " - #" + n.id : "" }}</span>
              </el-col>
              <el-col style="margin-top: -10px" :span="24">
                <span style="font-size: 12px; color: #999">{{ n.email }}</span>
              </el-col>
            </el-row>
          </template>
        </el-autocomplete>
      </el-form-item>
      <el-form-item label=" ">
        <el-button size="mini" type="primary" :loading="btnLoading" @click="searchHandeClick">{{ $lang.search }}</el-button>
        <el-button size="mini" @click="clearSearchHandleClick">{{ $lang.empty }}</el-button>
      </el-form-item>
    </el-form>
    <el-table class="mt-10" :data="productListData" border="" @sort-change="changeSort">
      <div slot="empty">
        <span v-if="!productListData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
        <span v-if="!(productListData.length || tableLoading)">{{ $lang.no_data }}</span>
      </div>
      <el-table-column prop="id" label="ID" width="70" sortable="" align="center">
        <template slot-scope="{ row: n }">
          <router-link :to='{   name: "productInnerpage",   query: {     id: n.uid,     hid: n.id   } }'>
            <el-link>{{ n.id }}</el-link>
          </router-link>
        </template>
      </el-table-column>
      <el-table-column prop="username" :label="$lang.client">
        <template slot-scope="{ row: n }">
          <el-popover placement="right" title="" width="350" trigger="hover" @show="getUserInfo(n)" @hide="hideUserInfo(n)">
            <div v-if="activeCustomerHost === n.id" v-loading="userInfoLoading" style="padding-right: 10px">
              <p class="cp-title">{{ userFormData.username || "-" }}</p>
              <p class="mp-0 display-flex">
                <span>
                  <span class="cp-label">{{ $lang.customer_type }}:</span>
                  <span class="cp-value">{{ userFormData.usertype || "-" }}</span>
                </span>
                <a style="cursor: pointer" id="customerLogin" :href="currentDomain" target="_blank" @click="function (e) {   return (e.preventDefault(), getJwt(e)); }" @mousedown="rightHandleClick">
                  <div class="loginButton-wrapper">
                    <p class="user-login-btn">{{ $lang.log_customer }}</p>
                  </div>
                </a>
              </p>
              <p class="mp-0">
                <span class="cp-label">{{ $lang.firm }}:</span>
                <span class="cp-value">{{ userFormData.companyname || "-" }}</span>
              </p>
              <p class="mp-0">
                <span class="cp-label">{{ $lang.cellphone }}:</span>
                <span class="cp-value">{{ userFormData.phonenumber ? "+" + userFormData.phone_code + "." + userFormData.phonenumber : "-" }}</span>
              </p>
              <p class="mp-0">
                <span class="cp-label">{{ $lang.email }}:</span>
                <span class="cp-value">{{ userFormData.email || "-" }}</span>
              </p>
              <p class="mp-0">
                <span class="cp-label">QQ:</span>
                <span class="cp-value">{{ userFormData.qq || "-" }}</span>
              </p>
              <p class="mp-0">
                <span class="cp-label">{{ $lang.address }}:</span>
                <span class="cp-value">{{ userFormData.address1 || "-" }}</span>
              </p>
              <p class="mp-0">
                <span class="cp-label">{{ $lang.last_Login_ip }}:</span>
                <span class="cp-value">{{ userFormData.ip || "-" }}</span>
              </p>
              <p class="mp-0">
                <span class="cp-label">{{ $lang.admin_remark }}:</span>
                <span v-if="!showRemarks" class="cp-value">{{ userFormData.notes }}</span>
                <i v-if="!showRemarks" class="el-icon-edit-outline fz-16" @click="remarkClick"></i>
                <el-input v-if="showRemarks" class="cp-value" style="width: 200px" type="textarea" :autosize="{   minRows: 2,   maxRows: 4 }" @blur="onBlur(n.uid)" v-model="userFormData.notes"></el-input>
              </p>
            </div>
            <router-link slot="reference" :to='{   name: "abstract",   query: {     id: n.uid   } }'>
              <el-link>{{ n.username }}</el-link>
            </router-link>
          </el-popover>
        </template>
      </el-table-column>
      <el-table-column prop="productname" :label="$lang.product_host_name" width="200">
        <template slot-scope="{ row: n }">
          <router-link :to='{   name: "productInnerpage",   query: {     id: n.uid,     hid: n.id   } }'>
            <el-link :style='{   color: n.domainstatus ? n.domainstatus.color : "" }'>&#32;{{ n.productname }}</el-link>
          </router-link>
          <div class="second-row">{{ n.domain || "" }}</div>
        </template>
      </el-table-column>
      <el-table-column prop="dedicatedip" label="IP" width="120">
        <template slot-scope="{ row: n }">
          <span v-if="!n.dedicatedip">-</span>
          <el-popover v-if="n.assignedips.length" trigger="hover" placement="right" height="600" popper-class="mypopper" @show="activeIpHost = n.id" @hide="closeHostPopover('activeIpHost', n.id)">
            <table v-if="activeIpHost === n.id" style="border-spacing: 0">
              <thead>
                <tr>
                  <th class="popover_table_th1">{{ $lang.append_ip }}</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(e, n) in n.assignedips" :key="n" class="popover_table_tr">
                  <td class="popover_table_th1">{{ e }}</td>
                </tr>
              </tbody>
            </table>
            <div class="name-wrapper" slot="reference">
              <span>{{ n.dedicatedip }}</span>
              <span style="color: #409EFF">{{ n.assignedips.length ? "(" + n.assignedips.length + ")" : "" }}</span>
            </div>
          </el-popover>
          <div v-if="!n.assignedips.length">
            <span>{{ n.dedicatedip }}</span>
            <span style="color: #409EFF">{{ n.assignedips.length ? "(" + n.assignedips.length + ")" : "" }}</span>
          </div>
        </template>
      </el-table-column>
      <el-table-column prop="type" :label="$lang.type">
        <template slot-scope="{ row: n }">
          <div>&#32;{{ (productBase.product_type || {})[n.type] }}&#32;</div>
        </template>
      </el-table-column>
      <el-table-column prop="regdate" :label="$lang.purchasing_date" sortable="">
        <template slot-scope="{ row: n }">
          <div>&#32;{{ 0 === n.regdate ? "-" : $moment(1e3 * n.regdate).format("YYYY-MM-DD HH:mm") }}&#32;</div>
        </template>
      </el-table-column>
      <el-table-column prop="nextduedate" :label="$lang.expire_date" sortable="">
        <template slot-scope="{ row: r }">
          <el-popover trigger="hover" placement="right" @show="activeExpiryHost = r.id" @hide="closeHostPopover('activeExpiryHost', r.id)">
            <el-row v-if="activeExpiryHost === r.id">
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
      <el-table-column prop="billingcycle" :label="$lang.period" width="100">
        <template slot-scope="{ row: n }">&#32;{{ (productBase.billingcycle || {})[n.billingcycle] }}&#32;</template>
      </el-table-column>
      <el-table-column prop="amount" :label="$lang.price" sortable="">
        <template slot-scope="{ row: n }">
          <el-row>
            <el-col>
              <span>{{ n.amount }}</span>
            </el-col>
            <el-col v-if="1 === n.initiative_renew">
              <span :style='{   color: "#798494",   fontSize: "12px" }'>{{ $lang.automatic_renewal }}</span>
            </el-col>
          </el-row>
        </template>
      </el-table-column>
      <el-table-column prop="domainstatus" :label="$lang.state" sortable="" width="90" align="center">
        <template slot-scope="{ row: n }">
          <div :style='{   color: n.domainstatus &amp;&amp; n.domainstatus.color || "" }'>&#32;{{ n.domainstatus ? n.domainstatus.name : "" }}&#32;</div>
        </template>
      </el-table-column>
      <el-table-column prop="user_nickname" :label="$lang.sell"></el-table-column>
    </el-table>
    <el-row class="mt-10">
      <el-col class="tar" :span="24">
        <span class="mr-20">
          <span class="total-label">{{ $lang.total }}: </span>
          <span>{{ allTotal }}</span>
        </span>
        <span class="mr-20">
          <span class="total-label">{{ $lang.this_page_in_total }}: </span>
          <span>{{ pageTotal }}</span>
        </span>
      </el-col>
    </el-row>
  </div>
  <el-pagination v-if="adPageFlag &amp;&amp; !OriginalSearch" :current-page="condition.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="condition.pagecount" layout="total, prev, pager, next, jumper" :total="vuexTotal" @current-change="adSizeChange" @update:currentPage='$set(condition, "page", $event)' @update:current-page='$set(condition, "page", $event)' @update:pageSize='$set(condition, "pagecount", $event)' @update:page-size='$set(condition, "pagecount", $event)'></el-pagination>
  <el-pagination v-else :current-page="condition.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="condition.pagecount" layout="total, sizes, prev, pager, next, jumper" :total="total" @size-change="getProductList" @current-change="getProductList" @update:currentPage='$set(condition, "page", $event)' @update:current-page='$set(condition, "page", $event)' @update:pageSize='$set(condition, "pagecount", $event)' @update:page-size='$set(condition, "pagecount", $event)'></el-pagination>
</div>
</template>

<script>
// Baseline module 2e50 in js/CustomerProduct~31ecd969.8db7034b.js:1:222
export default function (t, e, n) {
  "use strict";

  n.r(e);
  var a = __adminRender0,
    r = __adminStaticRenderFns0,
    o = (n("d81d"), n("b0c0"), n("a9e3"), n("ac1f"), n("5319"), n("1276"), n("96cf"), n("1da1")),
    s = n("dd77"),
    c = n("af9c"),
    l = n("a27e");
  function u(t) {
    return Object(l["a"])({
      url: "host/list",
      params: t
    });
  }
  function d() {
    return Object(l["a"])({
      url: "host/get_timetype"
    });
  }
  function p(t) {
    return Object(l["a"])({
      url: "host/userInfo",
      method: "post",
      data: t
    });
  }
  function m(t) {
    return Object(l["a"])({
      url: "post_client_notes",
      method: "post",
      data: t
    });
  }
  var f = n("f6b0"),
    g = n("a78e"),
    _ = n.n(g),
    h = {
      metaInfo: {
        title: window.zjmf_cw_lang.business_list
      },
      data: function () {
        return {
          id: "",
          currentDomain: window.location.protocol + "//" + window.location.host.replace("8888", "9999") + "/clientarea",
          activeCustomerHost: null,
          activeIpHost: null,
          activeExpiryHost: null,
          userInfoRequest: 0,
          listRequest: 0,
          userInfoLoading: !1,
          userFormData: {},
          showRemarks: !1,
          activeName: "All",
          tableLoading: !1,
          adPageFlag: !1,
          OriginalSearch: void 0,
          first: !0,
          vuexTotal: this.$store.state.searchObj.total,
          aaa: "",
          labelWidth: window.document.body.clientWidth > 768 ? "100px" : null,
          queryConditions: "",
          searchSelOptions: [],
          searchSel: "",
          productListData: [],
          productBase: {},
          domainstatusOptions: {
            All: this.$lang.all,
            Active: this.$lang.activated,
            Cancelled: this.$lang.be_cancelled,
            Deleted: this.$lang.be_delete,
            Fraud: this.$lang.a_fraud,
            Pending: this.$lang.to_be_open,
            Suspended: this.$lang.has_suspended
          },
          total: 0,
          condition: {
            queryConditions: "",
            username: "",
            uid: "",
            start_time_show: [],
            start_time: [],
            page: 1,
            pagecount: Number(localStorage.getItem("limit")) || 50,
            order: "id",
            sort: "DESC",
            product_type: "",
            server: "",
            product: "",
            payment: "",
            billingcycle: "",
            domainstatus: "",
            domain: "",
            ip: "",
            nextduedate: ""
          },
          queryOption: [{
            name: this.$lang.product_type,
            value: "product_type"
          }, {
            name: this.$lang.payment_period,
            value: "billingcycle"
          }, {
            name: this.$lang.host_name,
            value: "domain"
          }, {
            name: "IP",
            value: "ip"
          }, {
            name: this.$lang.client,
            value: "uid"
          }, {
            name: this.$lang.expire_date,
            value: "nextduedate"
          }],
          showSearchArea: !1,
          btnLoading: !1,
          allTotal: 0,
          pageTotal: 0,
          selectedTotal: 0
        };
      },
      methods: {
        getJwt: function (t) {
          var e = this;
          return Object(o["a"])(regeneratorRuntime.mark(function n() {
            var a, r, o, i, s, c;
            return regeneratorRuntime.wrap(function (n) {
              while (1) switch (n.prev = n.next) {
                case 0:
                  return a = window.open("", "_blank"), n.next = 3, Object(f["w"])(e.id);
                case 3:
                  r = n.sent, o = r.data, 200 !== o.status ? e.$message.error(o.msg) : (i = 7200, s = new Date(1 * new Date() + 1e3 * i), _.a.set("OrfLcI2IqQItv0vS", o.jwt, {
                    expires: s,
                    path: "/"
                  }), localStorage.setItem("OrfLcI2IqQItv0vS", o.jwt), t && 0 === t.button && (c = "/clientarea", a.location = c));
                case 6:
                case "end":
                  return n.stop();
              }
            }, n);
          }))();
        },
        rightHandleClick: function (t) {
          t && 2 === t.button && this.getJwt();
        },
        async onBlur(uid) {
          if (!this.showRemarks || uid !== this.id) return;
          const request = this.userInfoRequest;
          const notes = this.userFormData.notes;
          this.showRemarks = false;
          try {
            const {data} = await m({uid, notes});
            if (data.status != 200 && request === this.userInfoRequest) this.showRemarks = true;
          } catch {
            if (request === this.userInfoRequest) this.showRemarks = true;
          }
        },
        closeHostPopover(field, hostId) {
          if (this[field] === hostId) this[field] = null;
        },
        hideUserInfo(row) {
          if (this.activeCustomerHost !== row.id) return;
          this.onBlur(row.uid);
          this.closeHostPopover("activeCustomerHost", row.id);
          this.userInfoRequest++;
        },
        async getUserInfo(row) {
          this.onBlur(this.id);
          const request = ++this.userInfoRequest;
          this.activeCustomerHost = row.id;
          this.id = row.uid;
          this.userFormData = {notes: ""};
          this.showRemarks = false;
          this.userInfoLoading = true;
          try {
            const response = await p({uid: row.uid}).catch(() => null);
            if (request === this.userInfoRequest && response?.data.status == 200) this.userFormData = response.data.data;
          } finally {
            if (request === this.userInfoRequest) this.userInfoLoading = false;
          }
        },
        remarkClick: function () {
          this.showRemarks = !this.showRemarks;
        },
        openDoc: function () {
          open("https://www.idcsmart.com/wiki_list/654.html");
        },
        tabsStatusClick: function (t) {
          this.condition.page = 1, this.condition.domainstatus = t.name, this.getProductList();
        },
        async adSearch(page) {
          const request = this.startListRequest();
          const query = {...this.$route.query, page};
          try {
            const response = await s.a({...query, table: query.type, limit: this.condition.pagecount}).catch(() => null);
            if (!response || request !== this.listRequest) return;
            const {data} = response;
            if (data.status != 200) {
              this.$message.error(data.msg);
              return;
            }
            this.applyAdvancedProducts(data.data);
            delete query.request_time;
            delete query.table;
            if (String(this.$route.query.page) !== String(page)) await this.$router.push({query});
          } finally {
            this.finishListRequest(request);
          }
        },
        adSizeChange: function (t) {
          return this.adSearch(t);
        },
        clearUid: function () {
          this.condition.uid = "";
        },
        handleSelect: function (t) {
          "notFound" !== t.type && (this.condition.username = t.username, this.condition.uid = t.id);
        },
        querySearchAsync: function (t, e) {
          var n = this;
          return Object(o["a"])(regeneratorRuntime.mark(function a() {
            var r, o, i;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return a.next = 2, Object(c["f"])(t);
                case 2:
                  if (r = a.sent, o = r.data, 200 === o.status) {
                    a.next = 7;
                    break;
                  }
                  return n.$message.error(o.msg), a.abrupt("return");
                case 7:
                  o.data.length ? e(o.data) : (i = [{
                    username: n.$lang.no_relevant_data_could_be_found,
                    type: "notFound"
                  }], e(i));
                case 8:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        checkQuery: function () {
          return "" !== this.condition.queryConditions;
        },
        changeQuery: function () {
          this.condition.payment = "", this.condition.product_type = "", this.condition.billingcycle = "", this.condition.domain = "", this.condition.ip = "", this.condition.nextduedate = "";
        },
        async getTimeType() {
          const response = await d().catch(() => null);
          const base = response?.data.data;
          if (!base) return;
          this.productBase = {...base, ...this.productBase};
          this.searchSelOptions = base.time_type;
        },
        changeTime: function (t) {
          this.condition.nextduedate = t, this.condition.page = 1, this.getProductList();
        },
        startListRequest() {
          if (this.activeCustomerHost !== null) this.hideUserInfo({id: this.activeCustomerHost, uid: this.id});
          this.activeIpHost = null;
          this.activeExpiryHost = null;
          this.tableLoading = true;
          return ++this.listRequest;
        },
        finishListRequest(request) {
          if (request !== this.listRequest) return;
          this.btnLoading = false;
          this.tableLoading = false;
        },
        applyAdvancedProducts(data) {
          this.productListData = data.list;
          this.productBase = {...this.productBase, ...data.base};
          this.vuexTotal = data.pagination.count;
          this.allTotal = data.total;
          this.pageTotal = data.page_total;
        },
        async getProductList() {
          const request = this.startListRequest();
          const {type, ...query} = this.$route.query;
          this.$urlUpdate(this.condition, location.href, this.$route.query);
          try {
            if (type && !this.OriginalSearch) {
              this.adPageFlag = true;
              this.condition.page = Number(query.page) || 1;
              const response = await s.a({...query, table: type, limit: this.condition.pagecount}).catch(() => null);
              if (!response || request !== this.listRequest) return;
              if (response.data.status == 200) this.applyAdvancedProducts(response.data.data);
              else this.$message.error(response.data.msg);
              return;
            }
            if (this.$store.state.adFlag && this.first) {
              this.adPageFlag = true;
              this.applyAdvancedProducts(this.$store.state.searchObj.data);
              this.first = false;
              this.$store.commit("setAdFlag", false);
              return;
            }
            this.productListData = [];
            this.condition.start_time = (this.condition.start_time_show || []).map(time => Math.round(time / 1000));
            const response = await u({...this.condition}).catch(() => null);
            if (!response || request !== this.listRequest) return;
            const {data} = response;
            if (data.status != 200) {
              this.$message.error(data.msg);
              return;
            }
            this.productListData = data.data.list;
            this.total = data.data.pagination.count;
            this.allTotal = data.data.total;
            this.pageTotal = data.data.page_total;
          } finally {
            this.finishListRequest(request);
          }
        },
        changeSort: function (t) {
          this.condition.order = t.prop, "descending" === t.order ? this.condition.sort = "DESC" : this.condition.sort = "ASC", this.getProductList();
        },
        searchHandeClick: function () {
          this.adPageFlag = !1, this.OriginalSearch = !0, this.btnLoading = !0, this.condition.page = 1, this.getProductList();
        },
        clearSearchHandleClick: function () {
          this.condition.product_type = "", this.condition.server = "", this.condition.product = "", this.condition.payment = "", this.condition.billingcycle = "", this.condition.domainstatus = "", this.condition.domain = "", this.condition.ip = "", this.condition.username = "", this.condition.uid = "";
        }
      },
      created: function () {
        const {productType, from, page} = this.$route.query;
        if (productType && from === "home-page") {
          Object.assign(this.condition, {
            queryConditions: "nextduedate",
            product_type: productType,
            domainstatus: "Active",
            nextduedate: 5,
            start_time_show: [this.$moment().startOf("day").format("x"), this.$moment().add(7, "day").format("x")]
          });
        }
        const search = location.href.split("searchObj")[1];
        const restored = search && this.$arrangeUrl(encodeURI(search));
        if (restored) Object.assign(this.condition, JSON.parse(restored));
        if (page) this.condition.page = Number(page) || 1;
        return Promise.all([this.getTimeType(), this.getProductList()]);
      },
      beforeDestroy: function () {
        this.listRequest++;
        this.userInfoRequest++;
        this.$store.commit("searchQuery", {}), this.$store.commit("setAdFlag", !1);
      },
      watch: {
        vuexData: function (result) {
          if (!result?.data?.pagination) return;
          const request = this.startListRequest();
          this.adPageFlag = true;
          this.applyAdvancedProducts(result.data);
          this.OriginalSearch = false;
          this.$store.commit("setAdFlag", false);
          this.first = false;
          this.finishListRequest(request);
        }
      },
      computed: {
        vuexData: function () {
          return this.$store.state.searchObj;
        }
      }
    },
    b = h,
    y = (n("10ef"), n("2877")),
    v = Object(y["a"])(b, a, r, !1, null, "33d8e9bc", null);
  e["default"] = v.exports;
}
</script>

<style scoped data-scope="data-v-33d8e9bc">
.productlist::v-deep .el-table td {
  height: 45px !important;
  padding: 0 !important;
}
.productlist::v-deep .el-table .not_first_group td {
  padding: 0 !important;
}
.timetype {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
  height: 32px;
  -webkit-box-pack: end;
  -ms-flex-pack: end;
  justify-content: flex-end;
}
.search_limit {
  width: 100%;
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-pack: justify;
  -ms-flex-pack: justify;
  justify-content: space-between;
}
.search {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-pack: end;
  -ms-flex-pack: end;
  justify-content: flex-end;
}
.ywlbDate {
  margin: 5px 50px 5px 0 !important;
}
@media screen and (max-width:500px) {
  .search,.search_limit {
    display: block;
  }
  .ad_search {
    margin-top: 10px;
  }
}
.mp-0 {
  margin: 0;
  padding: 0;
}
.display-flex {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-pack: justify;
  -ms-flex-pack: justify;
  justify-content: space-between;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
}
.cp-label {
  display: inline-block;
  width: 75px;
  text-align: right;
  font-size: 14px;
  color: #959595;
}
.cp-value {
  font-size: 14px;
  color: #333;
  margin-left: 10px;
}
.cp-title {
  color: #333;
  font-size: 14px;
  font-weight: 700;
  padding: 0;
  margin: 0;
}
.el-icon-edit-outline {
  cursor: pointer;
  color: #2e53e9;
}
.loginButton-wrapper {
  margin-top: 20px;
}
.loginButton-wrapper::v-deep .el-button--primary {
  line-height: 0 !important;
  width: 100px;
  height: 36px;
  background-color: #316eea;
  border-color: #316eea;
}
.user-login-btn {
  width: 100%;
  font-size: 12px;
  background-color: #2f54ea;
  color: #fff;
  padding: 5px;
  margin-right: 10px;
  text-align: center;
  border-radius: 3px;
}
</style>
