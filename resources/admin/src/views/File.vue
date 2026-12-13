<template>
<div>
  <h2>{{ isAdd ? $lang.add_file : $lang.edit_file }}</h2>
  <div>
    <el-form ref="elForm" :model="formData" :rules="rules" size="medium" label-width="120px">
      <el-form-item v-if="isEdit" :label="$lang.file_classify">
        <span>{{ formData.category }}</span>
      </el-form-item>
      <el-form-item :label="$lang.file_type" prop="type">
        <el-select :style='{   width: "260px" }' :placeholder="$lang.select_file_type" clearable="" v-model="formData.type">
          <el-option v-for="(e, a) in pageData.type" :key="a" :label="e.name" :value="e.id.toString()" :disabled="e.disabled"></el-option>
        </el-select>
      </el-form-item>
      <el-form-item :label="$lang.title" prop="title">
        <el-input :key="key" :style='{   width: "260px" }' :placeholder="$lang.enter_title" clearable="" v-model="formData.title"></el-input>
      </el-form-item>
      <el-form-item :label="$lang.describe" prop="description">
        <el-input :style='{   width: "260px" }' type="textarea" :placeholder="$lang.enter_describe" :autosize="{   minRows: 5,   maxRows: 5 }" v-model="formData.description"></el-input>
      </el-form-item>
      <el-form-item v-if="isAdd || showUpload" :label="$lang.upload_files" prop="filetype">
        <el-radio-group size="medium" v-model="formData.filetype">
          <el-radio v-for="(a, t) in filetypeOptions" :key="t" :label="a.value" :disabled="a.disabled">{{ a.label }}</el-radio>
        </el-radio-group>
      </el-form-item>
      <template v-if="isEdit &amp;&amp; !showUpload">
        <el-form-item :label="$lang.upload_files">
          <div class="file_main">
            <div>
              <img v-if='"1" === formData.type' style="margin-bottom: -5px" src="img/zip.b39f9e2a.svg" alt="" width="50px">
              <img v-if='"2" === formData.type' style="margin-bottom: -5px" src="img/pic.76b2a05b.svg" alt="" width="50px">
              <img v-if='"3" === formData.type' style="margin-bottom: -5px" src="img/txt.c45c8fe9.svg" alt="" width="50px">
              <i class="el-icon-download" style="font-size: 20px; color: #2e53e9; cursor: pointer" @click="downLoadFile"></i>
            </div>
            <div class="file_name">
              <span>&#32;{{ formData.locationname }}&#32;</span>
              <i v-if="formData.locationname" class="el-icon-circle-close" style="cursor: pointer" @click="deleteFile"></i>
            </div>
          </div>
        </el-form-item>
      </template>
      <el-form-item v-show="(showFileName &amp;&amp; !isEdit) || (showFileName &amp;&amp; showUpload)" :label="$lang.import_file_name" prop="filename">
        <el-input :style='{   width: "100%" }' :placeholder="$lang.enter_import_file_name" clearable="" @input="inputChange" v-model="formData.filename"></el-input>
      </el-form-item>
      <el-form-item v-show="(showRemote &amp;&amp; !isEdit || (showRemote &amp;&amp; showUpload))" :label="$lang.file_download_address" prop="filenameUrl">
        <el-input :style='{   width: "100%" }' :placeholder="$lang.enter_file_download_address" clearable="" @input="inputChange" v-model="formData.filenameUrl"></el-input>
        <span>{{ $lang.path_hint }}</span>
      </el-form-item>
      <el-form-item v-if="!showRemote &amp;&amp; !showFileName &amp;&amp; false === isEdit || !showRemote &amp;&amp; !showFileName &amp;&amp; showUpload" style="margin-bottom: 0 !important" label="">
        <el-upload ref="attachment" :file-list="fileList" :action="attachmentAction" :limit="1" :before-upload="beforeUpload" :on-success="successUpload" :before-remove="handleRemove" with-credentials="" name="uploadfile" :on-exceed="handleExceed" accept=".rar,.zip,.png,.jpg,.jpeg,.gif,.doc,.docx,.key,.number,.pages,.pdf,.ppt,.pptx,.txt,.rtf,.vcf,.xls,.xlsx">
          <el-button size="small" type="primary" icon="el-icon-upload">{{ $lang.click_upload }}</el-button>
          <div class="el-upload__tip" slot="tip">{{ $lang.upload_astrict }}</div>
        </el-upload>
      </el-form-item>
      <el-form-item v-if="isEdit || showUpload" :label="$lang.download_count" prop="downloads">
        <el-input-number size="mini" :controls="false" :min="0" v-model="formData.downloads"></el-input-number>
      </el-form-item>
      <el-form-item :label="$lang.need_to_log_to" prop="clientsonly">
        <el-checkbox :true-label="1" :false-label="0" :label="$lang.need_to_log_to_check" v-model="formData.clientsonly"></el-checkbox>
      </el-form-item>
      <el-form-item :label="$lang.accessories_product" prop="productdownload">
        <el-checkbox :true-label="1" :false-label="0" :label="$lang.accessories_product_check" v-model="formData.productdownload"></el-checkbox>
      </el-form-item>
      <el-form-item :label="$lang.conceal" prop="hidden">
        <el-checkbox :true-label="1" :false-label="0" :label="$lang.conceal_check" v-model="formData.hidden"></el-checkbox>
      </el-form-item>
      <el-form-item v-if="isEdit &amp;&amp; !showUpload" :label="$lang.download_link">
        <span>{{ formData.url }}</span>
      </el-form-item>
    </el-form>
  </div>
  <div class="bottomOperationAdd">
    <el-button size="small" type="primary" @click="submitForm">{{ $lang.submit }}</el-button>
    <el-button size="small" @click="resetForm">{{ $lang.reset }}</el-button>
  </div>
