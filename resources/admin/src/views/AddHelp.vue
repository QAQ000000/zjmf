<template>
<div class="addNew">
  <h2>{{ id ? $lang.edit_help : $lang.add_help }}</h2>
  <el-divider></el-divider>
  <el-row class="topform_wrap">
    <el-form ref="elForm" :model="formData" :rules="rules" :label-width="labelWidth">
      <el-form-item :label="$lang.help_title" prop="title">
        <el-input :style='{   width: "260px" }' size="small" :placeholder="$lang.enter_help_title" clearable="" v-model="formData.title"></el-input>
      </el-form-item>
      <el-form-item :label="$lang.classify" prop="parent_id">
        <el-select :style='{   width: "260px" }' size="small" :placeholder="$lang.please_choose" clearable="" v-model="formData.parent_id">
          <el-option v-for="(e, t) in parent_idOptions[0].list" :key="t" :label="e.title" :value="e.id" :disabled="e.disabled"></el-option>
        </el-select>
      </el-form-item>
      <el-form-item :label="$lang.whether_to_hide" prop="hidden" required="">
        <el-switch active-value="1" inactive-value="0" v-model="formData.hidden"></el-switch>
      </el-form-item>
      <el-form-item :label="$lang.date_selection" prop="push_time">
        <el-date-picker :style='{   width: "260px" }' size="small" value-format="timestamp" :placeholder="$lang.select_date_selection" clearable="" type="datetime" v-model="formData.push_time"></el-date-picker>
      </el-form-item>
      <el-form-item :label="$lang.tag" prop="">
        <el-input :style='{   width: "260px" }' size="small" :placeholder="$lang.multi_tag" clearable="" v-model="formData.label"></el-input>
      </el-form-item>
      <el-form-item :label="$lang.describe" prop="">
        <el-input :style='{   width: "260px" }' size="small" :placeholder="$lang.enter_help_describe" clearable="" v-model="formData.description"></el-input>
      </el-form-item>
      <el-form-item label="SEO 标题" prop="seo_title">
        <el-input v-model="formData.seo_title" size="small" maxlength="255" clearable style="max-width: 260px" />
      </el-form-item>
      <el-form-item label="SEO 描述" prop="seo_description">
        <el-input v-model="formData.seo_description" size="small" type="textarea" :rows="3" maxlength="255" style="max-width: 260px" />
      </el-form-item>
      <el-form-item label="SEO 关键词" prop="keywords">
        <el-input v-model="formData.keywords" size="small" maxlength="255" clearable style="max-width: 260px" />
      </el-form-item>
      <el-form-item :label="$lang.contents_article" prop="push_time">
        <tinymce-editor ref="myQuillEditor" style="width: 90%" v-model="formData.content"></tinymce-editor>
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
// Baseline module 5112 in js/AddHelp~31ecd969.b63f4356.js:1:331
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var r = __adminRender0,
    n = __adminStaticRenderFns0,
    i = (a("a4d3"), a("e01a"), a("4de4"), a("a9e3"), a("96cf"), a("1da1")),
    s = a("94ca2"),
    l = {
      metaInfo: {
        title: window.zjmf_cw_lang.edit_help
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
              message: this.$lang.enter_help_title,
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
          labelWidth: window.document.body.clientWidth > 768 ? "100px" : null,
          btnLoading: !1
        };
      },
      methods: {
        submitForm: function () {
          var e = this;
          this.id ? this.id && this.$refs.elForm.validate(function () {
            var t = Object(i["a"])(regeneratorRuntime.mark(function t(a) {
              var r, n;
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (a) {
                      t.next = 2;
                      break;
                    }
                    return t.abrupt("return", !1);
                  case 2:
                    return e.formData.id = e.id, e.btnLoading = !0, t.next = 6, Object(s["b"])(e.formData);
                  case 6:
                    r = t.sent, n = r.data, 200 !== n.status ? e.$message.error(n.msg) : (e.$message.success(n.msg), e.$router.push({
                      name: "helpList"
                    })), e.btnLoading = !1;
                  case 10:
                  case "end":
                    return t.stop();
                }
              }, t);
            }));
            return function (e) {
              return t.apply(this, arguments);
            };
          }()) : this.$refs.elForm.validate(function () {
            var t = Object(i["a"])(regeneratorRuntime.mark(function t(a) {
              var r, n;
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (a) {
                      t.next = 2;
                      break;
                    }
                    return t.abrupt("return", !1);
                  case 2:
                    return e.btnLoading = !0, t.next = 5, Object(s["b"])(e.formData);
                  case 5:
                    r = t.sent, n = r.data, 200 !== n.status ? e.$message.error(n.msg) : (e.$message.success(n.msg), e.$router.push({
                      name: "helpList"
                    })), e.btnLoading = !1;
                  case 9:
                  case "end":
                    return t.stop();
                }
              }, t);
            }));
            return function (e) {
              return t.apply(this, arguments);
            };
          }());
        },
        resetForm: function () {
          this.$refs.elForm.resetFields(), this.formData.content = "";
        },
        goBack: function () {
          this.$router.go(-1);
        },
        getCategory: function () {
          var e = this;
          return Object(i["a"])(regeneratorRuntime.mark(function t() {
            var a, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(s["g"])();
                case 2:
                  a = t.sent, r = a.data, 200 !== r.status ? e.$message.error(r.msg) : e.parent_idOptions = r.data.filter(function (e) {
                    return 2 === e.id;
                  });
                case 5:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        getData: function () {
          var e = this;
          return Object(i["a"])(regeneratorRuntime.mark(function t() {
            var a, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  if (!e.id) {
                    t.next = 6;
                    break;
                  }
                  return t.next = 3, Object(s["f"])(e.id);
                case 3:
                  a = t.sent;
                  r = a.data;
                  if (r.status !== 200) {
                    e.$message.error(r.msg);
                  } else {
                    Object.assign(e.formData, {
                      title: r.data.title,
                      parent_id: r.data.parent_id,
                      push_time: 1e3 * r.data.push_time,
                      content: e.$safeEditorHtml(r.data.content),
                      hidden: r.data.hidden,
                      label: r.data.label,
                      description: r.data.description,
                      seo_title: r.data.seo_title || "",
                      seo_description: r.data.seo_description || "",
                      keywords: r.data.keywords || ""
                    });
                  }
                case 6:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        }
      },
      created: function () {
        var e = this;
        this.getCategory(), setTimeout(function () {
          e.getData();
        }, 500);
      }
    },
    o = l,
    c = a("2877"),
    u = Object(c["a"])(o, r, n, !1, null, null, null);
  t["default"] = u.exports;
}
</script>
