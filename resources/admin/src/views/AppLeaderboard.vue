<template>
<div class="leaderboard">
  <div class="leaderboard_title">
    <template v-if="isPhone">
      <div v-for="(e, a) in titleOptions" :key="a" class="phone_title_name">
        <span :class="{   activeText: activeText === e.value }" @click="activeText = e.value">{{ e.label }}</span>
      </div>
    </template>
    <template v-else>
      <div class="leaderboard_title_left">
        <span class="title_name">总榜</span>
        <span class="title_time">最后更新：{{ $moment().format("YYYY-MM-DD") }} 10:00</span>
      </div>
      <div class="leaderboard_title_center">
        <span class="title_name">付费榜</span>
        <span class="title_time">最后更新：{{ $moment().format("YYYY-MM-DD") }} 10:00</span>
      </div>
      <div class="leaderboard_title_right">
        <span class="title_name">免费榜</span>
        <span class="title_time">最后更新：{{ $moment().format("YYYY-MM-DD") }} 10:00</span>
      </div>
    </template>
  </div>
  <div class="list_wrapper">
    <div v-if="1 === activeText || 4 === activeText" class="all_list">
      <div v-for="(item, i) in pageData.total" :key="i" class="app_item_box">
        <div class="item_box_left">
          <template v-if="isMiniPhone">
            <span v-if="0 === i" class="rankingNumber" style="color: #f86465">1</span>
            <span v-else-if="1 === i" class="rankingNumber" style="color: #f86465">2</span>
            <span v-else-if="2 === i" class="rankingNumber" style="color: #f86465">3</span>
            <span v-else class="rankingNumber">{{ parseInt(i) + 1 }}</span>
          </template>
          <template v-else>
            <img v-if="0 === i" src="img/leaderboard01.7a92f014.png" alt="">
            <img v-else-if="1 === i" src="img/leaderboard02.856c8791.png" alt="">
            <img v-else-if="2 === i" src="img/leaderboard03.79399306.png" alt="">
            <span v-else class="rankingNumber">{{ parseInt(i) + 1 }}</span>
          </template>
        </div>
        <div class="app_item " @click="goInner(item.id)">
          <div class="app_item_wrapper">
            <div class="app_item_left">
              <el-image class="cursor-pointer" :style='{   width: "54px",   height: "54px" }' :src="item.icon[0]" fit="contain">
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
      </div>
    </div>
    <div v-if="2 === activeText || 4 === activeText" class="paid_list">
      <Loading v-if="pageLoading"></Loading>
      <div v-for="(item, i) in pageData.charge" :key="i" class="app_item_box">
        <div class="item_box_left">
          <template v-if="isMiniPhone">
            <span v-if="0 === i" class="rankingNumber" style="color: #f86465">1</span>
            <span v-else-if="1 === i" class="rankingNumber" style="color: #f86465">2</span>
            <span v-else-if="2 === i" class="rankingNumber" style="color: #f86465">3</span>
            <span v-else class="rankingNumber">{{ parseInt(i) + 1 }}</span>
          </template>
          <template v-else>
            <img v-if="0 === i" src="img/leaderboard01.7a92f014.png" alt="">
            <img v-else-if="1 === i" src="img/leaderboard02.856c8791.png" alt="">
            <img v-else-if="2 === i" src="img/leaderboard03.79399306.png" alt="">
            <span v-else class="rankingNumber">{{ parseInt(i) + 1 }}</span>
          </template>
        </div>
        <div class="app_item " @click="goInner(item.id)">
          <div class="app_item_wrapper">
            <div class="app_item_left">
              <el-image class="cursor-pointer" :style='{   width: "54px",   height: "54px" }' :src="item.icon[0]" fit="contain">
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
      </div>
    </div>
    <div v-if="3 === activeText || 4 === activeText" class="free_list">
      <div v-for="(item, i) in pageData.free" :key="i" class="app_item_box">
        <div class="item_box_left">
          <template v-if="isMiniPhone">
            <span v-if="0 === i" class="rankingNumber" style="color: #f86465">1</span>
            <span v-else-if="1 === i" class="rankingNumber" style="color: #f86465">2</span>
            <span v-else-if="2 === i" class="rankingNumber" style="color: #f86465">3</span>
            <span v-else class="rankingNumber">{{ parseInt(i) + 1 }}</span>
          </template>
          <template v-else>
            <img v-if="0 === i" src="img/leaderboard01.7a92f014.png" alt="">
            <img v-else-if="1 === i" src="img/leaderboard02.856c8791.png" alt="">
            <img v-else-if="2 === i" src="img/leaderboard03.79399306.png" alt="">
            <span v-else class="rankingNumber">{{ parseInt(i) + 1 }}</span>
          </template>
        </div>
        <div class="app_item " @click="goInner(item.id)">
          <div class="app_item_wrapper">
            <div class="app_item_left">
              <el-image class="cursor-pointer" :style='{   width: "54px",   height: "54px" }' :src="item.icon[0]" fit="contain">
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
      </div>
    </div>
  </div>
