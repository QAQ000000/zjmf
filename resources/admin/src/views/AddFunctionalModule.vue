<template>
<div>
  <h2>创建功能</h2>
  <br>
  <el-form ref="formData" label-width="160px" :model="formData" :rules="formDataRules">
    <el-form-item label="功能模块:" prop="func_name">
      <el-row type="flex">
        <el-select size="small" @change="getSelect" v-model="formData.type">
          <el-option label="系统内置" value="system"></el-option>
          <el-option label="开发者创建" value="developer"></el-option>
        </el-select>
        <el-col :span="1"></el-col>
        <el-select size="small" @change="getDetail" v-model="formData.func_name">
          <el-option v-for="e in formData.func_List" :key="e.name" :label="e.title" :value="e.name"></el-option>
        </el-select>
      </el-row>
    </el-form-item>
    <el-form-item label="依赖组件:">
      <span v-for="t in formData.details.assemblyArr" :key="t" class="mr-20">{{ t }}</span>
    </el-form-item>
    <el-form-item label="执行器模块:">
      <el-table :data="formData.details.paramArr">
        <el-table-column prop="type" label="类型"></el-table-column>
        <el-table-column prop="keyword" label="关键字"></el-table-column>
        <el-table-column prop="matching_text_preg" label="关键字匹配规则">
          <template slot-scope="{ row: n }">
            <div v-if='"执行器" === n.type'>
              <div v-for="(t, n) in n.keywordArr" :key="n">&#32;{{ t }}&#32;</div>
            </div>
            <div v-else>{{ n.matching_text_preg }}</div>
          </template>
        </el-table-column>
      </el-table>
    </el-form-item>
    <br>
    <el-form-item>
      <el-button type="primary" @click="submit">保存</el-button>
    </el-form-item>
  </el-form>
</div>
</template>

<script>
// Baseline module 8b5e in js/ResourceRool~31ecd969.2b01a3b4.js:1:20022
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var n = __adminRender0,
    r = __adminStaticRenderFns0,
    o = (a("4160"), a("ac1f"), a("1276"), a("159b")),
    s = a("26476"),
    i = {
      data: function () {
        return {
          formData: {
            type: "system",
            func_List: [],
            func_name: "",
            details: {}
          },
          formDataRules: {
            func_name: [{
              required: !0,
              message: this.$lang.please_enter,
              trigger: "blur"
            }]
          }
        };
      },
      created: function () {
        this.getSelect();
      },
      mounted: function () {},
      methods: {
        submit: function () {
          var e = this;
          this.$refs.formData.validate(async function (a) {
            if (!a) return;
            var n = {
              func_name: e.formData.func_name
            };
            var r = await s["c"].setDetailReq(n);
            200 === r.data.status ? (e.$message.success(r.data.msg), e.$router.back()) : e.$message.error(r.data.msg);
          });
        },
        getSelect: function () {
          var e = this;
          return (async function () {
            try {
              var a = {
                type: e.formData.type
              };
              var n = await s["c"].getSelectReq(a);
              200 === n.data.status ? e.formData.func_List = n.data.data : e.formData.func_List = [];
            } catch (a) {}
          })();
        },
        getDetail: function () {
          var e = this;
          return (async function () {
            try {
              var a = {
                func_name: e.formData.func_name
              };
              var n = await s["c"].getDetailReq(a);
              200 === n.data.status ? (n.data.data.assemblyArr = n.data.data.assembly.split(","), n.data.data.param.forEach(function (e) {
                e.type = "执行器参数";
              }), n.data.data.paramArr = n.data.data.param, n.data.data.paramArr.push({
                keyword: n.data.data.keyword,
                matching_text_preg: n.data.data.matching_text,
                type: "执行器",
                keywordArr: n.data.data.matching_text.split("::")
              }), e.formData.details = n.data.data) : e.formData.details = {};
            } catch (a) {}
          })();
        }
      },
      computed: {},
      watch: {}
    },
    l = i,
    c = a("2877"),
    u = Object(c["a"])(l, n, r, !1, null, "bf777150", null);
  t["default"] = u.exports;
}
</script>
