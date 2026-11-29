<template>
<div class="theme-template">
  <h2>{{ $lang.theme_template }}</h2>
  <div>
    <el-button size="small" type="primary" @click="toMoreTheme">&#32;{{ $lang.moreInterface8 }}</el-button>
  </div>
  <el-tabs v-model="activeName">
    <el-tab-pane :label="$lang.official_website" name="official"></el-tab-pane>
    <el-tab-pane :label="$lang.member_center" name="menber"></el-tab-pane>
    <el-tab-pane :label="$lang.shopping_trolley" name="shoppingCart"></el-tab-pane>
  </el-tabs>
  <el-row class="topform_wrap">
    <el-form v-if='"official" === activeName' ref="templateFrom" class="mt-20" :model="templateFrom" label-width="100px" label-position="top">
      <div class="oauth_msg pl-10">&#32;{{ $lang.theme_template_hint }}&#32;</div>
      <el-form-item :label="$lang.whether_open_theme_template" prop="is_themes">
        <el-switch active-value="1" inactive-value="0" v-model="templateFrom.is_themes"></el-switch>
      </el-form-item>
      <el-form-item v-if='"1" === templateFrom.is_themes' :label="$lang.select_theme_template_style" prop="themes_templates">
        <el-radio-group v-model="templateFrom.themes_templates">
          <el-radio v-for="(t, s) in themes_templates" :key="s" :label="t.name">&#32;{{ t.name }}&#32;<el-image v-if="t.img" class="mt-5" style="width: 240px; height: 120px; border-radius: 5px" :src="t.img"></el-image></el-radio>
        </el-radio-group>
      </el-form-item>
    </el-form>
    <menber-theme-template v-else ref="menberThemeTemplate" :activeName="activeName"></menber-theme-template>
  </el-row>
  <div class="bottomOperationAdd">
    <el-button size="small" type="primary" :loading="btnLoading" @click="submitForm">{{ $lang.save_the_changes }}&#32;</el-button>
    <el-button size="small" @click="resetForm">{{ $lang.cancel_changes }}</el-button>
  </div>
</div>
</template>

<legacy-template index="1">
<div class="theme-template">
  <el-row class="topform_wrap" :gutter="15">
    <el-form v-if='"menber" === activeName' ref="menberForm" class="mt-20" :model="menberForm" label-width="100px" label-position="top">
      <el-form-item :label="$lang.select_theme_template_style" prop="clientarea_default_themes">
        <el-radio-group v-model="menberForm.clientarea_default_themes">
          <el-radio v-for="(t, s) in clientarea_default_themes" :key="s" :label="t.name">&#32;{{ t.name }}&#32;<el-image v-if="t.img" class="mt-5" style="width: 240px; height: 120px; border-radius: 5px" :src="t.img"></el-image></el-radio>
        </el-radio-group>
      </el-form-item>
    </el-form>
    <el-form v-else-if='"shoppingCart" === activeName' ref="cartFrom" class="mt-20" :model="cartFrom" label-width="100px" label-position="top">
      <el-form-item :label="$lang.select_theme_template_style" prop="order_page_style">
        <el-radio-group v-model="cartFrom.order_page_style">
          <el-radio v-for="(t, s) in order_page_style" :key="s" :label="t.name">&#32;{{ t.name }}&#32;<el-image v-if="t.img" class="mt-5" style="width: 240px; height: 120px; border-radius: 5px" :src="t.img"></el-image></el-radio>
        </el-radio-group>
      </el-form-item>
    </el-form>
  </el-row>
</div>
</legacy-template>

