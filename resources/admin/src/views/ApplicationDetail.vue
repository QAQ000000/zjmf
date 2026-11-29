<template>
<div class="box">
  <el-tabs @tab-click="tabChange" v-model="activeName">
    <el-tab-pane :label="$lang.应用" name="app">
      <el-row class="app-box">
        <el-col :span="24">
          <el-row class="app-box-row1">
            <el-col class="app-box-unretired" :xs="24" :lg="8">
              <div class="box-unretired-top">
                <div>
                  <span v-if="0 === appInfo.product.retired &amp;&amp; 1 === appInfo.product.app_status" class="mr-10" style="color: #333; font-size: 16px">{{ $lang.launch_info }}</span>
                  <span v-if="1 === appInfo.product.retired &amp;&amp; 1 === appInfo.product.app_status" class="mr-10" style="color: #333; font-size: 16px">{{ $lang.offline_info }}</span>
                  <span v-if="2 === appInfo.product.app_status || 0 === appInfo.product.app_status" class="mr-10" style="color: #333; font-size: 16px">{{ $lang.audit_info }}</span>
                  <span v-if="0 === appInfo.product.retired &amp;&amp; 1 === appInfo.product.app_status" class="retired-type0">{{ $lang.the_shelves }}</span>
                  <span v-else-if="1 === appInfo.product.retired &amp;&amp; 1 === appInfo.product.app_status" class="retired-type1">{{ $lang.off_the_shelf }}</span>
                  <span v-else-if="2 === appInfo.product.app_status" class="app_status-type2">{{ $lang.rejected }}</span>
                  <span v-else-if="0 === appInfo.product.app_status" class="app_status-type0">{{ $lang.auditing }}</span>
                </div>
                <div v-if="1 === appInfo.product.app_status" class="mt-10">{{ appInfo.product.unretired_time ? $moment(1e3 * appInfo.product.unretired_time).format("YYYY-MM-DD HH:mm") : "-" }}</div>
                <div v-if="2 === appInfo.product.app_status || 0 === appInfo.product.app_status" class="mt-10">{{ appInfo.product.update_time ? $moment(1e3 * appInfo.product.update_time).format("YYYY-MM-DD HH:mm") : appInfo.product.create_time ? $moment(1e3 * appInfo.product.create_time).format("YYYY-MM-DD HH:mm") : "-" }}</div>
              </div>
              <div class="box-unretired-sellinfo">
                <div class="tac">
                  <p style="color: #316eea; font-weight: 600; font-size: 18px; margin: 13px 0 20px">{{ appInfo.product.currency.prefix }}{{ appInfo.product.sell_info.total }}</p>
                  <p>{{ $lang.shouru_yuan }}</p>
                </div>
                <div class="unretired-sellinfo-divider"></div>
                <div class="tac">
                  <p style="color: #316eea; font-weight: 600; font-size: 18px; margin: 13px 0 20px">{{ appInfo.product.sell_info.count }}</p>
                  <p>{{ $lang.xiaoshou_bi }}</p>
                </div>
              </div>
              <div v-if="screenWidth &gt; 768" class="box-unretired-divider"></div>
            </el-col>
            <el-col class="app-box-author" :xs="24" :lg="16">
              <div class="box-author-title">
                <label>应用作者</label>
                <span>{{ appInfo.developer.certifi_status }}</span>
              </div>
              <el-form label-width="70px">
                <el-form-item label="昵称">
                  <span>{{ appInfo.developer.name }}</span>
                </el-form-item>
                <el-form-item label="手机">
                  <span>{{ appInfo.developer.phonenumber }}</span>
                </el-form-item>
                <el-form-item label="简介">
                  <span style="display: inline-block; max-height: 80px; overflow-y: auto">{{ appInfo.developer.desc }}</span>
                </el-form-item>
              </el-form>
            </el-col>
          </el-row>
          <el-row class="app-box-row2">
            <el-col :xs="24" :lg="8">
              <div class="box-row2-img">
                <img class="h-100 w-100" :src='"/upload/common/application/" + appInfo.product.icon[0]' alt="">
              </div>
              <div class="box-row2-appname">
                <span class="fl mt-20 mb-10">{{ appInfo.product.name }}</span>
                <span class="fr mt-20 mb-10">
                  <i class="el-icon-delete cursor-pointer" style="color: #316eea; font-size: 16px" @click="deleteHandleClick"></i>
                </span>
              </div>
              <div class="box-row2-desc">{{ appInfo.product.info }}</div>
            </el-col>
            <el-col class="box-row2-middle" :xs="24" :lg="8">
              <el-form label-width="70px">
                <el-form-item label="应用名称">
                  <span>{{ appInfo.product.name }}</span>
                </el-form-item>
                <el-form-item label="应用类型">
                  <span>{{ appInfo.product.type }}</span>
                </el-form-item>
                <el-form-item label="出售方式">
                  <span style="color: #2f54ea">{{ appInfo.product.pay_type_zh }}</span>
                </el-form-item>
                <el-form-item label="出售价格">
                  <div v-if='"recurring" === appInfo.product.pay_type'>
                    <span v-if="appInfo.product.pricing.monthly"><span style="color: #316eea">{{ appInfo.product.currency.prefix }}{{ appInfo.product.pricing.monthly }}</span>&#32;{{ appInfo.product.currency.suffix }}/月 </span>
                    <span v-if="appInfo.product.pricing.annually"><span style="color: #316eea">{{ appInfo.product.currency.prefix }}{{ appInfo.product.pricing.annually }}</span>&#32;{{ appInfo.product.currency.suffix }}/年 </span>
                  </div>
                  <div v-if='"onetime" === appInfo.product.pay_type'>
                    <span><span style="color: #316eea">{{ appInfo.product.currency.prefix }}{{ appInfo.product.pricing.onetime }}</span>&#32;{{ appInfo.product.currency.suffix }}&#32;</span>
                  </div>
                </el-form-item>
                <el-form-item label="使用说明">
                  <span class="row2-middle-htmlstr" v-html="$safeHtml(appInfo.product.instruction)"></span>
                </el-form-item>
                <el-form-item label="版本说明">
                  <span class="row2-middle-htmlstr" v-html="$safeHtml(appInfo.product.version_description)"></span>
                </el-form-item>
                <el-form-item label="应用描述">
                  <span class="row2-middle-htmlstr" v-html="$safeHtml(appInfo.product.description)"></span>
                </el-form-item>
              </el-form>
            </el-col>
            <el-col class="box-row2-right" :xs="24" :lg="8">
              <div>
                <span style="color: #999999">应用图标</span>
                <i class="el-icon-download cursor-pointer ml-10" style="color: #2f54ea" @click="downloadImg"></i>
              </div>
              <div class="app-icon">
                <a v-for="(t, e) in appInfo.product.icon" :key="e" :href='"/upload/common/application/" + t' target="_blank">
                  <img class="h-100 mr-10 cursor-pointer" style="width: 60px" :src='"/upload/common/application/" + t' alt="">
                </a>
              </div>
              <div class="mt-40 mb-20">
                <span style="color: #999999">应用文件</span>
                <i class="el-icon-download cursor-pointer ml-10" style="color: #2f54ea" @click="downloadFile"></i>
              </div>
              <div v-for="(e, n) in appInfo.product.app_file" :key="n" class="app-file">
                <img src="img/yasuobao.aa3a9aaf.svg" alt="" width="50" height="50">
                <div class="appfile-name text-ofe mt-10">{{ e.split("/")[e.split("/").length - 1].split("^")[1] }}</div>
              </div>
            </el-col>
          </el-row>
          <el-row class="app-box-row3">
            <el-col :span="24">
              <el-button v-if="0 === appInfo.product.retired &amp;&amp; 1 === appInfo.product.app_status" class="opt-btn-danger" size="small" type="danger" plain="" @click="toggleRetired">下架</el-button>
              <el-button v-if="1 === appInfo.product.retired &amp;&amp; 1 === appInfo.product.app_status" class="opt-btn-primary" size="small" type="primary" @click="toggleRetired">上架</el-button>
              <el-button v-if="appInfo.product.app_status &amp;&amp; 1 !== appInfo.product.app_status &amp;&amp; 2 !== appInfo.product.app_status || 0 === appInfo.product.app_status" class="opt-btn-primary" size="small" type="primary" @click="checkDeveloperApp(1)">通过</el-button>
              <el-button v-if="0 === appInfo.product.app_status" class="opt-btn-primary" size="small" type="primary" @click="checkDeveloperApp(2)">驳回</el-button>
              <el-button v-if="appInfo.product.app_status || 0 === appInfo.product.app_status" size="small" @click="goBack">返回</el-button>
            </el-col>
          </el-row>
        </el-col>
      </el-row>
    </el-tab-pane>
    <el-tab-pane label="交易" name="transaction">
      <el-table class="mt-10" :data="transactionTableData" border="" @sort-change="transactionSortChange">
        <el-table-column prop="trans_id" label="交易流水号" sortable=""></el-table-column>
        <el-table-column prop="username" label="购买人" sortable=""></el-table-column>
        <el-table-column prop="pay_time" label="支付时间" sortable="">
          <template slot-scope="{ row: a }">
            <span>{{ a.pay_time ? $moment(1e3 * a.pay_time).format("YYYY-MM-DD HH:mm") : "-" }}</span>
          </template>
        </el-table-column>
        <el-table-column prop="gateway" label="支付方式" sortable=""></el-table-column>
        <el-table-column prop="amount_in" label="支付金额" sortable=""></el-table-column>
      </el-table>
      <el-pagination class="mt-10" :current-page="transactionSearch.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="transactionSearch.limit" layout="total, sizes, prev, pager, next, jumper" :total="transactionTotal" @size-change="transactionSizeChange" @current-change="getTransactionData" @update:currentPage='$set(transactionSearch, "page", $event)' @update:current-page='$set(transactionSearch, "page", $event)' @update:pageSize='$set(transactionSearch, "limit", $event)' @update:page-size='$set(transactionSearch, "limit", $event)'></el-pagination>
    </el-tab-pane>
    <el-tab-pane label="日志" name="log">
      <el-table class="mt-10" :data="logTableData" border="" @sort-change="logSortChange">
        <el-table-column prop="id" label="ID" sortable=""></el-table-column>
        <el-table-column prop="hostname" label="时间" sortable="">
          <template slot-scope="{ row: a }">
            <span>{{ a.create_time ? $moment(1e3 * a.create_time).format("YYYY-MM-DD HH:mm") : "-" }}</span>
          </template>
        </el-table-column>
        <el-table-column prop="desc" label="描述" sortable=""></el-table-column>
        <el-table-column prop="reason" label="原因" sortable=""></el-table-column>
      </el-table>
      <el-pagination class="mt-10" :current-page="logSearch.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="logSearch.limit" layout="total, sizes, prev, pager, next, jumper" :total="logTotal" @size-change="logSizeChange" @current-change="getLogData" @update:currentPage='$set(logSearch, "page", $event)' @update:current-page='$set(logSearch, "page", $event)' @update:pageSize='$set(logSearch, "limit", $event)' @update:page-size='$set(logSearch, "limit", $event)'></el-pagination>
    </el-tab-pane>
  </el-tabs>
