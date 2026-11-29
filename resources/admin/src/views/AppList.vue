<template>
<div class="app-list clearfix">
  <Loading v-if="pageLoading"></Loading>
  <div v-if="emptyApp &amp;&amp; !pageLoading" style="width: 100%; height: 100%; display: flex; align-items: center; justify-content: center; flex-direction: column">
    <img src="img/noData.94b22447.png" alt="">
    <span class="mt-10 fz-14">暂无数据</span>
  </div>
  <template v-for="(e, a, r) in pageData">
    <div v-if="e.length" :key="a" class="list_title">
      <span>{{ _f("realName")(a) }}</span>
      <el-button v-if="0 === onSeeMore &amp;&amp; e.length &gt;= 8" class="see_more_btn" size="mini" @click="seeMore(a)">查看更多 </el-button>
    </div>
    <div v-if="e.length" :key="r" class="app_main clearfix">
      <template v-for="(item, a) in e">
        <div :key="a" class="app_item " @click="toDetail(item.id)">
          <div class="app_item_wrapper">
            <div class="app_item_left">
              <el-image :style='{   width: "54px",   height: "54px" }' :src="item.icon[0]" fit="contain">
                <div class="flexc fz-12 color-999 w-100 h-100" style="color: #999" slot="placeholder">加载中...</div>
                <div class="flexc fz-12 color-999 w-100 h-100" style="color: #999" slot="error">加载中...</div>
              </el-image>
            </div>
            <div class="app_item_center">
              <span class="app_item_name">{{ item.name }}</span>
              <span>
                <el-rate disabled="" void-icon-class="el-icon-star-on" :colors='["#ffa000", "#ffa000", "#ffa000"]' void-color="#e6e8f0" disabled-void-color="#e6e8f0" v-model="item.app_score"></el-rate>
              </span>
            </div>
            <div v-if='"free" === item.pay_type' class="app_item_right">&#32;{{ item.pay_type_zh }}&#32;</div>
            <div v-else class="app_item_right">&#32;{{ item.currency.prefix }}&#32;{{ item.product_price }}&#32;{{ item.billingcycle_zh ? "/" + item.billingcycle_zh : "" }}&#32;</div>
          </div>
          <div class="app_item_text">&#32;{{ item.info }}&#32;</div>
        </div>
      </template>
    </div>
  </template>
</div>
</template>

