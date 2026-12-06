<template>
<div>
  <div class="email_head">
    <el-row style="margin-bottom: 15px">
      <span style="font-size: 14px; font-weight: 700">{{ emailObj.title ? emailObj.title : $lang.no_theme }}</span>
    </el-row>
    <el-row style="margin-bottom: 15px">
      <el-col class="email_head_title" :span="1">{{ $lang.time }}：</el-col>
      <el-col :span="23">{{ emailObj.time }}</el-col>
    </el-row>
    <el-row style="margin-bottom: 15px">
      <el-col class="email_head_title" :span="1">{{ $lang.recipient }}：</el-col>
      <el-col style="line-height: 18px; max-height: 178px; overflow-y: scroll" :span="23">
        <el-row>
          <el-col v-for="(e, i) in emailObj.userList" :key="i" :span="4">
            <span>
              <span style="color: #333">{{ e.username }}</span>
              <span style="color: #999; margin-right: 20px">{{ e.email ? " - &lt;" + e.email + "&gt;" : "" }}</span>
            </span>
          </el-col>
        </el-row>
      </el-col>
    </el-row>
  </div>
  <div class="email_preview" v-html="$safeHtml(emailObj.content)"></div>
</div>
</template>

<script>
// Baseline module cf6b in js/EmailPreview~3a12634d.83d08941.js:1:157
export default function (t, e, a) {
  "use strict";

  a.r(e);
  var i = __adminRender0,
    l = __adminStaticRenderFns0,
    s = {
      metaInfo: {
        title: window.zjmf_cw_lang.mail_preview
      },
      data: function () {
        return {
          emailObj: {}
        };
      },
      created: function () {
        // `|| {}` fed a plain object into JSON.parse and threw on a fresh browser.
        // Fall back to an empty payload so the preview renders before a list is opened.
        try {
          this.emailObj = JSON.parse(localStorage.getItem("emailPreviewObj") || "{}") || {};
        } catch (error) {
          this.emailObj = {};
        }
      },
      mounted: function () {},
      methods: {},
      computed: {},
      watch: {}
    },
    n = s,
    o = (a("6fa9"), a("2877")),
    c = Object(o["a"])(n, i, l, !1, null, "06e5c8cc", null);
  e["default"] = c.exports;
}
</script>

<style scoped data-scope="data-v-06e5c8cc">
::v-deep {
  font-size: 13px;
  -webkit-box-sizing: border-box;
  box-sizing: border-box;
}
::-webkit-scrollbar {
  width: 5px;
  height: 8px;
}
::-webkit-scrollbar-thumb {
  border-radius: 10px;
  background-image: -webkit-gradient(linear,left bottom,left top,from(#ccc),to(#ccc));
  background-image: linear-gradient(0deg,#ccc 0,#ccc);
  -webkit-box-shadow: none;
}
::-webkit-scrollbar-track {
  border-radius: 10px;
  background-color: none;
  -webkit-box-shadow: none;
}
.email_head {
  min-height: 88px;
  font-size: 14px;
  background-color: #f9f9f9;
  padding: 20px 20px;
}
.email_head .email_head_title {
  color: #999;
}
</style>
