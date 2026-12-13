<template>
<div class="log">
  <div class="log_file">
    <div class="content_file">
      <div class="log_img">
        <img src="img/logo_white.2af2d154.png" alt="" height="32px">
      </div>
      <el-form ref="loginFormRef" class="log_form" :model="formLabelAlign" :rules="formDataRules" :label-width="null"
        data-testid="alternative-login" @submit.native.prevent="login()">
        <h2 class="log_head">{{ $lang.login }}</h2>
        <p v-if="$route.params.islogout && !pending" class="alert_text alert_success">{{ $lang.successful_exit }}</p>
        <el-tabs v-if="emailEnabled && !pending" v-model="loginMode" @tab-click="changeMode">
          <el-tab-pane label="账号密码" name="password" :disabled="authBusy || loginLoading" />
          <el-tab-pane label="邮箱验证码" name="email" :disabled="authBusy || loginLoading" />
        </el-tabs>
        <template v-if="pending">
          <el-form-item label="二次验证">
            <el-select v-model="secondChannel" aria-label="二次验证方式" :disabled="authBusy || !!secondSendRemaining" @change="changeSecondChannel">
              <el-option v-for="channel in pending.channels" :key="channel" :value="channel" :label="channel === 'email' ? $lang.email : '手机'" />
            </el-select>
          </el-form-item>
          <el-form-item>
            <el-input v-model="secondCode" placeholder="二次验证码" label="二次验证码" autocomplete="one-time-code" :maxlength="6">
              <el-button slot="append" :disabled="authBusy || !!secondSendRemaining" @click="sendAlternativeSecond">{{ secondSendRemaining ? secondSendRemaining + ' 秒' : '发送二次验证码' }}</el-button>
            </el-input>
          </el-form-item>
        </template>
        <template v-else>
          <template v-if="loginMode === 'password'">
            <el-form-item key="username" prop="username">
              <el-input v-model="formLabelAlign.username" :placeholder="$lang.account_number" autocomplete="username" />
            </el-form-item>
            <el-form-item key="password" prop="password">
              <el-input v-model="formLabelAlign.password" :placeholder="$lang.password" autocomplete="current-password" show-password type="password" />
            </el-form-item>
          </template>
          <template v-else>
            <el-form-item key="email" prop="email">
              <el-input v-model.trim="formLabelAlign.email" placeholder="登录邮箱" label="登录邮箱" autocomplete="email" :disabled="authBusy" @input="clearEmailChallenge" />
            </el-form-item>
            <el-form-item key="emailCode" prop="emailCode">
              <el-input v-model="formLabelAlign.emailCode" placeholder="邮箱登录验证码" label="邮箱登录验证码" autocomplete="one-time-code" :maxlength="6">
                <el-button slot="append" :disabled="authBusy || !!emailSendRemaining" @click="sendEmailCode">{{ emailSendRemaining ? emailSendRemaining + ' 秒' : '发送登录验证码' }}</el-button>
              </el-input>
            </el-form-item>
          </template>
          <el-form-item v-show="formLabelAlignCaptcha && (loginMode === 'password' || !emailChallenge || !emailSendRemaining)" key="captcha" prop="captcha"
            :rules="{required: formLabelAlignCaptcha === 'image' && loginMode === 'password', message: $lang.enter_verification_code}">
            <captcha ref="formLabelAlignCaptcha" name="allow_login_admin_captcha" :username="captchaAccount"
              @payload="formLabelAlign.captcha_payload = $event" @update:isCaptcha="formLabelAlignCaptcha = $event"
              @update:is-captcha="formLabelAlignCaptcha = $event" v-model="formLabelAlign.captcha" />
          </el-form-item>
          <el-form-item v-if="loginMode === 'password' && needsPasswordCode" key="code" prop="code">
            <el-input v-model="formLabelAlign.code" :placeholder="$lang.enter_verification_code" autocomplete="one-time-code">
              <el-button slot="append" :disabled="changeBtnValue !== $lang.get_code || loginLoading" @click="sendCode">{{ changeBtnValue }}</el-button>
            </el-input>
          </el-form-item>
          <div v-if="loginMode === 'password'" class="password-options">
            <el-checkbox v-model="isRemember">{{ $lang.remember_password }}</el-checkbox>
            <el-link href="https://bbs.idcsmart.com/forum.php?mod=viewthread&amp;tid=176" target="view_window">{{ $lang.forget_password }}</el-link>
          </div>
        </template>
        <el-button class="login-submit" native-type="submit" type="primary" :loading="loginLoading || authBusy">
          {{ pending ? '确认登录' : $lang.login }}
        </el-button>
        <el-button v-if="pending" class="login-back" type="text" :disabled="authBusy || loginLoading" @click.prevent="backFromSecond">返回</el-button>
        <div v-else-if="passkeyEnabled || oauthProviders.length" class="login-shortcuts">
          <el-button v-if="passkeyEnabled" plain size="small" :disabled="authBusy || loginLoading" @click.prevent="loginWithPasskey">Passkey 登录</el-button>
          <a v-for="provider in oauthProviders" :key="provider.provider" class="el-button el-button--small is-plain" :href="oauthUrl(provider.provider)">{{ provider.label }}</a>
        </div>
      </el-form>
    </div>
  </div>
