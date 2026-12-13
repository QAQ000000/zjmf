<template>
<div class="admin_edit">
  <h2>{{ $route.query.id ? $lang.edit_resource_administration : $lang.add_resource_administration }}</h2>
  <el-divider></el-divider>
  <el-row class="topform_wrap">
    <el-form ref="elForm" :model="formData" :rules="rules" :label-width="labelWidth" label-position="top">
      <el-form-item :label="$lang.lord_ip" prop="in_ip">
        <el-input :style='{   width: "260px" }' size="small" autocomplete="off" :placeholder="$lang.please_enter_lord_ip" clearable="" v-model="formData.in_ip"></el-input>
      </el-form-item>
      <el-form-item :label="$lang.append_ip" prop="ip">
        <el-input :style='{   width: "260px" }' type="textarea" :autosize="{   minRows: 5,   maxRows: 5 }" :placeholder="$lang.please_use_English_half_corner_to_separate" v-model="ipListString"></el-input>
      </el-form-item>
      <el-form-item :label="$lang.remark" prop="mark">
        <el-input :style='{   width: "260px" }' type="textarea" :autosize="{   minRows: 5,   maxRows: 5 }" v-model="formData.mark"></el-input>
      </el-form-item>
      <el-form-item v-if="!$route.query.supplier" :label="$lang.upstream" prop="pid">
        <el-select :style='{   width: "260px" }' size="small" :placeholder="$lang.please_select_upstream" v-model="formData.pid">
          <el-option v-for="(e, t) in UpStreamNameList" :key="t" :label="e.name" :value="e.id"></el-option>
        </el-select>
      </el-form-item>
      <el-form-item :label="$lang.configuration" prop="pz">
        <el-input :style='{   width: "260px" }' size="small" autocomplete="off" :placeholder="$lang.please_enter_configuration" clearable="" v-model="formData.pz"></el-input>
      </el-form-item>
      <el-form-item :label="$lang.user_name" prop="username">
        <el-input :style='{   width: "260px" }' size="small" autocomplete="off" :placeholder="$lang.please_enter_user_name" clearable="" v-model="formData.username"></el-input>
      </el-form-item>
      <el-form-item :label="$lang.password" prop="password">
        <el-input :style='{   width: "260px" }' size="small" auto-complete="new-password" show-password="" :placeholder="$lang.please_enter_password" clearable="" v-model="formData.password"></el-input>
      </el-form-item>
      <el-form-item :label="$lang.cost" prop="total">
        <el-input-number :style='{   width: "260px" }' :controls="false" :min="0" :precision="2" size="small" autocomplete="off" :placeholder="$lang.please_enter_cost" clearable="" v-model="formData.total"></el-input-number>
      </el-form-item>
      <el-form-item :label="$lang.expire_date" prop="paid_time">
        <el-date-picker :style='{   width: "260px" }' size="small" value-format="timestamp" type="datetime" :placeholder="$lang.select_date_and_time" align="center" v-model="paid_time"></el-date-picker>
      </el-form-item>
      <el-form-item :label="$lang.control_mode" prop="control_mode">
        <span slot="label">&#32;{{ $lang.control_mode }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.mode_support }}</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
        <el-select :style='{   width: "260px" }' size="small" :placeholder="$lang.please_select_the_control_mode" v-model="formData.control_mode">
          <el-option v-for="(e, t) in control_modeOptions" :key="t" :label="e.name" :disabled="e.disabled" :value="e.value"></el-option>
        </el-select>
      </el-form-item>
      <template v-if='"ipmi" === formData.control_mode || "dcim_client" === formData.control_mode'>
        <template v-if='"ipmi" === formData.control_mode'>
          <el-row>
            <el-col :xs="24" :sm="12">
              <el-form-item label="IPMI IP" prop="ipmi">
                <el-input :style='{   width: "100%" }' size="small" autocomplete="off" :placeholder="$lang.please_enter_ipmi_ip" clearable="" v-model="formData.ipmi"></el-input>
              </el-form-item>
            </el-col>
          </el-row>
          <el-row>
            <el-col :xs="24" :sm="12">
              <el-form-item :label="$lang.versions" prop="ipmi_version">
                <el-select :style='{   width: "100%" }' size="small" :placeholder="$lang.please_select_version" v-model="formData.ipmi_version">
                  <el-option v-for="(e, t) in ipmi_versionOptions" :key="t" :label="e.name" :value="e.value"></el-option>
                </el-select>
              </el-form-item>
            </el-col>
          </el-row>
        </template>
        <template v-if='"dcim_client" === formData.control_mode'>
          <el-row>
            <el-col :xs="24" :sm="12">
              <el-form-item :label="$lang.rubiks_cube_dcim_client_address" prop="dcim_client_url">
                <el-input :style='{   width: "100%" }' size="small" autocomplete="off" :placeholder="$lang.http_first_add_a_domain_name" clearable="" v-model="formData.dcim_client_url"></el-input>
              </el-form-item>
            </el-col>
          </el-row>
          <el-row>
            <el-col :xs="24" :sm="12">
              <el-form-item :label="$lang.server_id" prop="dcim_client_id">
                <el-input :style='{   width: "100%" }' size="small" autocomplete="off" :placeholder="$lang.please_enter_server_id" clearable="" v-model="formData.dcim_client_id"></el-input>
              </el-form-item>
            </el-col>
          </el-row>
        </template>
        <el-row>
          <el-col :xs="24" :sm="12">
            <el-form-item :label="variableUserName + $lang.user_name" prop="root">
              <el-input :style='{   width: "100%" }' size="small" autocomplete="off" :placeholder="$lang.please_enter + variableUserName + $lang.user_name" clearable="" v-model="formData.root"></el-input>
            </el-form-item>
          </el-col>
        </el-row>
        <el-row>
          <el-col :xs="24" :sm="12">
            <el-form-item :label="variablePassWord + $lang.password" prop="pwd">
              <el-input :style='{   width: "100%" }' size="small" autocomplete="off" show-password="" :placeholder="$lang.please_enter + variablePassWord.user_name" auto-complete="new-password" clearable="" v-model="formData.pwd"></el-input>
            </el-form-item>
          </el-col>
        </el-row>
      </template>
    </el-form>
  </el-row>
  <div class="bottomOperationAdd">
    <el-button size="small" type="primary" :loading="btnLoading" @click="submitForm">{{ $lang.submit }}</el-button>
    <el-button size="small" @click="goBack">{{ $lang.get_back }}</el-button>
    <el-button size="small" @click="resetForm">{{ $lang.reset }}</el-button>
  </div>
