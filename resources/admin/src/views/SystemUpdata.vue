<template>
<div class="updata">
  <el-row type="flex" justify="center">
    <el-col class="box-col" :span="10">
      <el-row class="logo-box" type="flex" justify="space-between">
        <el-col class="logo-left" :span="6">
          <img style="vertical-align: middle" src="data:image/png;base64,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" :alt="$lang.zjmf">
        </el-col>
        <el-col class="logo-right" :span="9">&#32;{{ $lang.zjmf_tips_text }}&#32;<span>{{ lastVersion }}</span></el-col>
      </el-row>
      <el-row v-if="active">
        <el-row v-loading="updateHtmlLoading" class="protocol" v-html="$safeHtml(updataContent)"></el-row>
        <el-row style="margin: 50px 0" type="flex" justify="center">
          <el-row>
            <el-checkbox v-model="protocol.argee">{{ $lang.agreed }}&#32;<el-link href="https://www.idcsmart.com/termService.html" target="_blank">{{ $lang.terms_of_service }}</el-link></el-checkbox>
            <br>
            <el-checkbox v-model="protocol.isBackup">&#32;{{ $lang.data_backup_text }}&#32;</el-checkbox>
          </el-row>
        </el-row>
        <el-row style="margin-bottom: 40px" type="flex" justify="center">
          <el-col :span="3">
            <el-button :type='protocol.argee &amp;&amp; protocol.isBackup ? "primary" : ""' round="" :disabled="!protocol.argee || !protocol.isBackup" @click="updateHandleClick">{{ $lang.upgrade_immediately }}</el-button>
          </el-col>
        </el-row>
      </el-row>
      <el-row v-else>
        <el-col class="Upgrade">
          <el-row class="top-prossess">
            <el-row class="top-text">
              <div v-if='"banner5" !== bannerNum'>&#32;{{ progressMsg }}&#32;<span style="color: #7ab9ff">{{ progress }}%</span></div>
            </el-row>
            <el-row v-if='"banner5" !== bannerNum' class="bottom-prossess" type="flex" justify="center" align="center">
              <el-col :span="20">
                <el-progress :percentage="progress" :stroke-width="14" :show-text="false"></el-progress>
              </el-col>
            </el-row>
          </el-row>
          <el-row class="bottom-banner" :class="bannerNum" type="flex" justify="center">
            <el-col v-if='"banner5" == bannerNum' :span="3">
              <el-button type="primary" round="" @click='$router.push("home-page")'>{{ $lang.visit_the_background }}</el-button>
            </el-col>
          </el-row>
        </el-col>
      </el-row>
    </el-col>
  </el-row>
  <el-row type="flex" justify="center">
    <el-col style="text-align: center" :span="3"><br> © {{ $lang.zjmf }}&#32;</el-col>
  </el-row>
</div>
</template>

