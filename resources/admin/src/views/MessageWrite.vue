<template>
<div class="box">
  <h2 style="font-size: 24px">{{ $lang.marketing_push }}</h2>
  <el-divider></el-divider>
  <el-row class="mb-20">
    <el-col class="flexc" :span="24">
      <span class="mr-20">{{ $lang.push_way }}</span>
      <el-checkbox-group v-model="formData.send_mothod">
        <el-checkbox v-for="(e, s) in sendTypeOptions" :key="s" :label="e.name">{{ e.value }}&#32;</el-checkbox>
      </el-checkbox-group>
    </el-col>
  </el-row>
  <el-row class="mb-20" type="flex" justify="center">
    <el-col class="max-1366" :span="20">
      <div class=" wrapper__from mb-10" :data-title='$lang.receive_the_customer + "" + (userList.length || "0") + $lang.a_customer'>
        <div class="customers-box">
          <el-tag v-for="(e, s) in userList" :key="s" class="mr-10 mb-10" closable="" type="info" size="mini" @close="tagClose(e, s)">&#32;{{ e.username }}{{ e.mobile ? "-" + e.mobile : "" }}-&lt;{{ e.email }}&gt; </el-tag>
        </div>
      </div>
    </el-col>
  </el-row>
  <el-row class="mb-20" type="flex" justify="center">
    <el-col v-if='formData.send_mothod.includes("system")' class="max-1366" :span="20">
      <div class="wrapper__from mb-10" :data-title="$lang.site_message_content">
        <div class="email-box">
          <el-form :label-width="labelWidth">
            <el-form-item :label="$lang.title">
              <span slot="label"><span style="color: #f00">*</span>&#32;{{ $lang.title }}&#32;</span>
              <el-input size="small" v-model="formData.system_subject"></el-input>
            </el-form-item>
            <el-form-item style="margin-bottom: 0 !important" label="">
              <el-upload ref="attachment" :file-list="attachmentfileList" :action="attachmentAction" :before-upload="attachmentBeforeUpload" :on-success="attachmentSuccessUpload" :before-remove="handleRemove" with-credentials="" multiple="" name="file" accept=".png,.jpg,.jpeg,.doc,.gif,.docx,.xls,.xlsx,.ppt,.pptx,.pps,.pdf,.key,.numbers,.pages,.xml,.odt,.swf,.gz,.tgz,.bz,.bz2,.tbz,.zip,.rar,.tar.,txt,.php,.html,.htm,.js,.css,.vcf,.rtf,.rtfd,.py,.java,.rb,.sh,.pl,.sql">
                <span class="addFile">{{ $lang.add_attachment }}</span>
                <div class="el-upload__tip" slot="tip">{{ $lang.upload_size_hint }}</div>
              </el-upload>
            </el-form-item>
            <el-form-item :label="$lang.straight_matter">
              <tinymce-editor ref="editorRef1" :height="400" v-model="formData.system_message"></tinymce-editor>
            </el-form-item>
          </el-form>
        </div>
      </div>
    </el-col>
  </el-row>
  <el-row class="mb-20" type="flex" justify="center">
    <el-col v-if='formData.send_mothod.includes("mobile")' class="max-1366" :span="20">
      <div class="wrapper__from mb-10" :data-title="$lang.message_content">
        <div class="message-box">
          <el-form :label-width="labelWidth">
            <el-form-item :label="$lang.sms_template">
              <el-select style="width: 50%" size="small" @change="changeSMS" v-model="formData.msgid">
                <el-option v-for="(t, e) in messageTemplate" :key="e" :label="t.title" :value="t.id"></el-option>
              </el-select>
            </el-form-item>
            <el-form-item :label="$lang.message_content">
              <el-input type="textarea" :rows="4" disabled="" v-model="smsContent"></el-input>
            </el-form-item>
          </el-form>
        </div>
      </div>
    </el-col>
  </el-row>
  <el-row type="flex" justify="center">
    <el-col v-if='formData.send_mothod.includes("email")' class="max-1366" :span="20">
      <div class="wrapper__from mb-10" :data-title="$lang.mail_content">
        <div class="email-box">
          <el-form :label-width="labelWidth">
            <el-form-item :label="$lang.theme">
              <span slot="label"><span style="color: #f00">*</span>&#32;{{ $lang.theme }}&#32;</span>
              <el-input size="small" v-model="formData.email_subject"></el-input>
            </el-form-item>
            <el-form-item style="margin-bottom: 0 !important" label="">
              <el-upload ref="attachmentEmail" :file-list="emailfileList" :action="attachmentAction" :before-upload="attachmentBeforeUploadEmail" :on-success="emailSuccessUpload" :before-remove="handleEmailRemove" with-credentials="" multiple="" name="file" accept=".png,.jpg,.jpeg,.doc,.gif,.docx,.xls,.xlsx,.ppt,.pptx,.pps,.pdf,.key,.numbers,.pages,.xml,.odt,.swf,.gz,.tgz,.bz,.bz2,.tbz,.zip,.rar,.tar.,txt,.php,.html,.htm,.js,.css,.vcf,.rtf,.rtfd,.py,.java,.rb,.sh,.pl,.sql">
                <span class="addFile">{{ $lang.add_attachment }}</span>
                <div class="el-upload__tip" slot="tip">{{ $lang.upload_size_hint }}</div>
              </el-upload>
            </el-form-item>
            <el-form-item :label="$lang.straight_matter">
              <tinymce-editor ref="editorRef" :height="400" :insertTxt="insertTxt" v-model="formData.email_message"></tinymce-editor>
              <div style="display: flex; justify-content: flex-end; margin-top: 10px">
                <el-button size="mini" type="primary" @click="emailPreview">{{ $lang.mail_preview }}</el-button>
              </div>
            </el-form-item>
            <el-form-item :label="$lang.available_parameters">
              <el-row class="available-arg">
                <el-col v-for="(e, s) in baseArgs" :key='s + "c"'>
                  <span style="font-weight: 700; font-size: 14px">{{ e.name }}</span>
                  <el-col v-for="(e, s) in e.list" :key='s + "b"'>
                    <el-col :xs="24" :sm="12">
                      <span>{{ e.name }}</span>
                    </el-col>
                    <el-col :xs="24" :sm="12">
                      <span style="cursor: pointer" @click="($event.stopPropagation(), insertTxt = e.arg)">{{ e.arg }}</span>
                    </el-col>
                  </el-col>
                </el-col>
              </el-row>
            </el-form-item>
          </el-form>
        </div>
      </div>
    </el-col>
  </el-row>
  <el-row type="flex" justify="center">
    <el-col class="max-1366" :span="20" :offset="2">
      <el-form :label-width="labelWidth">
        <el-form-item :label="$lang.send_frequency">&#32;{{ $lang.to_furnish }}{{ userList.length }}{{ $lang.every_batch_send_a_message }}&#32;<el-input-number style="width: 80px" size="small" :min="1" :controls="false" :precision="0" v-model="formData.batch_num"></el-input-number>&#32;{{ $lang.every_article }}&#32;<el-input-number style="width: 80px" size="small" :min="1" :controls="false" :precision="0" v-model="formData.delay_time"></el-input-number>&#32;{{ $lang.send_a_batch_in_seconds }}&#32;</el-form-item>
        <el-form-item :label="$lang.message_type">
          <span slot="label"><span style="color: #f00">*</span>&#32;{{ $lang.message_type }}&#32;</span>
          <el-radio-group v-model="formData.is_market">
            <el-radio :label="1">{{ $lang.marketing_information }}</el-radio>
            <el-radio :label="0">{{ $lang.general_information }}</el-radio>
          </el-radio-group>
        </el-form-item>
        <el-form-item :label="$lang.send_repeatedly">
          <span slot="label">&#32;{{ $lang.send_repeatedly }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><span>{{ $lang.send_repeatedly_hint }}</span><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
          <el-radio-group v-model="formData.repeat_sent">
            <el-radio :label="1">{{ $lang.yes }}</el-radio>
            <el-radio :label="0">{{ $lang.fou }}</el-radio>
          </el-radio-group>
        </el-form-item>
      </el-form>
    </el-col>
  </el-row>
  <div class="bottomOperationAdd">
    <el-col class="max-1366" :span="20">
      <el-button :disabled="0 === userList.length || 0 === userNum" size="small" type="primary" :loading="sendLoading" @click="submit">{{ $lang.send_message }}&#32;</el-button>
    </el-col>
  </div>
