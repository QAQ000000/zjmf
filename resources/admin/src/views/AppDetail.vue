<template>
<div class="detail">
  <div class="detail_main">
    <div class="main_left">
      <div class="app_left_main">
        <div class="left_main_img">
          <img :src="pageData.product.icon[0]" alt="" width="100%">
        </div>
        <div class="left_main_author">
          <span class="left_main_author_name">{{ pageData.developer.name }}</span>
          <span class="bgGray">应用作者</span>
        </div>
        <div class="left_main_title">
          <span>{{ pageData.product.name || "-" }}</span>
        </div>
        <div class="left_main_simple">
          <span>{{ pageData.product.info || "-" }}</span>
        </div>
        <div class="left_main_date">
          <span class="color-999">发布日期： {{ $moment(1e3 * pageData.product.unretired_time).format("YYYY-MM-DD") }}&#32;</span>
        </div>
        <div class="left_main_type">
          <span>应用类型：</span>
          <span>{{ appType || "-" }}</span>
        </div>
        <div class="left_main_ways">
          <span>购买方式：</span>
          <span class="waysPurchase">{{ pageData.product.pay_type_zh || "-" }}</span>
        </div>
        <div class="left_main_bottom">
          <el-button v-if="0 === pageData.product.status" class="buyNowBtn" @click="goBuy">立即购买</el-button>
          <el-button v-if="3 === pageData.product.status" class="buyNowBtn" @click="upload">立即更新</el-button>
        </div>
      </div>
    </div>
    <div class="main_right">
      <el-tabs v-model="activeName">
        <el-tab-pane label="应用描述" name="first">
          <div class="html_box" v-html="$safeHtml(pageData.product.description)"></div>
        </el-tab-pane>
        <el-tab-pane label="使用说明" name="instruction">
          <pre class="html_box" v-html="$safeHtml(pageData.product.instruction)"></pre>
        </el-tab-pane>
        <el-tab-pane label="版本记录" name="fourth">
          <div class="html_box" v-html="$safeHtml(pageData.product.version_description)"></div>
        </el-tab-pane>
      </el-tabs>
    </div>
  </div>
  <template>
    <loginDia ref="loginDia" :visible="loginVis" title="使用智简魔方官网账号登录" @update:visible="loginVis = $event" @login-success="loginCallBack"></loginDia>
    <configDia ref="configDia" :visible="configVis" title="配置" @update:visible="configVis = $event" @config-success="configCallBack"></configDia>
    <orderDia ref="orderDia" :visible="orderVis" title="支付订单" @update:visible="orderVis = $event" @order-success="orderCallBack"></orderDia>
    <payDia ref="payDia" :visible="payVis" title="结算" @update:visible="payVis = $event" @pay-success="payCallBack"></payDia>
  </template>
</div>
</template>