</div>
</template>

<script>
// Baseline module e494 in js/File~31ecd969.43179857.js:1:1691
export default function (e, a, t) {
  "use strict";

  t.r(a);
  t("a4d3"), t("e01a"), t("baa5");
  var i = __adminRender0,
    l = __adminStaticRenderFns0,
    r = t("6671"),
    s = {
      components: {},
      props: [],
      data: function () {
        return {
          key: 1,
          showUpload: !1,
          opType: this.$route.query.type,
          fileInfo: {},
          fileList: [],
          pageData: {
            type: []
          },
          showFileName: !1,
          showRemote: !1,
          isAdd: !1,
          isEdit: !1,
          formData: {
            url: "",
            id: 0,
            downloads: 0,
            cateid: 0,
            type: void 0,
            title: void 0,
            description: void 0,
            filetype: "upload",
            filename: "",
            filenameUrl: "",
            uploadfile: "",
            uploadfilename: "",
            clientsonly: 0,
            productdownload: 0,
            hidden: 0,
            category: ""
          },
          rules: {
            type: [{
              required: !0,
              message: this.$lang.select_file_type,
              trigger: "change"
            }],
            title: [{
              required: !0,
              message: this.$lang.enter_file_name,
              trigger: "blur"
            }],
            filetype: [{
              required: !0,
              message: this.$lang.file_no_empty,
              trigger: "change"
            }],
            filename: [{
              required: !0,
              message: this.$lang.enter_file_name,
              trigger: "blur"
            }],
            filenameUrl: [{
              required: !0,
              message: this.$lang.enter_file_download_address,
              trigger: "blur"
            }],
            clientsonly: [],
            productdownload: [],
            hidden: []
          },
          filetypeOptions: [{
            label: this.$lang.upload_files,
            value: "upload"
          }, {
            label: this.$lang.upload_directory,
            value: "manual"
          }, {
            label: this.$lang.enter_file_url,
            value: "remote"
          }],
          attachmentAction: this.$baseUrl + "/downloads/uploadfile"
        };
      },
      computed: {},
      watch: {
        "formData.filetype": {
          handler: function (e) {
            "manual" === e ? (this.showFileName = !0, this.showRemote = !1, (this.showUpload || this.isAdd) && (this.rules.filename[0].required = !0, this.rules.filenameUrl[0].required = !1)) : "upload" === e ? (this.showFileName = !1, this.showRemote = !1, (this.showUpload || this.isAdd) && (this.rules.filename[0].required = !1, this.rules.filenameUrl[0].required = !1)) : "remote" === e && (this.showRemote = !0, this.showFileName = !1, (this.showUpload || this.isAdd) && (this.rules.filename[0].required = !1, this.rules.filenameUrl[0].required = !0));
          },
          immediate: !0,
          deep: !0
        }
      },
      created: function () {
        this.getData(), "add" === this.$route.query.type ? (this.isAdd = !0, this.isEdit = !1) : "edit" === this.$route.query.type ? (this.isAdd = !1, this.isEdit = !0, this.showUpload || (this.rules.filename[0].required = !1, this.rules.filenameUrl[0].required = !1)) : (this.isAdd = !1, this.isEdit = !1, this.$message.error(this.$lang.lack_necessary_data)), this.formData.id = this.$route.query.wid, this.formData.cateid = this.$route.query.wid;
      },
      mounted: function () {},
      methods: {
        inputChange: function () {
          this.key++;
        },
        deleteFile: function () {
          this.showUpload = !0, this.formData.uploadfile = "", this.fileList = [], "upload" == this.formData.filetype ? (this.formData.filename = "", this.formData.filenameUrl = "", this.rules.filename[0].required = !1, this.rules.filenameUrl[0].required = !1) : "manual" == this.formData.filetype ? (this.formData.filenameUrl = "", this.formData.uploadfile = "", this.formData.uploadfilename = "", this.fileList = [], this.rules.filename[0].required = !0, this.rules.filenameUrl[0].required = !1) : "remote" == this.formData.filetype && (this.formData.filename = "", this.formData.uploadfile = "", this.formData.uploadfilename = "", this.fileList = [], this.rules.filename[0].required = !1, this.rules.filenameUrl[0].required = !0);
        },
        handleExceed: function (e, a) {
          this.$message.warning(this.$lang.upload_maximum_one_file);
        },
        downLoadFile: function () {
          open(this.$baseUrl + "/downloads/file/id/" + this.$route.query.wid);
        },
        handleRemove: function (e) {
          this.formData.uploadfile = "";
        },
        successUpload: function (e, a, t) {
          200 !== e.status ? (this.$refs.attachment.clearFiles(), this.formData.uploadfile = "", this.$message.error(e.msg)) : (this.$message.success(this.$lang.successfully_upload), this.fileList = t, this.showUpload ? (this.formData.location = e.data.savename, this.formData.locationname = e.data.origin_name, this.formData.uploadfile = e.data.savename, this.formData.uploadfilename = e.data.origin_name) : (this.formData.uploadfile = e.data.savename, this.formData.uploadfilename = e.data.origin_name));
        },
        beforeUpload: function (e) {
          var a = e.size / 1024 / 1024 < 50;
          a || (this.$message.error(this.$lang.file_size_50), this.$refs.attachment.clearFiles());
        },
        async getData() {
          const { data } = await Object(r["i"])(this.$route.query.wid || 0);
          this.pageData = data.data;
          if (this.$route.query.type === "edit") {
            const info = data.data.file_info;
            this.formData.category = info.category;
            this.formData.url = info.url;
            this.formData.id = info.id;
            this.formData.downloads = info.downloads;
            this.formData.type = info.type;
            this.formData.title = info.title;
            this.formData.description = info.description;
            this.formData.filetype = info.filetype;
            this.formData.clientsonly = info.clientsonly;
            this.formData.productdownload = info.productdownload;
            this.formData.hidden = info.hidden;
            this.formData.uploadfile = info.location;
            this.formData.uploadfilename = info.locationname;
            this.formData.filename = info.location;
            this.formData.filenameUrl = info.location;
            this.fileList = [{name: info.locationname, url: info.url}];
            this.formData.location = info.location;
            this.formData.locationname = info.locationname;
          }
        },
        submitForm: function () {
          if (this.formData.filetype === "upload") {
            this.rules.filename[0].required = false;
            this.rules.filenameUrl[0].required = false;
          }
          this.$refs.elForm.validate(async valid => {
            if (!valid) return false;
            if (this.formData.filetype === "upload" && !this.formData.uploadfile) {
              this.$message.warning(this.$lang.no_upload_file);
              return false;
            }

            if (this.isAdd || this.isEdit) {
              const form = this.formData;
              const isAdd = this.isAdd;
              form.cateid = this.$route.query.id;
              if (isAdd) {
                if (form.filetype === "remote") form.filename = form.filenameUrl;
              } else if (form.filetype === "manual") {
                if (!this.showUpload) form.filename = form.location;
              } else {
                if (form.filetype === "remote" && this.showUpload) {
                  const lastSlash = form.filenameUrl.lastIndexOf("/");
                  const filename = form.filenameUrl.substring(lastSlash + 1, form.filenameUrl.length);
                  form.uploadfile = form.filenameUrl;
                  form.uploadfilename = filename;
                } else {
                  form.uploadfile = form.location;
                  form.uploadfilename = form.locationname;
                }
                delete form.url;
                delete form.location;
                delete form.locationname;
              }
              delete form.filenameUrl;

              const { data } = await Object(r[isAdd ? "a" : "e"])(form);
              if (data.status !== 200) {
                this.$message.error(data.data);
              } else {
                this.$message.success(data.data);
                this.$store.commit("fileGroupId", this.$route.query.id);
                this.$router.push({name: "ServiceSupport"});
              }
            }
            this.$store.commit("setFileOp", this.opType);
          });
        },
        resetForm: function () {
          this.isAdd && (this.fileList = [], this.$refs.elForm.resetFields()), this.isEdit && (this.getData(), this.showUpload = !1);
        }
      }
    },
    n = s,
    d = (t("164d"), t("2877")),
    f = Object(d["a"])(n, i, l, !1, null, "0e1c9f3c", null);
  a["default"] = f.exports;
}
</script>

<style scoped data-scope="data-v-0e1c9f3c">
::v-deep .el-upload-list {
  display: inline-block;
  width: auto;
}
.file_main {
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
  width: -webkit-max-content;
  width: -moz-max-content;
  width: max-content;
}
.file_main .file_name {
  line-height: 14px;
}
</style>
