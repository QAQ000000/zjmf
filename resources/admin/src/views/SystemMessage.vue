<template>
<div class="box">
  <h2>{{ $lang.system_upgrade }}</h2>
  <el-form v-loading="formLoading" label-width="auto">
    <el-row :gutter="30">
      <el-col :xs="24">
        <el-card class="versionCard">
          <div class="versionCardTitle">
            <div>{{ $lang.authorization_management }}</div>
          </div>
          <div class="versionBody">
            <el-form-item :label="$lang.authorization_type">
              <span v-if="dataLoading" class="el-icon-loading"></span>
              <span v-else>
                <span v-if="0 === licenseType">{{ $lang.free_version }}</span>
                <span v-if="1 === licenseType">{{ $lang.specialty_version }}</span>
              </span>
            </el-form-item>
            <el-form-item :label="$lang.authorization_status">
              <el-popover placement="top-start" width="200" trigger="hover" :content="listArray.auth_suspend_reason">
                <span v-show="listArray.auth_status =='Suspend'" style="color: red" slot="reference">{{ $lang.suspended }}</span>
              </el-popover>
              <span v-if='"Suspend" != listArray.auth_status'>{{ $lang.activated }}</span>
            </el-form-item>
            <el-form-item :label="$lang.authorization_code">
              <span class="cursor-pointer mr-10" style="color: #2f54ea" @click="openAuthorize">{{ $lang.change_authorization_code }}</span>
              <span v-if="clientWidth &gt; 1366">{{ listArray.system_license }}</span>
            </el-form-item>
            <el-form-item :label="$lang.service_support_expiration_time">
              <div v-if="1 === licenseType">&#32;{{ listArray.service_due_time }}&#32;</div>
              <div v-if="0 === licenseType"> 无服务与支持 </div>
            </el-form-item>
            <el-form-item :label="$lang.authorization_expiration_time">
              <div>&#32;{{ listArray.auth_due_time ? listArray.auth_due_time : "-" }}&#32;</div>
            </el-form-item>
            <el-form-item :label="$lang.authorized_modules">
              <span class="cursor-pointer mr-10" style="color: #2f54ea" @click="getAuthorization">{{ $lang.pull_authorization }}</span>
              <span>{{ listArray.auth_app }}</span>
            </el-form-item>
            <el-form-item :label="$lang.servers_ip">
              <span>{{ listArray.server_ip }}</span>
            </el-form-item>
            <el-form-item :label="$lang.domain_name">
              <span>{{ listArray.server_name }}</span>
            </el-form-item>
            <el-form-item :label="$lang.system_no">
              <span>{{ listArray.system_token }}</span>
            </el-form-item>
            <el-form-item v-if="clientWidth &lt;= 1366" class="systemCode" style="margin-left: 0 !important" label=" ">
              <span>{{ listArray.system_license }}</span>
            </el-form-item>
            <div v-if='"Suspend" == listArray.auth_status'>
              <el-alert :title="$lang.authorization_to_suspend" type="error" show-icon=""></el-alert>
            </div>
          </div>
        </el-card>
      </el-col>
      <el-col style="margin-top: 20px" :xs="24">
        <el-card class="versionCard">
          <div class="versionCardTitle">
            <div>{{ $lang.version_information }}</div>
          </div>
          <div class="versionBody">
            <el-form-item :label="$lang.latest_version_system">
              <span v-if="dataLoading" class="el-icon-loading"></span>
              <span v-else>
                <el-link v-if='"no_response" === lastVersionCheck' style="line-height: 20px" href="https://bbs.idcsmart.com/thread-615-1-1.html" target="blank">{{ $lang.latest_version_system_hint }}</el-link>
                <span v-else><span class="cursor-pointer mr-10" style="color: #2f54ea" @click="getUpdateContent">{{ $lang.update_content }}</span>{{ lastVersion }}</span>
              </span>
            </el-form-item>
            <el-form-item :label="$lang.current_version_system">
              <span>{{ listArray.install_version }}-{{ listArray.zjmf_system_version_type_last }}</span>
            </el-form-item>
            <el-form-item :label="$lang.in_use_two">
              <div class="radio-div">
                <el-radio label="stable" border="" size="medium" @change="toggleVersion" v-model="listArray.system_version_type">{{ $lang.official_version }}</el-radio>
                <el-radio label="beta" border="" size="medium" @change="toggleVersion" v-model="listArray.system_version_type">{{ $lang.test_version }}</el-radio>
              </div>
            </el-form-item>
            <el-form-item v-if='"Suspend" !== listArray.auth_status' key="upload-button" class="upload-button" label="">
              <el-button v-if="isLastestVersion" size="small" plain="" icon="el-icon-upload" disabled="">&#32;{{ dataLoading ? $lang.checking_updates : $lang.the_latest_version }}</el-button>
              <el-button v-else-if="0 == isDownload" size="small" type="success" icon="el-icon-upload" :loading="updateLoading" :disabled="dataLoading" @click="updateHandleClick">&#32;{{ dataLoading ? $lang.checking_updates : $lang.immediately_update }}</el-button>
              <el-button v-else size="small" type="success" icon="el-icon-upload" :loading="updateLoading" :disabled="dataLoading" @click="goToInstall">&#32;{{ dataLoading ? $lang.checking_updates : $lang.upgrade_immediately }}</el-button>
            </el-form-item>
          </div>
        </el-card>
      </el-col>
    </el-row>
  </el-form>
  <el-dialog :title="$lang.system_update_schedule" :visible="dialogVisible" width="30%" :show-close="false" :close="clearTimer" @update:visible="dialogVisible = $event" @open="getUpdateProgress">
    <el-progress :class='{   "progress-clear": 100 === progress }' :text-inside="true" :stroke-width="26" :percentage="progress"></el-progress>
    <div class="tac mt-10">
      <span>{{ updateDesc }}</span>
    </div>
    <div v-if="100 === progress" class="tac mt-10">
      <el-button size="small" @click="goToInstall">{{ $lang.to_install }}</el-button>
    </div>
  </el-dialog>
  <el-dialog :title="$lang.update_content" :visible="updateContentDialog" width="60%" @update:visible="updateContentDialog = $event">
    <div v-loading="updateModalLoading" style="width: 100%; max-height: 600px; height: -webkit-fill-available; min-height: 200px; overflow-y: auto" :element-loading-text="$lang.Gets_updated_content" element-loading-spinner="el-icon-loading" v-html="$safeHtml(updataContent)"></div>
  </el-dialog>
  <el-dialog :title="$lang.change_authorization_code" :visible="authorizeVisable" width="550px" @update:visible="authorizeVisable = $event">
    <el-form ref="formData" :model="formData" size="medium" label-width="120px">
      <el-form-item :label="$lang.auth_code" prop="license" :rules="{   required: true,   message: $lang.enter_auth_code }">
        <el-input v-model="formData.license"></el-input>
      </el-form-item>
    </el-form>
    <div slot="footer">
      <el-button @click="authorizeVisable = false">{{ $lang.cancel }}</el-button>
      <el-button type="primary" :loading="authorizeLoading" @click="submitForm">{{ $lang.confirm }}</el-button>
    </div>
  </el-dialog>
