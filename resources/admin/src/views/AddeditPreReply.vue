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
    i = (r("a9e3"), r("96cf"), r("1da1")),
    l = r("6336"),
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
        getTypeList: function () {
          var e = this;
          return Object(i["a"])(regeneratorRuntime.mark(function t() {
            var r, n;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(l["h"])();
                case 2:
                  r = t.sent, n = r.data, 200 === n.status && (e.typeList = n.categories);
                case 5:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        getEditDetail: function () {
          var e = this;
          return Object(i["a"])(regeneratorRuntime.mark(function t() {
            var r, n;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(l["g"])(e.id);
                case 2:
                  r = t.sent, n = r.data, 200 === n.status ? (e.addPreReplyFormData.cid = Number(n.list.cid), e.addPreReplyFormData.title = n.list.title, e.addPreReplyFormData.content = n.list.content, e.typeList = n.categories) : e.$message({
                    message: n.msg,
                    type: "error"
                  });
                case 5:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        onEditorReady: function (e) {},
        onEditorBlur: function () {
          "" === this.addPreReplyFormData.content ? this.isEditorContentNull = !0 : this.isEditorContentNull = !1;
        },
        onEditorFocus: function () {},
        onEditorChange: function () {},
        preReplySubmit: function () {
          var e = this;
          "" === this.addPreReplyFormData.content ? this.isEditorContentNull = !0 : this.isEditorContentNull = !1, this.$refs.addPreReplyForm.validate(function () {
            var t = Object(i["a"])(regeneratorRuntime.mark(function t(r) {
              var n, a, i, o;
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (r && !e.isEditorContentNull) {
                      t.next = 3;
                      break;
                    }
                    t.next = 17;
                    break;
                  case 3:
                    if (e.id) {
                      t.next = 11;
                      break;
                    }
                    return t.next = 6, Object(l["a"])(e.addPreReplyFormData);
                  case 6:
                    n = t.sent, a = n.data, 200 === a.status ? (e.$message({
                      message: a.msg,
                      type: "success"
                    }), e.$router.push({
                      path: "/preset-reply"
                    })) : e.$message({
                      message: a.msg,
                      type: "error"
                    }), t.next = 17;
                    break;
                  case 11:
                    return e.addPreReplyFormData.id = e.id, t.next = 14, Object(l["e"])(e.addPreReplyFormData);
                  case 14:
                    i = t.sent, o = i.data, 200 === o.status ? (e.$message({
                      message: o.msg,
                      type: "success"
                    }), e.$router.push({
                      path: "/preset-reply"
                    })) : e.$message({
                      message: o.msg,
                      type: "error"
                    });
                  case 17:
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
