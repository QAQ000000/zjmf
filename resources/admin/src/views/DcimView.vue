<template>
<div class="dcimServer_view">
  <div class="dcimServer_view_form">
    <el-form ref="editServerFormRef" :model="editServerFormData" :rules="editServerFormRules" label-width="140px" inline="">
      <div class="wrapper__from mb-20" :data-title="$lang.interface_settings">
        <el-row class="max-1200 ml-23">
          <el-col :span="24"><el-form-item :label="$lang.name_designation" prop="name"><el-input :style='{   width: "200px" }' size="small" :placeholder="$lang.please_enter_name" clearable="" v-model="editServerFormData.name"></el-input></el-form-item><el-form-item :label="$lang.address" prop="hostname"><el-input :style='{   width: "200px" }' size="small" :placeholder="$lang.please_enter_ip_address_or_domain_name" clearable="" v-model="editServerFormData.hostname"></el-input></el-form-item><el-form-item :label="$lang.user_name" prop="username"><el-input :style='{   width: "200px" }' size="small" :placeholder="$lang.please_enter_user_name" clearable="" v-model="editServerFormData.username"></el-input></el-form-item><el-form-item label="KEY" prop="password"><el-input :style='{   width: "200px" }' size="small" :placeholder='$lang.please_enter + "KEY"' type="password" clearable="" show-password="" v-model="editServerFormData.password"></el-input></el-form-item><el-form-item :label="$lang.port" prop="port"><el-input :style='{   width: "200px" }' size="small" :placeholder="$lang.please_enter_port" clearable="" v-model="editServerFormData.port"></el-input></el-form-item><el-form-item :label="$lang.financial_mark" prop="user_prefix"><span slot="label">&#32;{{ $lang.financial_mark }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.financial_mark_hint_dcim }}</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span><el-input :style='{   width: "300px" }' size="small" :placeholder="$lang.please_enter_identifier_letter_or_number" clearable="" v-model="editServerFormData.user_prefix"></el-input></el-form-item><!----></el-col>
        </el-row>
      </div>
      <div v-if="areaArr.length" class="wrapper__from mb-20" :data-title="$lang.the_available_area">
        <div class="question">
          <el-popover placement="top-start" title="" width="200" trigger="hover">
            <el-row>
              <el-col :span="24">{{ $lang.the_available_area_hint }}</el-col>
            </el-row>
            <i class="el-icon-question blue_qus" slot="reference"></i>
          </el-popover>
        </div>
        <el-row class="max-1200 ml-23">
          <template>
            <el-col v-for="(item, a) in areaArr" :key="a" :xs="24" :sm="12" :md="8" :lg="8" :xl="8">
              <el-form-item :label="$lang.area_name" prop="reinstall_times">
                <el-col style="margin-bottom: -10px; position: relative" :span="24">
                  <el-input size="small" :placeholder="$lang.please_enter" clearable="" v-model="item.name"></el-input>
                  <img class="ml-10" style="height: 30px; position: absolute; right: 15px; top: 5px" :src='"/upload/common/country/" + item.area + ".png"' alt="">
                </el-col>
              </el-form-item>
            </el-col>
          </template>
        </el-row>
      </div>
      <div class="wrapper__from mb-20" :data-title="$lang.heavy_set">
        <div class="question question2">
          <el-popover placement="top-start" title="" width="200" trigger="hover">
            <el-row>
              <el-col :span="24">{{ $lang.heavy_set_hint }}</el-col>
            </el-row>
            <i class="el-icon-question blue_qus" slot="reference"></i>
          </el-popover>
        </div>
        <el-row class="max-1200 ml-23">
          <el-form-item :label="$lang.whether_to_charge_for_reloading" prop="buy_times">
            <el-switch :active-value="1" :inactive-value="0" @change="buyTimesChange" v-model="editServerFormData.buy_times"></el-switch>
          </el-form-item>
          <template v-if="editServerFormData.buy_times">
            <el-form-item :label="$lang.number_of_free_reloads" prop="reinstall_times">
              <el-input-number size="small" :min="0" @change="reinstallTimesChange" v-model="editServerFormData.reinstall_times"></el-input-number>
            </el-form-item>
          </template>
          <template v-if="editServerFormData.buy_times">
            <el-form-item :label="$lang.after_exceeding_the_unit_price_of_reloading" prop="reinstall_price">
              <el-input-number size="small" :controls="false" :precision="2" :min="0" :disabled="0 === editServerFormData.reinstall_times || 0 === editServerFormData.buy_times" @change="reinstallPriceChange" v-model="editServerFormData.reinstall_price"></el-input-number>
            </el-form-item>
          </template>
        </el-row>
      </div>
      <div class="wrapper__from mb-20" :data-title="$lang.permission_setting">
        <div class="question question1">
          <el-popover placement="top-start" title="" width="200" trigger="hover">
            <el-row>
              <el-col :span="24">{{ $lang.permission_setting_hint }}</el-col>
            </el-row>
            <i class="el-icon-question blue_qus" slot="reference"></i>
          </el-popover>
        </div>
        <el-row class="max-1200 ml-23">
          <el-form-item :label="$lang.foreground_flow_chart" prop="traffic">
            <el-switch active-value="on" inactive-value="off" v-model="editServerFormData.traffic"></el-switch>
          </el-form-item>
          <el-form-item :label="$lang.front_desk_kvm" prop="kvm">
            <el-switch active-value="on" inactive-value="off" v-model="editServerFormData.kvm"></el-switch>
          </el-form-item>
          <el-form-item :label="$lang.front_desk_ikvm" prop="ikvm">
            <el-switch active-value="on" inactive-value="off" v-model="editServerFormData.ikvm"></el-switch>
          </el-form-item>
          <el-form-item :label="$lang.the_front_desk_to_reset_bmc" prop="bmc">
            <el-switch active-value="on" inactive-value="off" v-model="editServerFormData.bmc"></el-switch>
          </el-form-item>
          <el-form-item :label="$lang.front_desk_reinstall_system" prop="reinstall">
            <el-switch active-value="on" inactive-value="off" v-model="editServerFormData.reinstall"></el-switch>
          </el-form-item>
          <el-form-item :label="$lang.the_front_desk_to_restart" prop="reboot">
            <el-switch active-value="on" inactive-value="off" v-model="editServerFormData.reboot"></el-switch>
          </el-form-item>
          <el-form-item :label="$lang.the_front_desk_boot" prop="on">
            <el-switch active-value="on" inactive-value="off" v-model="editServerFormData.on"></el-switch>
          </el-form-item>
          <el-form-item :label="$lang.the_front_desk_to_turn_it_off" prop="off">
            <el-switch active-value="on" inactive-value="off" v-model="editServerFormData.off"></el-switch>
          </el-form-item>
          <el-form-item :label="$lang.whether_open_novnc" prop="novnc">
            <el-switch active-value="on" inactive-value="off" v-model="editServerFormData.novnc"></el-switch>
          </el-form-item>
          <el-form-item :label="$lang.front_desk_rescue_system" prop="rescue">
            <el-switch active-value="on" inactive-value="off" v-model="editServerFormData.rescue"></el-switch>
          </el-form-item>
          <el-form-item :label="$lang.reception_cracked_the_password" prop="crack_pass">
            <el-switch active-value="on" inactive-value="off" v-model="editServerFormData.crack_pass"></el-switch>
          </el-form-item>
          <el-form-item :label="$lang.ip_display_of_additional_information" prop="enable_ip_custom">
            <span slot="label">&#32;{{ $lang.ip_display_of_additional_information }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.ip_display_of_additional_information_hint }}</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
            <el-switch active-value="on" inactive-value="off" v-model="editServerFormData.enable_ip_custom"></el-switch>
          </el-form-item>
          <el-form-item v-if='"on" === editServerFormData.enable_ip_custom' :label="$lang.ip_custom_field_id" prop="ip_customid">
            <span slot="label">&#32;{{ $lang.ip_custom_field_id }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.ip_custom_field_id_hint }}</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
            <el-input :style='{   width: "250px" }' size="small" :placeholder="$lang.please_enter_ip_custom_field_id_hint" v-model="editServerFormData.ip_customid"></el-input>
          </el-form-item>
        </el-row>
      </div>
      <div class="wrapper__from mb-20" :data-title="$lang.no_use_without_real_name">
        <div class="question question3" style="left: 115px">
          <el-popover placement="top-start" title="" width="200" trigger="hover">
            <el-row>
              <el-col :span="24">{{ $lang.no_use_without_real_name_hint }}</el-col>
            </el-row>
            <i class="el-icon-question blue_qus" slot="reference"></i>
          </el-popover>
        </div>
        <el-row class="max-1200 ml-23">
          <el-form-item :label="$lang.starting_up" prop="is_certifi.on">
            <el-switch active-value="1" inactive-value="0" v-model="editServerFormData.is_certifi.on"></el-switch>
          </el-form-item>
          <el-form-item :label="$lang.shutdown" prop="is_certifi.off">
            <el-switch active-value="1" inactive-value="0" v-model="editServerFormData.is_certifi.off"></el-switch>
          </el-form-item>
          <el-form-item :label="$lang.restart" prop="is_certifi.reboot">
            <el-switch active-value="1" inactive-value="0" v-model="editServerFormData.is_certifi.reboot"></el-switch>
          </el-form-item>
          <el-form-item :label="$lang.reinstall_the_system" prop="is_certifi.reinstall">
            <el-switch active-value="1" inactive-value="0" v-model="editServerFormData.is_certifi.reinstall"></el-switch>
          </el-form-item>
          <el-form-item :label="$lang.cracking_password" prop="is_certifi.crack_pass">
            <el-switch active-value="1" inactive-value="0" v-model="editServerFormData.is_certifi.crack_pass"></el-switch>
          </el-form-item>
          <el-form-item :label="$lang.rescue_system" prop="is_certifi.rescue">
            <el-switch active-value="1" inactive-value="0" v-model="editServerFormData.is_certifi.rescue"></el-switch>
          </el-form-item>
          <el-form-item :label="$lang.reset_BMC" prop="is_certifi.bmc">
            <el-switch active-value="1" inactive-value="0" v-model="editServerFormData.is_certifi.bmc"></el-switch>
          </el-form-item>
          <el-form-item label="novnc" prop="is_certifi.novnc">
            <el-switch active-value="1" inactive-value="0" v-model="editServerFormData.is_certifi.novnc"></el-switch>
          </el-form-item>
          <el-form-item label="kvm" prop="is_certifi.kvm">
            <el-switch active-value="1" inactive-value="0" v-model="editServerFormData.is_certifi.kvm"></el-switch>
          </el-form-item>
          <el-form-item label="ikvm" prop="is_certifi.ikvm">
            <el-switch active-value="1" inactive-value="0" v-model="editServerFormData.is_certifi.ikvm"></el-switch>
          </el-form-item>
        </el-row>
      </div>
    </el-form>
  </div>
  <div class="bottomOperationAdd">
    <el-button size="small" type="primary" :loading="btnLoading" @click="editServer">{{ $lang.save_the_changes }}</el-button>
    <el-button size="small" @click="goBack">{{ $lang.get_back }}</el-button>
    <el-button size="small" @click="editCancel">{{ $lang.cancel_changes }}</el-button>
  </div>
