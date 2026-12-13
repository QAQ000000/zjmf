<template>
<div class="customerview">
  <template v-if="screenWidth &gt; 992">
    <el-menu :style="{   width: wiiidth }" :default-active="activeIndex" mode="horizontal" router="" @select="handleSelect">
      <router-link style="display: inline-block" :to='{   path: "/customer-view/abstract",   query: {     id: id   } }'>
        <el-menu-item index="abstract" :route='{   path: "/customer-view/abstract",   query: {     id: id   } }'>{{ $lang.customer_paper }}</el-menu-item>
      </router-link>
      <router-link style="display: inline-block" :to='{   path: "/customer-view/person",   query: {     id: id   } }'>
        <el-menu-item index="person" :route='{   path: "/customer-view/person",   query: {     id: id   } }'>{{ $lang.personal_data }}</el-menu-item>
      </router-link>
      <router-link style="display: inline-block" :to='{   path: "/customer-view/product-list",   query: {     id: id,     hid: hid,     currencyId: currencyId   } }'>
        <el-menu-item index="productList" :route='{   path: "/customer-view/product-list",   query: {     id: id,     hid: hid   } }'>&#32;{{ $lang.product_service }}</el-menu-item>
      </router-link>
      <router-link style="display: inline-block" :to='{   path: "/customer-view/bill",   query: {     id: id   } }'>
        <el-menu-item index="bill" :route='{   path: "/customer-view/bill",   query: {     id: id   } }'>{{ $lang.bill }}</el-menu-item>
      </router-link>
      <router-link style="display: inline-block" :to='{   path: "/customer-view/transactions",   query: {     id: id   } }'>
        <el-menu-item index="transactions" :route='{   path: "/customer-view/transactions",   query: {     id: id   } }'>{{ $lang.transaction_record }}&#32;</el-menu-item>
      </router-link>
      <router-link v-if="1 == edition &amp;&amp; 1 == license_type" style="display: inline-block" :to='{   path: "/customer-view/credit",   query: {     id: id   } }'>
        <el-menu-item index="credit" :route='{   path: "/customer-view/credit",   query: {     id: id   } }'>{{ $lang.credit_manage }}&#32;</el-menu-item>
      </router-link>
      <router-link style="display: inline-block" :to='{   path: "/customer-view/tickets",   query: {     id: id   } }'>
        <el-menu-item index="tickets" :route='{   path: "/customer-view/tickets",   query: {     id: id   } }'>{{ $lang.work_order }}</el-menu-item>
      </router-link>
      <router-link style="display: inline-block" :to='{   path: "/customer-view/log",   query: {     id: id   } }'>
        <el-menu-item index="log" :route='{   path: "/customer-view/log",   query: {     id: id   } }'>{{ $lang.log }}</el-menu-item>
      </router-link>
      <router-link style="display: inline-block" :to='{   path: "/customer-view/api-overview",   query: {     id: id   } }'>
        <el-menu-item index="CustomerApiOverview" :route='{   path: "/customer-view/api-overview",   query: {     id: id   } }'>{{ $lang.API_overview }}</el-menu-item>
      </router-link>
      <router-link style="display: inline-block" :to='{   path: "/customer-view/noticelog",   query: {     id: id   } }'>
        <el-menu-item index="noticelog" :route='{   path: "/customer-view/noticelog",   query: {     id: id   } }'>{{ $lang.notificate_log }}</el-menu-item>
      </router-link>
      <router-link style="display: inline-block" :to='{   path: "/customer-view/annex",   query: {     id: id   } }'>
        <el-menu-item index="annex" :route='{   path: "/customer-view/annex",   query: {     id: id   } }'>{{ $lang.attachment }}</el-menu-item>
      </router-link>
      <router-link v-if="showPromanPlan" style="display: inline-block" :to='{   path: "/customer-view/promotion_plan",   query: {     id: id   } }'>
        <el-menu-item index="promotion_plan" :route='{   path: "/customer-view/promotion_plan",   query: {     id: id   } }'>{{ $lang.promotion_plan }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.separate_set_proportion }}</el-col></el-row><i class="el-icon-question blue_qus" style="font-size: 14px" slot="reference"></i></el-popover></el-menu-item>
      </router-link>
      <router-link style="display: inline-block" :to='{   path: "/customer-view/follow-status",   query: {     id: id   } }'>
        <el-menu-item index="follow-status" :route='{   path: "/customer-view/follow-status",   query: {     id: id   } }'>{{ $lang.follow_up_state }}&#32;</el-menu-item>
      </router-link>
    </el-menu>
  </template>
  <template v-else>
    <el-tabs @tab-click="handleClick" v-model="activeIndex">
      <el-tab-pane :label="$lang.customer_paper" name="abstract"></el-tab-pane>
      <el-tab-pane :label="$lang.personal_data" name="person"></el-tab-pane>
      <el-tab-pane :label="$lang.product_service" name="productList"></el-tab-pane>
      <el-tab-pane :label="$lang.bill" name="bill"></el-tab-pane>
      <el-tab-pane :label="$lang.transaction_record" name="transactions"></el-tab-pane>
      <el-tab-pane v-if="1 == edition &amp;&amp; 1 == license_type" :label="$lang.credit_manage" name="credit"></el-tab-pane>
      <el-tab-pane :label="$lang.work_order" name="tickets"></el-tab-pane>
      <el-tab-pane :label="$lang.log" name="log"></el-tab-pane>
      <el-tab-pane :label="$lang.API_overview" name="CustomerApiOverview"></el-tab-pane>
      <el-tab-pane :label="$lang.notificate_log" name="noticelog"></el-tab-pane>
      <el-tab-pane :label="$lang.attachment" name="annex"></el-tab-pane>
      <el-tab-pane v-if="showPromanPlan" :label="$lang.promotion_plan" name="promotion_plan">
        <span slot="label">&#32;{{ $lang.promotion_plan }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.separate_set_proportion }}</el-col></el-row><i class="el-icon-question blue_qus" style="font-size: 14px" slot="reference"></i></el-popover></span>
      </el-tab-pane>
      <el-tab-pane :label="$lang.follow_up_state" name="followstatus"></el-tab-pane>
    </el-tabs>
  </template>
  <div>
    <Flag ref="flagRefs"></Flag>
  </div>
  <router-view></router-view>