</div>
</template>

<script>
// Baseline module b002 in js/AddOrEditResource~31ecd969.d26abf77.js:1:4474
export default function (e, t, r) {
  "use strict";

  r.r(t);
  var a = __adminRender0,
    i = __adminStaticRenderFns0,
    o = (r("4160"), r("a15b"), r("a9e3"), r("ac1f"), r("1276"), r("159b"), r("4e25")),
    s = {
      metaInfo: {
        title: window.zjmf_cw_lang.source_management
      },
      data: function () {
        return {
          variableUserName: "",
          variablePassWord: "",
          labelWidth: window.document.body.clientWidth > 768 ? "120px" : null,
          UpStreamNameList: [],
          submitFormInfo: {},
          paid_time: void 0,
          formData: {
            username: "",
            password: "",
            dcim_client_id: void 0,
            dcim_client_url: void 0,
            in_ip: void 0,
            ip: void 0,
            ipmi: void 0,
            pz: void 0,
            pid: void 0,
            root: void 0,
            pwd: void 0,
            total: void 0,
            control_mode: void 0,
            paid_time: void 0,
            mark: ""
          },
          ipListString: void 0,
          control_modeOptions: [],
          ipmi_versionOptions: [{
            name: "v1.5",
            value: "1.5"
          }, {
            name: "v2.0",
            value: "2.0"
          }],
          rules: {
            ipmi: [{
              required: !0,
              message: this.$lang.please_enter_ipmi_ip,
              trigger: "blur"
            }, {
              required: !0,
              pattern: /^(?:(?:25[0-5]|2[0-4][0-9]|[01]?[0-9][0-9]?)\.){3}(?:25[0-5]|2[0-4][0-9]|[01]?[0-9][0-9]?)$/,
              message: "不符合格式要求,请输入例如192.168.1.1",
              trigger: "blur"
            }],
            username: [{
              required: !0,
              message: this.$lang.please_enter_user_name,
              trigger: "blur"
            }],
            password: [{
              required: !0,
              message: this.$lang.please_enter_password,
              trigger: "blur"
            }],
            root: [{
              required: !0,
              message: this.$lang.please_enter_user_name,
              trigger: "blur"
            }],
            ipmi_version: [{
              required: !0,
              message: this.$lang.please_select_version,
              trigger: "blur"
            }],
            pz: [{
              required: !1,
              message: this.$lang.please_enter_configuration,
              trigger: "blur"
            }],
            pid: [{
              required: !0,
              message: this.$lang.please_select_upstream,
              trigger: "blur"
            }],
            pwd: [{
              required: !0,
              message: this.$lang.please_enter_password,
              trigger: "blur"
            }],
            total: [{
              required: !1,
              message: this.$lang.please_enter_cost,
              trigger: "blur"
            }],
            paid_time: [{
              required: !1,
              message: this.$lang.please_enter_expiration_time,
              trigger: "blur"
            }],
            control_mode: [{
              required: !0,
              message: this.$lang.please_select_the_control_mode,
              trigger: "blur"
            }],
            ip: [{
              required: !1,
              message: this.$lang.please_enter_append_ip,
              trigger: "blur"
            }],
            dcim_client_id: [{
              required: !0,
              message: this.$lang.please_enter_server_id,
              trigger: "blur"
            }],
            dcim_client_url: [{
              required: !0,
              message: this.$lang.please_enter_rubiks_cube_dcim_client_address,
              trigger: "blur"
            }],
            in_ip: [{
              required: !0,
              message: this.$lang.please_ip,
              trigger: "blur"
            }, {
              required: !0,
              pattern: /^(?:(?:25[0-5]|2[0-4][0-9]|[01]?[0-9][0-9]?)\.){3}(?:25[0-5]|2[0-4][0-9]|[01]?[0-9][0-9]?)$/,
              message: "不符合格式要求,请输入例如192.168.1.1",
              trigger: "blur"
            }]
          },
          btnLoading: !1
        };
      },
      methods: {
        async submitForm() {
          this.$refs.elForm.validate(async valid => {
            if (!valid) return -1;

            if (!this.$route.query.id) {
              this.btnLoading = true;
              if (this.ipListString !== undefined && this.ipListString !== "") {
                this.formData.ip = this.ipListString.split(",");
              }
              this.formData.paid_time = this.paid_time / 1e3;
              const {data} = await Object(o["a"])(this.formData);
              if (data.status === 200) {
                this.$message.success(this.$lang.successfully_added);
                this.$router.push({
                  name: "munualResource",
                  params: {id: data.id, type: this.formData.control_mode}
                });
              } else {
                this.$message.error("".concat(data.msg));
              }
              this.btnLoading = false;
            } else if (this.$route.query.id) {
              this.formData.paid_time = this.paid_time / 1e3;
              Object.assign(this.submitFormInfo, this.formData);
              this.submitFormInfo.id = Number(this.$route.query.id);
              if (this.ipListString !== undefined && this.ipListString !== "") {
                this.submitFormInfo.ip = this.ipListString.split(",");
              }
              this.btnLoading = true;
              const {data} = await Object(o["n"])(this.submitFormInfo);
              if (data.status === 200) {
                this.$message.success(this.$lang.update_data_successful);
                this.$router.push({
                  name: "munualResource",
                  params: {id: this.formData.id, type: this.formData.control_mode}
                });
              } else {
                this.$message.error("".concat(data.msg));
              }
              this.btnLoading = false;
            }
          });
        },
        resetForm: function () {
          this.$refs.elForm.resetFields();
        },
        goBack: function () {
          this.$router.go(-1);
        },
        async editInit() {
          this.getUpStreamListData();
          const {data} = await Object(o["r"])({id: this.$route.query.id});
          if (data.status !== 200) {
            if (data.msg) this.$message.error(data.msg);
            return;
          }
          const resource = data.data[0];
          let additionalIps = "";
          resource.ip.forEach((entry, index) => {
            if (index !== 0) {
              additionalIps += entry.ip;
              if (index !== resource.ip.length - 1) additionalIps += ",";
            }
          });
          this.ipListString = additionalIps;
          this.paid_time = 1e3 * resource.paid_time;
          this.formData = resource;
        },
        addInit: function () {
          this.formData.in_ip = void 0, this.formData.ip = void 0, this.formData.pz = void 0, this.formData.uname = void 0, this.formData.ipmi = void 0, this.formData.ipmijq = void 0, this.formData.total = void 0, this.formData.names = void 0, this.formData.paid_time = void 0, this.ipListString = void 0, this.getUpStreamListData(), this.getAddData();
        },
        async getAddData() {
          const {data} = await Object(o["c"])();
          this.control_modeOptions = data.control_mode;
        },
        async getUpStreamListData() {
          const {data} = await Object(o["s"])({type: "all"});
          if (data.status !== 200) {
            if (data.msg) this.$message.error(data.msg);
            return;
          }
          this.UpStreamNameList = data.data;
        },
        confirmPwdChange: function () {
          this.formData.confirmPwd !== this.formData.pwd ? (this.pwdDiff = !0, this.pwdDiffMsg = this.$lang.two_pwd_inconsistent) : (this.pwdDiff = !1, this.pwdDiffMsg = "");
        },
        async editPageData() {
          const {data} = await Object(o["m"])(this.$route.query.id);
          if (data.status !== 200) {
            this.$message.error(data.msg);
            return;
          }
          this.control_modeOptions = data.control_mode;
          this.UpStreamNameList = data.data;
          this.formData = data.res;
          this.paid_time = 1e3 * data.res.paid_time;
          if (data.ip.length) {
            const ips = [];
            for (let index = 0; index < data.ip.length; index++) ips.push(data.ip[index].ip);
            this.ipListString = ips.join();
          }
        }
      },
      mounted: function () {
        this.$route.query.supplier && (this.formData.pid = this.$route.query.aid), this.$route.query.id ? this.editPageData() : this.addInit();
      },
      watch: {
        "formData.root": {
          handler: function (e) {
            if ("dcim_client" === this.formData.control_mode) {
              var t = /^(?:(?:25[0-5]|2[0-4][0-9]|[01]?[0-9][0-9]?)\.){3}(?:25[0-5]|2[0-4][0-9]|[01]?[0-9][0-9]?)$/;
              this.rules.dcim_client_id[0].required = !t.test(e);
            }
          },
          immediate: !0,
          deep: !0
        },
        "formData.control_mode": {
          handler: function (e) {
            "ipmi" === e ? (this.variableUserName = "IPMI", this.variablePassWord = "IPMI") : "dcim_client" === e && (this.variableUserName = "魔方DCIM", this.variablePassWord = "魔方DCIM");
          },
          immediate: !0,
          deep: !0
        }
      }
    },
    l = s,
    u = (r("46c1"), r("2877")),
    c = Object(u["a"])(l, a, i, !1, null, "6d9c50d6", null);
  t["default"] = c.exports;
}
</script>

<style scoped data-scope="data-v-6d9c50d6">
::v-deep .el-form-item__label {
  line-height: 20px;
}
.admin_edit::v-deep .el-checkbox__label {
  display: inline-grid;
  white-space: pre-line;
  word-wrap: break-word;
  overflow: hidden;
  line-height: 20px;
}
@media screen and (max-width:768px) {
  .admin_edit::v-deep .el-checkbox-group {
    display: -webkit-box;
    display: -ms-flexbox;
    display: flex;
    -webkit-box-orient: vertical;
    -webkit-box-direction: normal;
    -ms-flex-direction: column;
    flex-direction: column;
  }
}
.el-switch__label>span {
  display: inline-block;
  width: 221px;
}
</style>
