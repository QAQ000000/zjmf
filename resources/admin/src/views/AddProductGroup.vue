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
  r("b0c0");
  var a = __adminRender0,
    o = __adminStaticRenderFns0,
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
        async getData() {
          if (this.id && this.createType === "1") {
            const { data: result } = await Object(u["w"])(this.id);
            if (result.status !== 200) return false;
            const { data } = result;
            const group = data.productgroup;
            this.addGroupForm = Object.assign({}, this.addGroupForm, group);
            this.defaultPage = this.addGroupForm.tpl_type === "custom" ? 1 : 0;
            this.addGroupForm.publication = group.publication;
            this.addGroupForm.name = group.name;
            this.addGroupForm.headline = group.headline;
            this.addGroupForm.tagline = group.tagline;
            this.addGroupForm.order_frm_tpl = group.order_frm_tpl;
            this.addGroupForm.gateways = data.allgateways;
            this.addGroupForm.hidden = group.hidden;
            this.addGroupForm.gid = group.gid;
            this.firstGroups = data.firstGroups;
            this.addGroupForm.order_frm_tpl = group.order_frm_tpl || data.default_page;
            this.cart_themes = data.cart_themes;
            for (const key in data.activeGatewayArr) {
              this.activeGatewayOption.push({ key, value: data.activeGatewayArr[key] });
            }
          } else if (this.id) {
            const { data } = await Object(u["o"])({ id: this.id });
            if (data.status !== 200) return false;
            const group = data.data.productfirstgroup;
            this.addGroupForm.name = group.name;
            this.addGroupForm.hidden = group.hidden;
          } else {
            const { data: result } = await Object(u["w"])();
            if (result.status !== 200) return false;
            const { data } = result;
            for (const key in data.activeGatewayArr) {
              this.activeGatewayOption.push({ key, value: data.activeGatewayArr[key] });
            }
            this.firstGroups = data.firstGroups;
            this.addGroupForm.gid = data.firstGroups.length ? data.firstGroups[0].id : undefined;
            this.addGroupForm.order_frm_tpl = data.default_page;
            this.cart_themes = data.cart_themes;
          }
        },
        saveSubmit() {
          this.$refs.addGroupFormRef.validate(async valid => {
            if (!valid) return false;
            const isProductGroup = this.createType === "1";
            if (isProductGroup) {
              this.addGroupForm.type = this.prePage === "custom" ? 1 : this.prePage === "dcim" ? 2 : 3;
            }
            if (this.id) this.addGroupForm.id = this.id;
            if (isProductGroup) {
              this.addGroupForm.tpl_type = this.defaultPage === 0 ? "default" : "custom";
              if (this.defaultPage === 0) this.addGroupForm.order_frm_tpl = "default";
            }
            this.btnLoading = true;
            const save = isProductGroup ? u["p"] : u["B"];
            const { data } = await save(this.addGroupForm);
            if (data.status !== 200) {
              this.$message.error(data.msg);
            } else {
              this.$message.success(data.msg);
              if (this.prePage === "dcim") this.$router.push("/dcim-product");
              else if (this.prePage === "dcimcloud") this.$router.push("/zjmfcloud-product");
              else this.$router.push("/product-server");
            }
            this.btnLoading = false;
          });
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
