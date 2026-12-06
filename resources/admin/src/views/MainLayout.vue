<template>
<div class="home">
  <el-container>
    <el-header class="home_header">
      <Top></Top>
    </el-header>
    <el-container class="aside_box">
      <el-aside v-if="screenWidth &gt;= 1170 &amp;&amp; showAside &amp;&amp; listener &amp;&amp; leftAllShow" class="home_aside" width="200px">
        <Aside></Aside>
      </el-aside>
      <img v-if="screenWidth &gt;= 1170 &amp;&amp; showAside &amp;&amp; listener &amp;&amp; leftAllShow" class="fold" src="img/fold.4a01f39e.svg" height="30" alt="" @click="showAside = false">
      <img v-if="screenWidth &gt;= 1170 &amp;&amp; !showAside &amp;&amp; listener &amp;&amp; leftAllShow" class="unfold" src="img/unfold.17d4d669.svg" height="30" alt="" @click="showAside = true">
      <el-container>
        <el-main class="home_main" :style='{   padding: noCardPage ? "0" : "25px 20px 0" }'>
          <div v-if="noCardPage" style="min-height: 96%">
            <transition name="fade-transform" mode="out-in">
              <router-view></router-view>
            </transition>
          </div>
          <el-card v-else class="home_main_card">
            <transition name="fade-transform" mode="out-in">
              <router-view :key="$route.fullPath"></router-view>
            </transition>
          </el-card>
          <div class="home_footer">{{ $lang.company_system }}</div>
        </el-main>
      </el-container>
    </el-container>
  </el-container>
  <el-backtop target=".home_main" :visibility-height="200" :right="40" :bottom="40">
    <i class="el-icon-caret-top"></i>
  </el-backtop>
</div>
</template>

<legacy-template index="1">
<div class="top">
  <div class="top_logo">
    <span v-if="isPhoneNav">
      <div class="menu cross menu--1">
        <label class="more--label">
          <input v-model="isShowPhoneNav" class="more--input" type="checkbox">
          <svg viewBox="0 0 100 100" width="100px" xmlns="http://www.w3.org/2000/svg">
            <circle cx="50" cy="50" r="25"></circle>
            <path class="line--1" d="M0 40h62c13 0 6 28-4 18L35 35"></path>
            <path class="line--2" d="M0 50h70"></path>
            <path class="line--3" d="M0 60h62c13 0 6-28-4-18L35 65"></path>
          </svg>
        </label>
      </div>
    </span>
    <img v-else class="cursor-pointer" src="img/sys-logo.18a7d44b.png" alt="" height="30" @click="toHome">
  </div>
  <transition name="fade">
    <div v-if="isPhoneNav &amp;&amp; isShowPhoneNav" class="masking" @click="handleClickMask"></div>
  </transition>
  <transition name="fade">
    <div v-show="isPhoneNav &amp;&amp; isShowPhoneNav" class="top_phone_navs">
      <el-menu class="el-menu-vertical-demo" :collapse="isCollapse" :collapse-transition="false" :default-active="$route.path" mode="vertical" unique-opened="" background-color="#fff" text-color="#666" active-text-color="#2f54ea">
        <el-submenu v-for="(e, a) in menuList" :key="a" :index="a.toString()">
          <template v-if="e.list" style="font-size: 14px !important" slot="title">{{ e.title }}</template>
          <div v-if="e.list">
            <div v-for="(e, s) in e.list" :key="s">
              <div v-if="!e.list">
                <router-link v-if='"customer-add" === e.url' :to='{   name: "customerAdd" }'>
                  <el-menu-item :index='e.url ? e.url : ""'>
                    <span class="spanMenu">{{ e.title }}</span>
                  </el-menu-item>
                </router-link>
                <router-link v-else-if='"add-order" === e.url' :to='{   name: "addOrder" }'>
                  <el-menu-item :index='e.url ? e.url : ""'>
                    <span class="spanMenu">{{ e.title }}</span>
                  </el-menu-item>
                </router-link>
                <a v-else-if="1905 === e.id || 1906 === e.id || 1907 === e.id || 2042 === e.id" href="javascript:void(0);" @click="phoneClick(e)">
                  <el-menu-item :index='e.url ? e.url : ""'>
                    <span style="font-size: 26px">·</span>
                    <el-tooltip effect="light" :content="e.title" placement="right">
                      <span class="spanMenu">{{ e.title }}&#32;</span>
                    </el-tooltip>
                  </el-menu-item>
                </a>
                <router-link v-else :to='e.url ? e.url : ""'>
                  <el-menu-item :index='e.url ? e.url : ""'>
                    <span class="spanMenu">{{ e.title }}</span>
                  </el-menu-item>
                </router-link>
              </div>
              <div v-if="e.list">
                <el-submenu style="font-size: 50px" :index='a.toString() + "-" + s.toString()'>
                  <template slot="title">
                    <el-tooltip effect="light" :content="e.title" placement="right">
                      <span class="spanTitleMenu">{{ e.title }}</span>
                    </el-tooltip>
                  </template>
                  <div v-for="(e, a) in e.list" :key="a">
                    <el-submenu v-if="e.list" style="font-size: 50px" :index='s.toString() + "-" + a.toString()'>
                      <template slot="title">
                        <el-tooltip effect="light" :content="e.title" placement="right">
                          <span class="spanTitleMenu">{{ e.title }}&#32;</span>
                        </el-tooltip>
                      </template>
                      <router-link v-for="(e, a) in e.list" :key="a" :to='e.url ? e.url : ""' @click.native="phoneClick(e)">
                        <el-menu-item :key="a" :index='e.url ? e.url : ""'>
                          <span style="font-size: 26px">·</span>
                          <el-tooltip effect="light" :content="e.title" placement="right">
                            <span class="spanMenu">{{ e.title }}</span>
                          </el-tooltip>
                        </el-menu-item>
                      </router-link>
                    </el-submenu>
                    <div v-else>
                      <router-link v-if="1905 !== e.id &amp;&amp; 1906 !== e.id &amp;&amp; 1907 !== e.id &amp;&amp; 2042 !== e.id" :to='e.url ? e.url : ""'>
                        <el-menu-item :index='e.url ? e.url : ""'>
                          <span style="font-size: 26px">·</span>
                          <el-tooltip effect="light" :content="e.title" placement="right">
                            <span class="spanMenu">{{ e.title }}&#32;</span>
                          </el-tooltip>
                        </el-menu-item>
                      </router-link>
                      <a v-else href="javascript:void(0);" @click="phoneClick(e)">
                        <el-menu-item :index='e.url ? e.url : ""'>
                          <span style="font-size: 26px">·</span>
                          <el-tooltip effect="light" :content="e.title" placement="right">
                            <span class="spanMenu">{{ e.title }}</span>
                          </el-tooltip>
                        </el-menu-item>
                      </a>
                    </div>
                  </div>
                </el-submenu>
              </div>
            </div>
          </div>
        </el-submenu>
      </el-menu>
    </div>
  </transition>
  <div v-show="!isPhoneNav" class="top_navs" :style='"US" == zjmf_lang_type ? "padding-left:0px;" : ""'>
    <ul>
      <li v-for="(e, a) in menuList" :key="a" class="fl " :class='{   "menu-active": e.active,   mr10I: mrNone || "US" == zjmf_lang_type }' @mouseup="navHandleClick(e, $event)">
        <el-menu v-if="6 === e.id || 1897 === e.id || 1895 === e.id || 1904 === e.id" class="menu-nav" :default-active="activeIndex" mode="horizontal">
          <el-submenu :index="e.type" popper-class="menu-sub-nav">
            <template slot="title">{{ e.title }}&#32;<span v-if="!(6 !== e.id || $store.state.isFirstVersion)" class="first-version-dot"></span></template>
            <el-menu-item v-for="a in e.list" :key="a.id" :class='a.active ? "sub-active" : ""' :index="a.type">
              <template>
                <router-link v-if="1905 !== a.id &amp;&amp; 1906 !== a.id &amp;&amp; 1907 !== a.id &amp;&amp; 2041 !== a.id" class="firstlevel" style="color: #333; font-weight: 400; width: 100%" :to='a.url || ""' @click.native="linkClick(a, $event, e)">{{ a.title }}&#32;<span v-if="!(1909 !== a.id || $store.state.isFirstVersion)" class="first-version-dot"></span></router-link>
                <a v-else class="firstlevel" style="color: #333; font-weight: 400; width: 100%; height: 100%; display: block" href="javascript:void(0);" @click="linkClick(a, $event, e)">{{ a.title }}&#32;<span v-if="!(1909 !== a.id || $store.state.isFirstVersion)" class="first-version-dot"></span></a>
              </template>
            </el-menu-item>
          </el-submenu>
        </el-menu>
        <template v-else>
          <router-link class="firstlevel" style="color: #fff; width: 100%; height: 100%; display: block" :to='e.url || ""'>{{ e.title }}&#32;</router-link>
        </template>
      </li>
    </ul>
  </div>
  <el-row class="top_btns" type="flex" justify="end">
    <el-col class="custom-input-box" :xs="6" :sm="10">
      <el-autocomplete class="top-search" style="max-width: 220px" :trigger-on-focus="false" prefix-icon="el-icon-search" size="small" :fetch-suggestions="querySearchAsync" :placeholder="$lang.please_search" @select="handleSelect" v-model="topSearch">
        <template slot-scope="e">
          <div v-if="e.item.groupname" class="searchTitle">&#32;{{ e.item.groupname }}&#32;</div>
          <div v-else-if="e.item.searchControls" class="global-search-pages" style="display: flex; justify-content: space-between; gap: 12px" :data-search-category="e.item.searchControls" @mousedown.prevent @click.stop>
            <el-button v-if="e.item.prev_page" type="text" size="mini" :disabled="searchPageLoading[e.item.searchControls]" data-search-action="previous" @click.stop="loadSearchPage(e.item.searchControls, e.item.prev_page)">{{ $lang.return_previous_page || "上一页" }}</el-button>
            <el-button v-if="e.item.next_page" type="text" size="mini" :disabled="searchPageLoading[e.item.searchControls]" data-search-action="more" @click.stop="loadSearchPage(e.item.searchControls, e.item.next_page)">{{ zjmf_lang_type === "US" ? "View more" : "查看更多" }}</el-button>
          </div>
          <div v-else class="search_inner">
            <el-row>
              <el-col class="colhidden">
                <span style="font-weight: 700">{{ e.item.values1 }}</span>
                <span style="color: #999">{{ e.item.values2 ? " " + e.item.values2 : "" }}</span>
              </el-col>
            </el-row>
            <el-row>
              <el-col class="colhidden">
                <span>{{ e.item.values3 }}</span>
                <span>{{ e.item.id ? " #" + e.item.id : "" }}</span>
              </el-col>
            </el-row>
            <div class="search_inner_status" :style="{   color: e.item.status_color }">{{ e.item.status }}</div>
          </div>
        </template>
      </el-autocomplete>
    </el-col>
    <el-dropdown class="country-dropdown" @command="countryChange">
      <span style="color: #fff; cursor: pointer">
        <img class="show-country-img" :src="showCountryImg">
      </span>
      <el-dropdown-menu v-if="$valIsNull(langList)" slot="dropdown">
        <el-dropdown-item disabled="">{{ $lang.no_data }}</el-dropdown-item>
      </el-dropdown-menu>
      <el-dropdown-menu v-else slot="dropdown">
        <el-dropdown-item v-for="e in langList" :key="e.display_flag" class="lang-list" :command="e" :disabled="e.display_flag == zjmf_lang_type">
          <img :src="e.country_imgUrl">
          <span>{{ e.display_name }}</span>
        </el-dropdown-item>
      </el-dropdown-menu>
    </el-dropdown>
    <el-dropdown placement="bottom" trigger="hover" @command="handleCommand">
      <span class="user-logo
        cursor-pointer">{{ user &amp;&amp; user.user_nickname ? user.user_nickname.charAt(0).toUpperCase() : "" }}</span>
      <el-dropdown-menu slot="dropdown">
        <el-dropdown-item disabled="">{{ user ? user.user_nickname : "" }}</el-dropdown-item>
        <el-dropdown-item command="editPerson">{{ $lang.change_password }}</el-dropdown-item>
        <el-dropdown-item command="logout">{{ $lang.out_login }}</el-dropdown-item>
      </el-dropdown-menu>
    </el-dropdown>
    <i v-if="isPhoneNav" class="el-icon-s-home cursor-pointer ml-20" style="font-size: 24px; color: #fff" @click="goHome"></i>
  </el-row>
