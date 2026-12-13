<template>
<div class="productlist">
  <h5 class="mt-0">{{ $lang.all_products_sold_system }}<el-link @click="openDoc">{{ $lang.help_document }}</el-link></h5>
  <el-tabs type="card" @tab-click="tabsStatusClick" v-model="activeName">
    <el-tab-pane v-for="(t, e) in domainstatusOptions" :key="e" :label="t" :name="e"></el-tab-pane>
  </el-tabs>
  <div>
    <!-- @include ./customer-product/filters.html -->
    <!-- @include ./customer-product/product-table.html -->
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
