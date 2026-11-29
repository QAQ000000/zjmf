<template>
<div class="appbox" id="Top">
  <div class="app_title">
    <span class="app_title_icon">
      <img src="img/app_store_title.b1856695.svg" alt="" width="20px">
    </span>
    <span class="app_title_text" @click="clickHome">应用商店</span>
    <span class="app_title_input">
      <el-input :style='{   width: "220px" }' size="mini" v-model="search.input">
        <i class="el-input__icon el-icon-search" slot="prefix"></i>
      </el-input>
    </span>
    <span class="app_title_select">
      <el-select :style='{   width: "100px" }' size="small" placeholder="选择类别" @change="changeClassifyhand" v-model="selectValue">
        <el-option v-for="(t, e) in classifyOptions" :key="e" :label="t.label" :value="t.value" :disabled="t.disabled"></el-option>
      </el-select>
    </span>
    <template v-if="!isPhone">
      <el-menu class="title_nav" router="" :default-active="defaultActive" mode="horizontal">
        <el-menu-item index="/app-list" :route='{   name: "appList" }' @click="clickHome">首页</el-menu-item>
        <el-menu-item index="/app-listFree" :route='{   name: "appList",   query: {     type: "free"   } }' @click="clickFree">免费专区 </el-menu-item>
        <el-menu-item index="/app-leaderboard" :route='{   name: "appLeaderboard" }'>排行榜</el-menu-item>
        <el-menu-item v-if="isLogin" index="/my-app" :route='{   name: "myApp" }'>我的应用</el-menu-item>
      </el-menu>
      <span v-if="!isLogin" class="app_myapp" @click="loginBtn">
        <span class="app_myapp_text">登录</span>
        <span class="user-logo">
          <svg class="icon" style="width: 26px; height: 26px" aria-hidden="true">
            <use xlink:href="#icon-toux"></use>
          </svg>
        </span>
      </span>
      <span v-if="isLogin" class="app_myapp">
        <el-dropdown trigger="click" @command="handleCommand($event, item)">
          <div class="dropWrapper">
            <span class="user-logo" :style="{   background: avatarColor }">{{ username.charAt(0).toUpperCase() }}</span>
            <span class="app_myapp_text">{{ username }}</span>
          </div>
          <el-dropdown-menu slot="dropdown">
            <el-dropdown-item command="logout">退出</el-dropdown-item>
          </el-dropdown-menu>
        </el-dropdown>
      </span>
    </template>
  </div>
  <div v-if="isPhone" class="app_title">
    <el-menu class="title_nav" router="" :default-active="defaultActive" mode="horizontal">
      <el-menu-item index="/app-list" :route='{   name: "appList" }' @click="clickHome">首页</el-menu-item>
      <el-menu-item index="/app-listFree" :route='{   name: "appList",   query: {     type: "free"   } }' @click="clickFree">免费专区 </el-menu-item>
      <el-menu-item index="/app-leaderboard" :route='{   name: "appLeaderboard" }'>排行榜</el-menu-item>
      <el-menu-item v-if="isLogin" index="/my-app" :route='{   name: "myApp" }'>我的应用</el-menu-item>
    </el-menu>
    <span v-if="!isLogin" class="app_myapp" @click="loginBtn">
      <span class="app_myapp_text">登录</span>
      <span class="user-logo">
        <svg class="icon" style="width: 26px; height: 26px" aria-hidden="true">
          <use xlink:href="#icon-toux"></use>
        </svg>
      </span>
    </span>
    <span v-if="isLogin" class="app_myapp">
      <el-dropdown trigger="click" @command="handleCommand($event, item)">
        <div class="dropWrapper">
          <span class="user-logo" :style="{   background: avatarColor }">{{ username.charAt(0).toUpperCase() }}</span>
        </div>
        <el-dropdown-menu slot="dropdown">
          <el-dropdown-item command="logout">退出</el-dropdown-item>
        </el-dropdown-menu>
      </el-dropdown>
    </span>
  </div>
  <loginDia ref="loginDia" :visible="loginVis" title="使用智简魔方官网账号登录" @update:visible="loginVis = $event" @login-success="loginCallBack" @user-name="getUserName"></loginDia>
  <transition name="fade-transform" mode="out-in">
    <router-view></router-view>
  </transition>
</div>
</template>

