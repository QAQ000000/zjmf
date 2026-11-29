<template>
<div class="box">
  <el-row :gutter="20">
    <el-col :xs="24" :lg="8">
      <div class="app-author-box">
        <div class="flex mb-20">
          <span class="author-box-title">应用作者</span>
          <span class="author-box-rz ml-10 flexc">个人认证</span>
        </div>
        <el-form label-width="70px">
          <el-form-item label="作者昵称">
            <span>{{ pageData.developer.name }}</span>
          </el-form-item>
          <el-form-item label="联系方式">
            <span>{{ pageData.developer.phonenumber }}</span>
          </el-form-item>
          <el-form-item label="个人简介">
            <span style="display: inline-block; max-height: 100px; overflow-y: auto">{{ pageData.developer.desc }}</span>
          </el-form-item>
        </el-form>
      </div>
      <div class="app-info-box">
        <div class="info-box-title mt-30 ml-20 mb-20">应用信息</div>
        <div class="info-box-content clearfix">
          <div class="box-content-item fl mr-15 mb-20">
            <label>总应用</label>
            <span class="app-total">{{ pageData.app_info.active }}</span>
          </div>
          <div class="box-content-item fl mr-15 mb-20">
            <label>已上架</label>
            <span class="app-up">{{ pageData.app_info.unretired }}</span>
          </div>
          <div class="box-content-item fl mr-15 mb-20">
            <label>未上架</label>
            <span class="app-down">{{ pageData.app_info.retired }}</span>
          </div>
          <div class="box-content-item fl mr-15 mb-20">
            <label>审核中</label>
            <span class="app-pending">{{ pageData.app_info.pending }}</span>
          </div>
          <div class="box-content-item fl mr-15 mb-20">
            <label>已驳回</label>
            <span class="app-canceled">{{ pageData.app_info.cancelled }}</span>
          </div>
        </div>
        <a id="customerLogin" :href="summary.home_url" target="_blank" @click="function (e) {   return (e.preventDefault(), getJwt(e)); }" @mousedown="rightHandleClick">
          <div class="info-box-btnbox">
            <el-button class="info-box-btn" size="mini" type="primary">以该客户登录</el-button>
          </div>
        </a>
      </div>
    </el-col>
    <el-col :xs="24" :lg="16">
      <div class="app-finance-box">
        <div class="finance-box-title clearfix">
          <el-col :span="12">收益信息</el-col>
          <el-col class="tac" :span="12"></el-col>
        </div>
        <div class="finance-box-content clearfix">
          <div class="box-content-item" :class='{   "content-item-active": pageInit }' @mouseover="pageInit = false">
            <label>总收入</label>
            <span class="price">{{ pageData.currency.prefix }}{{ pageData.total_income ? pageData.total_income.toFixed(2) : "0.00" }}</span>
            <span>{{ pageData.total_order }}/笔</span>
          </div>
          <div class="box-content-item" @mouseover="pageInit = false">
            <label>今日收入</label>
            <span class="price">{{ pageData.currency.prefix }}{{ pageData.this_day_income ? pageData.this_day_income.toFixed(2) : "0.00" }}</span>
            <span>{{ pageData.this_day_order }}/笔</span>
          </div>
          <div class="box-content-item" @mouseover="pageInit = false">
            <label>本月收入</label>
            <span class="price">{{ pageData.currency.prefix }}{{ pageData.this_month_income ? pageData.this_month_income.toFixed(2) : "0.00" }}</span>
            <span>{{ pageData.this_month_order }}/笔</span>
          </div>
          <div class="box-content-item" @mouseover="pageInit = false">
            <label>已提金额</label>
            <span class="price">{{ pageData.currency.prefix }}{{ pageData.withdraw.withdrawed ? pageData.withdraw.withdrawed.toFixed(2) : "0.00" }}</span>
            <span>{{ pageData.withdraw.withdrawed_count }}/笔</span>
          </div>
          <div class="box-content-item" @mouseover="pageInit = false">
            <label>可提收益</label>
            <span class="price">{{ pageData.currency.prefix }}{{ pageData.withdraw.withdrawing ? pageData.withdraw.withdrawing.toFixed(2) : "0.00" }}</span>
          </div>
          <div class="box-content-item" @mouseover="pageInit = false">
            <label>冻结金额</label>
            <span class="price">{{ pageData.currency.prefix }}{{ pageData.withdraw.frozen ? pageData.withdraw.frozen.toFixed(2) : "0.00" }}</span>
          </div>
        </div>
      </div>
      <div class="app-top5-box mt-20">
        <div class="top5-box-title">销量TOP5</div>
        <div class="top5-box-content">
          <div v-for="(e, r) in pageData.sale_info" :key="r" class="top5-box-item">
            <label class="text-ofe"><span v-if="r &lt; 3" class="top3">{{ r + 1 }}</span>&#32;{{ e.name }}&#32;</label>
            <span class="price mt-20 mb-10">{{ pageData.currency.prefix }}{{ e.total }}</span>
            <span>{{ e.count }}/笔</span>
          </div>
        </div>
      </div>
    </el-col>
  </el-row>
  <el-dialog title="创建充值账单" :visible="dialogVisible" width="30%" @update:visible="dialogVisible = $event">
    <div>您可以通过此方式允许客户存入资金到他们的账户中，或从客户的信用卡中收取一个具体数额的账目。</div>
    <div class="mt-20 tac"> 金额: <el-input-number size="small" :controls="false" :precision="2" v-model="rechargeAmount"></el-input-number></div>
    <span class="dialog-footer" slot="footer">
      <el-button size="small" @click="dialogVisible = false">取 消</el-button>
      <el-button size="small" type="primary" @click="creatBillHandleClick">确 定</el-button>
    </span>
  </el-dialog>
