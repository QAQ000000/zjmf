<template>
<div class="addgroup">
  <h2 v-if="id">{{ $lang.edit_product_group }}</h2>
  <h2 v-else>{{ $lang.add_product_group }}</h2>
  <el-divider></el-divider>
  <div class="addgroup_form">
    <el-row>
      <el-col class="from-box" :xs="24" :sm="12" :md="12" :lg="12" :xl="12">
        <el-form ref="addGroupFormRef" :model="addGroupForm" label-width="120px" :rules="addGroupFormRules">
          <el-form-item :label="$lang.create_a_type" :placeholder="$lang.please_choose">
            <el-radio-group size="small" @change='handleCreateTypeChange("addGroupFormRef")' v-model="createType">
              <el-radio label="1">{{ $lang.commodity_grouping }}</el-radio>
              <el-radio label="2">{{ $lang.primary_group }}</el-radio>
            </el-radio-group>
          </el-form-item>
          <div v-if='"1" === createType'>
            <el-form-item :label="$lang.primary_group" prop="gid" :placeholder="$lang.please_choose">
              <el-select size="small" v-model="addGroupForm.gid">
                <el-option v-for="(e, t) in firstGroups" :key='"firstgroup" + t' :value="e.id" :label="e.name"></el-option>
              </el-select>
            </el-form-item>
            <el-form-item :label="$lang.commodity_group_name" prop="name">
              <el-input size="small" :placeholder="$lang.please_enter_commodity_group_name" v-model="addGroupForm.name"></el-input>
            </el-form-item>
            <el-form-item :label="$lang.commodity_group_title">
              <el-input size="small" :placeholder="$lang.commodity_group_title_pla" v-model="addGroupForm.headline"></el-input>
            </el-form-item>
            <el-form-item :label="$lang.merchandise_group_slogan">
              <el-input size="small" :placeholder="$lang.such_as" v-model="addGroupForm.tagline"></el-input>
            </el-form-item>
            <catalog-publication-settings v-model="addGroupForm.publication" entity="group" :record-id="id" />
            <el-form-item :label="$lang.order_form_template">
              <el-radio-group v-model="defaultPage">
                <el-radio :label="0">{{ $lang.system_default }}</el-radio>
                <el-radio :label="1">{{ $lang.custom }}</el-radio>
              </el-radio-group>
            </el-form-item>
            <el-form-item v-if="1 === defaultPage" label="" prop="order_frm_tpl">
              <el-select class="mt-10" size="small" v-model="addGroupForm.order_frm_tpl">
                <el-option v-for="(e, t) in cart_themes" :key="t" :label="e" :value="e"></el-option>
              </el-select>
            </el-form-item>
          </div>
          <div v-if='"2" === createType'>
            <el-form-item key="name" :label="$lang.grouping_name" prop="name">
              <el-input size="small" :placeholder="$lang.please_enter_commodity_group_name" v-model="addGroupForm.name"></el-input>
            </el-form-item>
          </div>
          <el-form-item :label="$lang.whether_to_hide">
            <el-radio :label="1" v-model="addGroupForm.hidden">{{ $lang.conceal }}</el-radio>
            <el-radio :label="0" v-model="addGroupForm.hidden">{{ $lang.no_conceal }}</el-radio>
          </el-form-item>
        </el-form>
      </el-col>
    </el-row>
  </div>
  <div class="addgroup_btns">
    <el-row>
      <el-col class="text-cent" :xs="24" :sm="24" :md="24" :lg="24" :xl="24">
        <el-button size="small" type="primary" :loading="btnLoading" @click="saveSubmit">{{ $lang.save_the_changes }}</el-button>
        <el-button size="small" @click="goBack">{{ $lang.get_back }}</el-button>
        <el-button size="small" @click="cancel">{{ $lang.cancel_changes }}</el-button>
      </el-col>
    </el-row>
  </div>
</div>
</template>

