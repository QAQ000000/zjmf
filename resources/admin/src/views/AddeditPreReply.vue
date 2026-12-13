<template>
<div>
  <h2>{{ id ? $lang.edit_default_reply : $lang.add_default_reply }}</h2>
  <el-divider></el-divider>
  <el-row>
    <el-col :span="24">
      <el-form ref="addPreReplyForm" :model="addPreReplyFormData" :rules="addPreReplyFormRules" label-width="200px">
        <el-form-item :label="$lang.classify" prop="cid">
          <el-select :style='{   width: "40%" }' size="small" :placeholder="$lang.select_classify" clearable="" v-model="addPreReplyFormData.cid">
            <el-option v-for="e in typeList" :key="e.id" :label="e.name" :value="e.id"></el-option>
          </el-select>
        </el-form-item>
        <el-form-item :label="$lang.reply_name" prop="title">
          <el-input :style='{   width: "40%" }' size="small" :placeholder="$lang.enter_reply_name" clearable="" v-model="addPreReplyFormData.title"></el-input>
        </el-form-item>
        <el-form-item :label="$lang.reply_content" prop="content">
          <quill-editor ref="myQuillEditor" :options="editorOption" @blur="onEditorBlur($event)" @focus="onEditorFocus($event)" @change="onEditorChange($event)" v-model="addPreReplyFormData.content"></quill-editor>
          <div v-show="isEditorContentNull" class="el-form-item__error">&#32;{{ $lang.enter_reply_content }}&#32;</div>
        </el-form-item>
        <el-form-item>
          <el-button size="small" type="primary" @click="preReplySubmit">{{ id ? $lang.save_the_changes : $lang.add_reply }}</el-button>
          <el-button size="small" type="primary" @click="cancel">{{ $lang.cancel }}</el-button>
        </el-form-item>
      </el-form>
    </el-col>
  </el-row>
</div>
</template>

<script>
// Baseline module 57e4 in js/AddeditPreReply~f71cff67.7a9e347a.js:1:96
export default function (e, t, r) {
  "use strict";

  r.r(t);
  var n = __adminRender0,
    a = __adminStaticRenderFns0,
    l = (r("a9e3"), r("6336")),
    o = {
      metaInfo: {
        title: window.zjmf_cw_lang.edit_default_reply
      },
      data: function () {
        return {
          id: this.$route.query.id,
          addPreReplyFormData: {
            cid: Number(this.$route.query.typeId),
            title: "",
            content: ""
          },
          addPreReplyFormRules: {
            cid: [{
              required: !0,
              message: this.$lang.select_classify,
              trigger: "change"
            }],
            title: [{
              required: !0,
              message: this.$lang.enter_type_name,
              trigger: "blur"
            }],
            content: [{
              required: !0,
              message: this.$lang.enter_reply_content,
              trigger: "blur"
            }]
          },
          typeList: [],
          editorOption: {},
          isEditorContentNull: !1
        };
      },
      methods: {
        getTypeList: async function () {
          const {data} = await Object(l["h"])();
          if (200 === data.status) this.typeList = data.categories;
        },
        getEditDetail: async function () {
          const {data} = await Object(l["g"])(this.id);
          if (200 !== data.status) {
            this.$message({message: data.msg, type: "error"});
            return;
          }
          this.addPreReplyFormData.cid = Number(data.list.cid);
          this.addPreReplyFormData.title = data.list.title;
          this.addPreReplyFormData.content = data.list.content;
          this.typeList = data.categories;
        },
        onEditorReady: function (e) {},
        onEditorBlur: function () {
          "" === this.addPreReplyFormData.content ? this.isEditorContentNull = !0 : this.isEditorContentNull = !1;
        },
        onEditorFocus: function () {},
        onEditorChange: function () {},
        preReplySubmit: function () {
          this.isEditorContentNull = "" === this.addPreReplyFormData.content;
          this.$refs.addPreReplyForm.validate(async valid => {
            if (!valid || this.isEditorContentNull) return;

            let response;
            if (this.id) {
              this.addPreReplyFormData.id = this.id;
              response = await Object(l["e"])(this.addPreReplyFormData);
            } else {
              response = await Object(l["a"])(this.addPreReplyFormData);
            }
            const {data} = response;
            if (200 === data.status) {
              this.$message({message: data.msg, type: "success"});
              this.$router.push({path: "/preset-reply"});
            } else {
              this.$message({message: data.msg, type: "error"});
            }
          });
        },
        cancel: function () {
          this.$refs.addPreReplyForm.resetFields(), this.$router.go(-1);
        }
      },
      mounted: function () {
        this.id ? this.getEditDetail() : this.getTypeList();
      }
    },
    s = o,
    c = r("2877"),
    d = Object(c["a"])(s, n, a, !1, null, "a19fbf66", null);
  t["default"] = d.exports;
}
</script>