<script>
// Baseline module cf23 in js/SystemMessage~31ecd969.583e65a9.js:1:17315
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var r = __adminRender0,
    n = __adminStaticRenderFns0,
    s = (a("b680"), a("96cf"), a("1da1")),
    o = a("51bf"),
    i = {
      data: function () {
        return {
          active: !0,
          lastVersion: "",
          isServerShow: !1,
          bannerNum: "",
          progress: 20,
          timer: null,
          progressMsg: this.$lang.decompressing,
          protocol: {
            argee: !0,
            isBackup: !0
          },
          updateHtmlLoading: !1
        };
      },
      created: function () {
        var e = this;
        return Object(s["a"])(regeneratorRuntime.mark(function t() {
          var a, r;
          return regeneratorRuntime.wrap(function (t) {
            while (1) switch (t.prev = t.next) {
              case 0:
                return e.$route.params.lastVersion || e.$router.push("home-page"), e.updateHtmlLoading = !0, t.next = 4, Object(o["p"])();
              case 4:
                a = t.sent, r = a.data, e.updateHtmlLoading = !1, 200 !== r.status ? e.$message.error(r.msg) : e.updataContent = r.data, e.lastVersion = e.$route.params.lastVersion;
              case 9:
              case "end":
                return t.stop();
            }
          }, t);
        }))();
      },
      mounted: function () {},
      methods: {
        updateHandleClick: function () {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function t() {
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.prev = 0, e.active = !1, e.bannerNum = "banner1", e.progress = Math.round(100 * parseFloat((10 * Math.random() + 10).toFixed(2))) / 100, e.progressMsg = e.$lang.decompressing, t.next = 7, Object(o["n"])();
                case 7:
                  e.loop(), t.next = 13;
                  break;
                case 10:
                  t.prev = 10, t.t0 = t["catch"](0), e.$message.error(t.t0.msg);
                case 13:
                case "end":
                  return t.stop();
              }
            }, t, null, [[0, 10]]);
          }))();
        },
        upData: function () {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function t() {
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.prev = 0, t.next = 3, Object(o["o"])();
                case 3:
                  t.next = 8;
                  break;
                case 5:
                  t.prev = 5, t.t0 = t["catch"](0), e.$message.error(t.t0.msg);
                case 8:
                case "end":
                  return t.stop();
              }
            }, t, null, [[0, 5]]);
          }))();
        },
        loop: function () {
          var e = this;
          this.timer && clearInterval(this.timer), "banner5" == this.bannerNum && clearInterval(this.timer), this.timer = setInterval(function () {
            e.getCheckUpdateReq();
          }, 3e3);
        },
        getCheckUpdateReq: function () {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function t() {
            var a;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.prev = 0, t.next = 3, Object(o["b"])();
                case 3:
                  if (a = t.sent, 200 == a.data.status) {
                    t.next = 8;
                    break;
                  }
                  return e.$message.error(e.$lang.upgrade_failed_tips_text), history.go(-1), t.abrupt("return");
                case 8:
                  "40%" == a.data.progress ? (e.bannerNum = "banner1", e.progress = Math.round(100 * parseFloat((10 * Math.random() + 15).toFixed(2))) / 100, e.progressMsg = e.$lang.decompressing) : "50%" == a.data.progress ? (e.bannerNum = "banner2", e.progress = Math.round(100 * parseFloat((10 * Math.random() + 30).toFixed(2))) / 100, e.progressMsg = e.$lang.decompressing_successful, e.upData()) : "60%" == a.data.progress ? (e.bannerNum = "banner3", e.progress < 78 && (e.progress = Math.round(100 * (Math.round(100 * parseFloat((7 * Math.random()).toFixed(2))) / 100 + e.progress).toFixed(2)) / 100), e.progressMsg = e.$lang.copy_that_file) : "100%" == a.data.progress && (e.bannerNum = "banner4", e.progress = Math.round(100 * parseFloat((10 * Math.random() + 85).toFixed(2))) / 100, e.progressMsg = e.$lang.being_updated, setTimeout(Object(s["a"])(regeneratorRuntime.mark(function t() {
                    var a;
                    return regeneratorRuntime.wrap(function (t) {
                      while (1) switch (t.prev = t.next) {
                        case 0:
                          return e.bannerNum = "banner5", clearInterval(e.timer), t.next = 4, Object(o["q"])();
                        case 4:
                          a = t.sent, e.$message.success(a.data.msg);
                        case 6:
                        case "end":
                          return t.stop();
                      }
                    }, t);
                  })), 2e3)), t.next = 15;
                  break;
                case 11:
                  return t.prev = 11, t.t0 = t["catch"](0), e.$message.error(t.t0.msg), t.abrupt("return");
                case 15:
                case "end":
                  return t.stop();
              }
            }, t, null, [[0, 11]]);
          }))();
        }
      },
      computed: {},
      watch: {},
      destroyed: function () {
        clearInterval(this.timer);
      }
    },
    l = i,
    c = (a("e6c7"), a("2877")),
    u = Object(c["a"])(l, r, n, !1, null, "1d3a1540", null);
  t["default"] = u.exports;
}
</script>