<script>
// Baseline module 15fc in js/appList~31ecd969.5ddf4c19.js:1:970
export default function (t, e, a) {
  "use strict";

  a.r(e);
  var i = __adminRender0,
    r = __adminStaticRenderFns0,
    s = (a("a15b"), a("a9e3"), a("ac1f"), a("841c"), a("96cf"), a("1da1")),
    n = a("7ac2"),
    c = a("4360"),
    o = a("0b91"),
    p = {
      components: {
        Loading: n["a"]
      },
      data: function () {
        return {
          emptyApp: !1,
          isLogin: !1,
          pageLoading: !1,
          onSeeMore: 0,
          clickHome: 0,
          pageData: {},
          search: {
            page: 1,
            limit: Number(localStorage.getItem("limit")) || 50,
            pay_type: 0,
            app_type: "",
            search: ""
          }
        };
      },
      filters: {
        realName: function (t) {
          return "addons" === t ? "插件" : "gateways" === t ? "支付接口" : "servers" === t ? "模块" : "systems" === t ? "官方应用" : "hot" === t ? "热门应用" : "recommend" === t ? "强烈推荐" : "templates" === t ? "模板" : void 0;
        }
      },
      created: function () {
        this.search.pay_type = "free" === this.$route.query.type ? 1 : 0, "" !== this.$route.query.apptype && (this.search.app_type = this.$route.query.apptype), this.$route.params.seeMore ? this.seeMore(this.$route.params.seeMore) : this.getAppList();
      },
      mounted: function () {
        var t = this;
        this.$eventBus.$on("clcikHome", function (e) {
          t.clickHome = e;
        }), window.addEventListener("scroll", this.handleScroll, !1);
      },
      methods: {
        handleScroll: function () {
          this.$nextTick(function () {
            var t = document.querySelector(".app-list");
            t.scrollHeight, t.scrollTop, t.clientHeight;
          });
        },
        seeMore: function (t) {
          Object.assign(this.search, this.$options.data().search), this.search.limit = "hot" === t || "recommend" === t ? 50 : 99999, this.search.app_type = t, this.pageData = {}, this.getAppList(), this.onSeeMore = 1, this.$eventBus.$emit("operationMenu", 1);
        },
        getAppList: function () {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function e() {
            var a, i, r, s, n, p;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return t.pageLoading = !0, e.next = 3, Object(o["c"])(t.search);
                case 3:
                  if (a = e.sent, i = a.data, 200 === i.status) {
                    e.next = 8;
                    break;
                  }
                  return t.$message.error(i.msg), e.abrupt("return");
                case 8:
                  for (s in t.pageLoading = !1, t.pageData = i.data, t.isLogin = i.is_login, r = [], i.data) i.data.hasOwnProperty(s) && (n = i.data[s], Array.isArray(n) && r.push(n.length));
                  p = parseInt(r.join("")), t.emptyApp = 0 === p, c["b"].setLogin(i.is_login), c["b"].setUserName(i.username);
                case 17:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        toDetail: function (t) {
          this.$router.push({
            name: "appInner",
            query: {
              id: t
            },
            params: {
              isLogin: this.isLogin
            }
          });
        }
      },
      computed: {
        searchContent: function () {
          return c["c"].input;
        }
      },
      watch: {
        clickHome: function (t) {
          1 === t && (Object.assign(this.search, this.$options.data().search), this.pageData = {}, this.getAppList(), this.clickHome = 0, this.onSeeMore = 0);
        },
        "$route.query.type": {
          handler: function (t) {
            "free" === t && (Object.assign(this.search, this.$options.data().search), this.search.pay_type = 1, this.pageData = {}, this.getAppList());
          },
          immediate: !0
        },
        "$route.query.apptype": {
          handler: function (t, e) {
            t && (this.search.app_type = t, this.pageData = {}, this.getAppList());
          },
          immediate: !0
        },
        searchContent: {
          handler: function (t) {
            t && (Object.assign(this.search, this.$options.data().search), this.search.search = t, this.pageData = {}, this.getAppList());
          }
        }
      }
    },
    l = p,
    u = (a("a9f3"), a("2877")),
    d = Object(u["a"])(l, i, r, !1, null, "f4378688", null);
  e["default"] = d.exports;
}
</script>

<style scoped data-scope="data-v-f4378688">
::v-deep,:after,:before {
  -webkit-box-sizing: border-box;
  box-sizing: border-box;
}
.app-list {
  padding: 25px 40px;
  margin: 31px 60px;
  background-color: #fff;
  border-radius: 15px;
  min-height: calc(100vh - 190px);
}
.app-list .list_title {
  height: 28px;
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-pack: justify;
  -ms-flex-pack: justify;
  justify-content: space-between;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
  font-size: 14px;
  margin-bottom: 27px;
}
.app-list .see_more_btn {
  color: #2f54ea;
  border: 1px solid #2f54ea;
}
.app-list .app_main {
  display: grid;
  grid-template-columns: repeat(4,minmax(335px,1fr));
  grid-gap: 20px 30px;
  margin-bottom: 18px;
}
.app-list .app_item {
  background-color: #f3f6f9;
  border-radius: 15px;
  padding: 22px 30px;
  min-height: 150px;
  -webkit-transition: all .2s;
  transition: all .2s;
  cursor: pointer;
}
.app-list .app_item:hover {
  background-color: #fff;
  -webkit-box-shadow: 0 4px 20px 2px rgba(6,75,179,.08);
  box-shadow: 0 4px 20px 2px rgba(6,75,179,.08);
}
.app-list .app_item .app_item_wrapper {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
}
.app-list .app_item .app_item_text {
  margin-top: 11px;
  font-size: 12px;
  color: #999;
  height: 40px;
  line-height: 20px;
  overflow-y: auto;
}
.app-list .app_item .app_item_left,.app-list .app_item .app_item_right {
  height: 66px;
  width: 66px;
  font-size: 12px;
  color: #2f54ea;
  font-weight: 700;
}
.app-list .app_item .app_item_left {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
  -webkit-box-pack: center;
  -ms-flex-pack: center;
  justify-content: center;
  padding: 6px;
  overflow: hidden;
}
.app-list .app_item .app_item_right {
  min-width: -webkit-max-content;
  min-width: -moz-max-content;
  min-width: max-content;
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-orient: vertical;
  -webkit-box-direction: normal;
  -ms-flex-direction: column;
  flex-direction: column;
  -webkit-box-pack: end;
  -ms-flex-pack: end;
  justify-content: flex-end;
  padding-bottom: 10px;
  -webkit-box-align: end;
  -ms-flex-align: end;
  align-items: flex-end;
}
.app-list .app_item .app_item_left {
  -webkit-box-shadow: 0 4px 9px 1px #cdd7e3;
  box-shadow: 0 4px 9px 1px #cdd7e3;
  border-radius: 15px;
  margin-right: 20px;
  min-width: 66px;
  background: #fff;
}
.app-list .app_item .app_item_center {
  -webkit-box-flex: 1;
  -ms-flex: 1;
  flex: 1;
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-orient: vertical;
  -webkit-box-direction: normal;
  -ms-flex-direction: column;
  flex-direction: column;
  -ms-flex-pack: distribute;
  justify-content: space-around;
  min-width: 106px;
  height: 66px;
}
.app-list .app_item .app_item_center .app_item_name {
  -webkit-transition: all .3s;
  transition: all .3s;
  cursor: pointer;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.app-list .app_item .app_item_center::v-deep .el-rate__icon {
  margin-right: 0;
}
@media screen and (max-width:1640px) {
  .app_main {
    grid-template-columns: repeat(3,minmax(335px,1fr)) !important;
  }
}
@media screen and (max-width:1272px) {
  .app_main {
    grid-template-columns: repeat(2,minmax(335px,1fr)) !important;
  }
}
@media screen and (max-width:905px) {
  .app-list {
    margin: 0 !important;
    padding: 20px 15px !important;
  }
  .app_item {
    padding: 20px 20px !important;
  }
}
@media screen and (max-width:755px) {
  .app_main {
    grid-template-columns: repeat(1,minmax(335px,1fr)) !important;
  }
}
</style>