<script>
// Baseline module 3508 in js/ThemeTemplate~f71cff67.bdb0d2f1.js:1:158
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var s = __adminRender0,
    r = __adminStaticRenderFns0,
    n = a("ce3c"),
    m = __adminRender1,
    i = __adminStaticRenderFns1,
    o = {
      props: {
        activeName: {
          default: "official"
        }
      },
      data: function () {
        return {
          btnLoading: !1,
          menberForm: {
            clientarea_default_themes: ""
          },
          clientarea_default_themes: [],
          cartFrom: {
            order_page_style: ""
          },
          order_page_style: []
        };
      },
      mounted: function () {
        this.getData();
      },
      watch: {
        activeName: function (e) {
          this.getData();
        }
      },
      methods: {
        handleClick: function () {
          this.getData();
        },
        submitForm: function () {
          var e = this;
          switch (this.activeName) {
            case "menber":
              this.btnLoading = !0, Object(n["f"])(this.menberForm).then(function (t) {
                200 !== t.data.status ? (e.$message({
                  message: t.data.msg,
                  type: "error"
                }), e.btnLoading = !1) : (e.$message({
                  message: t.data.msg,
                  type: "success"
                }), e.getData(), e.btnLoading = !1);
              });
              break;
            case "shoppingCart":
              this.btnLoading = !0, Object(n["f"])(this.cartFrom).then(function (t) {
                200 !== t.data.status ? (e.$message({
                  message: t.data.msg,
                  type: "error"
                }), e.btnLoading = !1) : (e.$message({
                  message: t.data.msg,
                  type: "success"
                }), e.getData(), e.btnLoading = !1);
              });
              break;
            default:
              break;
          }
        },
        resetForm: function () {
          this.getData();
        },
        getData: function () {
          var e = this,
            t = [];
          switch (this.activeName) {
            case "menber":
              for (var a in this.menberForm) t.push(a);
              Object(n["b"])({
                param: t
              }).then(function (a) {
                200 !== a.data.status ? e.$message({
                  message: a.data.msg,
                  type: "error"
                }) : (e.clientarea_default_themes = a.data.data.clientarea_default_themes || [], Object(n["a"])({
                  param: t
                }).then(function (t) {
                  200 !== t.data.status ? e.$message({
                    message: t.data.msg,
                    type: "error"
                  }) : e.menberForm = t.data.data;
                }));
              });
              break;
            case "shoppingCart":
              for (var s in this.cartFrom) t.push(s);
              Object(n["b"])({
                param: t
              }).then(function (a) {
                200 !== a.data.status ? e.$message({
                  message: a.data.msg,
                  type: "error"
                }) : (e.order_page_style = a.data.data.order_page_style || [], Object(n["a"])({
                  param: t
                }).then(function (t) {
                  200 !== t.data.status ? e.$message({
                    message: t.data.msg,
                    type: "error"
                  }) : e.cartFrom = t.data.data;
                }));
              });
              break;
            default:
              break;
          }
        }
      }
    },
    l = o,
    c = (a("01f5"), a("2877")),
    u = Object(c["a"])(l, m, i, !1, null, "0009a15f", null),
    p = u.exports,
    d = {
      components: {
        MenberThemeTemplate: p
      },
      metaInfo: {
        title: window.zjmf_cw_lang.theme_template
      },
      data: function () {
        return {
          btnLoading: !1,
          activeName: "official",
          templateFrom: {
            is_themes: void 0,
            themes_templates: ""
          },
          themes_templates: []
        };
      },
      mounted: function () {
        this.getOptions(), this.getData();
      },
      methods: {
        toMoreTheme: function () {
          window.open("https://market.idcsmart.com/shop/#/theme");
        },
        submitForm: function () {
          "official" === this.activeName ? this.submitOfficial() : this.$refs.menberThemeTemplate.submitForm();
        },
        submitOfficial: function () {
          var e = this;
          Object(n["f"])(this.templateFrom).then(function (t) {
            200 !== t.data.status ? e.$message({
              message: t.data.msg,
              type: "error"
            }) : (e.$message({
              message: t.data.msg,
              type: "success"
            }), e.getOptions(), e.getData());
          });
        },
        resetForm: function () {
          "official" === this.activeName ? this.getData() : this.$refs.menberThemeTemplate.resetForm();
        },
        getOptions: function () {
          var e = this,
            t = ["is_themes"];
          Object(n["b"])({
            param: t
          }).then(function (t) {
            200 !== t.data.status ? e.$message({
              message: t.data.msg,
              type: "error"
            }) : e.themes_templates = t.data.data.is_themes;
          });
        },
        getData: function () {
          var e = this,
            t = ["is_themes", "themes_templates"];
          Object(n["a"])({
            param: t
          }).then(function (t) {
            200 !== t.data.status ? e.$message({
              message: t.data.msg,
              type: "error"
            }) : e.templateFrom = t.data.data;
          });
        }
      }
    },
    f = d,
    g = (a("d045"), Object(c["a"])(f, s, r, !1, null, "4274c558", null));
  t["default"] = g.exports;
}
</script>

<style data-compiled="Selector list merged across scopes">
[data-v-0009a15f] .el-form-item__label,[data-v-4274c558] .el-form-item__label{line-height:20px}
</style>

<style scoped data-scope="data-v-4274c558">
.oauth_msg {
  margin-left: 10px;
  margin-bottom: 20px;
  background-color: rgba(255,160,0,.1);
  color: #798494;
  border-left: 4px solid #ffa000;
  font-size: 12px;
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
  width: 100%;
  height: 20px;
}
</style>