</div>
</template>

<script>
// Baseline module 5fbe in js/DcimServerView~f71cff67.ffb2e53f.js:1:852
export default function (e, t, r) {
  "use strict";

  r.r(t);
  var a = __adminRender0,
    i = __adminStaticRenderFns0,
    s = (r("4160"), r("c975"), r("b0c0"), r("159b"), r("96cf"), r("1da1")),
    l = r("5446"),
    o = {
      metaInfo: {
        title: window.zjmf_cw_lang.edit_interface
      },
      data: function () {
        var e = this,
          t = function (t, r, a) {
            -1 !== r.indexOf("http") ? a(new Error(e.$lang.enter_domain_name)) : a();
          };
        return {
          id: "",
          editServerFormData: {
            id: void 0,
            name: "",
            hostname: "",
            username: "",
            password: "",
            port: "443",
            user_prefix: "",
            secure: 1,
            disabled: 0,
            reinstall_times: 0,
            buy_times: 0,
            reinstall_price: 0,
            traffic: "off",
            kvm: "off",
            ikvm: "off",
            bmc: "off",
            reinstall: "off",
            reboot: "off",
            on: "off",
            off: "off",
            novnc: "off",
            rescue: "off",
            crack_pass: "off",
            enable_ip_custom: "off",
            ip_customid: "off",
            is_certifi: {
              bmc: "0",
              crack_pass: "0",
              enable_ip_custom: "0",
              ikvm: "0",
              kvm: "0",
              novnc: "0",
              off: "0",
              on: "0",
              reboot: "0",
              reinstall: "0",
              rescue: "0",
              traffic: "0"
            }
          },
          editServerFormRules: {
            name: [{
              required: !0,
              message: this.$lang.please_enter_name,
              trigger: "blur"
            }],
            hostname: [{
              required: !0,
              message: this.$lang.please_enter_ip_address_or_domain_name,
              trigger: "blur"
            }, {
              trigger: "blur",
              validator: t
            }]
          },
          areaArr: [],
          btnLoading: !1
        };
      },
      methods: {
        getId: function () {
          this.id = this.$route.query.id;
        },
        getData: function () {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function t() {
            var r, a;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(l["f"])(e.id);
                case 2:
                  if (r = t.sent, a = r.data, 200 === a.status) {
                    t.next = 6;
                    break;
                  }
                  return t.abrupt("return", !1);
                case 6:
                  e.editServerFormData = a.data, e.areaArr = a.data.area, (e.areaArr || []).forEach(function (e) {});
                case 9:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        editServer: function () {
          var e = this;
          this.$refs.editServerFormRef.validate(function () {
            var t = Object(s["a"])(regeneratorRuntime.mark(function t(r) {
              var a, i;
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (!r) {
                      t.next = 17;
                      break;
                    }
                    return 0 === e.editServerFormData.reinstall_times && (e.editServerFormData.buy_times = 0), e.editServerFormData.area = [], (e.areaArr || []).forEach(function (t) {
                      e.editServerFormData.area[t.id] = t.name;
                    }), e.btnLoading = !0, t.next = 7, Object(l["c"])(e.editServerFormData);
                  case 7:
                    if (a = t.sent, i = a.data, 200 === i.status) {
                      t.next = 12;
                      break;
                    }
                    return e.$message({
                      type: "error",
                      message: i.msg
                    }), t.abrupt("return", !1);
                  case 12:
                    e.$message({
                      type: "success",
                      message: i.msg
                    }), e.btnLoading = !1, e.$router.push("/dcim"), t.next = 18;
                    break;
                  case 17:
                    return t.abrupt("return", !1);
                  case 18:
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
        editCancel: function () {
          this.$refs.editServerFormRef.resetFields();
        },
        goBack: function () {
          this.$router.push("/dcim");
        },
        buyTimesChange: function () {
          0 === this.editServerFormData.buy_times && (this.editServerFormData.reinstall_times = 0, this.editServerFormData.reinstall_price = 0);
        },
        reinstallTimesChange: function () {
          0 === this.editServerFormData.reinstall_times && (this.editServerFormData.buy_times = 0, this.editServerFormData.reinstall_price = 0);
        },
        reinstallPriceChange: function () {}
      },
      created: function () {
        this.getId(), this.getData();
      },
      mounted: function () {
        "US" == localStorage.getItem("zjmf_lang_type") && (document.getElementsByClassName("question2")[0].style.left = "124px", document.getElementsByClassName("question1")[0].style.left = "146px", document.getElementsByClassName("question3")[0].style.left = "242px");
      },
      watch: {}
    },
    n = o,
    c = r("2877"),
    m = Object(c["a"])(n, a, i, !1, null, "67fde272", null);
  t["default"] = m.exports;
}
</script>