<script>
// Baseline module 5a3d in js/appStoreNew~f71cff67.de009c86.js:1:3011
export default function (t, e, a) {
  "use strict";

  a.r(e);
  var n = __adminRender0,
    s = __adminStaticRenderFns0,
    r = (a("ac1f"), a("841c"), a("1276"), a("96cf"), a("1da1")),
    i = a("42f7"),
    o = a("7ce2"),
    l = a.n(o),
    c = a("4360"),
    u = a("b8c7"),
    p = a("a3ab"),
    d = a("2ef0"),
    m = {
      components: {
        loginDia: i["a"]
      },
      inject: ["reload"],
      data: function () {
        return {
          isLogin: !1,
          username: "",
          avatarColor: "",
          loginVis: !1,
          changeMenu: 0,
          isPhone: !1,
          selectValue: "",
          clientWidth: document.body.clientWidth,
          search: {
            input: "",
            timer: null
          },
          classifyOptions: [{
            label: "插件",
            value: "addons"
          }, {
            label: "支付接口",
            value: "gateways"
          }, {
            label: "模块",
            value: "servers"
          }, {
            label: "官方应用",
            value: "systems"
          }, {
            label: "热门应用",
            value: "hot"
          }, {
            label: "强烈推荐",
            value: "recommend"
          }, {
            label: "模板",
            value: "templates"
          }]
        };
      },
      created: function () {
        var t = this;
        this.username && (this.avatarColor = Object(u["a"])(this.username)), this.$eventBus.$on("operationMenu", function (e) {
          t.changeMenu = 1;
        }), this.$route.query.apptype && (this.selectValue = this.$route.query.apptype);
      },
      mounted: function () {
        var t = this;
        window.addEventListener("resize", this.resize), this.$once("hook:beforeDestroy", function () {
          window.removeEventListener("resize", t.resize);
        });
      },
      methods: {
        handleCommand: function (t, e) {
          "logout" === t && (this.$router.push({
            name: "appList"
          }), this.logout());
        },
        loginBtn: function () {
          this.loginVis = !0;
        },
        logout: function () {
          var t = this;
          return Object(r["a"])(regeneratorRuntime.mark(function e() {
            var a, n;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(p["i"])();
                case 2:
                  if (a = e.sent, n = a.data, 200 === n.status) {
                    e.next = 7;
                    break;
                  }
                  return t.$message.error(n.msg), e.abrupt("return");
                case 7:
                  t.$message.success(n.msg), c["b"].setLogin(!1), c["b"].setUserName(""), t.reload();
                case 11:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        loginCallBack: function (t) {
          t && (this.loginVis = !1, this.$refs.loginDia.formData.username = "", this.$refs.loginDia.formData.password = "", this.isLogin = !0, c["b"].setLogin(!0));
        },
        getUserName: function (t) {
          this.username = t, this.avatarColor = Object(u["a"])(t), c["b"].setUserName(t);
        },
        changeClassifyhand: function () {
          this.$eventBus.$emit("operationMenu", 1), this.$router.push({
            name: "appList",
            query: l()(this.$route.query, {
              apptype: this.selectValue
            })
          }).catch(function () {});
        },
        clickHome: function () {
          this.$eventBus.$emit("clcikHome", 1), this.changeMenu = 0, this.selectValue = "", this.search.input = "";
        },
        clickFree: function () {
          this.selectValue = "", this.search.input = "";
        },
        resize: d.throttle(function () {
          this.clientWidth = document.body.clientWidth;
        }, 200),
        setInput: function (t) {
          this.selectValue = "", c["b"].setAppInput(t);
        }
      },
      computed: {
        defaultActive: function (t) {
          return 1 === this.changeMenu ? "asjklfkld" : "free" === this.$route.query.type ? "/app-listFree" : "/" + this.$route.path.split("/").reverse()[0];
        },
        storeName: function () {
          return c["c"].username;
        },
        storeIsLogin: function () {
          return c["c"].isLogin;
        },
        myroute: function () {
          return this.$route.fullPath;
        }
      },
      watch: {
        clientWidth: {
          handler: function (t) {
            this.isPhone = t < 1035;
          },
          immediate: !0
        },
        "search.input": {
          handler: function (t) {
            var e = this;
            t && (this.$router.push({
              query: l()({})
            }).catch(function () {}), this.search.timer && clearTimeout(this.search.timer), this.search.timer = setTimeout(Object(r["a"])(regeneratorRuntime.mark(function t() {
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    e.$eventBus.$emit("operationMenu", 1), e.setInput(e.search.input);
                  case 2:
                  case "end":
                    return t.stop();
                }
              }, t);
            })), 300));
          },
          deep: !0
        },
        storeIsLogin: {
          handler: function (t) {
            t && (this.isLogin = this.storeIsLogin);
          },
          immediate: !0
        },
        storeName: {
          handler: function (t) {
            t && (this.username = this.storeName, this.avatarColor = Object(u["a"])(this.storeName));
          },
          immediate: !0
        },
        myroute: function (t) {
          document.getElementById("Top").scrollIntoView();
        }
      }
    },
    h = m,
    f = (a("7469"), a("2877")),
    g = Object(f["a"])(h, n, s, !1, null, "1dc491a9", null);
  e["default"] = g.exports;
}
</script>