</div>
</template>

<script>
// Baseline module 4f7c in js/appLeaderboard~31ecd969.c205ee95.js:1:1115
export default function (t, e, a) {
  "use strict";

  a.r(e);
  var s = __adminRender0,
    i = __adminStaticRenderFns0,
    r = (a("ac1f"), a("841c"), a("96cf"), a("1da1")),
    n = a("7ac2"),
    c = a("0b91"),
    l = a("2ef0"),
    o = {
      components: {
        Loading: n["a"]
      },
      data: function () {
        return {
          pageLoading: !1,
          pageData: {},
          isPhone: !1,
          isMiniPhone: !1,
          activeText: 1,
          titleOptions: [{
            label: "总榜",
            value: 1
          }, {
            label: "付费榜",
            value: 2
          }, {
            label: "免费榜",
            value: 3
          }],
          clientWidth: document.body.clientWidth,
          search: {
            page: 1,
            limit: 50
          }
        };
      },
      created: function () {
        this.getList();
      },
      mounted: function () {
        var t = this;
        window.addEventListener("resize", this.resize), this.$once("hook:beforeDestroy", function () {
          window.removeEventListener("resize", t.resize);
        });
      },
      methods: {
        resize: l.throttle(function () {
          this.clientWidth = document.body.clientWidth;
        }, 200),
        getList: function () {
          var t = this;
          return Object(r["a"])(regeneratorRuntime.mark(function e() {
            var a, s;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return t.pageLoading = !0, e.next = 3, Object(c["g"])(t.search);
                case 3:
                  if (a = e.sent, s = a.data, 200 === s.status) {
                    e.next = 8;
                    break;
                  }
                  return t.$message.error(s.msg), e.abrupt("return");
                case 8:
                  t.pageLoading = !1, t.pageData = s.data;
                case 10:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        goInner: function (t) {
          this.$router.push({
            name: "appInner",
            query: {
              id: t
            }
          });
        }
      },
      computed: {},
      watch: {
        clientWidth: {
          handler: function (t) {
            this.isPhone = t < 1330, this.isMiniPhone = t < 600, this.activeText = t >= 1330 ? 4 : 1;
          },
          immediate: !0
        }
      }
    },
    p = o,
    d = (a("4de40"), a("2877")),
    _ = Object(d["a"])(p, s, i, !1, null, "39a521dc", null);
  e["default"] = _.exports;
}
</script>

<style scoped data-scope="data-v-39a521dc">
::v-deep,:after,:before {
  -webkit-box-sizing: border-box;
  box-sizing: border-box;
}
.leaderboard {
  position: relative;
  margin: 31px 60px;
  background-color: #fff;
  border-radius: 15px;
}
.leaderboard_title {
  width: 100%;
  height: 60px;
  border-radius: 15px 15px 0 0;
  background: url(../img/leaderBoardtitle.f5eb2f6f.png) top no-repeat #fff;
  background-size: cover;
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
}
.leaderboard_title .leaderboard_title_center,.leaderboard_title .leaderboard_title_left,.leaderboard_title .leaderboard_title_right {
  position: relative;
  -webkit-box-flex: 1;
  -ms-flex: 1;
  flex: 1;
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
  -ms-flex-pack: distribute;
  justify-content: space-around;
  color: #fff;
}
.leaderboard_title .leaderboard_title_center .title_name,.leaderboard_title .leaderboard_title_left .title_name,.leaderboard_title .leaderboard_title_right .title_name {
  font-size: 18px;
  font-weight: 700;
  margin-right: 77px;
}
.leaderboard_title .leaderboard_title_center .title_time,.leaderboard_title .leaderboard_title_left .title_time,.leaderboard_title .leaderboard_title_right .title_time {
  font-size: 12px;
  color: hsla(0,0%,100%,.5);
}
.leaderboard_title .leaderboard_title_center:after,.leaderboard_title .leaderboard_title_left:after,.leaderboard_title .phone_title_name:after {
  width: 10px;
  height: 10px;
  background-color: hsla(0,0%,100%,.5);
  content: "";
  display: block;
  position: absolute;
  right: 0;
  top: 50%;
  height: 20px;
  -webkit-transform: translateY(-50%);
  transform: translateY(-50%);
  width: 1px;
}
.leaderboard_title .phone_title_name {
  position: relative;
  -webkit-box-flex: 1;
  -ms-flex: 1;
  flex: 1;
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
  -webkit-box-pack: center;
  -ms-flex-pack: center;
  justify-content: center;
  font-size: 18px;
  font-weight: 700;
  color: hsla(0,0%,100%,.5);
}
.leaderboard_title .phone_title_name span {
  cursor: pointer;
}
.activeText {
  color: #fff;
}
.list_wrapper {
  padding-top: 30px;
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  padding-right: 2%;
  min-height: calc(100vh - 250px);
}
.list_wrapper .all_list,.list_wrapper .free_list,.list_wrapper .paid_list {
  -webkit-box-flex: 1;
  -ms-flex: 1;
  flex: 1;
}
.list_wrapper .app_item_box {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
}
.list_wrapper .app_item_box .item_box_left {
  -webkit-box-flex: 1;
  -ms-flex: 1;
  flex: 1;
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
  -webkit-box-pack: center;
  -ms-flex-pack: center;
  justify-content: center;
  max-width: 25%;
}
.list_wrapper .app_item_box .item_box_left .rankingNumber {
  -webkit-user-select: none;
  -moz-user-select: none;
  -ms-user-select: none;
  user-select: none;
  font-size: 30px;
  color: #dcdcdc;
  font-weight: 700;
}
.list_wrapper .app_item {
  max-width: 400px;
  background-color: #f3f6f9;
  border-radius: 15px;
  padding: 22px 30px;
  min-height: 150px;
  -webkit-transition: all .2s;
  transition: all .2s;
  margin-bottom: 21px;
  cursor: pointer;
  -webkit-box-flex: 1;
  -ms-flex: 1;
  flex: 1;
}
.list_wrapper .app_item:hover {
  background-color: #fff;
  -webkit-box-shadow: 0 4px 20px 2px rgba(6,75,179,.08);
  box-shadow: 0 4px 20px 2px rgba(6,75,179,.08);
}
.list_wrapper .app_item .app_item_wrapper {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
}
.list_wrapper .app_item .app_item_text {
  margin-top: 11px;
  font-size: 12px;
  color: #999;
  height: 40px;
  line-height: 20px;
  overflow-y: auto;
}
.list_wrapper .app_item .app_item_left,.list_wrapper .app_item .app_item_right {
  overflow: hidden;
  height: 66px;
  width: 66px;
  font-size: 12px;
  color: #2f54ea;
  font-weight: 700;
}
.list_wrapper .app_item .app_item_right {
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
.list_wrapper .app_item .app_item_left {
  -webkit-box-shadow: 0 4px 9px 1px #cdd7e3;
  box-shadow: 0 4px 9px 1px #cdd7e3;
  border-radius: 15px;
  margin-right: 20px;
  min-width: 66px;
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
}
.list_wrapper .app_item .app_item_center {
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
.list_wrapper .app_item .app_item_center .app_item_name {
  -webkit-transition: all .3s;
  transition: all .3s;
  cursor: pointer;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.list_wrapper .app_item .app_item_center::v-deep .el-rate__icon {
  margin-right: 0;
}
@media screen and (max-width:1620px) {
  .app_item {
    padding: 10px 20px !important;
    max-width: 350px !important;
    min-width: 350px !important;
  }
}
@media screen and (max-width:1466px) {
  .app_item {
    max-width: 335px !important;
    min-width: 335px !important;
  }
  .list_wrapper {
    padding-right: 1%;
  }
}
@media screen and (max-width:1330px) {
  .item_box_left {
    max-width: 15% !important;
  }
}
@media screen and (min-width:600px) and (max-width:1330px) {
  .app_item {
    max-width: 90% !important;
    min-width: 341px !important;
    width: 90% !important;
  }
}
@media screen and (max-width:600px) {
  .leaderboard {
    margin: 0;
  }
}
@media screen and (max-width:400px) {
  .item_box_left {
    width: 32px !important;
  }
}
</style>
