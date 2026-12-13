<template>
<div class="addNew">
  <h2>{{ id ? $lang.edit_journalism : $lang.add_journalism }}</h2>
  <el-divider></el-divider>
  <el-row class="topform_wrap">
    <el-form ref="elForm" :model="formData" :rules="rules" :label-width="labelWidth">
      <el-form-item :label="$lang.journalism_title" prop="title">
        <el-input :style='{   width: "300px" }' size="small" :placeholder="$lang.enter_journalism_title" clearable="" v-model="formData.title"></el-input>
      </el-form-item>
      <el-form-item :label="$lang.classify" prop="parent_id">
        <span slot="label">&#32;{{ $lang.classify }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.add_news_hint }}</el-col><el-col class="tar" :span="24"><router-link :to='{   path: "news-category" }' target="_blank"><el-link type="primary">{{ $lang.set_classify }}</el-link></router-link></el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
        <el-select :style='{   width: "300px" }' size="small" :placeholder="$lang.please_choose" clearable="" v-model="formData.parent_id">
          <el-option v-for="(e, t) in parent_idOptions[0] ? parent_idOptions[0].list : []" :key="t" :label="e.title" :value="e.id" :disabled="e.disabled"></el-option>
        </el-select>
      </el-form-item>
      <el-form-item :label="$lang.whether_to_hide" prop="hidden" required="">
        <el-switch active-value="1" inactive-value="0" v-model="formData.hidden"></el-switch>
      </el-form-item>
      <el-form-item :label="$lang.date_selection" prop="push_time">
        <el-date-picker :style='{   width: "300px" }' size="small" value-format="timestamp" :placeholder="$lang.select_date_selection" clearable="" type="datetime" v-model="formData.push_time"></el-date-picker>
      </el-form-item>
      <el-form-item :label="$lang.tag" prop="">
        <el-input :style='{   width: "300px" }' size="small" :placeholder="$lang.multi_tag" clearable="" v-model="formData.label"></el-input>
      </el-form-item>
      <el-form-item :label="$lang.describe" prop="">
        <el-input :style='{   width: "300px" }' size="small" :placeholder="$lang.enter_news_describe" clearable="" v-model="formData.description"></el-input>
      </el-form-item>
      <el-form-item label="SEO 标题" prop="seo_title">
        <el-input v-model="formData.seo_title" size="small" maxlength="255" clearable style="max-width: 300px" />
      </el-form-item>
      <el-form-item label="SEO 描述" prop="seo_description">
        <el-input v-model="formData.seo_description" size="small" type="textarea" :rows="3" maxlength="255" style="max-width: 300px" />
      </el-form-item>
      <el-form-item label="SEO 关键词" prop="keywords">
        <el-input v-model="formData.keywords" size="small" maxlength="255" clearable style="max-width: 300px" />
      </el-form-item>
      <el-form-item :label="$lang.contents_article" prop="push_time">
        <el-row :gutter="0">
          <el-col style="padding: 0" :span="24">
            <tinymce-editor v-loading="editoreLoading" ref="myQuillEditor" style="width: 90%" v-model="formData.content"></tinymce-editor>
          </el-col>
        </el-row>
      </el-form-item>
    </el-form>
  </el-row>
  <div class="bottomOperationAdd">
    <el-button size="small" type="primary" :loading="btnLoading" @click="submitForm">{{ $lang.submit }}</el-button>
    <el-button size="small" @click="goBack">{{ $lang.get_back }}</el-button>
    <el-button size="small" @click="resetForm">{{ $lang.reset }}</el-button>
  </div>
</div>
</template>

<script>
// Baseline module 7100 in js/AddNews~31ecd969.a589d8fd.js:1:1075
export default function (e, t, r) {
  "use strict";

  r.r(t);
  var a = __adminRender0,
    n = __adminStaticRenderFns0,
    i = (r("a4d3"), r("e01a"), r("4de4"), r("a9e3"), r("5530")),
    o = r("94ca2"),
    l = {
      metaInfo: {
        title: window.zjmf_cw_lang.edit_journalism
      },
      data: function () {
        return {
          id: Number(this.$route.query.id),
          formData: {
            id: void 0,
            title: void 0,
            parent_id: void 0,
            hidden: !1,
            push_time: Date.parse(new Date()),
            content: "",
            label: "",
            description: "",
            seo_title: "",
            seo_description: "",
            keywords: ""
          },
          rules: {
            title: [{
              required: !0,
              message: this.$lang.enter_journalism_title,
              trigger: "blur"
            }],
            parent_id: [{
              required: !0,
              message: this.$lang.select_classify_id,
              trigger: "change"
            }],
            push_time: [{
              required: !0,
              message: this.$lang.select_date_selection,
              trigger: "change"
            }]
          },
          parent_idOptions: [{
            list: []
          }],
          labelWidth: window.document.body.clientWidth > 768 ? "120px" : null,
          btnLoading: !1,
          editoreLoading: !0
        };
      },
      methods: {
        submitForm: function () {
          const editing = Boolean(this.id);
          this.$refs.elForm.validate(async valid => {
            if (!valid) return false;
            if (editing) this.formData.id = this.id;
            const payload = editing ? Object(i["a"])({}, this.formData) : this.formData;
            this.btnLoading = true;
            const { data } = await Object(o["b"])(payload);
            if (data.status !== 200) {
              this.$message.error(data.msg);
            } else {
              this.$message.success(data.msg);
              this.$router.push({ name: "newsList" });
            }
            this.btnLoading = false;
          });
        },
        resetForm: function () {
          this.$refs.elForm.resetFields(), this.formData.content = "";
        },
        goBack: function () {
          this.$router.go(-1);
        },
        getCategory: async function () {
          const { data } = await Object(o["g"])();
          if (data.status !== 200) {
            this.$message.error(data.msg);
          } else {
            this.parent_idOptions = data.data.filter(category => category.id === 1);
          }
        },
        getData: async function () {
          if (!this.id) return;
          const { data } = await Object(o["f"])(this.id);
          if (data.status !== 200) {
            this.$message.error(data.msg);
          } else {
            const article = data.data;
            Object.assign(this.formData, {
              title: article.title,
              parent_id: article.parent_id,
              push_time: 1e3 * article.push_time,
              content: this.$safeEditorHtml(article.content),
              hidden: article.hidden,
              label: article.label,
              description: article.description,
              seo_title: article.seo_title || "",
              seo_description: article.seo_description || "",
              keywords: article.keywords || ""
            });
          }
        }
      },
      created: function () {
        var e = this;
        this.getCategory(), setTimeout(function () {
          e.getData();
        }, 500);
      },
      mounted: function () {
        var e = this;
        setTimeout(function () {
          e.editoreLoading = !1;
          // The rich-text editor is not always present (and can be replaced while the
          // view unmounts); guard the lookup so a missing iframe cannot throw.
          var t = document.body.getElementsByTagName("iframe")[0];
          if (!t || !t.contentWindow || !t.contentWindow.document) return;
          for (var r = t.contentWindow.document, a = r.getElementsByTagName("pre"), n = 0; n < a.length; n++) a[n].style.maxWidth = "100%", a[n].style.whiteSpace = "pre-wrap";
        }, 800);
      }
    },
    c = l,
    u = r("2877"),
    d = Object(u["a"])(c, a, n, !1, null, null, null);
  t["default"] = d.exports;
}
</script>
