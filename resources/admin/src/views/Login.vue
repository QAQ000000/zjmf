<template>
<div class="log">
  <div class="log_file">
    <div class="content_file">
      <div class="log_img">
        <img src="img/logo_white.2af2d154.png" alt="" height="32px">
      </div>
      <el-form ref="loginFormRef" class="log_form" :model="formLabelAlign" :rules="formDataRules" :label-width="null">
        <el-row>
          <el-col class="login_title" :span="24">
            <h2 class="log_head">{{ $lang.login }}</h2>
          </el-col>
        </el-row>
        <el-row>
          <el-col v-if="$route.params.islogout" :span="24">
            <p class="alert_text alert_success">{{ $lang.successful_exit }}</p>
          </el-col>
        </el-row>
        <el-row style="margin-bottom: 30px">
          <el-col :span="24">
            <el-form-item label="" prop="username">
              <el-input :style='{   width: "100%" }' :placeholder="$lang.account_number" @keyup.enter.native="login" v-model="formLabelAlign.username"></el-input>
            </el-form-item>
          </el-col>
        </el-row>
        <el-row style="margin-bottom: 30px" :gutter="24">
          <el-col :span="24">
            <el-form-item label="" prop="password">
              <el-input :style='{   width: "100%" }' :placeholder="$lang.password" show-password="" type="password" @keyup.enter.native="login" v-model="formLabelAlign.password"></el-input>
            </el-form-item>
          </el-col>
        </el-row>
        <el-row style="margin-bottom: 30px" :gutter="24" v-show="formLabelAlignCaptcha">
          <el-col :span="24">
            <el-form-item prop="captcha" :rules="{   required: formLabelAlignCaptcha === 'image',   message: $lang.enter_verification_code }">
              <captcha ref="formLabelAlignCaptcha" name="allow_login_admin_captcha" :username="formLabelAlign.username" @payload="formLabelAlign.captcha_payload = $event" @login="login" @update:isCaptcha="formLabelAlignCaptcha = $event" @update:is-captcha="formLabelAlignCaptcha = $event" v-model="formLabelAlign.captcha"></captcha>
            </el-form-item>
          </el-col>
        </el-row>
        <el-row v-if='1 === second_verify_admin &amp;&amp; second_verify_action_admin.includes("login")' style="margin-bottom: 30px" :gutter="24">
          <el-col :span="24">
            <el-form-item label="" prop="code">
              <el-input class="mr-10" style="width: 100%" :placeholder="$lang.enter_verification_code" type="text" v-model="formLabelAlign.code">
                <el-button class="ml-10" slot="append" :disabled="changeBtnValue !== $lang.get_code" @click="sendCode">&#32;{{ changeBtnValue }}</el-button>
              </el-input>
            </el-form-item>
          </el-col>
        </el-row>
        <el-row style="margin-bottom: 40px" :gutter="24">
          <el-col :span="12" :offset="0">
            <el-checkbox v-model="isRemember">{{ $lang.remember_password }}</el-checkbox>
          </el-col>
          <el-col style="display: flex; justify-content: flex-end; font-size: 14px; color: #333" :span="12" :offset="0">
            <el-link style="font-size: 14px !important" href="https://bbs.idcsmart.com/forum.php?mod=viewthread&amp;tid=176 " target="view_window">&#32;{{ $lang.forget_password }}&#32;</el-link>
          </el-col>
        </el-row>
        <el-row>
          <el-col :span="24">
            <el-button :style='{   width: "100%",   height: "40px" }' type="primary" :loading="loginLoading" @click="login">&#32;{{ $lang.login }}&#32;</el-button>
          </el-col>
        </el-row>
      </el-form>
      <alternative-auth :captcha="alternativeCaptcha" :captcha-after="alternativeCaptchaAfter" @authenticated="alternativeAuthenticated" />
    </div>
  </div>
</div>
</template>