</div>
</template>

<script>
// Baseline module 9b2f in js/applicationDetail~f71cff67.45eabaa7.js:1:2737
export default function (t, e, a) {
  "use strict";

  a.r(e);
  var r = __adminRender0,
    n = __adminStaticRenderFns0,
    o = (a("4160"), a("b0c0"), a("a9e3"), a("ac1f"), a("1276"), a("159b"), a("96cf"), a("1da1")),
    s = a("8bd6"),
    p = {
      metaInfo: {
        title: window.zjmf_cw_lang.app_details
      },
      data: function () {
        return {
          screenWidth: document.body.clientWidth,
          id: this.$route.query.id,
          appstatus: this.$route.query.appstatus,
          activeName: "app",
          appInfo: {
            developer: {},
            product: {
              currency: {
                code: "CNY",
                default: 1,
                format: "3",
                id: 1,
                prefix: "¥",
                rate: "1.00000",
                suffix: "元"
              },
              pricing: {
                onetime: "0.00",
                annually: "0.00",
                monthly: "0.00"
              },
              sell_info: {
                count: 0,
                total: 0
              },
              icon: [],
              app_file: []
            }
          },
          transactionSearch: {
            id: this.$route.query.id,
            page: 1,
            limit: Number(localStorage.getItem("limit")) || 50,
            order: "id",
            sort: "desc"
          },
          transactionTableData: [],
          transactionTotal: 0,
          logSearch: {
            id: this.$route.query.id,
            page: 1,
            limit: Number(localStorage.getItem("limit")) || 50,
            order: "id",
            sort: "desc"
          },
          logTableData: [],
          logTotal: 0
        };
      },
      methods: {
        resize: function () {
          this.screenWidth = document.body.clientWidth;
        },
        tabChange: function (t) {
          "application" === t.name ? this.getAppInfoById() : "transaction" === t.name ? this.getTransactionData() : "log" === t.name && this.getLogData();
        },
        getAppInfoById: function () {
          var t = this;
          return Object(o["a"])(regeneratorRuntime.mark(function e() {
            var a, r;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(s["k"])({
                    id: t.id
                  });
                case 2:
                  a = e.sent, r = a.data, 200 !== r.status ? t.$message.error(r.msg) : t.appInfo = r.data;
                case 5:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        downloadImg: function () {
          (this.appInfo.product.icon || []).forEach(function (t) {
            var e = "/upload/common/application/" + t,
              a = document.createElement("a"),
              r = new MouseEvent("click");
            a.download = t.split("^")[1], a.href = e, a.target = "_blank", a.dispatchEvent(r);
          });
        },
        downloadFile: function () {
          (this.appInfo.product.app_file || []).forEach(function (t) {
            var e = "/upload/common/application/" + t,
              a = document.createElement("a"),
              r = new MouseEvent("click");
            a.download = t.split("^")[1], a.href = e, a.dispatchEvent(r);
          });
        },
        deleteHandleClick: function () {
          var t = this;
          this.$confirm("确定删除吗？", "提示", {
            confirmButtonText: "确定",
            cancelButtonText: "取消",
            type: "warning"
          }).then(Object(o["a"])(regeneratorRuntime.mark(function e() {
            var a, r;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(s["h"])({
                    id: t.id
                  });
                case 2:
                  a = e.sent, r = a.data, 200 !== r.status ? t.$message.error(r.msg) : (t.$message.success(r.msg), "1" === t.appstatus ? t.$router.push("/application-list?appstatus=1") : t.$router.push("/appcheck-list?appstatus=2"));
                case 5:
                case "end":
                  return e.stop();
              }
            }, e);
          }))).catch(function () {});
        },
        toggleRetired: function () {
          var t = this,
            e = 0,
            a = "";
          0 === this.appInfo.product.retired ? (e = 1, a = "确定下架？") : 1 === this.appInfo.product.retired && (e = 0, a = "确定上架？"), this.$confirm(a, "提示", {
            confirmButtonText: "确定",
            cancelButtonText: "取消",
            type: "warning"
          }).then(Object(o["a"])(regeneratorRuntime.mark(function a() {
            var r, n;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return a.next = 2, Object(s["s"])({
                    id: t.id,
                    retired: e
                  });
                case 2:
                  r = a.sent, n = r.data, 200 !== n.status ? t.$message.error(n.msg) : (t.$message.success(n.msg), t.getAppInfoById());
                case 5:
                case "end":
                  return a.stop();
              }
            }, a);
          }))).catch(function () {});
        },
        checkDeveloperApp: function (t) {
          var e = this;
          1 === t ? this.$confirm("确定是否审核通过？", "提示", {
            confirmButtonText: "确定",
            cancelButtonText: "取消",
            type: "warning"
          }).then(function () {
            e.checkApp(t);
          }).catch(function () {}) : 2 === t && this.$prompt("请输入驳回原因", "提示", {
            confirmButtonText: "确定",
            cancelButtonText: "取消",
            inputPattern: /^[\s\S]*.*[^\s][\s\S]*$/,
            inputErrorMessage: "请输入原因"
          }).then(function (a) {
            e.checkApp(t, a.value);
          }).catch(function () {
            e.$message.info("取消输入");
          });
        },
        checkApp: function (t, e) {
          var a = this;
          return Object(o["a"])(regeneratorRuntime.mark(function r() {
            var n, o;
            return regeneratorRuntime.wrap(function (r) {
              while (1) switch (r.prev = r.next) {
                case 0:
                  return r.next = 2, Object(s["d"])({
                    id: a.id,
                    app_status: t,
                    reason: e
                  });
                case 2:
                  n = r.sent, o = n.data, 200 !== o.status ? a.$message.error(o.msg) : (a.$message.success(o.msg), a.getAppInfoById());
                case 5:
                case "end":
                  return r.stop();
              }
            }, r);
          }))();
        },
        goBack: function () {
          this.$router.go(-1);
        },
        getTransactionData: function () {
          var t = this;
          return Object(o["a"])(regeneratorRuntime.mark(function e() {
            var a, r;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(s["b"])(t.transactionSearch);
                case 2:
                  a = e.sent, r = a.data, 200 !== r.status ? t.$message.error(r.msg) : (t.transactionTableData = r.data.accounts, t.transactionTotal = r.data.count);
                case 5:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        transactionSizeChange: function (t) {
          this.transactionSearch.page = 1, this.getTransactionData();
        },
        transactionSortChange: function (t, e, a) {
          this.transactionSearch.order = t.prop, "ascending" === t.order ? this.transactionSearch.sort = "asc" : this.transactionSearch.sort = "desc", this.getTransactionData();
        },
        getLogData: function () {
          var t = this;
          return Object(o["a"])(regeneratorRuntime.mark(function e() {
            var a, r;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(s["j"])(t.logSearch);
                case 2:
                  a = e.sent, r = a.data, 200 !== r.status ? t.$message.error(r.msg) : (t.logTableData = r.data.logs, t.logTotal = r.data.count);
                case 5:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        logSizeChange: function (t) {
          this.transactionSearch.page = 1, this.getLogData();
        },
        logSortChange: function (t, e, a) {
          this.transactionSearch.order = t.prop, "ascending" === t.order ? this.transactionSearch.sort = "asc" : this.transactionSearch.sort = "desc", this.getLogData();
        }
      },
      created: function () {
        this.getAppInfoById();
      },
      mounted: function () {
        window.addEventListener("resize", this.resize);
      }
    },
    c = p,
    i = (a("c0c3"), a("2877")),
    l = Object(i["a"])(c, r, n, !1, null, "f7f0bbea", null);
  e["default"] = l.exports;
}
</script>

<style scoped data-scope="data-v-f7f0bbea">
.box::v-deep .el-tabs__item {
  padding: 0;
  width: 110px;
  text-align: center;
}
.box::v-deep .el-tabs__item.is-active,.box::v-deep .el-tabs__item:hover {
  color: #316eea;
}
.box::v-deep .el-tabs__active-bar {
  background-color: #316eea;
}
.box .app-box {
  margin: 15px 20px;
  font-size: 12px;
  color: #333;
  height: calc(100vh - 250px);
  position: relative;
}
.box .app-box::v-deep .el-form-item__label {
  -moz-text-align-last: justify;
  text-align-last: justify;
  line-height: 20px;
  color: #999;
}
.box .app-box::v-deep .el-form-item__content {
  line-height: 20px;
}
.box .app-box .app-box-row1 {
  height: 220px;
  background-color: #fff;
  -webkit-box-shadow: 0 4px 20px 2px rgba(6,75,179,.06);
  box-shadow: 0 4px 20px 2px rgba(6,75,179,.06);
  border-radius: 4px;
  overflow: hidden;
}
.box .app-box .app-box-row1 .app-box-unretired {
  height: 100%;
  position: relative;
}
.box .app-box .app-box-row1 .app-box-unretired .box-unretired-top {
  height: 50%;
  color: #999;
  font-size: 12px;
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
  padding-left: 50px;
}
.box .app-box .app-box-row1 .app-box-unretired .box-unretired-top .retired-type0 {
  padding: 2px 10px;
  background-color: #67c23a;
  border-radius: 4px;
  color: #fff;
}
.box .app-box .app-box-row1 .app-box-unretired .box-unretired-top .retired-type1 {
  padding: 2px 10px;
  background-color: #f3f3f3;
  border-radius: 4px;
  color: #999;
}
.box .app-box .app-box-row1 .app-box-unretired .box-unretired-top .app_status-type2 {
  padding: 2px 10px;
  background-color: #f75859;
  border-radius: 4px;
  color: #fff;
}
.box .app-box .app-box-row1 .app-box-unretired .box-unretired-top .app_status-type0 {
  padding: 2px 10px;
  background-color: #2f54ea;
  border-radius: 4px;
  color: #fff;
}
.box .app-box .app-box-row1 .app-box-unretired .box-unretired-sellinfo {
  height: 50%;
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-pack: space-evenly;
  -ms-flex-pack: space-evenly;
  justify-content: space-evenly;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
  color: #999;
  font-size: 12px;
}
.box .app-box .app-box-row1 .app-box-unretired .box-unretired-sellinfo .unretired-sellinfo-divider {
  width: 1px;
  height: 60px;
  background: #f3f3f3;
}
.box .app-box .app-box-row1 .app-box-unretired .box-unretired-divider {
  width: 1px;
  height: 160px;
  background-color: #f3f3f3;
  position: absolute;
  right: 0;
  top: 0;
  margin-top: 30px;
}
.box .app-box .app-box-row1 .app-box-author {
  padding: 30px 40px;
}
.box .app-box .app-box-row1 .app-box-author .box-author-title {
  margin-bottom: 25px;
}
.box .app-box .app-box-row1 .app-box-author .box-author-title label {
  font-size: 16px;
  color: #333;
}
.box .app-box .app-box-row1 .app-box-author .box-author-title span {
  margin-left: 10px;
  color: #fff;
  background-color: #67c23a;
  border-radius: 4px;
  font-size: 12px;
  padding: 2px 6px;
}
.box .app-box .app-box-row2 {
  margin-top: 30px;
}
.box .app-box .app-box-row2 .box-row2-img {
  width: 100%;
  height: 260px;
  -webkit-box-shadow: 0 4px 20px 2px rgba(6,75,179,.06);
  box-shadow: 0 4px 20px 2px rgba(6,75,179,.06);
  border-radius: 4px;
}
.box .app-box .app-box-row2 .box-row2-desc {
  clear: both;
  line-height: 20px;
}
.box .app-box .app-box-row2 .app-icon {
  margin-top: 24px;
  max-height: 60px;
  overflow: hidden;
}
.box .app-box .app-box-row2 .box-row2-middle {
  padding-left: 40px;
}
.box .app-box .app-box-row2 .box-row2-middle .row2-middle-htmlstr {
  display: inline-block;
  max-height: 120px;
  overflow-y: auto;
  width: 100%;
}
.box .app-box .app-box-row2 .box-row2-right {
  padding-left: 40px;
  border-left: 1px solid #f3f3f3;
}
.box .app-box .app-box-row3 {
  position: absolute;
  bottom: 0;
}
.box .opt-btn-danger {
  width: 81px;
  height: 30px;
  background-color: #ffe2e5;
  border: none;
  border-radius: 4px;
  color: #f64e60;
}
.box .opt-btn-primary {
  width: 81px;
  height: 30px;
  background-color: #2f54ea;
  border: none;
  border-radius: 4px;
}
@media screen and (max-width:1366px) {
  ::v-deep .el-tabs__item {
    width: 80px !important;
    text-align: center !important;
  }
  .box-row2-img {
    height: 160px !important;
  }
  .box-row2-desc {
    height: 40px;
    overflow: hidden;
  }
  .app-box-row3 {
    bottom: -15px !important;
  }
}
@media screen and (max-width:768px) {
  .app-box {
    margin: 0 !important;
  }
  .app-box-row1 {
    height: -webkit-fit-content !important;
    height: -moz-fit-content !important;
    height: fit-content !important;
  }
  .app-box-row1 .app-box-author {
    padding: 10px 0 !important;
  }
  .app-box-row3 {
    position: inherit !important;
    margin-top: 20px !important;
  }
  .box-row2-middle,.box-row2-right {
    padding-left: 0 !important;
    border: none !important;
  }
}
</style>
