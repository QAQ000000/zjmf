<template>
<div>
  <h2>{{ "special" === $route.query.type ? $route.query.isEdit ? "编辑特殊回复" : "创建特殊回复" : "编辑关键字" }}</h2>
  <br>
  <el-form ref="addForm" label-width="160px" :model="addForm" :rules="addFormRules">
    <el-form-item label="标题" prop="title">
      <el-input v-model="addForm.title"></el-input>
    </el-form-item>
    <el-form-item v-if='"special" !== $route.query.type' label="功能名称" prop="keyword">
      <el-input :disabled='"special" !== $route.query.type' v-model="addForm.keyword"></el-input>
    </el-form-item>
    <el-form-item label="匹配文本" prop="matching_text">
      <template slot="label">
        <div style="display: inline-block">
          <div> 匹配文本 <el-popover placement="top-start" width="200" trigger="hover"><span style="font-size: 14px">匹配多个时以英文 :: 间隔</span><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></div>
        </div>
      </template>
      <el-input type="textarea" :rows="4" v-model="addForm.matching_text"></el-input>
    </el-form-item>
    <el-form-item label="匹配正则">
      <template slot="label">
        <div style="display: inline-block">
          <div> 匹配正则 <el-popover placement="top-start" width="200" trigger="hover"><span style="font-size: 14px">匹配多个时以英文 :: 间隔</span><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></div>
        </div>
      </template>
      <el-input type="textarea" :rows="4" v-model="addForm.matching_text_preg"></el-input>
    </el-form-item>
    <el-form-item label="类型" prop="type">
      <el-select disabled="" v-model="addForm.type">
        <el-option v-for="e in typeList" :key="e.value" :value="e.value" :label="e.label"></el-option>
      </el-select>
    </el-form-item>
    <el-form-item v-if='"special" === $route.query.type' label="匹配成功文案" prop="matching_reply">
      <el-input type="textarea" :rows="4" v-model="addForm.matching_reply"></el-input>
    </el-form-item>
    <el-form-item>
      <el-button type="primary" size="small" @click="saveKeywords">{{ $lang.save }}</el-button>
    </el-form-item>
  </el-form>
</div>
</template>

<script>
// Baseline module 7ec9 in js/ResourceRool~31ecd969.2b01a3b4.js:1:14378
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var n = __adminRender0,
    r = __adminStaticRenderFns0,
    o = a("5530"),
    i = a("26476"),
    l = {
      data: function () {
        return {
          addForm: {
            title: "",
            keyword: "",
            type: "",
            matching_text: "",
            matching_text_preg: "",
            matching_reply: ""
          },
          addFormRules: {
            title: [{
              required: !0,
              message: this.$lang.please_enter,
              trigger: "blur"
            }],
            keyword: [{
              required: !0,
              message: this.$lang.please_enter,
              trigger: "blur"
            }],
            type: [{
              required: !0,
              message: this.$lang.please_enter,
              trigger: "blur"
            }],
            matching_text: [{
              required: !0,
              message: this.$lang.please_enter,
              trigger: "blur"
            }],
            matching_text_preg: [{
              required: !0,
              message: this.$lang.please_enter,
              trigger: "blur"
            }],
            matching_reply: [{
              required: !0,
              message: this.$lang.please_enter,
              trigger: "blur"
            }]
          },
          typeList: []
        };
      },
      created: function () {
        this.$route.query.isEdit && this.getEditInfo(), this.getTableData();
      },
      mounted: function () {},
      methods: {
        saveKeywords: function () {
          var e = this;
          this.$refs.addForm.validate(async function (a) {
            if (!a) return;
            var n = Object(o["a"])( {}, e.addForm);
            e.$route.query.id && (n.id = e.$route.query.id);
            var r = await i["c"].setKeyWordsReq(n);
            200 === r.data.status ? (e.$message.success(r.data.msg), e.$router.back()) : e.$message.error(r.data.msg);
          });
        },
        getTableData: function () {
          var e = this;
          return (async function () {
            var a = await i["c"].getKeyWordsListReq();
            if (200 === a.data.status) for (var n in e.typeList = [], a.data.data.keyword_type) {
              var r = {};
              r.label = a.data.data.keyword_type[n], r.value = n, e.typeList.push(r);
            } else e.typeList = [];
            "special" === e.$route.query.type && (e.addForm.type = "communicate");
          })();
        },
        getEditInfo: function () {
          var e = this;
          return (async function () {
            var a = await i["c"].getKeyWordsDeatailsReq({
              id: e.$route.query.id
            });
            if (200 === a.data.status) for (var n in e.addForm) e.addForm[n] = a.data.data[n];
          })();
        }
      },
      computed: {},
      watch: {}
    },
    c = l,
    u = (a("8d90"), a("2877")),
    p = Object(u["a"])(c, n, r, !1, null, "f6bbb476", null);
  t["default"] = p.exports;
}
</script>