</div>
</template>

<script>
// Baseline module 987c in js/SystemMessage~31ecd969.583e65a9.js:1:2379
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var r = __adminRender0,
    n = __adminStaticRenderFns0,
    s = (a("4160"), a("a15b"), a("a9e3"), a("ac1f"), a("1276"), a("159b"), a("96cf"), a("1da1")),
    o = a("51bf"),
    i = {
      metaInfo: {
        title: window.zjmf_cw_lang.system_upgrade
      },
      data: function () {
        return {
          listArray: {},
          updateLoading: !1,
          dialogVisible: !1,
          authorizeVisable: !1,
          timer: null,
          progress: 0,
          updateDesc: "",
          preWindow: null,
          formData: {
            license: null
          },
          isLastestVersion: !0,
          updateContentDialog: !1,
          updateModalLoading: !1,
          updataContent: "",
          dataLoading: !0,
          lastVersion: "",
          licenseType: -1,
          lastVersionCheck: "",
          authorizeLoading: !1,
          isDownload: 0,
          versionType: "",
          formLoading: !1
        };
      },
      methods: {
        getAuthorization: function () {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function t() {
            var a, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.formLoading = !0, t.next = 3, Object(o["k"])();
                case 3:
                  a = t.sent, r = a.data, e.formLoading = !1, 200 != r.status ? e.$message.error(r.msg) : (e.$message.success(r.msg), e.getSystemInfo());
                case 7:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        getSystemInfo: function () {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function t() {
            var a, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.dataLoading = !0, t.next = 3, Object(o["l"])();
                case 3:
                  a = t.sent, r = a.data, 200 !== r.status || (e.listArray = r.data, e.versionType = r.data.system_version_type, e.listArray.auth_app = r.data.auth_app.join(), e.getLastVersion(r.data.install_version)), e.dataLoading = !1;
                case 7:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        getLastVersion: function (e) {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function a() {
            var r, n, s, i, l, c;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return t.dataLoading = !0, a.next = 3, Object(o["h"])();
                case 3:
                  r = a.sent, n = r.data, t.dataLoading = !1, 200 !== n.status ? t.$message.error(n.msg) : (t.lastVersion = n.data.last_version, t.licenseType = n.data.license_type, t.lastVersionCheck = n.data.last_version_check, s = e.split("."), i = n.data.last_version.split("."), l = "", c = "", s.forEach(function (e) {
                    l += e;
                  }), i.forEach(function (e) {
                    c += e;
                  }), Number(l) < Number(c) ? (t.isLastestVersion = !1, t.$store.commit("setIsFirstVersion", !1)) : (t.isLastestVersion = !0, t.$store.commit("setIsFirstVersion", !0))), t.checkIsDownload();
                case 8:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        checkIsDownload: function () {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function t() {
            var a, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.prev = 0, t.next = 3, Object(o["g"])();
                case 3:
                  a = t.sent, r = a.data, e.isDownload = r.data.is_download, t.next = 10;
                  break;
                case 8:
                  t.prev = 8, t.t0 = t["catch"](0);
                case 10:
                case "end":
                  return t.stop();
              }
            }, t, null, [[0, 8]]);
          }))();
        },
        getUpdateProgress: function () {
          var e = this;
          this.timer && clearInterval(this.timer), this.dialogVisible = !0, this.timer = setInterval(Object(s["a"])(regeneratorRuntime.mark(function t() {
            var a;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(o["b"])();
                case 2:
                  a = t.sent, "30%" === a.data.progress ? (e.progress = 100, e.updateDesc = e.$lang.download_completes, e.clearTimer()) : "10%" === a.data.progress ? (e.progress = 10, e.updateDesc = e.$lang.being_updated) : "20%" === a.data.progress ? (e.progress = parseFloat(a.data.progress_msg.split("%")[0]), e.updateDesc = a.data.msg) : (e.$message.error(e.$lang.download_failed), e.dialogVisible = !1, e.clearTimer());
                case 4:
                case "end":
                  return t.stop();
              }
            }, t);
          })), 1e3);
        },
        updateHandleClick: function () {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function t() {
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.prev = 0, e.getUpdateProgress(), t.next = 4, Object(o["e"])();
                case 4:
                  t.next = 9;
                  break;
                case 6:
                  t.prev = 6, t.t0 = t["catch"](0), e.$message.error(t.t0.msg);
                case 9:
                case "end":
                  return t.stop();
              }
            }, t, null, [[0, 6]]);
          }))();
        },
        goToInstall: function () {
          this.preWindow = this.$router.push({
            name: "systemUpdata",
            params: {
              lastVersion: this.lastVersion
            }
          });
        },
        clearTimer: function () {
          clearInterval(this.timer);
        },
        toggleVersion: function () {
          var e = this,
            t = "";
          t = "stable" === this.versionType ? this.$lang.upgrade_confirm_msg : this.$lang.upgrade_confirm_msg_two;
          const lines = t.split(/<br\s*\/?>/gi).map(line => this.$createElement("div", [line.trim()]));
          this.$confirm(this.$createElement("div", lines), this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "",
            customClass: "custom-width"
          }).then(Object(s["a"])(regeneratorRuntime.mark(function t() {
            var a, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(o["m"])({
                    type: "stable" === e.versionType ? "beta" : "stable"
                  });
                case 2:
                  a = t.sent, r = a.data, 200 !== r.status ? (e.listArray.system_version_type = e.versionType, e.$message.error(r.msg)) : (e.$message.success(r.msg), e.getSystemInfo());
                case 5:
                case "end":
                  return t.stop();
              }
            }, t);
          }))).catch(function () {
            e.listArray.system_version_type = e.versionType;
          });
        },
        getUpdateContent: function () {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function t() {
            var a, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  if (e.updateContentDialog = !0, !e.$valIsNull(e.updataContent)) {
                    t.next = 9;
                    break;
                  }
                  return e.updateModalLoading = !0, t.next = 5, Object(o["p"])();
                case 5:
                  a = t.sent, r = a.data, e.updateModalLoading = !1, 200 !== r.status ? e.$message.error(r.msg) : e.updataContent = r.data;
                case 9:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        openAuthorize: function () {
          this.formData.license = this.listArray.system_license, this.authorizeVisable = !0;
        },
        submitForm: function () {
          var e = this;
          this.$refs.formData.validate(function () {
            var t = Object(s["a"])(regeneratorRuntime.mark(function t(a) {
              var r, n;
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (!a) {
                      t.next = 13;
                      break;
                    }
                    return e.authorizeLoading = !0, t.next = 4, Object(o["a"])(e.formData);
                  case 4:
                    if (r = t.sent, n = r.data, e.authorizeLoading = !1, 200 === n.status) {
                      t.next = 10;
                      break;
                    }
                    return e.$message.error(n.msg), t.abrupt("return", !1);
                  case 10:
                    e.getSystemInfo(), e.$message.success(n.msg), e.authorizeVisable = !1;
                  case 13:
                  case "end":
                    return t.stop();
                }
              }, t);
            }));
            return function (e) {
              return t.apply(this, arguments);
            };
          }());
        }
      },
      created: function () {
        var e = this;
        return Object(s["a"])(regeneratorRuntime.mark(function t() {
          return regeneratorRuntime.wrap(function (t) {
            while (1) switch (t.prev = t.next) {
              case 0:
                return t.next = 2, e.getSystemInfo();
              case 2:
              case "end":
                return t.stop();
            }
          }, t);
        }))();
      },
      computed: {
        clientWidth: function () {
          return document.body.clientWidth;
        }
      }
    },
    l = i,
    c = (a("aa3a"), a("2877")),
    u = Object(c["a"])(l, r, n, !1, null, "33c86722", null);
  t["default"] = u.exports;
}
</script>