</div>
</template>

<legacy-template index="1">
<div class="captcha">
  <el-input v-if="driver === 'image'" v-model="captchaValue"></el-input>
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
    alternativeAuth = requireModule("alternative-auth"),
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
        captcha: h
      },
      data: function () {
        return {
          formLabelAlign: {
            username: "",
            password: "",
            email: "",
            emailCode: "",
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
          loginMode: 'password',
          emailEnabled: false,
          passkeyEnabled: false,
          oauthProviders: [],
          authBusy: false,
          emailChallenge: '',
          emailSendRemaining: 0,
          pending: null,
          secondChannel: '',
          secondCode: '',
          secondChallenge: '',
          secondSendRemaining: 0,
          isRemember: !1,
          prePath: "",
          loginLoading: !1,
          changeBtnValue: this.$lang.get_code,
          second_verify_admin: 0,
          second_verify_action_admin: []
        };
      },
      computed: {
        captchaAccount() { return this.loginMode === 'email' ? this.formLabelAlign.email : this.formLabelAlign.username; },
        needsPasswordCode() { return this.second_verify_admin === 1 && this.second_verify_action_admin.includes('login'); },
      },
      methods: {
        changeMode() {
          this.$refs.loginFormRef.clearValidate();
          this.refreshCaptcha();
        },
        refreshCaptcha() {
          this.$nextTick(() => this.$refs.formLabelAlignCaptcha?.getVerify(true));
        },
        clearEmailChallenge() {
          if (this.emailChallenge) this.refreshCaptcha();
          this.emailChallenge = this.formLabelAlign.emailCode = '';
        },
        changeSecondChannel() {
          this.secondChallenge = this.secondCode = '';
        },
        backFromSecond() {
          this.pending = null;
          clearInterval(this.secondSendRemainingTimer);
          this.secondSendRemaining = 0;
          this.changeSecondChannel();
          this.refreshCaptcha();
        },
        oauthUrl(provider) {
          return alternativeAuth.adminPrefix() + '/auth/oauth/' + encodeURIComponent(provider);
        },
        async alternativeRequest(action, method = 'GET', data) {
          const auth = await alternativeAuth.loadAuth();
          return auth.request(alternativeAuth.adminPrefix() + '/auth/' + action, method, data);
        },
        async loadLoginMethods() {
          try {
            const {data} = await this.alternativeRequest('methods');
            this.emailEnabled = data.email_code;
            this.passkeyEnabled = data.passkey && !!window.PublicKeyCredential && window.isSecureContext;
            this.oauthProviders = data.oauth || [];
          } catch (error) { this.$message.error(error.message); }
        },
        async oauthResult() {
          const url = new URL(location.href);
          const result = url.searchParams.has('oauth_result');
          const failed = url.searchParams.has('oauth_error');
          if (!result && !failed) return;
          url.searchParams.delete('oauth_result');
          url.searchParams.delete('oauth_error');
          history.replaceState(history.state, '', url);
          if (failed) this.$message.error('第三方登录失败');
          if (result) await this.runAlternative(async () => this.acceptAlternative(await this.alternativeRequest('oauth-result')));
        },
        async runAlternative(run) {
          if (this.authBusy || this.loginLoading) return;
          this.authBusy = true;
          try { await run(); }
          catch (error) { this.$message.error(error.name === 'NotAllowedError' ? '操作已取消' : error.message); }
          finally { this.authBusy = false; }
        },
        countdown(property, seconds) {
          clearInterval(this[property + 'Timer']);
          this[property] = Number(seconds) || 60;
          this[property + 'Timer'] = setInterval(() => {
            if (--this[property] <= 0) clearInterval(this[property + 'Timer']);
          }, 1000);
        },
        sendEmailCode() {
          return this.runAlternative(async () => {
            const {email, captcha, captcha_payload} = this.formLabelAlign;
            if (!email) throw new Error('请输入登录邮箱');
            if ((this.formLabelAlignCaptcha === 'image' && !captcha) ||
                (this.formLabelAlignCaptcha === 'geetest' && !captcha_payload)) {
              this.$refs.formLabelAlignCaptcha.openWidget();
              throw new Error(this.$lang.enter_verification_code);
            }
            try {
              const response = await this.alternativeRequest('email-send', 'POST', {email, username: email, captcha, captcha_payload});
              this.emailChallenge = response.data.challenge;
              this.countdown('emailSendRemaining', response.data.retry_after);
              if (this.formLabelAlignCaptcha) this.refreshCaptcha();
              this.$message.success(response.msg);
            } catch (error) {
              if (error.result?.require_captcha === true || this.formLabelAlignCaptcha) this.refreshCaptcha();
              throw error;
            }
          });
        },
        sendAlternativeSecond() {
          return this.runAlternative(async () => {
            const {data} = await this.alternativeRequest('second-send', 'POST', {pending: this.pending.pending, channel: this.secondChannel});
            this.secondChallenge = data.challenge;
            this.countdown('secondSendRemaining', data.retry_after);
          });
        },
        loginWithPasskey() {
          return this.runAlternative(async () => {
            const auth = await alternativeAuth.loadAuth();
            await auth.load('/vendor/simplewebauthn/browser.min.js?v=13.3.0');
            const {data} = await this.alternativeRequest('passkey-options', 'POST');
            const credential = await window.SimpleWebAuthnBrowser.startAuthentication({optionsJSON: data.publicKey});
            await this.acceptAlternative(await this.alternativeRequest('passkey-verify', 'POST', {challenge: data.challenge, credential}));
          });
        },
        async acceptAlternative(response) {
          if (response.data?.second_required) {
            this.pending = response.data;
            this.secondChannel = this.pending.channels[0];
            this.changeSecondChannel();
          } else {
            await this.finishLogin(response);
          }
        },
        login() {
          if (this.loginLoading || this.authBusy) return;
          if (this.pending) return this.runAlternative(async () => {
            if (!this.secondChallenge || !this.secondCode) throw new Error(this.$lang.enter_verification_code);
            await this.acceptAlternative(await this.alternativeRequest('second-verify', 'POST', {
              pending: this.pending.pending, challenge: this.secondChallenge, code: this.secondCode,
            }));
          });
          if (this.loginMode === 'email') return this.runAlternative(async () => {
            if (!this.emailChallenge || !this.formLabelAlign.emailCode) throw new Error(this.$lang.enter_verification_code);
            const response = await this.alternativeRequest('email-verify', 'POST', {
              challenge: this.emailChallenge, code: this.formLabelAlign.emailCode,
            });
            this.clearEmailChallenge();
            await this.acceptAlternative(response);
          });
          return this.passwordLogin();
        },
        async passwordLogin() {
          const valid = await this.$refs.loginFormRef.validate().catch(() => false);
          if (!valid || this.loginLoading || this.authBusy || this.loginMode !== 'password') return;
          const {username, password, code, captcha, captcha_payload} = this.formLabelAlign;
          if (this.formLabelAlignCaptcha === 'geetest' && !captcha_payload) {
            this.$refs.formLabelAlignCaptcha.openWidget();
            this.$message.error(this.$lang.enter_verification_code);
            return;
          }
          this.loginLoading = true;
          try {
            const {data} = await o.g({username, password, code, captcha, captcha_payload});
            if ([200, 307].includes(data.status)) return await this.finishLogin(data);
            if (data.require_captcha === true || this.formLabelAlignCaptcha) this.$refs.formLabelAlignCaptcha.getVerify(data.require_captcha === true);
            this.$message.error(data.msg);
            if (data.status === 1001) location.href = data.data.url;
          } catch {
            if (this.formLabelAlignCaptcha) this.refreshCaptcha();
          } finally { this.loginLoading = false; }
        },
        async finishLogin(response) {
          const {rule, user, user_tastes} = response.data;
          this.$message({message: response.msg, duration: 1000, type: 'success'});
          for (const menu of rule || []) {
            if (menu.list?.some(item => item.list ? item.list.some(child => child.url === this.prePath) : item.url === this.prePath)) {
              menu.active = true;
              localStorage.setItem('activeNav', JSON.stringify(menu.list));
            }
          }
          localStorage.setItem('menuList', JSON.stringify(rule));
          localStorage.setItem('userInfo', JSON.stringify(user));
          localStorage.setItem('token', 'success');
          if (user_tastes) localStorage.setItem('userTastes', user_tastes.ticket_refresh);
          await this.getCommonData();
          this.getSystemInfo();
          if (localStorage.getItem('lang_first') === 'false') {
            const {data} = await c.b();
            const language = data.data.user.language;
            if (language !== localStorage.getItem('zjmf_lang_type')) {
              const langs = JSON.parse(localStorage.getItem('zjmf_cw_lang_obj'));
              const selected = langs.find(item => item.display_flag === language);
              if (selected) {
                localStorage.setItem('zjmf_lang_country_imgUrl', selected.country_imgUrl);
                localStorage.setItem('zjmf_lang_type', selected.display_flag);
                localStorage.setItem('zjmf_lang_file_name', selected.file_name);
              }
              if (this.prePath && this.prePath !== '/forbidden') {
                localStorage.setItem('prePath', this.prePath);
                location.reload();
                return;
              }
            }
          }
          this.$router.push(this.prePath && !['/forbidden', '/login'].includes(this.prePath) ? this.prePath : {name: 'home'});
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
        async getCommonData() {
          const {data} = await o.b();
          if (data.status === 200) {
            localStorage.setItem('limit', data.per_page_limit);
            sessionStorage.setItem('domain', data.data.domain);
          }
        },
        countDown() {
          let remaining = 60;
          this.changeBtnValue = remaining + this.$lang.again_after;
          this.timer = setInterval(() => {
            if (--remaining > 0) this.changeBtnValue = remaining + this.$lang.again_after;
            else { clearInterval(this.timer); this.changeBtnValue = this.$lang.get_code; }
          }, 1000);
        },
        async loginPage() {
          const {data} = await o.a();
          if (data.status !== 200) return this.$message.error(data.msg);
          this.second_verify_admin = parseInt(data.data.second_verify_admin);
          this.second_verify_action_admin = data.data.second_verify_action_admin || [];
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
        this.loadLoginMethods();
      },
      mounted() { this.oauthResult(); },
      beforeDestroy() {
        clearInterval(this.timer);
        clearInterval(this.emailSendRemainingTimer);
        clearInterval(this.secondSendRemainingTimer);
      },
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
  display: flex;
  justify-content: center;
  align-items: safe center;
  min-height: 100%;
  padding: 24px 16px;
  box-sizing: border-box;
  background: url(../img/log_bj.7ac0a826.jpg) center / cover no-repeat;
}
.log_file { width: 440px; max-width: 100%; }
.log_img { text-align: center; margin-bottom: 20px; }
.log_form { background-color: #fff; padding: 36px; border-radius: 4px; }
.log_head { color: #333; font-weight: 400; margin: 0 0 24px; text-align: center; }
.alert_success { color: #3c763d; background-color: #dff0d8; }
.alert_text { font-size: 14px; padding: 12px; margin: 0 0 16px; border-radius: 4px; }
.password-options { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 8px; margin-bottom: 20px; }
.login-submit { width: 100%; height: 40px; }
.login-back { display: block; margin: 10px auto 0; }
.login-shortcuts { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 18px; }
.login-shortcuts .el-button { margin: 0; text-decoration: none; }
::v-deep .el-button--primary { background-color: #007bfc; border-color: #007bfc; }
@media (max-width: 420px) { .log_form { padding: 24px 16px; } }
</style>