<script>
// Baseline module 9493 in js/AddProductGroup~f71cff67.6cedca3a.js:1:183
export default function (e, t, r) {
  "use strict";

  r.r(t);
  var a = __adminRender0,
    o = __adminStaticRenderFns0,
    n = (r("b0c0"), r("96cf"), r("1da1")),
    u = r("f421"),
    d = {
      components: {CatalogPublicationSettings: r("catalog-publication-settings").default},
      metaInfo: {
        title: window.zjmf_cw_lang.commodity_settings
      },
      data: function () {
        return {
          prePage: this.$route.query.prePage,
          id: void 0,
          activeGatewayOption: [],
          defaultPage: 0,
          addGroupForm: {
            publication: undefined,
            tpl_type: "default",
            name: "",
            headline: "",
            tagline: "",
            order_frm_tpl: 0,
            gateways: [],
            hidden: 0,
            gid: void 0
          },
          cart_themes: [],
          addGroupFormRules: {
            name: [{
              required: !0,
              message: this.$lang.please_enter_a_group_name,
              trigger: "blur"
            }],
            gateways: [{
              type: "array",
              required: !0,
              message: this.$lang.please_select_at_least_one_available_payment_interface,
              trigger: "change"
            }],
            gid: [{
              required: !0,
              message: this.$lang.please_select_the_first_level_group,
              trigger: "change"
            }]
          },
          btnLoading: !1,
          createType: this.$route.query.type || "1",
          firstGroups: []
        };
      },
      methods: {
        getId: function () {
          this.id = this.$route.query.id;
        },
        getData: function () {
          var e = this;
          return Object(n["a"])(regeneratorRuntime.mark(function t() {
            var r, a, o, n, d, c, i, s, l, p;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  if (!e.id) {
                    t.next = 31;
                    break;
                  }
                  if ("1" !== e.createType) {
                    t.next = 21;
                    break;
                  }
                  return t.next = 4, Object(u["w"])(e.id);
                case 4:
                  if (r = t.sent, a = r.data, 200 === a.status) {
                    t.next = 8;
                    break;
                  }
                  return t.abrupt("return", !1);
                case 8:
                  e.addGroupForm = Object.assign({}, e.addGroupForm, a.data.productgroup);
                  e.defaultPage = e.addGroupForm.tpl_type === "custom" ? 1 : 0;
                  for (o in e.addGroupForm.publication = a.data.productgroup.publication, e.addGroupForm.name = a.data.productgroup.name, e.addGroupForm.headline = a.data.productgroup.headline, e.addGroupForm.tagline = a.data.productgroup.tagline, e.addGroupForm.order_frm_tpl = a.data.productgroup.order_frm_tpl, e.addGroupForm.gateways = a.data.allgateways, e.addGroupForm.hidden = a.data.productgroup.hidden, e.addGroupForm.gid = a.data.productgroup.gid, e.firstGroups = a.data.firstGroups, e.addGroupForm.order_frm_tpl = a.data.productgroup.order_frm_tpl || a.data.default_page, e.cart_themes = a.data.cart_themes, a.data.activeGatewayArr) n = {
                    key: o,
                    value: a.data.activeGatewayArr[o]
                  }, e.activeGatewayOption.push(n);
                  t.next = 29;
                  break;
                case 21:
                  return t.next = 23, Object(u["o"])({
                    id: e.id
                  });
                case 23:
                  if (d = t.sent, c = d.data, 200 === c.status) {
                    t.next = 27;
                    break;
                  }
                  return t.abrupt("return", !1);
                case 27:
                  e.addGroupForm.name = c.data.productfirstgroup.name, e.addGroupForm.hidden = c.data.productfirstgroup.hidden;
                case 29:
                  t.next = 42;
                  break;
                case 31:
                  return t.next = 33, Object(u["w"])();
                case 33:
                  if (i = t.sent, s = i.data, 200 === s.status) {
                    t.next = 37;
                    break;
                  }
                  return t.abrupt("return", !1);
                case 37:
                  for (l in s.data.activeGatewayArr) p = {
                    key: l,
                    value: s.data.activeGatewayArr[l]
                  }, e.activeGatewayOption.push(p);
                  e.firstGroups = s.data.firstGroups, e.addGroupForm.gid = s.data.firstGroups.length ? s.data.firstGroups[0].id : void 0, e.addGroupForm.order_frm_tpl = s.data.default_page, e.cart_themes = s.data.cart_themes;
                case 42:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        saveSubmit: function () {
          var e = this;
          this.$refs.addGroupFormRef.validate(function () {
            var t = Object(n["a"])(regeneratorRuntime.mark(function t(r) {
              var a, o, n, d;
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (r) {
                      t.next = 2;
                      break;
                    }
                    return t.abrupt("return", !1);
                  case 2:
                    if ("1" !== e.createType) {
                      t.next = 15;
                      break;
                    }
                    return "custom" === e.prePage ? e.addGroupForm.type = 1 : "dcim" === e.prePage ? e.addGroupForm.type = 2 : e.addGroupForm.type = 3, e.id && (e.addGroupForm.id = e.id), e.addGroupForm.tpl_type = e.defaultPage === 0 ? "default" : "custom", 0 === e.defaultPage && (e.addGroupForm.order_frm_tpl = "default"), e.btnLoading = !0, t.next = 9, Object(u["p"])(e.addGroupForm);
                  case 9:
                    a = t.sent, o = a.data, 200 !== o.status ? e.$message.error(o.msg) : (e.$message.success(o.msg), "dcim" === e.prePage ? e.$router.push("/dcim-product") : "dcimcloud" === e.prePage ? e.$router.push("/zjmfcloud-product") : e.$router.push("/product-server")), e.btnLoading = !1, t.next = 23;
                    break;
                  case 15:
                    return e.id && (e.addGroupForm.id = e.id), e.btnLoading = !0, t.next = 19, Object(u["B"])(e.addGroupForm);
                  case 19:
                    n = t.sent, d = n.data, 200 !== d.status ? e.$message.error(d.msg) : (e.$message.success(d.msg), "dcim" === e.prePage ? e.$router.push("/dcim-product") : "dcimcloud" === e.prePage ? e.$router.push("/zjmfcloud-product") : e.$router.push("/product-server")), e.btnLoading = !1;
                  case 23:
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
          this.$refs.addGroupFormRef.resetFields();
        },
        goBack: function () {
          this.$router.go(-1);
        },
        handleCreateTypeChange: function (e) {
          1 == this.createType && this.$refs[e].clearValidate("name");
        }
      },
      created: function () {
        this.$route.query.id && this.getId(), this.getData();
      }
    },
    c = d,
    i = (r("4d80"), r("2877")),
    s = Object(i["a"])(c, a, o, !1, null, "3a5e122a", null);
  t["default"] = s.exports;
}
</script>

<style scoped data-scope="data-v-3a5e122a">
.text-cent {
  text-align: center;
}
.from-box {
  margin: 0 25%;
}
@media screen and (max-width:768Px) {
  .from-box {
    margin: 0;
  }
}
</style>
