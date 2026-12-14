<template>
<div id="app" @mousemove="mouseMove">
  <router-view v-if="isRouterAlive"></router-view>
</div>
</template>

<script>
// Baseline module 3dfd in js/app~d0ae3f07.ff058131.js:1:214
export default function (module, exports, requireModule) {
  "use strict";

  var e = __adminRender0,
    c = __adminStaticRenderFns0,
    n = (requireModule("d81d"), requireModule("7ded")),
    o = (requireModule("4aaa"), {
      metaInfo: function () {
        return {
          title: "",
          titleTemplate: "%s - " + (this.common ? this.common.company_name : "财务系统"),
          htmlAttrs: {
            lang: "zh-CN",
            amp: !0
          }
        };
      },
      name: "app",
      provide: function () {
        return {
          reload: this.reload
        };
      },
      computed: {
        tempCommon: function () {
          return this.$store.state.common;
        }
      },
      watch: {
        tempCommon: function (a) {
          this.common = a;
        }
      },
      data: function () {
        return {
          isRouterAlive: !0,
          lastOptTime: null,
          common: null
        };
      },
      methods: {
        reload: function () {
          this.isRouterAlive = !1, this.$nextTick(function () {
            this.isRouterAlive = !0;
          });
        },
        mouseMove: function () {
          this.lastOptTime = new Date().getTime();
        },
        logout: async function () {
          localStorage.removeItem("menuList");
          localStorage.removeItem("userInfo");
          const {data} = await Object(n["h"])();
          if (200 === data.status) this.$router.push("/login");
        }
      },
      created: async function () {
        setTimeout(() => {
          const common = localStorage.getItem("common");
          if ("undefined" !== common) this.common = JSON.parse(common);
        }, 1e3);
        this.isRouterAlive = !1;
        if (!this.$valIsNull(localStorage.getItem("prePath"))) {
          this.$router.push(localStorage.getItem("prePath"));
          localStorage.removeItem("prePath");
        }
        const {data} = await Object(n["c"])();
        let languages;
        if (200 == data.status) {
          localStorage.setItem("zjmf_cw_lang_obj", JSON.stringify(data.data));
          languages = data.data;
        } else {
          this.$message.error(data.msg);
        }
        if (!this.$valIsNull(localStorage.getItem("zjmf_lang_type"))) {
          if ("false" == localStorage.getItem("lang_first")) localStorage.removeItem("lang_first");
          else localStorage.setItem("lang_first", !1);
          this.isRouterAlive = !0;
          return;
        }
        localStorage.setItem("lang_first", !0);
        if (this.$valIsNull(languages)) {
          this.$message.error("请至少引入一个语言包");
          this.isRouterAlive = !0;
          return;
        }
        const {data: settings} = await Object(n["e"])();
        let selected = false;
        function selectLanguage(language) {
          localStorage.setItem("zjmf_lang_country_imgUrl", language.country_imgUrl);
          localStorage.setItem("zjmf_lang_type", language.display_flag);
          localStorage.setItem("zjmf_lang_file_name", language.file_name);
          selected = true;
        }
        languages.map(function (language) {
          if (language.display_flag == settings.data.languageSystem) selectLanguage(language);
        });
        for (const flag of ["US", "CN", "HK"]) {
          if (selected) break;
          languages.map(function (language) {
            if (flag == language.display_flag) selectLanguage(language);
          });
        }
        location.reload();
      },
      mounted: function () {}
    }),
    i = o,
    s = (requireModule("034f"), requireModule("2877")),
    m = Object(s["a"])(i, e, c, !1, null, null, null);
  exports["a"] = m.exports;
}
</script>
