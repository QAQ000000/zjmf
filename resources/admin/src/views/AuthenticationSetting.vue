<template>
<div>
  <h5 style="margin-top: 0">&#32;{{ $lang.authorization_setting_tips_text }}&#32;<el-link type="primary" href="https://bbs.idcsmart.com/forum.php?mod=viewthread&amp;tid=67&amp;extra=page%3D1%26filter%3Dtypeid%26typeid%3D7" target="blank">{{ $lang.help_document }}</el-link></h5>
  <el-tabs @tab-click="tabClick" v-model="activeName">
    <el-tab-pane :label="$lang.basic" name="first">
      <el-row style="overflow: auto" :gutter="15">
        <el-form ref="elForm" :model="formData" :rules="rules" label-width="auto">
          <el-col :span="24">
            <div class="set-div-f">
              <el-form-item :label="$lang.name_authentication" prop="certifi_open">
                <el-switch active-text="" active-value="1" inactive-value="2" v-model="formData.certifi_open"></el-switch>
              </el-form-item>
              <el-form-item :label="$lang.advanced_setting" prop="certifi_business_btn">
                <el-switch active-text="" active-value="1" inactive-value="2" v-model="formData.certifi_business_btn"></el-switch>
              </el-form-item>
            </div>
          </el-col>
          <el-col v-if='"1" === formData.certifi_open' :span="24">
            <el-form-item :label="$lang.auto_update_name" prop="certifi_realname">
              <el-switch :active-text="$lang.auto_update_name_tips_text" active-value="1" inactive-value="0" v-model="formData.certifi_realname"></el-switch>
            </el-form-item>
          </el-col>
          <el-col v-if='"1" === formData.certifi_open' :span="24">
            <el-form-item :label="$lang.phone_num_binding_must" prop="certifi_isbindphone">
              <span slot="label">&#32;{{ $lang.phone_num_binding_must }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.phone_num_binding_must_tips_text }}</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
              <el-switch active-value="1" inactive-value="0" v-model="formData.certifi_isbindphone"></el-switch>
            </el-form-item>
          </el-col>
          <el-col v-if='"1" === formData.certifi_open' :span="24">
            <el-form-item :label="$lang.send_message_automatically_after_audit" prop="artificial_auto_send_msg">
              <el-switch :active-text="$lang.send_message_automatically_after_audit_tip" active-value="1" inactive-value="0" @change='switchChange("artificial_auto_send_msg")' v-model="formData.artificial_auto_send_msg"></el-switch>
            </el-form-item>
          </el-col>
          <el-col v-if='"1" === formData.certifi_open' :span="24">
            <el-form-item :label="$lang.no_real_name_down_product" prop="certifi_is_stop">
              <el-switch :active-text="$lang.no_real_name_down_product_tips_text" active-value="1" inactive-value="0" v-model="formData.certifi_is_stop"></el-switch>
            </el-form-item>
          </el-col>
          <el-col v-if='"1" === formData.certifi_is_stop &amp;&amp; "1" === formData.certifi_open' :span="23">
            <el-form-item :label="$lang.suspension_period" prop="certifi_stop_day">
              <el-input-number :style='{   width: "200px" }' size="small" :placeholder="$lang.suspension_period_tips_text" clearable="" :controls="false" :precision="0" v-model="formData.certifi_stop_day"></el-input-number>
            </el-form-item>
          </el-col>
          <el-col v-if='"1" === formData.certifi_open' :span="24">
            <el-form-item :label="$lang.need_card_id" prop="certifi_is_upload">
              <el-switch :active-text="$lang.need_card_id_tips_text" active-value="1" inactive-value="2" v-model="formData.certifi_is_upload"></el-switch>
            </el-form-item>
          </el-col>
          <el-col v-if='"1" === formData.certifi_open &amp;&amp; "1" === formData.certifi_business_btn' :span="24">
            <el-form-item :label="$lang.enterprise_certification_advanced_settings" prop="certifi_business_open">
              <el-switch :active-text="$lang.enterprise_certification_advanced_settings_tip" active-value="1" inactive-value="0" @change='switchChange("certifi_business_open")' v-model="formData.certifi_business_open"></el-switch>
            </el-form-item>
          </el-col>
          <el-col v-if='"1" === formData.certifi_open &amp;&amp; "1" === formData.certifi_business_open &amp;&amp; "1" === formData.certifi_business_btn' :span="24">
            <el-form-item :label="$lang.business_license_upload" prop="certifi_business_is_upload">
              <el-switch :active-text="$lang.business_license_upload_tip" active-value="1" inactive-value="0" @change='switchChange("certifi_business_is_upload")' v-model="formData.certifi_business_is_upload"></el-switch>
            </el-form-item>
          </el-col>
          <el-col v-if='"1" === formData.certifi_open &amp;&amp; "1" === formData.certifi_business_open &amp;&amp; "1" === formData.certifi_business_btn' :span="24">
            <el-form-item :label="$lang.power_of_attorney_upload" prop="certifi_business_is_author">
              <el-switch :active-text="$lang.power_of_attorney_upload_tip" active-value="1" inactive-value="0" @change='switchChange("certifi_business_is_author")' v-model="formData.certifi_business_is_author"></el-switch>
            </el-form-item>
          </el-col>
          <el-col v-if='"1" === formData.certifi_open &amp;&amp; "1" === formData.certifi_business_open &amp;&amp; 1 == edition &amp;&amp; "1" === formData.certifi_business_btn' :span="24">
            <el-form-item v-if="formData.certifi_business_author_path">
              <div class="show-file">
                <p>{{ uploadFileName }}</p>
                <p>
                  <el-button size="mini" type="primary" @click="viewFile">{{ $lang.to_view }}</el-button>
                  <el-button size="mini" type="primary" @click="downloadFile">{{ $lang.download }}</el-button>
                  <el-button size="mini" @click="deleteFile">{{ $lang.delete }}</el-button>
                </p>
              </div>
            </el-form-item>
            <el-form-item v-else>
              <el-upload class="upload-demo" :action="uploadAction" :limit="1" :show-file-list="false" :before-upload="beforeUpload" :on-success="uploadSuccess">
                <el-button size="small" type="primary">{{ $lang.upload_sample_file }}</el-button>
              </el-upload>
            </el-form-item>
          </el-col>
        </el-form>
      </el-row>
      <el-col :span="24">
        <el-button size="small" type="primary" :loading="btnLoading" @click="submitForm">{{ $lang.submit }}</el-button>
        <el-button size="small" @click="resetForm">{{ $lang.reset }}</el-button>
      </el-col>
    </el-tab-pane>
    <el-tab-pane :label="$lang.interface_settings" name="second">
      <apiSetting v-if="apiListShow"></apiSetting>
    </el-tab-pane>
  </el-tabs>