</div>
</template>

<script>
// Baseline module de9a in js/CustomerDeveloper~31ecd969.10e04f0c.js:8:1627
export default function (t, e, n) {
  "use strict";

  n.r(e);
  var r = __adminRender0,
    a = __adminStaticRenderFns0,
    i = (n("a9e3"), n("96cf"), n("1da1")),
    o = n("a78e"),
    c = n.n(o),
    s = n("8bd6"),
    u = n("f6b0"),
    l = {
      data: function () {
        return {
          pageInit: !0,
          id: this.$route.query.id,
          summary: {},
          pageData: {
            currency: {},
            developer: {},
            app_info: {},
            withdraw: {},
            sale_info: []
          },
          dialogVisible: !1,
          rechargeAmount: 0
        };
      },
      methods: {
        mouseIn: function () {
          this.pageInit = !1;
        },
        getDeveloperDetail: function () {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function e() {
            var n, r;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(s["l"])({
                    uid: t.id
                  });
                case 2:
                  if (n = e.sent, r = n.data, 200 === r.status) {
                    e.next = 6;
                    break;
                  }
                  return e.abrupt("return", !1);
                case 6:
                  t.pageData = r.data;
                case 7:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        getSummary: function () {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function e() {
            var n, r;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(u["t"])(t.id);
                case 2:
                  if (n = e.sent, r = n.data, 404 === r.status && (t.$message.error(r.msg), t.$router.push("/customer-list")), 200 === r.status) {
                    e.next = 7;
                    break;
                  }
                  return e.abrupt("return", !1);
                case 7:
                  t.summary = r.summary;
                case 8:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        getJwt: function (t) {
          var e = this;
          return Object(i["a"])(regeneratorRuntime.mark(function n() {
            var r, a, i, o;
            return regeneratorRuntime.wrap(function (n) {
              while (1) switch (n.prev = n.next) {
                case 0:
                  return n.next = 2, Object(u["w"])(e.id);
                case 2:
                  r = n.sent, a = r.data, 200 !== a.status ? e.$message.error(a.msg) : (i = 7200, o = new Date(1 * new Date() + 1e3 * i), c.a.set("OrfLcI2IqQItv0vS", a.jwt, {
                    expires: o,
                    path: "/",
                    domain: ".idcsmart.com"
                  }), localStorage.setItem("OrfLcI2IqQItv0vS", a.jwt), t && 0 === t.button && window.open(e.summary.home_url, "_blank"));
                case 5:
                case "end":
                  return n.stop();
              }
            }, n);
          }))();
        },
        rightHandleClick: function (t) {
          t && 2 === t.button && this.getJwt();
        },
        personDetail: function () {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function e() {
            var n, r;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(u["z"])(t.$route.query.id);
                case 2:
                  n = e.sent, r = n.data, 200 !== r.status || (t.certificationInfo = r.certifi_message);
                case 5:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        addBillHandleClick: function () {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function e() {
            var n, r;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(u["c"])({
                    uid: t.id
                  });
                case 2:
                  n = e.sent, r = n.data, 200 !== r.status ? t.$message.error(r.msg) : (t.$message.success(r.msg), setTimeout(function () {
                    t.$router.push({
                      path: "/bill-detail",
                      query: {
                        id: r.invoice_id,
                        uid: t.id
                      }
                    });
                  }, 500));
                case 5:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        creatBillHandleClick: function () {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function e() {
            var n, r;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(u["b"])({
                    uid: Number(t.id),
                    amount: t.rechargeAmount
                  });
                case 2:
                  n = e.sent, r = n.data, 200 !== r.status ? t.$message.error(r.msg) : (t.$message.success(r.msg), t.dialogVisible = !1, t.$router.push({
                    path: "/customer-view/bill",
                    query: {
                      id: t.id
                    }
                  }));
                case 5:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        }
      },
      created: function () {
        this.getDeveloperDetail(), this.getSummary();
      }
    },
    p = l,
    d = (n("3fa3"), n("2877")),
    f = Object(d["a"])(p, r, a, !1, null, "4c2ba7b0", null);
  e["default"] = f.exports;
}
</script>

<style scoped data-scope="data-v-4c2ba7b0">
.box {
  padding: 10px 20px;
  font-size: 12px;
  color: #333;
}
.box .app-author-box {
  padding: 20px 30px;
  border-bottom: 2px solid #f3f3f3;
}
.box .app-author-box .author-box-title {
  font-size: 16px;
}
.box .app-author-box .author-box-rz {
  color: #fff;
  background: #67c23a;
  padding: 2px 5px;
  border-radius: 4px;
}
.box .app-author-box::v-deep .el-form-item__label {
  -moz-text-align-last: justify;
  text-align-last: justify;
  line-height: 20px;
  color: #999;
}
.box .app-author-box::v-deep .el-form-item__content {
  line-height: 20px;
}
.box .app-info-box .info-box-title {
  font-size: 14px;
}
.box .app-info-box .info-box-content .box-content-item {
  width: 150px;
  height: 120px;
  background-color: #fff;
  -webkit-box-shadow: 0 4px 20px 2px rgba(6,75,179,.06);
  box-shadow: 0 4px 20px 2px rgba(6,75,179,.06);
  border-radius: 4px;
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
  -webkit-box-pack: center;
  -ms-flex-pack: center;
  justify-content: center;
}
.box .app-info-box .info-box-content .box-content-item span {
  font-size: 26px;
  font-weight: 600;
  margin-top: 10px;
}
.box .app-info-box .info-box-content .box-content-item .app-total {
  color: #316eea;
}
.box .app-info-box .info-box-content .box-content-item .app-up {
  color: #ffa800;
}
.box .app-info-box .info-box-content .box-content-item .app-down {
  color: #7dd43c;
}
.box .app-info-box .info-box-content .box-content-item .app-canceled,.box .app-info-box .info-box-content .box-content-item .app-pending {
  color: #ccc;
}
.box .app-info-box .info-box-btnbox {
  clear: both;
  padding-top: 20px;
}
.box .app-info-box .info-box-btnbox .info-box-btn {
  width: 341px;
  height: 44px;
  background-color: #316eea;
  border-radius: 4px;
}
.box .app-finance-box {
  font-size: 14px;
}
.box .app-finance-box .finance-box-title .custom-btn {
  width: 100px;
  height: 36px;
  background-color: #316eea;
  border-radius: 4px;
}
.box .app-finance-box .finance-box-title::v-deep .el-button--primary {
  border-color: #316eea;
}
.box .app-finance-box .finance-box-content {
  margin-top: 20px;
  display: grid;
  grid-template-columns: repeat(3,minmax(100px,1fr));
  grid-template-rows: repeat(2,140px);
  max-width: 1200px;
}
.box .app-finance-box .finance-box-content .box-content-item {
  float: left;
  background-color: #fff;
  padding-left: 40px;
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-orient: vertical;
  -webkit-box-direction: normal;
  -ms-flex-direction: column;
  flex-direction: column;
  -webkit-box-pack: center;
  -ms-flex-pack: center;
  justify-content: center;
  cursor: pointer;
}
.box .app-finance-box .finance-box-content .box-content-item label {
  color: #666;
}
.box .app-finance-box .finance-box-content .box-content-item .price {
  font-size: 26px;
  font-weight: 600;
  margin: 10px 0;
}
.box .app-finance-box .finance-box-content .box-content-item:hover {
  background-color: #316eea;
  border-radius: 4px;
  color: #fff;
}
.box .app-finance-box .finance-box-content .box-content-item:hover label {
  color: #fff;
}
.box .app-finance-box .finance-box-content .content-item-active {
  background-color: #316eea;
  border-radius: 4px;
  color: #fff;
}
.box .app-finance-box .finance-box-content .content-item-active label {
  color: #fff;
}
.box .app-finance-box .finance-box-content .box-content-item:first-child,.box .app-finance-box .finance-box-content .box-content-item:nth-child(2),.box .app-finance-box .finance-box-content .box-content-item:nth-child(3) {
  border-bottom: 1px solid #f3f3f3;
}
.box .app-finance-box .finance-box-content .box-content-item:nth-child(4),.box .app-finance-box .finance-box-content .box-content-item:nth-child(5),.box .app-finance-box .finance-box-content .box-content-item:nth-child(6) {
  border-top: 1px solid #f3f3f3;
}
.box .app-finance-box .finance-box-content .box-content-item:nth-child(2),.box .app-finance-box .finance-box-content .box-content-item:nth-child(5) {
  border-left: 2px solid #f3f3f3;
  border-right: 2px solid #f3f3f3;
}
.box .app-top5-box {
  height: 270px;
  background-color: #fff;
  -webkit-box-shadow: 0 4px 20px 2px rgba(6,75,179,.06);
  box-shadow: 0 4px 20px 2px rgba(6,75,179,.06);
  border-radius: 4px;
  position: relative;
  font-size: 14px;
}
.box .app-top5-box .top5-box-title {
  position: absolute;
  top: 40px;
  left: 40px;
}
.box .app-top5-box .top5-box-content {
  display: grid;
  grid-template-columns: repeat(5,minmax(100px,1fr));
  grid-template-rows: repeat(1,270px);
  max-width: 1200px;
}
.box .app-top5-box .top5-box-content .top5-box-item {
  position: relative;
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-orient: vertical;
  -webkit-box-direction: normal;
  -ms-flex-direction: column;
  flex-direction: column;
  -webkit-box-pack: center;
  -ms-flex-pack: center;
  justify-content: center;
  padding-left: 40px;
}
.box .app-top5-box .top5-box-content .top5-box-item label,.box .app-top5-box .top5-box-content .top5-box-item span:not(.price) {
  color: #999;
}
.box .app-top5-box .top5-box-content .top5-box-item .price {
  font-size: 24px;
  font-weight: 600;
}
.box .app-top5-box .top5-box-content .top5-box-item .top3 {
  background-color: #ec4547;
  border-radius: 4px;
  color: #fff !important;
  font-size: 12px;
  padding: 0 6px;
}
.box .app-top5-box .top5-box-content .top5-box-item:not(:last-child):after {
  content: "";
  width: 1px;
  height: 220px;
  background-color: #f3f3f3;
  position: absolute;
  right: 0;
  top: 25px;
}
@media screen and (max-width:1200px) {
  .finance-box-content {
    grid-template-columns: repeat(2,minmax(100px,1fr)) !important;
  }
  .box-content-item:first-child,.box-content-item:nth-child(2) {
    border-bottom: 1px solid #f3f3f3;
  }
  .box-content-item:nth-child(3),.box-content-item:nth-child(4) {
    border-top: 1px solid #f3f3f3;
    border-bottom: 1px solid #f3f3f3;
  }
  .box-content-item:nth-child(5),.box-content-item:nth-child(6) {
    border-top: 1px solid #f3f3f3;
  }
  .box-content-item:first-child,.box-content-item:nth-child(3),.box-content-item:nth-child(5) {
    border-right: 1px solid #f3f3f3;
  }
  .box-content-item:nth-child(2),.box-content-item:nth-child(4),.box-content-item:nth-child(6) {
    border-left: 1px solid #f3f3f3;
  }
  .box-content-item:nth-child(2) {
    border-right: none !important;
  }
  .box-content-item:nth-child(5) {
    border-left: none !important;
  }
}
</style>