</div>
</legacy-template>

<legacy-template index="2">
<div class="aside">
  <el-menu class="aside__menu" :default-active="activeNav" active-text-color="#3673ff" text-color="#333" background-color="#fff" :default-openeds="openMenu">
    <div v-for="(e, i) in menuList" :key="i + e.url">
      <el-submenu v-if="e.list &amp;&amp; (0 == license_type &amp;&amp; e.title != $lang.invoice_and_contract || 1 == license_type)" :index="i.toString()" :show-timeout="0" :hide-timeout="0">
        <template slot="title">
          <span class="menu-title">{{ e.title }}</span>
        </template>
        <div v-for="(e, i) in e.list" :key="i">
          <div v-if="!e.list">
            <router-link v-if='"customer-add" === e.url' :to='{   name: "customerAdd" }'>
              <el-menu-item :index='e.url ? e.url : ""'>
                <span class="menu-content">{{ e.title }}</span>
              </el-menu-item>
            </router-link>
            <router-link v-else-if='"add-order" === e.url' :to='{   name: "addOrder" }'>
              <el-menu-item :index='e.url ? e.url : ""'>
                <span class="menu-content">{{ e.title }}</span>
              </el-menu-item>
            </router-link>
            <router-link v-else :to='e.url ? e.url : ""'>
              <el-menu-item v-if='0 == license_type &amp;&amp; e.title != $lang.invoice_settings &amp;&amp; "/contracts_setting" != e.url &amp;&amp; "/credit-management" != e.url &amp;&amp; "/credit-setting" != e.url || 1 == license_type' :index='e.url ? e.url : ""'>
                <span class="menu-content">{{ e.title }}&#32;<span v-if="!(479 != e.id || $store.state.isFirstVersion)" class="first-version-dot"></span></span>
              </el-menu-item>
            </router-link>
          </div>
        </div>
      </el-submenu>
      <router-link v-if="!e.list" :to='e.url ? e.url : ""'>
        <el-menu-item :index='e.url ? e.url : ""'>
          <span class="menu-content">{{ e.title }}</span>
        </el-menu-item>
      </router-link>
    </div>
  </el-menu>
  <div class="search_box">
    <el-form ref="elForm" :model="formData" :rules="rules" size="small" :label-width="null">
      <div class="merge">
        <el-form-item label="" prop="first">
          <el-select :style='{   width: "80px" }' :placeholder='$lang.please_choose + "..."' @change="firstChange" v-model="formData.first">
            <el-option v-for="(t, e) in firstOptions" :key="e" :label="t.value" :value="t.name" :disabled="t.disabled"></el-option>
          </el-select>
        </el-form-item>
        <el-form-item label="" prop="second">
          <el-select :style='{   width: "80px" }' value-key="name" :placeholder='$lang.please_choose + "..."' @change="secondChange" v-model="formData.second">
            <el-option v-for="(t, e) in secondOptions" :key="e" :label="t.value" :value="t" :disabled="t.disabled"></el-option>
          </el-select>
        </el-form-item>
      </div>
      <el-form-item class="third_row" label="" prop="third">
        <el-select v-if="1 === showSelect" :style='{   width: "120px" }' :placeholder='$lang.please_choose + "..."' v-model="formData.third">
          <el-option v-for="(t, e) in thirdOptions" :key="e" :label="t.label" :value="t.value" :disabled="t.disabled"></el-option>
        </el-select>
        <el-input v-if="2 === showSelect" :style='{   width: "120px" }' :placeholder="$lang.advanced_search" clearable="" v-model="formData.third"></el-input>
        <el-date-picker v-if="3 === showSelect" :style='{   width: "120px" }' type="datetime" format="yyyy-MM-dd" value-format="timestamp" :placeholder="$lang.please_select_date" clearable="" v-model="formData.third"></el-date-picker>
        <el-select v-if="4 === showSelect" :style='{   width: "120px" }' filterable="" :placeholder="$lang.please_choose" v-model="formData.third">
          <el-option-group v-for="e in thirdOptions" :key="e.label" :label="e.label">
            <el-option v-for="(t, e) in e.clild" :key="t.value + e" :label="t.label" :value="t.value"></el-option>
          </el-option-group>
        </el-select>
        <el-select v-if="5 === showSelect" :style='{   width: "120px" }' multiple="" collapse-tags="" :placeholder='$lang.please_choose + "..."' v-model="formData.third">
          <el-option v-for="(t, e) in thirdOptions" :key="e" :label="t.label" :value="t.value" :disabled="t.disabled"></el-option>
        </el-select>
        <el-button class="search_btn fr" size="small" :loading="loading" @click="searchBtnSub">
          <i class="el-icon-search"></i>
        </el-button>
      </el-form-item>
    </el-form>
  </div>
