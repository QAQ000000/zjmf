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
export default function (module, exports, requireModule) {
  requireModule.r(exports);
  const normalizer = requireModule("2877");
  const m = Object(normalizer.a)(requireModule("admin-layout-top").create(), __adminRender1, __adminStaticRenderFns1, false, null, "508dfa90", null).exports;
  const S = Object(normalizer.a)(requireModule("admin-layout-aside").create(), __adminRender2, __adminStaticRenderFns2, false, null, "e902b874", null).exports;
  requireModule("b3ad"); requireModule("750b"); requireModule("18a3"); requireModule("65e4");
  const O = {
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
  };
  exports.default = Object(normalizer.a)(O, __adminRender0, __adminStaticRenderFns0, false, null, "60e995b6", null).exports;
}
</script>


<style src="../styles/layout-global.css"></style>

<style scoped data-scope="data-v-508dfa90" src="../styles/layout-top.css"></style>

<style scoped data-scope="data-v-e902b874" src="../styles/layout-aside.css"></style>

<style scoped data-scope="data-v-60e995b6" src="../styles/layout-shell.css"></style>
