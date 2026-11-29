<template>
<div class="tinymce">
  <editor :init="init" v-model="myValue"></editor>
</div>
</template>

<script>
// Baseline module bd89 in js/app~d0ae3f07.ff058131.js:1:74496
export default function (module, exports, requireModule) {
  "use strict";

  var e = __adminRender0,
    c = __adminStaticRenderFns0,
    h = (requireModule("a9e3"), requireModule("a27e")),
    n = requireModule("e562"),
    o = requireModule.n(n),
    i = (requireModule("7913"), requireModule("ca72")),
    s = (requireModule("4ea8"), requireModule("4237"), requireModule("64d8"), requireModule("07d1"), requireModule("84ec"), requireModule("f557"), requireModule("9434"), requireModule("2d33"), requireModule("34de"), requireModule("e455"), {
      name: "tinymce",
      props: {
        value: {
          type: String,
          default: ""
        },
        height: {
          type: Number,
          default: 250
        },
        insertTxt: {
          type: String,
          default: ""
        }
      },
      data: function () {
        return {
          init: {
            language_url: "US" == localStorage.getItem("zjmf_lang_type") ? "" : "HK" == localStorage.getItem("zjmf_lang_type") ? "tinymce/langs/zh_TW.js" : "tinymce/langs/zh_CN.js",
            language: "US" == localStorage.getItem("zjmf_lang_type") ? "" : "HK" == localStorage.getItem("zjmf_lang_type") ? "zh_TW" : "zh_CN",
            skin_url: "tinymce/skins/lightgray",
            height: this.height,
            plugins: "link lists image code table colorpicker textcolor wordcount contextmenu fullpage",
            toolbar: "bold italic underline strikethrough | fontsizeselect | forecolor backcolor | alignleft aligncenter alignright alignjustify | bullist numlist | outdent indent blockquote | undo redo | link unlink image fullpage code | removeformat",
            images_upload_url: "/api/admin/upload",
            image_advtab: !0,
            convert_urls: !1,
            images_upload_handler: function (a, l, t) {
              var e = new FormData();
              e.append("image", a.blob(), a.filename()), h["a"].post("/upload", e, {
                "Content-Type": "multipart/form-data"
              }).then(function (a) {
                var e = {};
                200 === a.status ? (e.location = a.data.data, e && "string" === typeof e.location ? l(e.location) : t("Invalid JSON: " + a)) : t("HTTP Error: " + a.msg);
              });
            }
          },
          myValue: this.value
        };
      },
      watch: {
        value: function (a) {
          this.myValue = a;
        },
        myValue: function (a) {
          this.$emit("input", a);
        },
        insertTxt: function (a) {
          o.a.activeEditor.execCommand("mceInsertContent", !1, a);
        }
      },
      mounted: function () {
        o.a.init({});
      },
      components: {
        Editor: i["a"]
      }
    }),
    m = s,
    d = requireModule("2877"),
    r = Object(d["a"])(m, e, c, !1, null, null, null),
    f = r.exports,
    u = {
      install: function (a) {
        a.component("TinymceEditor", f);
      }
    };
  exports["a"] = u;
}
</script>
