<template>
<div style="padding: 20px">
  <h2>{{ $lang.email_details }}</h2>
  <el-divider></el-divider>
  <p class="mb-10">&#32;{{ $lang.send_to }}: <span>{{ emailDetail ? emailDetail.username : "" }}</span></p>
  <p class="mb-10">&#32;{{ $lang.theme }}: <span>{{ emailDetail ? emailDetail.subject : "" }}</span></p>
  <p v-html='$safeHtml(emailDetail ? emailDetail.message : "")'></p>
</div>
</template>

<script>
// Baseline module 61ac in js/EmailLogDetail1~f71cff67.89f1aef1.js:1:96
export default function (e, t, r) {
  "use strict";

  r.r(t);
  r("a9e3");
  var n = __adminRender0,
    a = __adminStaticRenderFns0,
    u = r("90ba"),
    l = {
      data: function () {
        return {
          id: Number(this.$route.query.id) || 0,
          emailDetail: null
        };
      },
      methods: {
        async getEmailDetail() {
          const { data } = await Object(u["f"])(this.id);
          if (data.status === 200) {
            this.emailDetail = data.detail;
          } else {
            this.$message.error(data.msg);
          }
        }
      },
      created: function () {
        this.getEmailDetail();
      }
    },
    o = l,
    c = r("2877"),
    s = Object(c["a"])(o, n, a, !1, null, "87ab41c6", null);
  t["default"] = s.exports;
}
</script>