<legacy-template index="1">
<div class="captcha">
  <el-input v-if="driver === 'image'" @keyup.enter.native="login" v-model="captchaValue"></el-input>
  <button v-if="driver === 'image' && captchaImage" type="button" style="padding:0;border:0;background:transparent" @click="getVerify()">
    <img class="yzm-img" :src="captchaImage" :alt="$lang.enter_verification_code">
  </button>
  <div ref="widget"></div>
  <el-button v-if="showWidget" type="button" @click="openWidget">{{ $lang.verification_code }}</el-button>
  <el-button v-if="retry" type="button" @click="getVerify(true)">{{ $lang.verification_code }}</el-button>
</div>
</legacy-template>

<script>
// Baseline module 9ed6 in js/Login~f71cff67.f285f1fa.js:1:2064
export default function (module, exports, requireModule) {
  "use strict";

  requireModule.r(exports);
  var n = __adminRender0,
    r = __adminStaticRenderFns0,
    s = (requireModule("4160"), requireModule("d81d"), requireModule("a9e3"), requireModule("ac1f"), requireModule("1276"), requireModule("159b"), requireModule("96cf"), requireModule("1da1")),
    o = requireModule("7ded"),
    i = requireModule("51bf"),
    c = requireModule("4aaa"),
    l = __adminRender1,
    u = __adminStaticRenderFns1,
    f = (requireModule("c975"), requireModule("13d5"), requireModule("ace4"), requireModule("b0c0"), requireModule("d3b7"), requireModule("5cc6"), requireModule("9a8c"), requireModule("a975"), requireModule("735e"), requireModule("c1ac"), requireModule("d139"), requireModule("3a7b"), requireModule("d5d6"), requireModule("82f8"), requireModule("e91f"), requireModule("60bd"), requireModule("5f96"), requireModule("3280"), requireModule("3fcc"), requireModule("ca91"), requireModule("25a1"), requireModule("cd26"), requireModule("3c5d"), requireModule("2954"), requireModule("649e"), requireModule("219c"), requireModule("170b"), requireModule("b39a"), requireModule("72f7"), requireModule("2ef0")),
    geetestScript = null,
    m = {
      name: "captcha",
      props: {name: String, username: String},
      data: function () {
        return {captchaImage: "", captchaValue: "", driver: "", revision: 0, retry: false, showWidget: false};
      },
      watch: {
        captchaValue: function (value) {
          this.$emit("input", value);
        }
      },
      methods: {
        getVerify: async function (force) {
          var revision = ++this.revision;
          this.widget?.reset?.();
          this.widget?.destroy?.();
          this.widget = null;
          this.captchaImage = this.captchaValue = "";
          this.$emit("payload", "");
          this.showWidget = this.retry = false;
          this.$refs.widget.replaceChildren();
          try {
            var {data: response} = await o["f"]({format: "json", name: this.name, account: this.username});
            if (revision !== this.revision) return;
            if (response.status !== 200 || !response.data) throw new Error("Challenge unavailable");
            var {required, driver, challenge} = response.data;
            this.driver = required ? driver : "";
            this.$emit("update:isCaptcha", this.driver);
            if (!required) return;
            if (driver === "image" && /^data:image\/png;base64,[a-z0-9+/]+={0,2}$/i.test(challenge.image || "")) {
              this.captchaImage = challenge.image;
              return;
            }
            if (driver !== "geetest" || challenge.script_url !== "https://static.geetest.com/v4/gt4.js") {
              throw new Error("Unsupported captcha");
            }
            if (!geetestScript) {
              geetestScript = new Promise(function (resolve, reject) {
                var script = document.createElement("script");
                script.src = challenge.script_url;
                script.onload = () => typeof window.initGeetest4 === "function" ? resolve(window.initGeetest4) : reject();
                script.onerror = reject;
                document.head.appendChild(script);
              }).catch(function (error) {
                geetestScript = null;
                throw error;
              });
            }
            var init = await geetestScript;
            if (revision !== this.revision) return;
            var product = ["float", "popup", "bind"].includes(challenge.product) ? challenge.product : "float";
            init({captchaId: challenge.captcha_id, product}, widget => {
              if (revision !== this.revision) {
                widget.destroy?.();
                return;
              }
              this.widget = widget;
              this.showWidget = product === "bind";
              if (!this.showWidget) widget.appendTo(this.$refs.widget);
              widget.onSuccess(() => {
                if (revision !== this.revision) return;
                var result = widget.getValidate();
                var proof = {};
                for (var key of ["lot_number", "captcha_output", "pass_token", "gen_time"]) {
                  var value = result && result[key];
                  if (typeof value !== "string" && !(key === "gen_time" && Number.isInteger(value))) return;
                  if (!String(value).trim()) return;
                  proof[key] = value;
                }
                this.$emit("payload", JSON.stringify(proof));
              });
              widget.onError?.(() => {
                if (revision !== this.revision) return;
                this.$emit("payload", "");
                this.retry = true;
              });
            });
          } catch {
            if (revision !== this.revision) return;
            this.retry = true;
            this.$emit("update:isCaptcha", this.driver || (force ? "unavailable" : ""));
          }
        },
        openWidget: function () {
          this.widget?.showCaptcha();
        },
        login: function () {
          this.$emit("login");
        }
      },
      mounted: function () {
        this.getVerify();
      },
      beforeDestroy: function () {
        this.revision++;
        this.widget?.destroy?.();
      }
    },
    d = m,
    g = (requireModule("bd1f"), requireModule("2877")),
    p = Object(g["a"])(d, l, u, !1, null, "1a5f00d6", null),
    h = p.exports,
    b = {
      metaInfo: {
        title: window.zjmf_cw_lang.login
      },
      components: {
        AlternativeAuth: requireModule("alternative-auth").default,
        captcha: h
      },
      data: function () {
        return {
          formLabelAlign: {
            username: "",
            password: "",
            code: void 0,
            captcha: "",
            captcha_payload: ""
          },
          formLabelAlignCaptcha: "",
          formDataRules: {
            username: [{
              required: !0,
              message: this.$lang.please_enter_user_name,
              trigger: "blur"
            }],
            password: [{
              required: !0,
              message: this.$lang.please_enter_password,
              trigger: "blur"
            }],
            code: [{
              required: !0,
              message: this.$lang.enter_verification_code,
              trigger: "blur"
            }]
          },
          isRemember: !1,
          prePath: "",
          loginLoading: !1,
          changeBtnValue: this.$lang.get_code,
          second_verify_admin: 0,
          second_verify_action_admin: []
        };
      },
      methods: {
        alternativeCaptcha() {return {captcha: this.formLabelAlign.captcha, captcha_payload: this.formLabelAlign.captcha_payload};},
        alternativeCaptchaAfter() {this.$refs.formLabelAlignCaptcha?.getVerify(true);},
        alternativeAuthenticated(response) {this.login(response);},
        login: function (accepted) {
          var e = this;
          var loginResponse = accepted?.status === 200 && accepted.data?.user ? accepted : null;
          var validate = loginResponse ? callback => callback(true) : this.$refs.loginFormRef.validate.bind(this.$refs.loginFormRef);
          validate(function () {
            var t = Object(s["a"])(regeneratorRuntime.mark(function t(a) {
              var n, r, s, i, l;
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (a) {
                      t.next = 2;
                      break;
                    }
                    return t.abrupt("return", !1);
                  case 2:
                    if (!loginResponse && e.formLabelAlignCaptcha === "geetest" && !e.formLabelAlign.captcha_payload) {
                      e.$refs.formLabelAlignCaptcha.openWidget();
                      e.$message.error(e.$lang.enter_verification_code);
                      return t.abrupt("return", !1);
                    }
                    return e.loginLoading = !0, t.next = 5, (loginResponse ? Promise.resolve({data: loginResponse}) : Object(o["g"])(e.formLabelAlign));
                  case 5:
                    if (n = t.sent, r = n.data, e.loginLoading = !1, 200 !== r.status && 307 !== r.status) {
                      t.next = 36;
                      break;
                    }
                    return e.$message({
                      message: r.msg,
                      duration: 1e3,
                      type: "success"
                    }), (r.data.rule || []).forEach(function (t) {
                      if (t.list) for (var a in t.list) t.list[a].list ? (t.list[a].list || []).forEach(function (a) {
                        a.url === e.prePath && (t.active = !0, localStorage.setItem("activeNav", JSON.stringify(t.list)));
                      }) : t.list[a].url === e.prePath && (t.active = !0, localStorage.setItem("activeNav", JSON.stringify(t.list)));
                    }), localStorage.setItem("menuList", JSON.stringify(r.data.rule)), localStorage.setItem("userInfo", JSON.stringify(r.data.user)), localStorage.setItem("token", "success"), r.data.user_tastes && localStorage.setItem("userTastes", r.data.user_tastes.ticket_refresh), t.next = 17, e.getCommonData();
                  case 17:
                    if (e.getSystemInfo(), s = !1, "false" != localStorage.getItem("lang_first")) {
                      t.next = 25;
                      break;
                    }
                    return t.next = 22, Object(c["b"])();
                  case 22:
                    i = t.sent, l = JSON.parse(localStorage.getItem("zjmf_cw_lang_obj")), i.data.data.user.language != localStorage.getItem("zjmf_lang_type") && (s = !0, l.map(function (e) {
                      e.display_flag == i.data.data.user.language && (localStorage.setItem("zjmf_lang_country_imgUrl", e.country_imgUrl), localStorage.setItem("zjmf_lang_type", e.display_flag), localStorage.setItem("zjmf_lang_file_name", e.file_name));
                    }));
                  case 25:
                    if ("/forbidden" === e.prePath) {
                      t.next = 33;
                      break;
                    }
                    if (!s) {
                      t.next = 30;
                      break;
                    }
                    return localStorage.setItem("prePath", e.prePath), location.reload(), t.abrupt("return");
                  case 30:
                    e.$router.push(e.prePath), t.next = 34;
                    break;
                  case 33:
                    e.$router.push({
                      name: "home"
                    });
                  case 34:
                    t.next = 37;
                    break;
                  case 36:
                    if (r.require_captcha === true || e.formLabelAlignCaptcha) {
                      e.$refs.formLabelAlignCaptcha.getVerify(r.require_captcha === true);
                    }
                    1001 === r.status ? (e.$message.error(r.msg), location.href = r.data.url) : e.$message.error(r.msg);
                  case 37:
                  case "end":
                    return t.stop();
                }
              }, t);
            }));
            return function (e) {
              return t.apply(this, arguments).catch(function () {
                e.loginLoading = false;
                if (e.formLabelAlignCaptcha) e.$refs.formLabelAlignCaptcha.getVerify(true);
              });
            };
          }());
        },
        getSystemInfo: function () {
          var page = this;
          return Object(i["l"])().then(function (response) {
            if (response.data.status === 200) {
              return page.getLastVersion(response.data.data.install_version);
            }
          }).catch(function (error) {
            if (!page.$axios.isCancel(error)) throw error;
          });
        },
        getLastVersion: function (e) {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function a() {
            var n, r, s, o, c, l;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return a.next = 2, Object(i["h"])();
                case 2:
                  n = a.sent, r = n.data, t.dataLoading = !1, 200 !== r.status ? t.$message.error(r.msg) : (s = e.split("."), o = r.data.last_version.split("."), c = "", l = "", s.forEach(function (e) {
                    c += e;
                  }), o.forEach(function (e) {
                    l += e;
                  }), Number(c) < Number(l) ? t.$store.commit("setIsFirstVersion", !1) : t.$store.commit("setIsFirstVersion", !0));
                case 6:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        setCookie: function (e, t, a) {
          var n = new Date();
          n.setTime(n.getTime() + 864e5 * a), window.document.cookie = "userName=" + e + ";path=/;expires=" + n.toGMTString(), window.document.cookie = "userPwd=" + t + ";path=/;expires=" + n.toGMTString();
        },
        getCookie: function () {
          if (document.cookie.length > 0) for (var e = document.cookie.split("; "), t = 0; t < e.length; t++) {
            var a = e[t].split("=");
            "userName" === a[0] ? this.formLabelAlign.username = a[1] : "userPwd" === a[0] && (this.formLabelAlign.password = a[1]);
          }
        },
        clearCookie: function () {
          this.setCookie("", "", -1);
        },
        getCommonData: function () {
          return Object(s["a"])(regeneratorRuntime.mark(function e() {
            var t, a;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(o["b"])();
                case 2:
                  if (t = e.sent, a = t.data, 200 === a.status) {
                    e.next = 6;
                    break;
                  }
                  return e.abrupt("return", !1);
                case 6:
                  localStorage.setItem("limit", a.per_page_limit), sessionStorage.setItem("domain", a.data.domain);
                case 8:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        countDown: function () {
          var e = this,
            t = 60;
          this.changeBtnValue = t + this.$lang.again_after, this.timer = setInterval(function () {
            0 === t ? (clearInterval(e.timer), e.changeBtnValue = e.$lang.get_code) : (e.changeBtnValue = t + e.$lang.again_after, t--);
          }, 1e3);
        },
        loginPage: function () {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function t() {
            var a, n;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(o["a"])();
                case 2:
                  a = t.sent, n = a.data, 200 !== n.status ? e.$message.error(n.msg) : (e.second_verify_admin = parseInt(n.data.second_verify_admin), e.second_verify_action_admin = n.data.second_verify_action_admin);
                case 5:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        sendCode: function () {
          var page = this;
          return Object(o["i"])({
            action: "login",
            username: page.formLabelAlign.username,
            password: page.formLabelAlign.password,
            captcha: page.formLabelAlign.captcha,
            captcha_payload: page.formLabelAlign.captcha_payload
          }).then(function (response) {
            var data = response.data;
            if (data.status === 200) {
              page.countDown();
              page.$message.success(data.msg);
            } else {
              page.$message.error(data.msg);
            }
            if (data.require_captcha === true || page.formLabelAlignCaptcha) {
              page.$refs.formLabelAlignCaptcha.getVerify(true);
            }
          }).catch(function () {
            if (page.formLabelAlignCaptcha) page.$refs.formLabelAlignCaptcha.getVerify(true);
          });
        }
      },
      created: function () {
        this.loginPage();
      },
      mounted: function () {},
      beforeRouteEnter: function (e, t, a) {
        a(function (e) {
          e.prePath = t.fullPath;
        });
      }
    },
    _ = b,
    v = (requireModule("183c"), Object(g["a"])(_, n, r, !1, null, "7d93d0fc", null));
  exports["default"] = v.exports;
}
</script>

<style scoped data-scope="data-v-1a5f00d6">
.captcha {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
}
.captcha .img {
  width: 145px;
  background-color: #f6ffea;
}
.captcha .img,.captcha .yzm-img {
  margin-left: 20px;
  border-radius: 4px;
  border: 1px solid #dcdfe6;
  cursor: pointer;
}
.captcha .yzm-img {
  width: 90px;
  height: 38px;
}
</style>

<style scoped data-scope="data-v-7d93d0fc">
.log {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  width: 100%;
  height: 100%;
  background-image: url(../img/log_bj.7ac0a826.jpg);
  background-size: cover;
  background-repeat: no-repeat;
}
.log_file {
  width: 400px;
  max-width: 100%;
  position: absolute;
  left: 50%;
  top: 50%;
  -webkit-transform: translate(-50%,-50%);
  transform: translate(-50%,-50%);
}
.content_file {
  width: 100%;
}
.log_img {
  text-align: center;
  margin-bottom: 20px;
}
.log_form {
  -webkit-box-sizing: border-box;
  box-sizing: border-box;
  background-color: #fff;
  padding: 60px 40px;
  border-radius: 4px;
}
.log_head {
  color: #333;
  font-weight: 400;
  margin: 0;
  margin-bottom: 49px;
}
.alert_success {
  color: #3c763d;
  background-color: #dff0d8;
  border-color: #d6e9c6;
}
.alert_text {
  font-size: 14px;
  padding: 20px;
  margin: 0 0 20px 0;
  border: 1px solid transparent;
  border-radius: 4px;
}
.margin_t13 {
  margin-top: 13px;
}
.forget_pass {
  margin: 0;
  background-color: #fff;
  padding: 10px 0;
  text-align: center;
  border-bottom-left-radius: 6px;
  border-bottom-right-radius: 6px;
  background-color: #eee;
  font-size: 14px;
}
.login_title {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-pack: center;
  -ms-flex-pack: center;
  justify-content: center;
}
::v-deep .el-form-item {
  margin: 0 !important;
}
::v-deep .el-button--primary {
  background-color: #007bfc;
  border-color: #007bfc;
}
</style>