</div>
</template>

<legacy-template index="1">
<div v-if="pageData.id" class="user_summary">
  <el-tooltip v-if="scroll" effect="light" placement="bottom-end">
    <div slot="content">&#32;{{ pageData.id }}&#32;{{ pageData.username ? " - " + pageData.username : "" }}<br>{{ pageData.companyname ? " / " + pageData.companyname : "" }}&#32;</div>
    <span class="content">&#32;{{ pageData.id }}&#32;{{ pageData.username ? " - " + pageData.username : "" }}&#32;{{ pageData.companyname ? " / " + pageData.companyname : "" }}&#32;</span>
  </el-tooltip>
  <span v-else class="content">&#32;{{ pageData.id }}&#32;{{ pageData.username ? " - " + pageData.username : "" }}&#32;{{ pageData.companyname ? " / " + pageData.companyname : "" }}&#32;</span>
</div>
</legacy-template>

<script>
// Baseline module 5a39 in js/CustomerView~f71cff67.74e75181.js:1:118
export default function (e, t, n) {
  "use strict";

  n.r(t);
  n("b0c0");
  var r = __adminRender0,
    a = __adminStaticRenderFns0,
    o = __adminRender1,
    s = __adminStaticRenderFns1,
    c = n("4360"),
    u = n("f6b0");
  const pendingCustomerInfo = new Map();
  function loadCustomerInfo(uid, page) {
    const key = String(uid);
    if (!pendingCustomerInfo.has(key)) {
      const request = u.q({uid}).catch(error => {
        if (!error?.__CANCEL__) page.$message.error(page.$lang.request_failed);
        return {data: null};
      }).finally(() => pendingCustomerInfo.delete(key));
      pendingCustomerInfo.set(key, request);
    }
    return pendingCustomerInfo.get(key);
  }
  var l = {
      data: function () {
        return {
          scroll: !1,
          pageData: {
            companyname: "",
            id: "",
            username: ""
          }
        };
      },
      created: function () {
        this.getCustomerBaseInfo();
      },
      mounted: function () {
        this.checkWidth();
      },
      methods: {
        async getCustomerBaseInfo() {
          const uid = this.$route.query.id;
          const cached = sessionStorage.getItem("FLAGINFO");
          if (cached !== null) {
            const info = JSON.parse(cached);
            this.pageData = info;
            if (parseInt(info.id) === parseInt(this.$route.query.id)
              && info.companyname === this.pageData.companyname
              && info.username === this.pageData.username) return;
          }
          if (!uid) return;
          const {data} = await loadCustomerInfo(uid, this);
          if (!data || String(this.$route.query.id) !== String(uid)) return;
          if (data.status !== 200) {
            this.$message.error(data.msg);
            return;
          }
          this.pageData = data.data;
          this.$parent.calcWidth();
          c["b"].setUserInfo(data.data);
          sessionStorage.setItem("FLAGINFO", JSON.stringify(data.data));
          this.$nextTick(() => { this.checkWidth(); });
          this.$parent.showPromanPlan = data.data.activation;
        },
        async forcedRefresh() {
          const uid = this.$route.query.id;
          const {data} = await loadCustomerInfo(uid, this);
          if (!data || String(this.$route.query.id) !== String(uid)) return;
          if (data.status !== 200) {
            this.$message.error(data.msg);
            return;
          }
          this.$parent.showPromanPlan = data.data.activation;
          this.pageData = data.data;
          this.$parent.calcWidth();
          c["b"].setUserInfo(data.data);
          sessionStorage.setItem("FLAGINFO", JSON.stringify(data.data));
          this.$nextTick(() => { this.checkWidth(); });
        },
        checkWidth: function () {
          var e = document.querySelector(".content");
          e && (this.scroll = 200 === e.offsetWidth);
        }
      },
      computed: {
        storeUserInfo: function () {
          return c["c"].userInfo;
        },
        myRouterPath: function () {
          return this.$route.name;
        }
      },
      watch: {
        myRouterPath: {
          handler: function (e) {
            "abstract" === e && this.forcedRefresh();
          },
          immediate: !0,
          deep: !0
        }
      }
    },
    d = l,
    m = (n("9792"), n("2877")),
    p = Object(m["a"])(d, o, s, !1, null, "7e24bb4d", null),
    f = p.exports,
    h = n("6e81"),
    v = {
      components: {
        Flag: f
      },
      metaInfo: {
        title: window.zjmf_cw_lang.customer_configuration
      },
      data: function () {
        return {
          wiiidth: "",
          showPromanPlan: !1,
          isXscreen: window.document.body.clientWidth > 768,
          id: void 0,
          hid: 0,
          customerStr: "",
          activeIndex: "abstract",
          route: {
            abstract: "/customer-view/abstract",
            person: "/customer-view/person",
            productList: "/customer-view/product-list",
            bill: "/customer-view/bill",
            transactions: "/customer-view/transactions",
            credit: "/customer-view/credit",
            tickets: "/customer-view/tickets",
            log: "/customer-view/log",
            noticelog: "/customer-view/noticelog",
            smslog: "/customer-view/smslog",
            emaillog: "/customer-view/emaillog",
            promotion_plan: "/customer-view/promotion_plan",
            followstatus: "/customer-view/follow-status",
            CustomerApiOverview: "/customer-view/api-overview"
          },
          screenWidth: null,
          screenHeight: null,
          developer: 0,
          edition: 0,
          currencyId: 0,
          license_type: 1
        };
      },
      mounted: function () {
        var e = this;
        this.getCustomerInfo(), this.calcWidth(), this.screenWidth = document.body.clientWidth, this.screenHeight = document.body.clientHeight, this._customerResize = function () {
          return function () {
            e.screenWidth = document.body.clientWidth, e.screenHeight = document.body.clientHeight;
          }();
        };
        window.addEventListener("resize", this._customerResize);
      },
      computed: {
        conCatStr: function () {
          return this.$store.state.customerInfo ? this.customerStr + (this.$store.state.customerInfo.companyname ? "(" + this.$store.state.customerInfo.companyname + ")" : "") : this.customerStr;
        }
      },
      watch: {
        $route: function (e, t) {
          this.activeIndex = e.name, e.query.id !== t.query.id && (this.id = this.$route.query.id), e.name;
        },
        activeIndex: function (e) {
          this.activeName = e;
        },
        activeName: function (e) {
          this.activeIndex = e;
        }
      },
      methods: {
        calcWidth: function () {
          var e = this;
          this.$nextTick(function () {
            var t = 0,
              n = document.querySelector(".user_summary");
            n && (t = n.offsetWidth), e.wiiidth = "calc(100% - ".concat(t, "px)");
          });
        },
        async getCustomerPro() {
          const {data} = await Object(h["e"])(this.id);
          if (data.status !== 200) return false;
          this.hid = data.data.hostid;
        },
        async getCustomerInfo() {
          const uid = this.id;
          if (!uid) return;
          const {data} = await loadCustomerInfo(uid, this);
          if (!data || String(this.id) !== String(uid)) return;
          if (data.status !== 200) {
            this.$message.error(data.msg);
            return;
          }
          const info = data.data;
          sessionStorage.setItem("ticketsUsername", info.username);
          sessionStorage.setItem("uncertifi", info.uncertifi);
          const showPromanPlan = info.activation === 1;
          this.showPromanPlan = showPromanPlan;
          const customerStr = "#" + info.id + "-" + info.username;
          this.customerStr = customerStr;
          const developer = info.developer;
          this.developer = developer;
          const edition = info.edition;
          this.edition = edition;
          const currencyId = info.currency;
          this.currencyId = currencyId;
          sessionStorage.setItem("USERINNERID", this.$route.query.id);
          sessionStorage.setItem("USERINNER", JSON.stringify({showPromanPlan, customerStr, developer, currencyId, edition}));
        },
        handleSelect: function (e) {
          this.activeIndex = e, sessionStorage.setItem("navIndex", this.activeIndex);
        },
        handleClick: function (e) {
          this.activeIndex = e.name, sessionStorage.setItem("navIndex", e.name), this.$router.push({
            path: this.route[e.name],
            query: {
              id: this.id,
              uid: this.uid,
              currencyId: this.currencyId
            }
          });
        }
      },
      created: function () {
        this.license_type = sessionStorage.getItem("zjmf_cw_license_type"), this.id = this.$route.query.id || this.$route.query.uid, this.activeIndex = sessionStorage.getItem("navIndex") ? sessionStorage.getItem("navIndex") : "/customer-view/promotion_plan" === this.$route.path ? "promotion_plan" : "abstract";
        var e = sessionStorage.getItem("USERINNER"),
          t = parseInt(this.$route.query.id),
          n = parseInt(sessionStorage.getItem("USERINNERID"));
        if ("{}" !== e && t === n) {
          var r = JSON.parse(sessionStorage.getItem("USERINNER"));
          return this.currencyId = r.currencyId, this.customerStr = r.customerStr, this.developer = r.developer, this.edition = r.edition, void (this.showPromanPlan = r.showPromanPlan);
        }
        this.getCustomerInfo();
      },
      beforeDestroy: function () { window.removeEventListener("resize", this._customerResize); },
      beforeRouteEnter: function (e, t, n) {
        n(function (t) {
          e.query.fa ? t.activeIndex = e.query.fa : t.activeIndex = e.name;
        });
      }
    },
    _ = v,
    b = (n("7d40"), Object(m["a"])(_, r, a, !1, null, "36f8db60", null));
  t["default"] = b.exports;
}
</script>

