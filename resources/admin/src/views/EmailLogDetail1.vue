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
  var n = __adminRender0,
    a = __adminStaticRenderFns0,
    i = (r("a9e3"), r("96cf"), r("1da1")),
    u = r("90ba"),
    l = {
      data: function () {
        return {
          id: Number(this.$route.query.id) || 0,
          emailDetail: null
        };
      },
      methods: {
        getEmailDetail: function () {
          var e = this;
          return Object(i["a"])(regeneratorRuntime.mark(function t() {
            var r, n;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(u["f"])(e.id);
                case 2:
                  r = t.sent, n = r.data, 200 === n.status ? e.emailDetail = n.detail : e.$message.error(n.msg);
                case 5:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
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