</div>
</template>

<legacy-template index="1">
<!-- @include ./AuthenticationSetting/certification-drivers.html -->
</legacy-template>

<script>
// Baseline module 9afb in js/authenticationSetting~31ecd969.d736173e.js:1:1740
export default function (t, e, a) {
  "use strict";

  a.r(e);
  var i = __adminRender0,
    n = __adminStaticRenderFns0;
  a("4160"), a("caad"), a("baa5"), a("b0c0"), a("d3b7"), a("ac1f"), a("25f0"), a("2532"), a("1276"), a("159b");
  var s = a("a27e");
  function o(t) {
    return Object(s["a"])({
      url: "certifi_alipay",
      method: "put",
      data: t
    });
  }
  function l() {
    return Object(s["a"])({
      url: "certifi_three_type"
    });
  }
  function c() {
    return Object(s["a"])({
      url: "certifi_types"
    });
  }
  function u() {
    return Object(s["a"])({
      url: "config_certifi/setting"
    });
  }
  function f(t) {
    return Object(s["a"])({
      url: "config_certifi/setting",
      method: "post",
      data: t
    });
  }
  function _(t) {
    return Object(s["a"])({
      url: "config_certifi/authorDel",
      method: "delete",
      data: t
    });
  }
  var p = __adminRender1,
    d = __adminStaticRenderFns1,
    m = (a("a15b"), a("d81d"), a("ba28")),
    g = a("aa47"),
    b = a("6a8e"),
    h = {
      metaInfo: {
        title: window.zjmf_cw_lang.real_name_interface
      },
      data: function () {
        return {
          tableLoading: !1,
          labelWidth: window.document.body.clientWidth > 768 ? "auto" : null,
          moduleName: "certification",
          tableData: [],
          dialogVisible: !1,
          plInfo: {},
          btnLoading: !1,
          toggleparam: {},
          plid: 0,
          pltitle: "",
          uninstallDialogVisible: !1,
          plModel: {
            newGatewayId: void 0
          },
          gateway: []
        };
      },
      filters: {
        statusFilter: function (t) {
          return 0 === t ? "禁用" : 1 === t ? "启用" : 3 === t ? "未安装" : void 0;
        },
        smsType: function (t) {
          var e = [];
          return t.map(function (t) {
            e.push(t.name_zh);
          }), e.join("/");
        }
      },
      methods: {
        // @include ./AuthenticationSetting/driver-management.js
      },
      created: function () {
        this.getData();
      },
      mounted: function () {
        this.rowDrag();
      }
    },
    v = h,
    w = a("2877"),
    y = Object(w["a"])(v, p, d, !1, null, "383b06be", null),
    D = y.exports,
    $ = {
      inject: ["reload"],
      metaInfo: {
        title: window.zjmf_cw_lang.real_name_seetings
      },
      components: {
        apiSetting: D
      },
      data: function () {
        return {
          edition: "",
          uploadFileName: "",
          viewFileUrl: "",
          uploadAction: this.$baseUrl + "/upload_author",
          activeName: "first",
          labelWidth: window.document.body.clientWidth > 768 ? "140px" : null,
          areaWidth: window.document.body.clientWidth > 768 ? "640px" : "260px",
          formData: {
            certifi_open: void 0,
            certifi_is_stop: void 0,
            certifi_realname: void 0,
            certifi_stop_day: void 0,
            certifi_is_upload: void 0,
            certifi_select: [],
            certifi_isbindphone: void 0,
            artificial_auto_send_msg: void 0,
            certifi_business_open: void 0,
            certifi_business_is_upload: void 0,
            certifi_business_is_author: void 0,
            certifi_business_author_path: void 0,
            certifi_business_btn: void 0
          },
          settingsFormData: {
            certifi_phonethree_appcode: "",
            certifi_type: "",
            certifi_app_id: void 0,
            certifi_alipay_public_key: void 0,
            certifi_merchant_private_key: void 0,
            certifi_alipay_biz_code: void 0,
            certifi_appcode: void 0,
            certifi_three_type: "",
            name: ""
          },
          rules: {},
          settingRules: {
            certifi_type: [{
              required: !0,
              message: this.$lang.please_select_rz_api,
              trigger: "change"
            }],
            certifi_app_id: [{
              required: !0,
              message: this.$lang.please_enter + "AppID",
              trigger: "blur"
            }],
            certifi_alipay_public_key: [{
              required: !0,
              message: this.$lang.please_input_ali_gy,
              trigger: "blur"
            }],
            certifi_merchant_private_key: [{
              required: !0,
              message: this.$lang.please_input_business_gy,
              trigger: "blur"
            }],
            certifi_alipay_biz_code: [{
              required: !0,
              message: this.$lang.please_select_rz_fs,
              trigger: "change"
            }]
          },
          cetifi_typeOptions: [],
          certifi_selectOptions: [],
          certifi_alipay_biz_codeOptions: [],
          threeOptions: [],
          btnLoading: !1,
          apiListShow: !1
        };
      },
      methods: {
        switchChange: function (t) {
          0 == this.edition && (this.$message.error(this.$lang.free_version_this_feature_is_not_available), this.formData[t] = 0);
        },
        viewFile: function () {
          open(this.viewFileUrl);
        },
        downloadFile: function () {
          location.href = this.$baseUrl.replace(/\/+$/, "") + "/config_certifi/authorDown";
        },
        deleteFile: function () {
          var t = this;
          _().then(function (e) {
            200 === e.data.status ? (t.$message.success(e.data.msg), t.getData()) : t.$message.error(e.data.msg);
          });
        },
        beforeUpload: function (t) {
          var e = t.name.lastIndexOf("."),
            a = t.name.substring(e + 1, t.name.length),
            i = ["zip", "ZIP", "rar", "RAR"];
          if (i.includes(a)) return this.$message.error(this.$lang.not_uploaded_successfully), !1;
        },
        uploadSuccess: function (t, e, a) {
          this.uploadFileName = t.data.origin_name, this.formData.certifi_business_author_path = t.data.savename, this.viewFileUrl = t.path;
        },
        getType: async function () {
          const {data} = await c();
          this.cetifi_typeOptions = data.data;
        },
        checkChange: function (t) {
          t.includes("artificial") ? (this.formData.certifi_select = ["artificial"], this.certifi_selectOptions.forEach(function (t) {
            t.disabled = "artificial" !== t.value;
          })) : this.certifi_selectOptions.forEach(function (t) {
            t.disabled = !1;
          }), this.$forceUpdate();
        },
        getThree: async function () {
          const {data} = await l();
          this.threeOptions = data.data;
        },
        getData: async function () {
          const response = await u();
          const settings = response.data.data;
          this.formData.certifi_select = settings.certifi_select.split(",");
          settings.certifi_select.split(",").forEach(method => {
            if (method === "artificial") {
              this.formData.certifi_select = ["artificial"];
              this.certifi_selectOptions.forEach(option => {
                option.disabled = option.value !== "artificial";
              });
            }
          });
          this.formData.certifi_open = settings.certifi_open || undefined;
          this.formData.certifi_is_stop = settings.certifi_is_stop || undefined;
          this.formData.certifi_realname = settings.certifi_realname || undefined;
          this.formData.certifi_stop_day = settings.certifi_stop_day || undefined;
          this.formData.certifi_is_upload = settings.certifi_is_upload || undefined;
          this.formData.certifi_isbindphone = settings.certifi_isbindphone || undefined;
          this.formData.artificial_auto_send_msg = settings.artificial_auto_send_msg || undefined;
          this.formData.certifi_business_open = settings.certifi_business_open || undefined;
          this.formData.certifi_business_is_upload = settings.certifi_business_is_upload || undefined;
          this.formData.certifi_business_is_author = settings.certifi_business_is_author || undefined;
          this.formData.certifi_business_author_path = settings.certifi_business_author_path || undefined;
          this.formData.certifi_business_btn = settings.certifi_business_btn || undefined;
          this.uploadFileName = settings.certifi_business_author_path ? settings.certifi_business_author_path.split("^")[1].toString() : "";
          this.viewFileUrl = settings.certifi_business_author_path_url;
          this.edition = response.data.edition;
          this.settingsFormData.certifi_alipay_biz_code = settings.certifi_alipay_biz_code || "";
          this.settingsFormData.certifi_alipay_public_key = settings.certifi_alipay_public_key || "";
          this.settingsFormData.certifi_app_id = settings.certifi_app_id || "";
          this.settingsFormData.certifi_merchant_private_key = settings.certifi_merchant_private_key || "";
          this.settingsFormData.certifi_phonethree_appcode = settings.certifi_phonethree_appcode || "";
          this.settingsFormData.certifi_type = settings.certifi_type || undefined;
          this.cetifi_typeOptions.forEach(option => {
            if (option.value === this.settingsFormData.certifi_type) this.settingsFormData.name = option.name;
          });
          this.settingsFormData.certifi_appcode = settings.certifi_appcode || undefined;
          this.settingsFormData.certifi_three_type = settings.certifi_three_type || undefined;
        },
        submitForm: function () {
          this.$refs.elForm.validate(async valid => {
            if (!valid) return false;
            this.btnLoading = true;
            const {data} = await f(this.formData);
            if (data.status === 200) {
              this.$message.success(data.msg);
              this.getData();
            } else {
              this.$message.error(data.msg);
            }
            this.btnLoading = false;
          });
        },
        submitSettingForm: function () {
          this.$refs.elSettingForm.validate(async valid => {
            if (!valid) return false;
            this.btnLoading = true;
            this.settingsFormData.certifi_select = this.formData.certifi_select;
            const {data} = await o(this.settingsFormData);
            if (data.status === 200) {
              this.getData();
              this.$message.success(data.msg);
            } else {
              this.$message.error(data.msg);
            }
            this.btnLoading = false;
          });
        },
        resetForm: function () {
          this.$refs.elForm.resetFields();
        },
        tabClick: function () {
          "second" != this.activeName || this.apiListShow || (this.apiListShow = !0);
        }
      },
      created: function () {
        this.getData();
      },
      computed: {
        idEmpty: function () {
          return this.formData.certifi_is_stop;
        }
      },
      watch: {
        idEmpty: function (t, e) {
          "2" === t && (this.formData.certifi_stop_day = void 0);
        },
        "settingsFormData.certifi_type": {
          handler: function (t, e) {
            var a = this;
            this.cetifi_typeOptions.forEach(function (t) {
              t.value === a.settingsFormData.certifi_type && (a.settingsFormData.name = t.name);
            });
          },
          deep: !0
        }
      }
    },
    x = $,
    k = (a("19c5"), Object(w["a"])(x, i, n, !1, null, "0c380670", null));
  e["default"] = k.exports;
}
</script>

<style scoped data-scope="data-v-0c380670">
.interface::v-deep .el-form-item__label {
  line-height: 20px;
}
::v-deep .el-tabs .el-tab-pane .el-switch__label.el-switch__label--right {
  padding-right: 50px;
  white-space: nowrap;
}
.show-file {
  height: 40px;
  width: 500px;
  padding: 0 20px;
  background: #f2f2f2;
  color: #7f7f7f;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
}
.set-div-f,.show-file {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-pack: justify;
  -ms-flex-pack: justify;
  justify-content: space-between;
}
@media screen and (max-width:768px) {
  .set-div-f {
    display: block;
  }
}
</style>