<style scoped data-scope="data-v-7e24bb4d">
.content {
  display: inline-block;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
  max-width: 200px;
}
.content,.user_summary {
  width: -webkit-max-content;
  width: -moz-max-content;
  width: max-content;
}
.user_summary {
  height: 30px;
  background-color: #03a93a;
  position: absolute;
  right: -30px;
  top: 0;
  border-radius: 15px 0 0 15px;
  padding: 0 18px;
  color: #fff;
  font-size: 12px;
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
  -webkit-transform-style: preserve-3d;
  transform-style: preserve-3d;
}
.user_summary:after {
  content: "";
  display: block;
  background-color: #007f2a;
  width: 7px;
  height: 30px;
  position: absolute;
  right: 2px;
  top: 8px;
  -webkit-transform: skew(-45deg) rotate(-45deg) translateZ(-1px);
  transform: skew(-45deg) rotate(-45deg) translateZ(-1px);
}
</style>

<style scoped data-scope="data-v-36f8db60">
a,a:focus {
  outline: none !important;
}
.user_summary {
  height: 30px;
  width: -webkit-max-content;
  width: -moz-max-content;
  width: max-content;
  background-color: #03a93a;
  position: absolute;
  right: -30px;
  top: 0;
  border-radius: 15px 0 0 15px;
  padding: 0 18px;
  color: #fff;
  font-size: 12px;
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
  -webkit-transform-style: preserve-3d;
  transform-style: preserve-3d;
}
.user_summary:after {
  content: "";
  display: block;
  background-color: #007f2a;
  width: 7px;
  height: 30px;
  position: absolute;
  right: 2px;
  top: 8px;
  -webkit-transform: skew(-45deg) rotate(-45deg) translateZ(-1px);
  transform: skew(-45deg) rotate(-45deg) translateZ(-1px);
}
.customerview {
  position: relative;
}
.customerview::v-deep .el-menu-item {
  background: none;
  text-align: center;
}
.customerview::v-deep .el-menu-item.is-active {
  border-bottom: 2px solid #409eff !important;
}
.customerview .el-menu {
  margin-bottom: 20px;
}
.customerview::v-deep .el-menu-item {
  height: 40px;
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
  -webkit-box-pack: center;
  -ms-flex-pack: center;
  justify-content: center;
}
@media screen and (max-width:993px) {
  .user_summary {
    top: -22px !important;
  }
}
@media screen and (max-width:1400px) {
  ::v-deep .el-menu-item {
    padding: 0 10px !important;
  }
}
@media screen and (min-width:1401px) and (max-width:1600px) {
  ::v-deep .el-menu-item {
    padding: 0 15px !important;
  }
}
@media screen and (min-width:1601px) {
  ::v-deep .el-menu-item {
    padding: 0 20px !important;
  }
}
</style>