</div>
</template>

<script>
// Baseline module 0c75 in js/MessageWrite~31ecd969.7dbcb38a.js:1:93
export default function (t, e, a) {
  "use strict";

  a.r(e);
  var s = __adminRender0,
    n = __adminStaticRenderFns0,
    r = (a("4de4"), a("c740"), a("4160"), a("caad"), a("a434"), a("2532"), a("159b"), a("5530")),
    i = (a("96cf"), a("1da1")),
    l = a("0fe6"),
    o = {
      metaInfo: {
        title: window.zjmf_cw_lang.marketing_push
      },
      data: function () {
        return {
          sendLoading: !1,
          labelWidth: window.document.body.clientWidth > 768 ? "80px" : null,
          smsContent: "",
          userList: [],
          query: {},
          messageTemplate: [],
          emailContent: "",
          insertTxt: "",
          baseArgs: [],
          userNum: 0,
          formData: {
            send_mothod: ["system"],
            send_type: "",
            clients: [],
            email_subject: "",
            email_message: '<!DOCTYPE html><html xmlns="http://www.w3.org/1999/xhtml"><head><meta http-equiv="Content-Type" content="text/html; charset=UTF-8" /><meta name="viewport" content="width=device-width, initial-scale=1.0" /></head><body style="margin: 0; padding: 0;"><table style="height: 100vh;" width="100%" cellspacing="0" cellpadding="0"><tbody><tr><td style="position: relative;"><table style="margin: 0px; padding: 0px; border-collapse: collapse; width: 70vw; height: 100vh; position: absolute; top: 0; left: 15%;" cellspacing="0" cellpadding="0" align="center"><tbody><tr><td style="margin: 0px; padding: 0px; position: relative; width: 100%; height: 360px; background-color: #142467;"><span style="margin: 0px; padding: 0px; display: inline-block; position: absolute; bottom: 0; margin-left: 2%; width: 98%; height: 50px; background-color: #007bfc; box-sizing: border-box;">&nbsp;</span></td></tr><tr><td style="margin: 0px; padding: 0px; position: relative; flex: 1 1 0%; height: 506px;"><span style="margin: 0px; padding: 0px; display: inline-block; position: absolute; bottom: 0; left: 50%; width: 50%; height: 50px; background-color: #007bfc; box-sizing: border-box;">&nbsp;</span></td></tr><tr><td style="margin: 0px; padding: 0px; position: relative; width: 100%; height: 80px; background-color: #1d1f2e;">&nbsp;</td></tr></tbody></table><table style="margin: 0px; padding: 0px; border-collapse: collapse; width: 60vw; height: 100vh; position: absolute; top: 0; left: 20%;" cellspacing="0" cellpadding="0" align="center">\x3c!-- 邮件标题 --\x3e<tbody><tr style="margin: 0; padding: 0; height: 160px;"><td style="margin: 0px; padding: 0px; height: 160px; text-align: center;"><span style="margin: 0; padding: 0; display: inline-block; font-size: 32px; width: 128px; font-family: MicrosoftYaHei; letter-spacing: 0px; color: #ffffff; float: left; white-space: nowrap;"> <span style="margin: 0; padding: 0; display: inline-block; font-size: 32px; width: 128px;">&nbsp;</span></span></td></tr>\x3c!-- 邮件内容 --\x3e<tr style="margin: 0; padding: 0; height: 724px;"><td style="margin: 0px; padding: 50px 5%; font-size: 14px; box-sizing: border-box; min-height: 724px; background: #fff; box-shadow: 0px 0px 8px 0px rgba(117, 117, 117, 0.48); border-radius: 2px; line-height: 27px; color: #333333; vertical-align: initial;">&nbsp;</td></tr></tbody></table></td></tr></tbody></table></body></html>',
            email_attachments: [],
            system_subject: "",
            system_message: "",
            system_attachments: [],
            msgid: void 0,
            batch_num: 30,
            delay_time: 10,
            is_market: 0,
            repeat_sent: 0
          },
          sendTypeOptions: [],
          attachmentfileList: [],
          emailfileList: [],
          attachmentAction: this.$baseUrl + "/upload_file"
        };
      },
      methods: {
        emailPreview: function () {
          var t = {
            title: this.formData.email_subject,
            userList: this.userList,
            content: this.formData.email_message,
            time: this.$moment().format("YYYY-MM-DD HH:mm:ss")
          };
          localStorage.setItem("emailPreviewObj", JSON.stringify(t));
          var e = this.$router.resolve({
            name: "EmailPreview"
          });
          window.open(e.href, "_blank");
        },
        submit: function () {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function e() {
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  if (0 !== t.formData.send_mothod.length) {
                    e.next = 3;
                    break;
                  }
                  return t.$message.error(t.$lang.please_select_push_mode), e.abrupt("return");
                case 3:
                  if (0 === t.formData.is_market || 1 === t.formData.is_market) {
                    e.next = 6;
                    break;
                  }
                  return t.$message.error(t.$lang.please_select_message_type), e.abrupt("return");
                case 6:
                  if (!t.formData.send_mothod.includes("system") || t.formData.system_subject) {
                    e.next = 9;
                    break;
                  }
                  return t.$message.error(t.$lang.title_cannot_be_empty), e.abrupt("return");
                case 9:
                  if (!t.formData.send_mothod.includes("email") || t.formData.email_subject) {
                    e.next = 12;
                    break;
                  }
                  return t.$message.error(t.$lang.title_cannot_be_empty_mail), e.abrupt("return");
                case 12:
                  t.$confirm(t.$lang.whether_to + "".concat(t.userList.length) + t.$lang.send_message_to_customer_confirm, t.$lang.message_routing, {
                    confirmButtonText: t.$lang.confirm,
                    cancelButtonText: t.$lang.cancel,
                    type: "warning"
                  }).then(function () {
                    t.formData.send_type = t.query.send_type, t.formData.clients = t.userList;
                    var e = Object(r["a"])({}, t.formData),
                      a = "";
                    "clients_and_host" == t.formData.send_type ? t.formData.clients.forEach(function (t) {
                      var e = t.id + ":" + t.host_id + ",";
                      a += e;
                    }) : t.formData.clients.forEach(function (t) {
                      a += t.id + ",";
                    }), e.clients = a, t.sendLoading = !0, Object(l["e"])(e).then(function (e) {
                      200 !== e.data.status ? (t.$message.error(e.data.msg), t.sendLoading = !1) : (t.$message.success(e.data.msg), t.$router.push({
                        name: "MarketingPush"
                      }), t.sendLoading = !1);
                    });
                  }).catch(function () {
                    t.$message.info(data.data.msg), t.sendLoading = !1;
                  });
                case 13:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        handleRemove: function (t) {
          var e = this.formData.system_attachments.findIndex(function (e) {
            return e === t.response.data.savename;
          });
          -1 !== e ? this.formData.system_attachments.splice(e, 1) : this.$message.error(this.$lang.not_uploaded_successfully);
        },
        handleEmailRemove: function (t) {
          var e = this.formData.email_attachments.findIndex(function (e) {
            return e === t.response.data.savename;
          });
          -1 !== e ? this.formData.email_attachments.splice(e, 1) : this.$message.error(this.$lang.not_uploaded_successfully);
        },
        attachmentBeforeUpload: function (t) {
          var e = t.size / 1024 / 1024 < 10;
          return e || (this.$message.error(this.$lang.file_size_over_ten_mb), this.$refs.attachment.clearFiles()), e;
        },
        attachmentBeforeUploadEmail: function (t) {
          var e = t.size / 1024 / 1024 < 10;
          return e || (this.$message.error(this.$lang.file_size_over_ten_mb), this.$refs.attachmentEmail.clearFiles()), e;
        },
        attachmentSuccessUpload: function (t, e, a) {
          if (200 !== t.status) return this.formData.system_attachments = [], this.$message.error(t.msg), this.$refs.attachment.clearFiles(), !1;
          this.formData.system_attachments.push(t.data.savename);
        },
        emailSuccessUpload: function (t, e, a) {
          if (200 !== t.status) return this.formData.email_attachments = [], this.$message.error(t.msg), this.$refs.attachmentEmail.clearFiles(), !1;
          this.formData.email_attachments.push(t.data.savename);
        },
        changeSMS: function (t) {
          var e = this;
          this.messageTemplate.filter(function (a) {
            a.id === t && (e.smsContent = a.content);
          });
        },
        getSendMethod: function () {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function e() {
            var a, s;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(l["b"])();
                case 2:
                  a = e.sent, s = a.data, t.sendTypeOptions = s.data.send_method;
                case 5:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        getData: function () {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function e() {
            var a, s;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(l["c"])(t.query.send_type);
                case 2:
                  if (a = e.sent, s = a.data, 200 === s.status) {
                    e.next = 6;
                    break;
                  }
                  return e.abrupt("return", !1);
                case 6:
                  t.messageTemplate = s.templates;
                case 7:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        searchlist: function () {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function e() {
            var a, s;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(l["d"])(t.query);
                case 2:
                  a = e.sent, s = a.data, t.userNum = s.client_count, t.userList = s.data;
                case 6:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        tagClose: function (t, e) {
          this.userList.splice(e, 1);
        },
        getBaseArg: function () {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function e() {
            var a, s;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(l["a"])(t.query.send_type);
                case 2:
                  if (a = e.sent, s = a.data, 200 === s.status) {
                    e.next = 6;
                    break;
                  }
                  return e.abrupt("return", !1);
                case 6:
                  t.baseArgs = s.data;
                case 7:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        }
      },
      created: function () {
        // An absent or empty saved query is the normal first visit; parsing "" threw.
        try {
          this.query = JSON.parse(localStorage.getItem("yxquery") || "null") || {};
        } catch (error) {
          this.query = {};
        }
        this.searchlist(), this.getData(), this.getBaseArg(), this.getSendMethod();
      }
    },
    c = o,
    m = (a("ad2b"), a("2877")),
    d = Object(m["a"])(c, s, n, !1, null, "4c3f0376", null);
  e["default"] = d.exports;
}
</script>

<style scoped data-scope="data-v-4c3f0376">
::v-deep {
  -webkit-box-sizing: border-box;
  box-sizing: border-box;
}
.box {
  height: calc(100vh - 210px) !important;
  overflow-y: auto;
  overflow-x: hidden;
  font-size: 12px;
}
.box .title {
  font-size: 16px;
  color: #333;
  font-weight: 700;
}
.box .customers-box {
  -webkit-box-sizing: border-box;
  box-sizing: border-box;
  max-height: 107px;
  width: 100%;
}
.box .customers-box,.box .email-box,.box .message-box {
  width: 100%;
  min-height: 120px;
  border: 1px solid #eee;
  border-radius: 3px;
  padding: 10px;
}
.box .customers-box {
  overflow-y: auto;
}
.box .email-box {
  min-height: 400px;
}
.box .email-box .available-arg {
  min-height: 120px;
  max-height: 500px;
  border: 1px solid #eee;
  border-radius: 3px;
  overflow-y: auto;
  padding: 10px;
}
.box .email-box::v-deep .el-form-item__content {
  line-height: 30px !important;
}
.box::v-deep .el-upload__tip {
  display: inline-block;
  color: #999;
  margin-top: 0;
}
.addFile {
  font-size: 14px;
  color: #409eff;
  -webkit-transition: all .2s;
  transition: all .2s;
  margin-right: 15px;
}
.addFile:hover {
  -webkit-box-shadow: inset 0 -1px 0 #409eff;
  box-shadow: inset 0 -1px 0 #409eff;
}
</style>
