<template>
<div class="emailedit">
  <h2>{{ emailForm.name }}</h2>
  <el-divider></el-divider>
  <el-row>
    <el-col :span="12" :offset="6" :xs="{   span: 24,   offset: 0 }">
      <el-form ref="emailFormRef" :model="emailForm" :rules="emailFormRules" :label-width="labelWidth">
        <el-form-item :label="$lang.attachment">
          <el-upload :action="attachmentAction" :file-list="attachmentfileList" :before-upload="beforeUpload" :on-success="uploadSuccess" :on-remove="uploadRemove" multiple="" :limit="5" with-credentials="" name="file">
            <el-button size="small" type="primary" icon="el-icon-upload">{{ $lang.click_upload }}</el-button>
            <div class="el-upload__tip" slot="tip">{{ $lang.upload_file_one_mb }}</div>
          </el-upload>
        </el-form-item>
        <el-form-item :label="$lang.whether_to_disable">
          <el-radio-group v-model="emailForm.disabled">
            <el-radio-button label="0">{{ $lang.not_disabled }}</el-radio-button>
            <el-radio-button label="1">{{ $lang.forbidden }}</el-radio-button>
          </el-radio-group>
        </el-form-item>
      </el-form>
    </el-col>
  </el-row>
  <el-divider></el-divider>
  <div v-for="item in emailForm.child" :key="item.id" class="emailedit_module">
    <div class="mb-10">{{ item.language ? item.language : $lang.the_default }}{{ $lang.versions }}</div>
    <el-input size="small" :placeholder="$lang.enter_content" v-model="item.subject"></el-input>
    <tinymce-editor ref="editorRef" :height="700" @focus="activeEditorId = item.id" template-images v-model="item.message"></tinymce-editor>
    <bot-template-editor :template-id="item.id" />
  </div>
  <el-row>
    <el-col class="tac" :span="24">
      <el-button size="small" type="primary" :loading="btnLoading" @click="submitForm">{{ $lang.submit }}</el-button>
      <el-button size="small" @click="goBack">{{ $lang.get_back }}</el-button>
    </el-col>
  </el-row>
  <h4>{{ $lang.mergeable_region }}</h4>
  <div class="emailedit_baseArgs">
    <el-row v-for="(t, n) in base_args" :key="n">
      <el-col :xs="8" :md="4">{{ t.name }}</el-col>
      <el-col :xs="16" :md="20">
        <span class="cursor-pointer" @click="argHandleClick(t.arg)">{{ t.arg }}</span>
      </el-col>
    </el-row>
  </div>
</div>
</template>

<script>
// Baseline module 45d6 in js/EmailEdit~31ecd969.5606c279.js:1:1626
export default function (e, t, a) {
  "use strict";

  a.r(t);
  a("99af");
  a("4160");
  a("b0c0");
  a("159b");
  var n = __adminRender0,
    r = __adminStaticRenderFns0,
    l = a("2f11"),
    botTemplateEditor = a("bot-template-editor"),
    s = {
      components: {BotTemplateEditor: botTemplateEditor.default},
      metaInfo: {
        title: window.zjmf_cw_lang.mail_editing
      },
      data: function () {
        return {
          type: this.$route.query.type ? this.$route.query.type : "",
          labelWidth: window.document.body.clientWidth > 768 ? "150px" : null,
          emailId: "",
          emailForm: {},
          base_args: [],
          emailFormRules: {
            fromname: [{
              required: !0,
              message: this.$lang.please_enter_the_sender_name,
              trigger: "blur"
            }]
          },
          attachmentAction: this.$baseUrl + "/upload_file",
          uploadImgUrl: this.$baseUrl + "/upload_image",
          attachmentfileList: [],
          btnLoading: !1,
          activeEditorId: null
        };
      },
      methods: {
        getId: function () {
          this.emailId = this.$route.query.id;
        },
        async getData() {
          const { data } = await Object(l["h"])(this.emailId);
          if (data.status !== 200) return false;
          this.emailForm = data.emailtemplate;
          this.emailForm.fromemail = undefined;
          this.base_args = (data.base_args || []).concat(data.client_args || []).concat(data.combine || []);
          this.attachmentfileList = [];
          (data.emailtemplate.attachments || []).forEach(attachment => {
            this.attachmentfileList.push({ name: attachment.savename, url: attachment.url });
          });
        },
        beforeUpload: function (e) {
          var t = e.size / 1024 / 1024 < 1;
          return t || this.$message.error(this.$lang.upload_file_one_mb_error), t;
        },
        uploadSuccess: function (e, t, a) {
          this.attachmentfileList = a;
        },
        uploadRemove: function (e, t) {
          this.attachmentfileList = t;
        },
        submitForm() {
          this.$refs.emailFormRef.validate(async valid => {
            if (!valid) return false;
            this.emailForm.subject = [];
            this.emailForm.message = [];
            this.emailForm.child.forEach(template => {
              this.emailForm.subject[template.id] = template.subject;
              this.emailForm.message[template.id] = template.message;
            });
            this.emailForm.file = [];
            (this.attachmentfileList || []).forEach(attachment => {
              this.emailForm.file.push(attachment.response ? attachment.response.data.savename : attachment.name);
            });
            this.emailForm.attachments = undefined;
            this.emailForm.child = [];
            const payload = this.$qs.stringify(this.emailForm);
            this.btnLoading = true;
            const { data } = await Object(l["g"])(payload);
            if (data.status !== 200) {
              this.$message.error(data.msg);
              this.getData();
            } else {
              this.$message.success(data.msg);
              this.$router.push("/email-list");
            }
            this.btnLoading = false;
          });
        },
        argHandleClick: function (variable) {
          const editors = this.$refs.editorRef || [];
          const index = this.emailForm.child.findIndex(item => item.id === this.activeEditorId);
          (editors[index] || editors[0])?.insertVariable(variable);
        },
        goBack: function () {
          this.$router.go(-1);
        },
        resetForm: function () {
          this.$refs.emailFormRef.resetFields(), (this.emailForm.child || []).forEach(function (e) {
            e.subject = "", e.message = "";
          });
        }
      },
      created: function () {
        this.getId(), this.getData();
      }
    },
    o = s,
    c = (a("f1b0"), a("2877")),
    u = Object(c["a"])(o, n, r, !1, null, "bfadcfdc", null);
  t["default"] = u.exports;
}
</script>

<style scoped data-scope="data-v-bfadcfdc">
.emailedit_module {
  margin-bottom: 20px;
}
.emailedit_module .el-input {
  margin-bottom: 10px;
}
.emailedit_module::v-deep .ql-editor {
  height: 250px;
}
.emailedit_baseArgs {
  border: 1px solid #ccc;
}
.emailedit_baseArgs .el-row {
  margin-bottom: 5px;
}
::v-deep .el-upload-list {
  display: inline-block;
}
</style>