</div>
</legacy-template>

<script>
// Baseline module 7abe in js/Home~f71cff67.2d110421.js:1:2905
export default function (module, exports, requireModule) {
  "use strict";

  requireModule.r(exports);
  var i = __adminRender0,
    s = __adminStaticRenderFns0,
    n = (requireModule("caad"), requireModule("b0c0"), requireModule("ac1f"), requireModule("1276"), __adminRender1),
    r = __adminStaticRenderFns1,
    o = (requireModule("99af"), requireModule("4160"), requireModule("c975"), requireModule("d81d"), requireModule("2532"), requireModule("466d"), requireModule("159b"), requireModule("96cf"), requireModule("1da1")),
    l = requireModule("7ded"),
    c = requireModule("f6b0"),
    globalSearchRequest = requireModule("a27e"),
    u = (requireModule("019f3"), {
      data: function () {
        return {
          options: [],
          topSearch: "",
          searchKeyword: "",
          searchGroups: {},
          searchCallback: null,
          searchRequestId: 0,
          searchPageRequestId: 0,
          searchPageRequests: {},
          searchPageLoading: {},
          mrNone: document.body.clientWidth < 1666,
          menuList: [],
          user: "",
          subActiveId: "",
          createdActive: "",
          activeIndex: "",
          common: null,
          screenWidth: document.body.clientWidth,
          isPhoneNav: !1,
          isCollapse: !1,
          isShowPhoneNav: !1,
          timeout: null,
          path: null,
          showCountryImg: requireModule("b91d"),
          langList: [],
          zjmf_lang_type: "",
          lang_file: requireModule("e02a")
        };
      },
      computed: {
        tempCommon: function () {
          return this.$store.state.common;
        },
        tempUser: function () {
          return this.$store.state.managerInfo;
        }
      },
      watch: {
        tempCommon: function (t) {
          this.common = t;
        },
        tempUser: function (t) {
          this.user = t;
        },
        screenWidth: {
          handler: function (t, e) {
            t >= 1298 ? this.isPhoneNav = !1 : (this.isPhoneNav = !0, this.isShowPhoneNav = !1), this.mrNone = !(t > 1666), t < 1620 && "US" == this.zjmf_lang_type && (this.isPhoneNav = !0);
          },
          immediate: !0,
          deep: !0
        },
        $route: function (t) {
          if (t.name === "UpstreamExpiryMonitor" && this.activateMenu(this.menuList)) return;
          var e = this;
          (this.menuList || []).forEach(function (a) {
            "homePage" === t.name && e.$set(a, "active", !1), e.setAsideMenu(a, t);
          });
        }
      },
      methods: {
        activeMenus: function (items) {
          var self = this;
          return (items || []).map(function (item) {
            return Number(item.id) === 1895 ? Object.assign({}, item, {name: "resources", url: "/zjmf-api"}) : item;
          }).filter(function (item) {
            return Number(item.id) !== 1903 && item.name !== "plugins" && item.name !== "modulePlugin" &&
              !["appStore","appDetail","appStoreNew","appInner","appLeaderboard","appList","myApp","installProgress","developer","customerDeveloperList","applicationList","applicationDetail","appCheckList","commentList","hotApp","highlyRecommended"].includes(item.name) &&
              !/(?:^|[\/#])(?:app_store|app-store|app-detail|app-inner|app-list|app-leaderboard|my-app|install-progress|customer-developer|application-list|application-detail|appcheck-list|comment-list|hot-app|highly-recommended)(?:[/?#]|$)|(?:^|[\/#])customer-view\/developer(?:[/?#]|$)|^https?:\/\/market\.idcsmart\.com(?:[/?#]|$)/.test(item.url || "") &&
              !/(?:^|[\/#])(?:plugins|addons|module-plugin)(?:[/?#]|$)/.test(item.url || "");
          }).map(function (item) {
            return item.list ? Object.assign({}, item, {list: self.activeMenus(item.list)}) : item;
          });
        },
        refreshResourcesMenu: function () {
          var self = this,
            version = "20261205-resources-1";
          if (localStorage.getItem("resourcesMenuVersion") === version) return Promise.resolve();
          return Promise.resolve().then(function () {
            return Object(l["d"])({languagesys: self.zjmf_lang_type});
          }).then(function (response) {
            var payload = response && response.data;
            if (!payload || payload.status !== 200 || !Array.isArray(payload.data)) return;
            self.menuList = self.activeMenus(payload.data);
            localStorage.setItem("menuList", JSON.stringify(self.menuList));
            self.setActiveNav();
            var resources = self.menuList.find(function (item) { return Number(item.id) === 1895; });
            if (resources && self.activateMenu([resources], self.$route.path)) {
              localStorage.setItem("navIndex", self.$route.path);
            }
            localStorage.setItem("resourcesMenuVersion", version);
          }).catch(function () {});
        },
        activateMenu(menu, path = "/upstream-expiry-monitor") {
          const find = items => {
            for (const item of items || []) {
              const trail = find(item.list);
              if (trail) return [item, ...trail];
              if ((item.url || "").split(",").includes(path)) return [item];
            }
          };
          const trail = find(menu);
          if (!trail || trail.length < 2) return false;

          const [top, section] = trail;
          for (const item of menu) {
            this.$set(item, "active", item === top);
            for (const child of item.list || []) this.$set(child, "active", item === top && child === section);
          }
          const sidebar = section.list || top.list;
          localStorage.setItem("activeNav", JSON.stringify(sidebar));
          localStorage.setItem("showAside", "true");
          this.$store.dispatch("addsubMenu", sidebar);
          this.$store.dispatch("addshowAside", true);
          return true;
        },
        setAsideMenu: function (t, e) {
          "/customer-list" === t.url && 1 === e.fullPath.indexOf("customer") && "/customer-product" !== e.fullPath && "/customer-custom" !== e.fullPath && "/customer-cancelreq" !== e.fullPath && "/new-customer" !== e.fullPath && "/customer-withdrawal" !== e.fullPath && "/customer-level" !== e.fullPath && "/customer-group" !== e.fullPath && this.navHandleClick(t, "page"), 1 === t.name.indexOf("Support") && 1 === e.fullPath.indexOf("ticket") && this.navHandleClick(t, "page"), "/business-statement" !== t.url || 1 !== e.fullPath.indexOf("business-statement") && 1 !== e.fullPath.indexOf("bill-management") && 1 !== e.fullPath.indexOf("customer-withdrawal") && 1 !== e.fullPath.indexOf("invoice-audit") && 1 !== e.fullPath.indexOf("contracts_audit") || this.navHandleClick(t, "page"), "/support-ticket" === t.url && 1 === e.fullPath.indexOf("support-ticket") && this.navHandleClick(t, "page"), "/general-settings/general" !== t.url || 1 !== e.fullPath.indexOf("sms-log") && 1 !== e.fullPath.indexOf("station-letter-log") && 1 !== e.fullPath.indexOf("api-log") && 1 !== e.fullPath.indexOf("system-log") && 1 !== e.fullPath.indexOf("system-admin-log") && 1 !== e.fullPath.indexOf("automatic-task-log") || this.navHandleClick(t, "page"), "/order-list" !== t.url || 1 !== e.fullPath.indexOf("customer-product") && 1 !== e.fullPath.indexOf("renewal-order") && 1 !== e.fullPath.indexOf("order-list") && 1 !== e.fullPath.indexOf("dcim-traffic-log") && 1 !== e.fullPath.indexOf("customer-cancelreq") || this.navHandleClick(t, "page"), "/timing-results" !== t.url || 1 !== e.fullPath.indexOf("statistics-taskQueue") && 1 !== e.fullPath.indexOf("revenue-ranking") || this.navHandleClick(t, "page"), "/zjmf-api" !== t.url || 1 !== e.fullPath.indexOf("resourcePool-taskQueue") && 1 !== e.fullPath.indexOf("configure-edit") && 1 !== e.fullPath.indexOf("commodity-product") && 1 !== e.fullPath.indexOf("commodity-taskQueue") && 1 !== e.fullPath.indexOf("munual-resource") && 1 !== e.fullPath.indexOf("supplier-order-list") && 1 !== e.fullPath.indexOf("task-queue") || this.navHandleClick(t, "page");
        },
        phoneClick: function (t) {
          2041 === t.id ? location.href = t.url + "?languagesys=" + this.zjmf_lang_type : 1905 !== t.id && 1906 !== t.id && 1907 !== t.id || (location.href = t.url);
        },
        linkClick: function (t, e, a) {
          t && t.id ? (this.navHandleClick(t, e, !0, a), t.active = !0) : (this.navHandleClick(e, t, !0, a), e.active = !0);
        },
        handleSelect: function (t) {
          if (t.searchControls) {
            this.topSearch = this.searchKeyword;
            this.loadSearchPage(t.searchControls, t.next_page || t.prev_page);
            return;
          }
          if (t.groupname || t.type === "notFound") {
            this.topSearch = this.searchKeyword;
            return;
          }
          t.groupname || "notFound" !== t.type && (this.$route.fullPath !== t.url.match(/#(\S*)/)[1] ? t.url && this.$router.push({
            path: t.url.split("#")[1]
          }) : this.$message.success(this.$lang.this_page_tips_text));
        },
        searchSuggestions: function () {
          var self = this, rows = [];
          ["Client", "Products", "Tickets", "Invoice", "Customfields"].forEach(function (category) {
            var group = self.searchGroups[category];
            if (!group || !group.list.length && !group.prev_page && !group.next_page) return;
            rows.push({groupname: group.name});
            rows = rows.concat(group.list);
            if (group.prev_page || group.next_page) rows.push({
              searchControls: category, prev_page: group.prev_page, next_page: group.next_page
            });
          });
          return rows.length ? rows : [{values1: this.$lang.no_relevant_data_could_be_found, type: "notFound"}];
        },
        querySearchAsync: function (value, callback) {
          var self = this, keyword = String(value || "").trim(), requestId = ++this.searchRequestId;
          this.searchKeyword = keyword;
          this.searchGroups = {};
          this.searchPageLoading = {};
          this.searchPageRequests = {};
          this.searchCallback = callback;
          callback([]);
          if (!keyword) return Promise.resolve();
          var current = function () {
            return self.searchRequestId === requestId && String(self.topSearch || "").trim() === keyword;
          };
          return globalSearchRequest.a({url: "searchlist", method: "get", params: {value: keyword}}).then(function (response) {
            if (!current()) return;
            var payload = response.data;
            if (payload.status !== 200) throw new Error(payload.msg || self.$lang.request_failed);
            self.searchGroups = payload.data[0];
            callback(self.searchSuggestions());
          }).catch(function (error) {
            if (!current()) return;
            callback([]);
            self.$message.error(error.message || self.$lang.request_failed);
          });
        },
        loadSearchPage: function (category, page) {
          var self = this, group = this.searchGroups[category], keyword = this.searchKeyword;
          if (!group || this.searchPageLoading[category] || ![group.prev_page, group.next_page].includes(page) || !page) return Promise.resolve();
          var requestId = this.searchRequestId, pageRequestId = ++this.searchPageRequestId;
          var current = function () {
            return self.searchRequestId === requestId && self.searchPageRequests[category] === pageRequestId &&
              String(self.topSearch || "").trim() === keyword;
          };
          this.$set(this.searchPageRequests, category, pageRequestId);
          this.$set(this.searchPageLoading, category, true);
          return globalSearchRequest.a({url: "searchlist", method: "get", params: {value: keyword, category: category, page: page}}).then(function (response) {
            if (!current()) return;
            var payload = response.data;
            if (payload.status !== 200) throw new Error(payload.msg || self.$lang.request_failed);
            self.$set(self.searchGroups, category, payload.data[0][category]);
            self.searchCallback(self.searchSuggestions());
          }).catch(function (error) {
            if (current()) self.$message.error(error.message || self.$lang.request_failed);
          }).finally(function () {
            if (current()) self.$set(self.searchPageLoading, category, false);
          });
        },
        goHome: function () {
          this.$router.push({
            name: "homePage"
          });
        },
        resize: function () {
          this.screenWidth = document.body.clientWidth;
        },
        handleCommand: function (t) {
          "logout" === t ? this.logout() : "editPerson" === t && this.$router.push({
            name: "EditPerson"
          });
        },
        logout: function () {
          var t = this;
          return Object(o["a"])(regeneratorRuntime.mark(function e() {
            var a;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(l["h"])();
                case 2:
                  a = e.sent, t.$router.push({
                    name: "login",
                    params: {
                      islogout: !0
                    }
                  }), 200 !== a.status && t.$message.error(a.msg);
                case 5:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        showPhoneMenu: function () {
          this.isShowPhoneNav = !this.isShowPhoneNav;
        },
        toHome: function () {
          this.$router.push("/").catch(function (t) {
            return t;
          }), (this.menuList || []).forEach(function (t) {
            t.active = !1;
          }), localStorage.setItem("menuList", JSON.stringify(this.menuList)), localStorage.setItem("activeNav", JSON.stringify([])), this.$store.dispatch("addsubMenu", []), localStorage.setItem("showAside", !1), this.$store.dispatch("addshowAside", !0), this.$store.dispatch("addshowAside", !1);
        },
        handleClickMask: function () {
          this.isShowPhoneNav = !1;
        },
        navHandleClick: function (t, e) {
          var a = arguments.length > 2 && void 0 !== arguments[2] && arguments[2],
            i = arguments.length > 3 ? arguments[3] : void 0;
          2041 !== t.id ? 1905 !== t.id && 1906 !== t.id && 1907 !== t.id ? 6 !== t.id && 1897 !== t.id && 1895 !== t.id && 1904 !== t.id && (t.active = !1, (this.menuList || []).forEach(function (e) {
            a && i.id === e.id ? (e.active = !0, t.active = !0) : e.id === t.id ? e.active = !0 : e.active = !1, 6 !== e.id && 1897 !== e.id && 1895 !== e.id && 1904 !== e.id || e.list.forEach(function (t) {
              t.active = !1;
            });
          }), this.menuList.length && localStorage.setItem("menuList", JSON.stringify(this.menuList)), localStorage.setItem("activeNav", JSON.stringify(t.list)), localStorage.setItem("showAside", !0), "page" === e && (this.$store.dispatch("addsubMenu", t.list), this.$store.dispatch("addshowAside", !0)), e && 0 === e.button && (this.$store.dispatch("addsubMenu", t.list), this.$store.dispatch("addshowAside", !0))) : location.href = t.url : location.href = t.url + "?languagesys=" + this.zjmf_lang_type;
        },
        setActiveNav: function () {
          var t = this,
            e = this.activeMenus(localStorage.getItem("menuList") ? JSON.parse(localStorage.getItem("menuList")) : []);
          this.mapMenu(e), this.subActiveId = "", this.createdActive = "", e.forEach(function (e) {
            e.url.includes(t.$route.path) && 6 !== e.id && 1897 !== e.id ? e.list && (localStorage.setItem("activeNav", JSON.stringify(e.list)), t.createdActive = e.id) : e.list && e.list.forEach(function (a) {
              a.url.includes(t.$route.path) ? e.list && 6 !== e.id && 1897 !== e.id ? (localStorage.setItem("activeNav", JSON.stringify(e.list)), t.createdActive = e.id) : 6 !== e.id && 1897 !== e.id || (localStorage.setItem("activeNav", JSON.stringify(a.list)), t.subActiveId = a.id, t.createdActive = e.id) : a.list && a.list.forEach(function (i) {
                i.url.includes(t.$route.path) && a.list && (localStorage.setItem("activeNav", JSON.stringify(a.list)), t.subActiveId = a.id, t.createdActive = e.id);
              });
            });
          });
        },
        mapMenu: function (t) {
          var e = this;
          t.forEach(function (t) {
            t.list && (t.list.forEach(function (e) {
              t.url = t.url + "," + e.url;
            }), e.mapMenu(t.list));
          });
        },
        countryChange: function (t) {
          var e = this;
          return Object(o["a"])(regeneratorRuntime.mark(function a() {
            var i, s, n;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return localStorage.setItem("zjmf_lang_country_imgUrl", t.country_imgUrl), localStorage.setItem("zjmf_lang_type", t.display_flag), localStorage.setItem("zjmf_lang_file_name", t.file_name), a.next = 5, Object(l["d"])({
                    languagesys: t.display_flag
                  });
                case 5:
                  i = a.sent, s = i.data, 200 == s.status ? (n = e.$route, e.menuList = e.activeMenus(s.data), e.menuList.forEach(function (item) {
                    var previous = (JSON.parse(localStorage.getItem("menuList")) || []).find(function (cached) { return cached.id === item.id; });
                    item.active = previous ? previous.active : false;
                  }), localStorage.setItem("menuList", JSON.stringify(e.menuList)), e.getActiveNav(e.menuList, n.path, e.menuList), location.reload()) : e.$message.error(s.msg);
                case 8:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        getActiveNav: function (t, e, a) {
          var i = this;
          this.$valIsNull(t) || t.map(function (t) {
            t.url == e ? i.getFNav(i.menuList, a.url, i.menuList) : i.getActiveNav(t.list, e, t);
          });
        },
        getFNav: function (t, e, a) {
          var i = this;
          this.$valIsNull(t) || t.map(function (t) {
            t.url == e && void 0 === t.active ? localStorage.setItem("activeNav", JSON.stringify(a.list)) : i.getFNav(t.list, e, t);
          });
        }
      },
      created: function () {
        this.zjmf_lang_type = localStorage.getItem("zjmf_lang_type"), this.langList = JSON.parse(localStorage.getItem("zjmf_cw_lang_obj")), this.setActiveNav(), this.$valIsNull(localStorage.getItem("zjmf_lang_country_imgUrl")) || (this.showCountryImg = localStorage.getItem("zjmf_lang_country_imgUrl")), this.screenWidth < 1620 && "US" == this.zjmf_lang_type && (this.isPhoneNav = !0);
        this.refreshResourcesMenu();
        if (this.$route.name === "UpstreamExpiryMonitor") {
          this.activateMenu(this.activeMenus(JSON.parse(localStorage.getItem("menuList") || "[]")));
        }
      },
      updated: function () {
        this.$route.path !== this.path && this.isShowPhoneNav && (this.path = this.$route.path, this.isShowPhoneNav = !1), this.path = this.$route.path;
      },
      mounted: function () {
        var t = this;
        setTimeout(function () {
          var e = localStorage.getItem("menuList"),
            a = localStorage.getItem("userInfo");
          t.menuList = t.activeMenus("undefined" !== e ? JSON.parse(e) : []), "undefined" !== a && (t.user = t.$store.state.managerInfo || JSON.parse(a));
          var i = localStorage.getItem("common");
          "undefined" !== i && (t.common = t.$store.state.common || JSON.parse(i)), "homePage" === t.$route.name && t.menuList.map(function (e) {
            t.$set(e, "active", !1);
          }), t.menuList.map(function (e) {
            e.active = !1, t.createdActive === e.id && (e.active = !0), 6 !== e.id && 1897 !== e.id || e.list.forEach(function (e) {
              e.active = !1, t.subActiveId === e.id && (e.active = !0);
            });
          });
          if (t.$route.name === "UpstreamExpiryMonitor") t.activateMenu(t.menuList);
        }, 200), this.path = this.$route.path, window.addEventListener("resize", this.resize);
      }
    }),
    d = u,
    h = (requireModule("b3ad"), requireModule("750b"), requireModule("2877")),
    f = Object(h["a"])(d, n, r, !1, null, "508dfa90", null),
    m = f.exports,
    p = __adminRender2,
    g = __adminStaticRenderFns2,
    v = (requireModule("841c"), requireModule("c7cd"), requireModule("51bf")),
    _ = requireModule("dd77"),
    b = {
      data: function () {
        return {
          notClearArr: ["cli.groupid", "cli.sale_id", "h.domainstatus", "p.id", "h.nextduedate", "c.sale_id", "h.billingcycle", "p.type", "a.status", "c.id", "i.paid_time", "i.status", "c.sale_id", "i.type", "c.sale_id", "o.create_time"],
          loading: !1,
          obj: {},
          activeNav: "",
          showSelect: -1,
          rules: {},
          pageData: {},
          formData: {
            first: "",
            second: {
              ab_name: "ID",
              name: "cli.id",
              type: 1,
              value: "客户id"
            },
            third: ""
          },
          firstOptions: [],
          secondOptions: [],
          thirdOptions: [],
          menuIconUrls: [{
            url: requireModule("59e3")
          }, {
            url: requireModule("596f")
          }, {
            url: requireModule("952b")
          }, {
            url: requireModule("4580")
          }, {
            url: requireModule("386c")
          }, {
            url: requireModule("105c")
          }],
          license_type: 0
        };
      },
      methods: {
        searchBtnSub: function () {
          var t = this;
          return Object(o["a"])(regeneratorRuntime.mark(function e() {
            var a, i, s, n;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  if ("" !== t.formData.first && "" !== t.formData.third) {
                    e.next = 3;
                    break;
                  }
                  return t.$message.warning(t.$lang.please_improve_search_criteria), e.abrupt("return");
                case 3:
                  t.formData.second.ab_name = t.formData.second.ab_name || "ID", s = {
                    page: 1,
                    table: t.formData.first,
                    key: t.formData.second.ab_name,
                    value: 3 === t.showSelect ? t.formData.third / 1e3 : t.formData.third,
                    type: t.formData.second.type
                  }, "customfields" === (null === (a = t.formData.second) || void 0 === a ? void 0 : a.fixed) && (s.customfields = [], s.customfields[t.formData.second.ab_name] = s.value), t.$store.commit("searchQuery", s), n = {
                    type: t.formData.first,
                    key: t.formData.second.ab_name,
                    value: 3 === t.showSelect ? t.formData.third / 1e3 : t.formData.third,
                    page: 1,
                    customize: "customfields" === (null === (i = t.formData.second) || void 0 === i ? void 0 : i.fixed) && t.formData.second.ab_name
                  }, t.loading = !0, t.adSearch(s, n);
                case 10:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        adSearch: function (t, e) {
          var a = this;
          return Object(o["a"])(regeneratorRuntime.mark(function i() {
            var s, n;
            return regeneratorRuntime.wrap(function (i) {
              while (1) switch (i.prev = i.next) {
                case 0:
                  return i.next = 2, Object(_["a"])(a.$qs.stringify(t));
                case 2:
                  s = i.sent, n = s.data, a.loading = !1, a.$store.commit("adSearch", n), a.$store.commit("setAdFlag", !0), "Client" === a.formData.first && 1 === n.list.length ? (a.$store.commit("searchQuery", {}), a.$router.push({
                    path: n.list[0].url.split("#")[1]
                  }), a.$store.commit("setAdFlag", !1)) : "Client" === a.formData.first && a.$router.push({
                    path: "/customer-list",
                    query: e
                  }).catch(function () {}), "Products" === a.formData.first && 1 === n.data.list.length ? (a.$store.commit("searchQuery", {}), a.$router.push({
                    path: n.data.list[0].url.split("#")[1]
                  }), a.$store.commit("setAdFlag", !1)) : "Products" === a.formData.first && a.$router.push({
                    path: "/customer-product",
                    query: e
                  }).catch(function () {}), "Tickets" === a.formData.first && 1 === n.data.length ? (a.$store.commit("searchQuery", {}), a.$router.push({
                    path: n.data[0].url.split("#")[1]
                  }), a.$store.commit("setAdFlag", !1)) : "Tickets" === a.formData.first && a.$router.push({
                    path: "/support-ticket",
                    query: e
                  }).catch(function () {}), "Invoice" === a.formData.first && 1 === n.data.length ? (a.$store.commit("searchQuery", {}), a.$router.push({
                    path: n.data[0].url.split("#")[1]
                  }), a.$store.commit("setAdFlag", !1)) : "Invoice" === a.formData.first && a.$router.push({
                    path: "/bill-management",
                    query: e
                  }).catch(function () {}), "Orders" === a.formData.first && 1 === n.list.length ? (a.$store.commit("searchQuery", {}), a.$router.push({
                    path: n.list[0].url.split("#")[1]
                  }), a.$store.commit("setAdFlag", !1)) : "Orders" === a.formData.first && a.$router.push({
                    path: "/order-list",
                    query: e
                  }).catch(function () {}), a.formData = {
                    first: "Client",
                    second: {
                      name: "cli.id",
                      type: 0,
                      value: "客户id"
                    },
                    third: ""
                  };
                case 13:
                case "end":
                  return i.stop();
              }
            }, i);
          }))();
        },
        firstChange: function () {
          this.formData.second = "", "Client" === this.formData.first ? this.formData.second = this.pageData.data.Client[0] : "Products" === this.formData.first ? this.formData.second = this.pageData.data.Products[0] : "Tickets" === this.formData.first ? this.formData.second = this.pageData.data.Tickets[0] : "Invoice" === this.formData.first ? this.formData.second = this.pageData.data.Invoice[0] : "Orders" === this.formData.first && (this.formData.second = this.pageData.data.Orders[0]);
        },
        secondChange: function () {
          this.notClearArr.includes(this.formData.second.name) && (this.formData.third = "");
        },
        checkMenu: function (t) {
          var e = 0;
          if (this.menuList.forEach(function (a) {
            a.list ? a.list.forEach(function (a) {
              a.url === t && e++;
            }) : a.url === t && e++;
          }), e) this.activeNav = t, localStorage.setItem("navIndex", this.activeNav);else {
            var a = 0;
            JSON.parse(localStorage.getItem("activeNav")).forEach(function (t) {
              t.list ? t.list.forEach(function (t) {
                t.url === localStorage.getItem("navIndex") && a++;
              }) : t.url === localStorage.getItem("navIndex") && a++;
            }), this.activeNav = a ? localStorage.getItem("navIndex") : this.menuList[0].list ? this.menuList[0].list[0].url : this.menuList[0].url;
          }
        },
        getSearchData: function () {
          var t = this;
          return Object(o["a"])(regeneratorRuntime.mark(function e() {
            var a, i;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, t.$axios.get("tablelist?request_time=".concat(new Date().getTime(), "&languagesys=").concat(localStorage.getItem("zjmf_lang_type")));
                case 2:
                  a = e.sent, i = a.data, t.firstOptions = i.name, t.pageData = i, t.formData = {
                    first: "Client",
                    second: {
                      ab_name: "ID",
                      name: "cli.id",
                      type: 1,
                      value: "客户id"
                    },
                    third: ""
                  };
                case 7:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        }
      },
      watch: {
        "formData.first": {
          handler: function (t) {
            switch (t) {
              case "Client":
                this.secondOptions = this.pageData.data.Client;
                break;
              case "Products":
                this.secondOptions = this.pageData.data.Products;
                break;
              case "Tickets":
                this.secondOptions = this.pageData.data.Tickets;
                break;
              case "Invoice":
                this.secondOptions = this.pageData.data.Invoice;
                break;
              case "Orders":
                this.secondOptions = this.pageData.data.Orders;
                break;
              default:
                break;
            }
          },
          immediate: !0,
          deep: !0
        },
        "formData.second.name": {
          handler: function (t) {
            "Tickets" === this.formData.first && "c.id" === t ? (this.thirdOptions = this.pageData.search.Ticket_department, this.showSelect = 5) : "Tickets" === this.formData.first && "d.sale_id" === t ? (this.thirdOptions = this.pageData.search.salelist, this.showSelect = 5) : "Tickets" === this.formData.first && "a.status" === t ? (this.thirdOptions = this.pageData.search.Ticket_status, this.showSelect = 5) : "Orders" === this.formData.first && "o.create_time" === t ? (this.thirdOptions = this.pageData.search.Order_time_type, this.showSelect = 1) : "Orders" === this.formData.first && "c.sale_id" === t ? (this.thirdOptions = this.pageData.search.salelist, this.showSelect = 5) : "Client" === this.formData.first && "cli.groupid" === t ? (this.thirdOptions = this.pageData.search.client_group, this.showSelect = 1) : "Client" === this.formData.first && "cli.sale_id" === t ? (this.thirdOptions = this.pageData.search.salelist, this.showSelect = 1) : "Products" === this.formData.first && "h.nextduedate" === t ? this.showSelect = 3 : "Products" === this.formData.first && "p.id" === t ? (this.showSelect = 4, this.thirdOptions = this.pageData.search.product_list) : "Products" === this.formData.first && "h.billingcycle" === t ? (this.showSelect = 5, this.thirdOptions = this.pageData.search.product_billingcycle) : "Products" === this.formData.first && "h.domainstatus" === t ? (this.showSelect = 1, this.thirdOptions = this.pageData.search.product_domainstatus) : "Products" === this.formData.first && "p.type" === t ? (this.showSelect = 5, this.thirdOptions = this.pageData.search.product_type) : "Products" === this.formData.first && "c.sale_id" === t ? (this.showSelect = 5, this.thirdOptions = this.pageData.search.salelist) : "Invoice" === this.formData.first && "i.status" === t ? (this.showSelect = 5, this.thirdOptions = this.pageData.search.Invoice_status) : "Invoice" === this.formData.first && "i.type" === t ? (this.showSelect = 5, this.thirdOptions = this.pageData.search.invoice_type) : "Invoice" === this.formData.first && "i.paid_time" === t ? this.showSelect = 3 : "Invoice" === this.formData.first && "c.sale_id" === t ? (this.showSelect = 5, this.thirdOptions = this.pageData.search.salelist) : this.showSelect = 2;
          },
          immediate: !0,
          deep: !0
        },
        "$route.path": {
          handler: function (t) {
            var e = this;
            setTimeout(function () {
              e.checkMenu(t);
            }, 0);
          }
        }
      },
      computed: {
        menuList: function () {
          var items = this.$store.state.subMenu.length ? this.$store.state.subMenu : void 0 !== localStorage.getItem("activeNav") && "undefined" !== localStorage.getItem("activeNav") ? JSON.parse(localStorage.getItem("activeNav")) : [];
          return u.methods.activeMenus.call(u.methods, items);
        },
        openMenu: function () {
          var t = [];
          for (var e in this.menuList) t.push(e);
          return t;
        }
      },
      created: function () {
        var t = this;
        this.getSearchData(), Object(v["c"])().then(function (e) {
          t.license_type = e.data.data.license_type, sessionStorage.setItem("zjmf_cw_license_type", e.data.data.license_type);
        }), this.checkMenu(this.$route.path);
      }
    },
    y = b,
    w = (requireModule("18a3"), Object(h["a"])(y, p, g, !1, null, "e902b874", null)),
    S = w.exports,
    O = {
      metaInfo: {
        title: window.zjmf_cw_lang.cw_system
      },
      components: {
        Top: m,
        Aside: S
      },
      data: function () {
        return {
          screenWidth: document.body.clientWidth,
          showAside: !0,
          noCardPage: !1,
          leftAllShow: !0
        };
      },
      created: function () {},
      mounted: function () {
        var t = this;
        this.screenWidth = document.body.clientWidth, window.onresize = function () {
          return function () {
            t.screenWidth = document.body.clientWidth;
          }();
        };
      },
      computed: {
        listener: function () {
          return this.$store.state.showAside || "true" === localStorage.getItem("showAside");
        },
        routeVal: function () {
          return this.$route.path.split("/").reverse()[1];
        }
      },
      watch: {
        $route: {
          handler: function (t) {
            "homePage" === t.name || "resourcePoolShop" === t.name ? this.leftAllShow = !1 : this.leftAllShow = !0;
            var e = ["homePage", "supportTicketDetail", "resourcePoolShop"];
            this.noCardPage = e.includes(t.name);
            var a = ["resourcePoolShop"];
            a.includes(this.$route.name) && (this.$store.commit("getshowAside", !1), localStorage.setItem("showAside", !1));
          },
          immediate: !0
        },
        routeVal: {
          handler: function (t) {
            "customer-view" !== t && sessionStorage.removeItem("FLAGINFO");
          }
        }
      }
    },
    k = O,
    x = (requireModule("65e4"), Object(h["a"])(k, i, s, !1, null, "60e995b6", null));
  exports["default"] = x.exports;
}
</script>

<style>
.menu-sub-nav .el-menu {
  color: #333;
  background: #fff;
  text-align: center;
}
.menu-sub-nav .el-menu .el-menu-item {
  padding: 0 10px;
  color: #333;
  background: #fff;
}
.menu-sub-nav .el-menu .el-menu-item a {
  display: block;
}
.menu-sub-nav .el-menu .el-menu-item:hover,.menu-sub-nav .el-menu .sub-active {
  background: #eceff4 !important;
}
.menu-sub-nav .el-menu--popup {
  min-width: auto;
}
</style>

<style scoped data-scope="data-v-508dfa90">
::v-deep .menu-nav {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-pack: center;
  -ms-flex-pack: center;
  justify-content: center;
  list-style: none;
  cursor: pointer;
  font-size: 14px;
  height: 35px;
  text-align: center;
  color: #fff;
  background: #2e53e9 !important;
}
::v-deep .menu-nav .el-submenu {
  margin: 0;
  background: #2e53e9 !important;
  color: #fff;
}
::v-deep .menu-nav .el-submenu__title {
  padding: 0;
  margin: 0;
  height: auto;
  line-height: 22px;
  background: #2e53e9 !important;
  color: #fff !important;
}
::v-deep .menu-nav .el-submenu__title .el-icon-arrow-down {
  color: #fff;
}
.colhidden {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.top-search-list-jc {
  width: 400px;
}
.searchTitle {
  font-size: 16px;
  text-indent: 5px;
  font-weight: 700;
}
.search_inner {
  position: relative;
  border-bottom: 1px solid #ddd;
  font-size: 12px;
}
.search_inner .search_inner_status {
  position: absolute;
  right: 0;
  top: 50%;
  -webkit-transform: translateY(-50%);
  transform: translateY(-50%);
}
::v-deep .el-input__prefix {
  font-size: 21px !important;
}
@media screen and (max-width:600px) {
  .top-search {
    width: 140px !important;
  }
  .custom-input-box {
    margin-right: 10px !important;
  }
}
.top-search {
  width: 200px;
}
.top-search::v-deep .el-input__inner {
  background-color: transparent !important;
  border: none !important;
  color: #fff;
  font-size: 14px;
}
.top-search::v-deep .el-input__inner::-webkit-input-placeholder {
  font-size: 14px;
  color: hsla(0,0%,100%,.44);
}
.top-search::v-deep .el-input__inner::-moz-placeholder {
  font-size: 14px;
  color: hsla(0,0%,100%,.44);
}
.top-search::v-deep .el-input__inner:-ms-input-placeholder {
  font-size: 14px;
  color: hsla(0,0%,100%,.44);
}
.top-search::v-deep .el-input__inner::-ms-input-placeholder {
  font-size: 14px;
  color: hsla(0,0%,100%,.44);
}
.top-search::v-deep .el-input__inner::placeholder {
  font-size: 14px;
  color: hsla(0,0%,100%,.44);
}
@media screen and (min-width:768px) and (max-width:1200px) {
  .top_navs::v-deep .el-submenu__title {
    padding: 0 10px !important;
  }
}
.item1List::v-deep .el-menu-item,.item1List::v-deep .el-submenu__title {
  font-size: 12px;
}
.top {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  position: relative;
  background-color: #2e53e9;
  color: #fff;
  -webkit-box-shadow: 0 2px 8px 2px #bbb;
  box-shadow: 0 2px 8px 2px #bbb;
}
.top::v-deep .el-submenu__title i {
  color: #666;
}
.top .el-icon-tickets {
  position: relative;
  right: 70px;
  font-size: 30px;
}
.top .top_navs {
  height: 60px;
  line-height: 22px;
  padding-left: 70px;
}
.top .top_navs::v-deep .el-menu.el-menu--horizontal {
  border-bottom: none !important;
}
.top .top_phone_navs {
  position: fixed;
  top: 60px;
  z-index: 999;
  bottom: 0;
  background-color: #fff;
  border-right: 1px solid #fff;
  overflow: auto;
}
.top .top_phone_navs.fade-enter,.top .top_phone_navs.fade-leave-to {
  opacity: 0;
  -webkit-transform: translate3d(-100%,0,0);
  transform: translate3d(-100%,0,0);
}
.top .top_phone_navs.fade-enter-to,.top .top_phone_navs.fade-leave {
  opacity: 1;
  -webkit-transform: translateZ(0);
  transform: translateZ(0);
}
.top .top_phone_navs.fade-enter-active,.top .top_phone_navs.fade-leave-active {
  -webkit-transition: all .1s linear;
  transition: all .1s linear;
}
.top .top_phone_navs::v-deep .el-menu {
  border-right: none !important;
}
.top .top_phone_navs .el-menu-vertical-demo:not(.el-menu--collapse) {
  width: 200px;
  min-height: 400px;
}
.top .top_phone_navs .phoneNav-opeartion {
  border-right: 1px solid #fff;
  background-color: #3673ff;
  padding-left: 20px;
}
.top .top_phone_navs .phoneNav-opeartion:hover {
  cursor: pointer;
}
.top .top_phone_navs::v-deep .el-menu-item {
  height: 35px;
  line-height: 35px;
}
.top .top_phone_navs::v-deep .el-submenu__title {
  font-weight: 700;
  height: 35px;
  line-height: 35px;
}
.top_logo {
  width: 200px;
  height: 60px;
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
  -webkit-box-pack: center;
  -ms-flex-pack: center;
  justify-content: center;
  font-size: 25px;
  background-color: #2e53e9;
  color: #fff;
  overflow: hidden;
}
.top_logo .log_img {
  padding: 15px 75px;
  background-size: 28px;
  background-image: url(../img/more.911d5a9b.svg);
  background-repeat: no-repeat;
}
.masking {
  position: fixed;
  top: 60px;
  bottom: 0;
  left: 0;
  width: 100%;
  background-color: rgba(0,0,0,.6);
  z-index: 998;
}
.masking.fade-enter,.masking.fade-leave-to {
  opacity: 0;
}
.masking.fade-enter-to,.masking.fade-leave {
  opacity: 1;
}
.masking.fade-enter-active,.masking.fade-leave-active {
  -webkit-transition: all .2s linear;
  transition: all .2s linear;
}
.masking:hover {
  cursor: pointer;
}
.top_btns {
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
  position: absolute;
  right: 54px;
  top: 50%;
  -webkit-transform: translateY(-50%);
  transform: translateY(-50%);
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  color: hsla(0,0%,100%,.5);
}
.top_navs ul>li {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-pack: center;
  -ms-flex-pack: center;
  justify-content: center;
  list-style: none;
  margin-right: 30px;
  cursor: pointer;
  font-size: 14px;
  height: 35px;
  text-align: center;
}
.top_navs .menu-active {
  border-bottom: 2px solid #fff;
}
.top_navs .firstlevel {
  position: relative;
  width: 100%;
  display: block;
  padding: 0 10px;
}
.top_navs .firstlevel:after {
  content: "";
  display: inline-block;
  width: 100%;
  height: 30px;
  position: absolute;
  left: 50%;
}
.user-logo {
  width: 24px;
  height: 24px;
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
  -webkit-box-pack: center;
  -ms-flex-pack: center;
  justify-content: center;
  background: #fff;
  border-radius: 50%;
  color: #3777ee;
  font-size: 18px;
}
.custom-input-box:after {
  content: " ";
  position: absolute;
  left: 0;
  bottom: 0;
  width: 100%;
  height: 1px;
  background-image: -webkit-gradient(linear,left top,left bottom,color-stop(50%,transparent),color-stop(50%,#dad6d5));
  background-image: linear-gradient(180deg,transparent 50%,#dad6d5 0);
}
.custom-input-box {
  margin-right: 34px;
  margin-bottom: 5px;
  position: relative;
}
.custom-input-box .custom-input {
  background: transparent;
  color: #333;
  font-size: 14px;
  border: none;
  width: 220px;
  padding-bottom: 5px;
}
.custom-input-box .custom-input::-moz-selection {
  color: #000;
  background: #eee;
}
.custom-input-box .custom-input::selection {
  color: #000;
  background: #eee;
}
.custom-input-box .custom-input::-webkit-input-placeholder {
  color: hsla(0,0%,100%,.4);
  font-size: 14px;
}
.custom-input-box .custom-input::-moz-input-placeholder {
  color: hsla(0,0%,100%,.4);
  font-size: 14px;
}
.custom-input-box .custom-input::-ms-input-placeholder {
  color: hsla(0,0%,100%,.4);
  font-size: 14px;
}
@media screen and (max-width:1500px) {
  .custom-input-box .custom-input {
    width: 150px;
  }
}
@media screen and (max-width:1420px) {
  .custom-input-box .custom-input {
    width: 100px;
  }
}
@media screen and (max-width:1366px) {
  .custom-input-box .custom-input {
    width: 90px;
  }
}
@media screen and (max-width:1438px) {
  .top_navs {
    padding-left: 0 !important;
  }
  .top_btns {
    right: 8px !important;
  }
}
.hand {
  cursor: pointer;
}
.more--input {
  display: none;
}
.more--label {
  display: block;
  cursor: pointer;
  position: absolute;
  top: -19px;
  left: -10px;
  overflow: hidden;
}
path {
  fill: none;
  stroke: #fff;
  stroke-width: 3;
  stroke-linecap: round;
  stroke-linejoin: round;
  --length: 24;
  --offset: -38;
  stroke-dasharray: var(--length) var(--total-length);
  stroke-dashoffset: var(--offset);
  -webkit-transition: all .4s cubic-bezier(.645,.045,.355,1);
  transition: all .4s cubic-bezier(.645,.045,.355,1);
}
circle {
  fill: rgba(117,104,104,.2);
  opacity: 0;
  -webkit-transition: all .3s;
  transition: all .3s;
}
.cross input:checked+svg .line--1,.cross input:checked+svg .line--3 {
  --length: 22.627417;
}
.cross input:checked+svg .line--2 {
  --length: 0;
}
.menu--1 .line--1,.menu--1 .line--3 {
  --total-length: 126.64183044;
}
.menu--1 .line--2 {
  --total-length: 70;
}
.menu--1 input:checked+svg .line--1,.menu--1 input:checked+svg .line--3 {
  --offset: -94.11491851;
}
.menu--1 input:checked+svg .line--2 {
  --offset: -50;
}
.mr10I {
  margin-right: 10px !important;
}
.country-dropdown {
  padding: 0 25px;
}
.country-dropdown .show-country-img {
  height: 19px;
}
.lang-list {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  height: 40px;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
}
.lang-list img {
  height: 19px;
}
.lang-list span {
  font-size: 12px;
  padding-left: 5px;
}
.spanTitleMenu {
  max-width: 90%;
}
.spanMenu,.spanTitleMenu {
  display: inline-block;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.spanMenu {
  width: 100%;
}
</style>

<style scoped data-scope="data-v-e902b874">
.menu-title {
  font-weight: 700;
  max-width: 90%;
}
.menu-content,.menu-title {
  display: block;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.menu-content {
  width: 110%;
}
.merge {
  position: relative;
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  border: 1px solid #dcdfe6;
  height: 34px;
  border-radius: 4px;
  margin-bottom: 15px;
  -webkit-box-sizing: border-box;
  box-sizing: border-box;
  -webkit-transition: all .2s;
  transition: all .2s;
}
.merge:hover {
  border: 1px solid #c0c4cc;
}
.merge:hover:after {
  background-color: #c0c4cc;
}
.merge:after {
  -webkit-transition: all .2s;
  transition: all .2s;
  display: block;
  content: "";
  height: 50%;
  background-color: #dcdfe6;
  width: 1px;
  position: absolute;
  left: 50%;
  top: 50%;
  -webkit-transform: translate(-50%,-50%);
  transform: translate(-50%,-50%);
}
::-webkit-scrollbar {
  width: 2px;
  height: 2px;
}
::-webkit-scrollbar-thumb {
  background-image: -webkit-gradient(linear,left bottom,left top,from(#ddd),to(#ddd));
  background-image: linear-gradient(0deg,#ddd 0,#ddd);
  -webkit-box-shadow: none;
}
::-webkit-scrollbar-track {
  border-radius: 10px;
  background-color: none;
  -webkit-box-shadow: none;
}
.search_box {
  position: relative;
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-orient: vertical;
  -webkit-box-direction: normal;
  -ms-flex-direction: column;
  flex-direction: column;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
  padding-top: 20px;
  -webkit-box-shadow: 0 4px 20px 2px rgba(6,75,179,.08);
  box-shadow: 0 4px 20px 2px rgba(6,75,179,.08);
}
.search_box::v-deep .el-input--small .el-input__inner {
  height: 30px;
  line-height: 30px;
}
.search_box::v-deep .merge .el-input--suffix .el-input__inner {
  padding-right: 10px;
  padding-left: 10px;
}
.search_box::v-deep .merge .el-select .el-input .el-select__caret {
  font-size: 12px;
}
.search_box::v-deep .merge .el-input__suffix {
  width: 18px;
}
.search_box::v-deep .merge .el-input__inner {
  border: none !important;
}
.search_btn {
  width: 30px;
  height: 30px;
  background-color: #f5f4f7;
  border: none;
  border-radius: 4px;
  color: #2f54ea;
  font-weight: 700;
  font-size: 16px;
  padding: 0;
  margin-top: 2px;
}
.search_btn:hover {
  background-color: #2f54ea;
  color: #fff;
}
.aside__menu {
  margin-top: 16px;
  height: calc(100vh - 210px);
  overflow-y: auto;
  overflow-x: hidden;
}
.aside {
  -webkit-user-select: none;
  -moz-user-select: none;
  -ms-user-select: none;
  user-select: none;
  overflow-x: hidden;
  background: #fff;
}
.aside::v-deep .el-menu-item:focus,.aside::v-deep .el-menu-item:hover,.aside::v-deep .el-submenu__title:hover {
  background-color: #eceff4 !important;
}
.aside::v-deep .el-menu {
  border-right: none !important;
}
.aside .aside__menu {
  margin-top: 0;
}
.aside::v-deep .el-submenu {
  margin-top: 0 !important;
}
.aside::v-deep .el-submenu .el-menu-item {
  min-width: 200px;
  padding-left: 20px !important;
  font-size: 14px !important;
  color: #666 !important;
}
.aside::v-deep .el-menu-item.is-active {
  background-color: #eceff4 !important;
  color: #2f54ea !important;
  font-weight: 700;
  font-size: 14px !important;
}
.aside::v-deep .el-menu-item,.aside::v-deep .el-submenu__title {
  height: 35px;
  line-height: 35px;
}
.aside::v-deep .el-menu--inline li {
  text-indent: 12px;
}
.aside::v-deep .el-submenu {
  border-top: 1px solid hsla(0,0%,100%,.2);
  margin-top: 10px;
}
.aside::v-deep .el-submenu /deep/ .el-submenu__title {
  font-size: 14px !important;
  color: #333 !important;
  font-weight: 700;
  height: 35px;
  line-height: 35px;
  -webkit-box-shadow: inset 0 1px #f3f3f3;
  box-shadow: inset 0 1px #f3f3f3;
}
</style>

<style scoped data-scope="data-v-60e995b6">
.home_main_card {
  position: relative;
  overflow: visible;
}
.home_header {
  padding: 0;
}
.aside_box {
  position: relative;
}
.aside_box .fold {
  position: absolute;
  left: 190px;
  top: 42%;
  cursor: pointer;
}
.aside_box .unfold {
  position: absolute;
  left: -6px;
  top: 42%;
  cursor: pointer;
}
.home_aside {
  height: calc(100vh - 60px);
}
.home_main {
  width: 100%;
  height: calc(100vh - 60px);
  background-color: #eceff4;
  padding: 25px 20px;
}
.home_main .home_main_card {
  min-height: 96%;
}
.home_footer {
  height: 30px;
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-pack: center;
  -ms-flex-pack: center;
  justify-content: center;
  font-size: 14px;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
  color: grey;
  clear: both;
}
::v-deep .el-card__body {
  padding: 20px;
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
.home_aside_animate {
  -webkit-transform: translateX(-200px);
  transform: translateX(-200px);
  -webkit-transition: all .5s;
  transition: all .5s;
}
@media screen and (max-width:600px) {
  .home_main {
    padding: 0;
  }
}
.el-backtop {
  z-index: 60;
}
</style>