<script>
// Baseline module 915b in js/appDetail~d2563bb7.877e1f32.js:1:90
export default function (a, t, i) {
  "use strict";

  i.r(t);
  var s = __adminRender0,
    e = __adminStaticRenderFns0,
    n = (i("96cf"), i("1da1")),
    r = i("42f7"),
    o = i("43b4"),
    c = i("1169"),
    l = i("9146"),
    p = i("a3ab"),
    u = {
      inject: ["reload"],
      components: {
        loginDia: r["a"],
        configDia: o["a"],
        orderDia: c["a"],
        payDia: l["a"]
      },
      data: function () {
        return {
          loginVis: !1,
          configVis: !1,
          orderVis: !1,
          payVis: !1,
          isLogin: !1,
          activeName: "first",
          appType: "",
          pageData: {
            product: {
              icon: []
            },
            developer: {
              name: ""
            }
          }
        };
      },
      created: function () {
        this.$route.params.isLogin && (this.isLogin = this.$route.params.isLogin), this.appDetail();
      },
      mounted: function () {},
      methods: {
        loginCallBack: function (a) {
          a && (this.isLogin = a, this.loginVis = !1, this.$refs.loginDia.formData.username = "", this.$refs.loginDia.formData.password = "");
        },
        configCallBack: function (a) {
          var t = this;
          a && (this.orderVis = !0, setTimeout(function () {
            t.configVis = !1, Object.assign(t.$refs.configDia, t.$refs.configDia.$options.data());
          }, 200));
        },
        orderCallBack: function (a, t) {
          var i = this;
          if (1 === t) return this.orderVis = !1, Object.assign(this.$refs.orderDia, this.$refs.orderDia.$options.data()), void this.$router.push({
            name: "appStore"
          });
          a && (this.payVis = !0, setTimeout(function () {
            i.orderVis = !1, Object.assign(i.$refs.orderDia, i.$refs.orderDia.$options.data());
          }, 100));
        },
        payCallBack: function (a) {
          a && (this.$refs.payDia.close(), this.payVis = !1, Object.assign(this.$refs.payDia, this.$refs.payDia.$options.data()), this.$router.push({
            name: "appStore"
          }));
        },
        goBuy: function () {
          if (this.isLogin) {
            var a = this.$route.query.id;
            this.$refs.configDia.id = a, this.configVis = !0;
          } else this.$message.error("请先登录再购买"), this.loginVis = !0;
        },
        upload: function () {
          var a = this;
          return Object(n["a"])(regeneratorRuntime.mark(function t() {
            var i, s, e;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  if (!a.isLogin) {
                    t.next = 13;
                    break;
                  }
                  return i = a.$route.query.id, t.next = 4, Object(p["l"])(i);
                case 4:
                  if (s = t.sent, e = s.data, 200 === e.status) {
                    t.next = 9;
                    break;
                  }
                  return a.$message.error(e.msg), t.abrupt("return");
                case 9:
                  a.$message.success(e.msg), a.appDetail(), t.next = 15;
                  break;
                case 13:
                  a.$message.error("请先登录再购买"), a.loginVis = !0;
                case 15:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        appDetail: function () {
          var a = this;
          return Object(n["a"])(regeneratorRuntime.mark(function t() {
            var i, s, e, n;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return i = a.$route.query.id, t.next = 3, Object(p["a"])(i);
                case 3:
                  if (s = t.sent, e = s.data, 200 === e.status) {
                    t.next = 8;
                    break;
                  }
                  return a.$message.error(e.msg), t.abrupt("return");
                case 8:
                  a.pageData = e.data, n = e.data.product.type, a.appType = e.data.product_type[n];
                case 11:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        }
      },
      computed: {},
      watch: {}
    },
    d = u,
    f = (i("b887"), i("2877")),
    g = Object(f["a"])(d, s, e, !1, null, "78db8c22", null);
  t["default"] = g.exports;
}
</script>

<style scoped data-scope="data-v-78db8c22">
::v-deep,:after,:before {
  font-size: 14px;
  -webkit-box-sizing: border-box;
  box-sizing: border-box;
  outline: none;
}
.html_box {
  line-height: 1.3;
  overflow: auto;
  height: 90%;
  white-space: pre-wrap;
}
.color-999 {
  color: #999;
}
.bgGray {
  color: #999;
  padding: 0 10px;
  background-color: #f3f3f3;
  margin-left: 14px;
}
.detail {
  height: calc(100vh - 100px);
  padding: 20px;
}
.detail .detail_main {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  min-height: 100%;
  max-height: 100%;
}
.detail .detail_main .main_left {
  background-color: #fff;
  -webkit-box-shadow: 0 2px 12px 0 rgba(0,0,0,.1);
  box-shadow: 0 2px 12px 0 rgba(0,0,0,.1);
  border-radius: 4px;
  width: 500px;
  margin-right: 20px;
}
.detail .detail_main .main_left .app_left_main {
  padding: 32px 48px;
  height: 100%;
  position: relative;
  overflow-y: auto;
}
.detail .detail_main .main_left .app_left_main .left_main_img {
  width: 100%;
  height: 220px;
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
  -webkit-box-pack: center;
  -ms-flex-pack: center;
  justify-content: center;
  overflow: hidden;
  -webkit-box-shadow: 0 4px 15px 1px rgba(40,112,220,.12);
  box-shadow: 0 4px 15px 1px rgba(40,112,220,.12);
}
.detail .detail_main .main_left .app_left_main .left_main_author {
  margin-top: 45px;
}
.detail .detail_main .main_left .app_left_main .left_main_author .left_main_author_name {
  font-size: 16px;
  font-weight: 700;
  color: #333;
}
.detail .detail_main .main_left .app_left_main .left_main_title {
  margin-top: 29px;
}
.detail .detail_main .main_left .app_left_main .left_main_title>span {
  font-size: 24px;
  color: #333;
  font-weight: 700;
}
.detail .detail_main .main_left .app_left_main .left_main_simple {
  margin-top: 20px;
  color: #333;
  font-size: 1px;
}
.detail .detail_main .main_left .app_left_main .left_main_date {
  margin-top: 21px;
}
.detail .detail_main .main_left .app_left_main .left_main_type {
  margin-top: 30px;
}
.detail .detail_main .main_left .app_left_main .left_main_ways {
  margin-top: 25px;
}
.detail .detail_main .main_left .app_left_main .left_main_ways .waysPurchase {
  padding: 5px 10px;
  border-radius: 3px;
  background-color: #2e54eb;
  color: #fff;
}
.detail .detail_main .main_left .app_left_main .left_main_bottom {
  position: absolute;
  bottom: 25px;
  right: 60px;
}
.detail .detail_main .main_left .app_left_main .buyNowBtn {
  width: 200px;
  height: 50px;
  background-color: #2f54ea;
  border: 1px solid #2f54ea;
  color: #fff;
}
.detail .detail_main .main_right {
  padding: 30px;
  background-color: #fff;
  -webkit-box-shadow: 0 2px 12px 0 rgba(0,0,0,.1);
  box-shadow: 0 2px 12px 0 rgba(0,0,0,.1);
  border-radius: 4px;
  min-height: 100%;
  width: calc(100% - 500px);
}
.detail .detail_main .main_right::v-deep .el-tab-pane,.detail .detail_main .main_right::v-deep .el-tabs,.detail .detail_main .main_right::v-deep .el-tabs__content {
  height: 100%;
}
@media screen and (max-width:600px) {
  .detail {
    height: auto;
    padding: 0;
  }
  .detail_main {
    display: block !important;
  }
  .main_left {
    width: 100% !important;
  }
  .left_main_bottom {
    position: static !important;
    margin-top: 20px;
  }
  .buyNowBtn {
    width: 100% !important;
  }
  .html_box {
    max-height: 700px;
  }
}
</style>
