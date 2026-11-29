<template>
<div class="customerperson">
  <el-form ref="customerFormRef" class="customerperson_form" inline="" :model="customerForm" :rules="customerFormRules" label-position="top" :label-width="labelWidth">
    <el-row :gutter="10">
      <el-col :span="24">
        <div class="wrapper__from mb-20" :data-title="$lang.personal_data">
          <el-row class="max-1200 ml-23">
            <el-form-item :label="$lang.name" prop="username">
              <el-input :style='{   width: "200px" }' size="small" v-model="customerForm.username"></el-input>
            </el-form-item>
            <el-form-item :label="$lang.sex" prop="sex">
              <el-select :style='{   width: "200px" }' size="small" :placeholder="$lang.select_sex" v-model="customerForm.sex">
                <el-option v-for="e in sexOptions" :key="e.value" :label="e.label" :value="e.value"></el-option>
              </el-select>
            </el-form-item>
            <el-form-item :label="$lang.firm" prop="companyname">
              <el-input :style='{   width: "200px" }' size="small" v-model="customerForm.companyname"></el-input>
            </el-form-item>
            <el-form-item :label="$lang.nation">
              <el-input :style='{   width: "200px" }' size="small" v-model="customerForm.country"></el-input>
            </el-form-item>
            <el-form-item :label="$lang.province">
              <el-input :style='{   width: "200px" }' size="small" v-model="customerForm.province"></el-input>
            </el-form-item>
            <el-form-item :label="$lang.address">
              <el-input :style='{   width: "200px" }' size="small" v-model="customerForm.address1"></el-input>
            </el-form-item>
            <el-form-item :label="$lang.postcode" prop="postcode">
              <el-input :style='{   width: "200px" }' size="small" v-model="customerForm.postcode"></el-input>
            </el-form-item>
            <template v-for="(item, a) in customList">
              <el-form-item :key="a" :label="item.fieldname" :required="1 === item.required">
                <el-input v-if='"text" === item.fieldtype || "link" === item.fieldtype' :style='{   width: "200px" }' size="small" :placeholder="item.description" v-model="customForm[item.id]"></el-input>
                <el-input v-else-if='"password" === item.fieldtype' :style='{   width: "200px" }' size="small" show-password="" v-model="customForm[item.id]"></el-input>
                <el-select v-else-if='"dropdown" === item.fieldtype' :style='{   width: "200px" }' size="small" :placeholder="item.description" v-model="customForm[item.id]">
                  <el-option v-for="e in getCustomOption(item.fieldoptions)" :key="e" :label="e" :value="e"></el-option>
                </el-select>
                <el-checkbox v-else-if='"tickbox" === item.fieldtype' true-label="true" false-label="false" v-model="customForm[item.id]"></el-checkbox>
                <el-input v-else :style='{   width: "200px" }' size="small" :placeholder="item.description" type="textarea" :autosize="{   minRows: 2,   maxRows: 4 }" v-model="customForm[item.id]"></el-input>
              </el-form-item>
            </template>
            <el-form-item :label="$lang.understand_way">
              <el-input :style='{   width: "200px" }' size="small" v-model="customerForm.know_us"></el-input>
            </el-form-item>
          </el-row>
        </div>
      </el-col>
      <el-col :span="24">
        <div class="wrapper__from mb-20" :data-title="$lang.account_info">
          <el-row class="max-1200 ml-23">
            <el-form-item class="fixSelcet" :label="$lang.cellphone" prop="phonenumber">
              <template v-if="labelWidth">
                <el-input :style='{   width: "200px" }' size="small" :placeholder="$lang.enter_cellphone" v-model="customerForm.phonenumber">
                  <el-select :style='{   width: "80px" }' slot="prepend" size="small" filterable="" v-model="customerForm.phone_code">
                    <el-option v-for="e in sms_countryOptions" :key="e.id" :label='"+" + e.phone_code' :value="e.phone_code"></el-option>
                  </el-select>
                </el-input>
                <el-tooltip v-if="customerForm.phonenumber" effect="light" :content="$lang.is_bind" placement="right">
                  <i class="el-icon-circle-check binded"></i>
                </el-tooltip>
              </template>
              <template v-else>
                <el-select :style='{   width: "200px" }' size="small" filterable="" v-model="customerForm.phone_code">
                  <el-option v-for="e in sms_countryOptions" :key="e.id" :label='e.name_zh + "  +" + e.phone_code' :value="e.phone_code"></el-option>
                </el-select>
                <el-input :style='{   width: "200px" }' size="small" :placeholder="$lang.enter_cellphone" v-model="customerForm.phonenumber"></el-input>
                <el-tooltip v-if="customerForm.phonenumber" effect="light" :content="$lang.is_bind" placement="right">
                  <i class="el-icon-circle-check binded binded-mobile"></i>
                </el-tooltip>
              </template>
            </el-form-item>
            <el-form-item :label="$lang.email" prop="email">
              <el-input :style='{   width: "200px" }' size="small" v-model="customerForm.email"></el-input>
              <el-tooltip v-if="customerForm.email" effect="light" :content="$lang.is_bind" placement="right">
                <i class="el-icon-circle-check binded"></i>
              </el-tooltip>
            </el-form-item>
            <el-form-item label="QQ">
              <el-input :style='{   width: "200px" }' size="small" v-model="customerForm.qq"></el-input>
            </el-form-item>
            <el-form-item :label="$lang.password" prop="password">
              <el-input :style='{   width: "200px" }' size="small" :placeholder="$lang.empty_not_change" v-model="customerForm.password"></el-input>
            </el-form-item>
          </el-row>
        </div>
      </el-col>
      <el-col :span="24">
        <div class="wrapper__from mb-20" style="padding-bottom: 10px" :data-title="$lang.other_set">
          <el-row class="max-1200 ml-23">
            <el-form-item :label="$lang.payment_mode" prop="defaultgateway">
              <span slot="label">&#32;{{ $lang.payment_mode }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.dropdown_gateway }}</el-col><el-col class="tar" :span="24"><router-link :to='{   path: "/payment-interface" }' target="_blank"><el-link type="primary">{{ $lang.set_payment }}</el-link></router-link></el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
              <el-select :style='{   width: "200px" }' size="small" :placeholder="$lang.select_payment" clearable="" v-model="customerForm.defaultgateway">
                <el-option v-for="e in gatewayOptions" :key="e.id" :label="e.title" :value="e.name"></el-option>
              </el-select>
            </el-form-item>
            <el-form-item :label="$lang.referees" prop="aff_id">
              <span slot="label">&#32;{{ $lang.referees }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover">&#32;{{ $lang.drop_down_set_referees }}&#32;<i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
              <el-autocomplete style="width: 200px" :style='{   width: "160px" }' :trigger-on-focus="true" size="small" clearable="" :placeholder="$lang.select_referees" :fetch-suggestions="querySearchAsync" @select="handleSelect" @input="clearUsername" v-model="username">
                <template slot-scope="{ item: a }">
                  <el-row>
                    <el-col :span="24">
                      <span style="font-size: 14px">{{ a.username }}</span>
                      <span>{{ a.companyname ? " (" + a.companyname + ")" : "" }}</span>
                      <span>{{ a.id ? "-#" + a.id : "" }}</span>
                    </el-col>
                    <el-col style="margin-top: -10px" :span="24">
                      <span style="font-size: 12px; color: #999">{{ a.email }}</span>
                    </el-col>
                  </el-row>
                </template>
              </el-autocomplete>
            </el-form-item>
            <el-form-item :label="$lang.language" prop="language">
              <span slot="label">&#32;{{ $lang.language }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.dropdown_language }}</el-col><el-col class="tar" :span="24"><router-link :to='{   path: "/general-settings/local" }' target="_blank"><el-link type="primary">{{ $lang.set_language }}</el-link></router-link></el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
              <el-select :style='{   width: "200px" }' size="small" :placeholder="$lang.select_language" clearable="" v-model="customerForm.language">
                <el-option v-for="(e, t) in languageOptins" :key="t" :label="e.label" :value="e.value"></el-option>
              </el-select>
            </el-form-item>
            <el-form-item :label="$lang.sale">
              <span slot="label">&#32;{{ $lang.sale }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.select_diff_saler }}</el-col><el-col class="tar" :span="24"><router-link :to='{   path: "/sales-management" }' target="_blank"><el-link type="primary">{{ $lang.set_sale }}</el-link></router-link></el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
              <el-select :style='{   width: "200px" }' size="small" :placeholder="$lang.please_choose" clearable="" v-model="customerForm.sale_id">
                <el-option v-for="(e, t) in sale_idOptions" :key="t" :label="e.user_nickname" :value="e.id"></el-option>
              </el-select>
            </el-form-item>
            <el-form-item :label="$lang.customer_group" prop="groupid">
              <span slot="label">&#32;{{ $lang.customer_group }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.select_group }}</el-col><el-col class="tar" :span="24"><router-link :to='{   path: "/customer-group" }' target="_blank"><el-link type="primary">{{ $lang.set_customer_group }}</el-link></router-link></el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
              <el-select :style='{   width: "200px" }' size="small" :placeholder="$lang.select_customer_group" clearable="" v-model="customerForm.groupid">
                <el-option v-for="e in client_groupsOptions" :key="e.id" :style="{   color: e.group_colour }" :label="e.group_name" :value="e.id"></el-option>
              </el-select>
            </el-form-item>
            <el-form-item :label="$lang.state" prop="status">
              <span slot="label">&#32;{{ $lang.state }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.select_state_not_log }}</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
              <el-select :style='{   width: "200px" }' size="small" :placeholder="$lang.select_state" clearable="" v-model="customerForm.status">
                <el-option v-for="e in client_statusOptions" :key="e.id" :label="e.status" :value="e.id"></el-option>
              </el-select>
            </el-form-item>
            <el-form-item :label="$lang.receive_market_message">
              <el-switch :active-value="1" :inactive-value="0" v-model="customerForm.marketing_emails_opt_in"></el-switch>
            </el-form-item>
            <el-form-item :label="$lang.send_close">
              <el-switch :active-value="1" :inactive-value="0" v-model="customerForm.send_close"></el-switch>
            </el-form-item>
          </el-row>
        </div>
      </el-col>
    </el-row>
  </el-form>
  <div class="bottomOperation">
    <el-col :span="24">
      <el-button size="small" type="primary" :loading="btnLoading" @click="editCustomer">{{ $lang.save_the_changes }}</el-button>
      <el-button size="small" @click="cancel">{{ $lang.cancel_changes }}</el-button>
    </el-col>
  </div>
</div>
</template>

<script>
// Baseline module 5899d in js/CustomerPerson~f71cff67.abc0d2f9.js:1:96
export default function (e, t, r) {
  "use strict";

  r.r(t);
  var a = __adminRender0,
    s = __adminStaticRenderFns0,
    n = (r("4160"), r("a9e3"), r("ac1f"), r("1276"), r("159b"), r("96cf"), r("1da1")),
    o = r("dc57"),
    l = r("6a8e"),
    i = r("f6b0"),
    c = {
      data: function () {
        return {
          labelWidth: window.document.body.clientWidth > 768 ? "120px" : null,
          id: 0,
          username: "",
          customerForm: {
            password: "",
            sale_id: void 0,
            marketing_emails_opt_in: void 0,
            send_close: void 0,
            initiative_renew: 0,
            aff_id_uid: ""
          },
          sexOptions: [{
            value: 0,
            label: this.$lang.unknown
          }, {
            value: 1,
            label: this.$lang.male
          }, {
            value: 2,
            label: this.$lang.female
          }],
          currencyOptions: [],
          gatewayOptions: [],
          client_groupsOptions: [],
          client_statusOptions: [],
          languageOptins: [],
          sms_countryOptions: [],
          chooseCountry: "",
          provinceOptions: [],
          defaultParams: {
            label: "name",
            value: "name",
            children: "son"
          },
          selectedOptions: [],
          customList: [],
          customForm: {},
          customerFormRules: {
            username: [{
              required: !0,
              message: this.$lang.enter_customer_name,
              trigger: "blur"
            }],
            password: [{
              required: !1,
              message: this.$lang.enter_password,
              trigger: "blur"
            }],
            email: [{
              required: !1,
              message: this.$lang.enter_email,
              trigger: "blur"
            }, {
              required: !1,
              pattern: /^([0-9a-zA-Z]([-.\w]*[0-9a-zA-Z])*@(([0-9a-zA-Z])+([-\w]*[0-9a-zA-Z])*\.)+[a-zA-Z]{2,9})$/,
              message: this.$lang.enter_correct_email,
              trigger: "blur"
            }],
            postcode: [{
              required: !1,
              pattern: /^[0-9]{3,10}$/,
              message: this.$lang.enter_postcode,
              trigger: "blur"
            }],
            phonenumber: [{
              required: !1,
              message: this.$lang.enter_phone,
              trigger: "blur"
            }, {
              required: !1,
              pattern: /^[0-9]{5,13}$/,
              message: this.$lang.enter_correct_phone,
              trigger: "blur"
            }]
          },
          uploadAvatarUrl: this.$baseUrl + "/upload_image",
          hasFile: !1,
          imageUrl: "",
          sale_idOptions: [],
          btnLoading: !1,
          affList: []
        };
      },
      methods: {
        querySearchAsync: function (e, t) {
          var r = this;
          return Object(n["a"])(regeneratorRuntime.mark(function e() {
            var a, s, n;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(i["u"])(r.id, {
                    username: r.username
                  });
                case 2:
                  if (a = e.sent, s = a.data, 200 === s.status) {
                    e.next = 7;
                    break;
                  }
                  return r.$message.error(s.msg), e.abrupt("return");
                case 7:
                  s.data.length ? t(s.data) : (n = [{
                    username: r.$lang.no_relevant_data_could_be_found,
                    type: "notFound"
                  }], t(n));
                case 8:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        handleSelect: function (e) {
          "notFound" !== e.type && (this.username = e.username, this.customerForm.aff_id_uid = e.id);
        },
        clearUsername: function () {
          Object(o["b"])(this.querySearchAsync);
        },
        getId: function () {
          this.id = this.$route.query.id;
        },
        getMsgData: function () {
          var e = this;
          return Object(n["a"])(regeneratorRuntime.mark(function t() {
            var r, a, s, n;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(i["s"])(e.id);
                case 2:
                  for (s in r = t.sent, a = r.data, e.currencyOptions = a.currencies, e.client_statusOptions = a.client_status, e.languageOptins = [], a.language) n = {
                    value: s,
                    label: a.language[s]
                  }, e.languageOptins.push(n);
                  "" === a.profile.language && (a.profile.language = e.languageOptins.length ? e.languageOptins[0].value : ""), e.selectedOptions = [a.profile.province, a.profile.city, a.profile.region], e.customerForm = a.profile, e.customerForm.client_id = e.id, e.customerForm.phone_code = Number(e.customerForm.phone_code), e.customerForm.defaultgateway = a.profile.defaultgateway, e.customerForm.status = Number(e.customerForm.status), e.customList = a.custom, e.customForm = e.getCustomData(a.custom_value), e.username = a.profile.aff_id_username, e.imageUrl = a.profile.avatar, e.sale_idOptions = a.sale;
                case 20:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        handleExceed: function () {
          return this.$message({
            message: this.$lang.upload_one_avatar,
            type: "warning"
          }), !1;
        },
        handleSuccess: function (e) {
          if (200 !== e.status) return this.$message({
            message: this.$lang.upload_avatar_fail,
            type: "error"
          }), !1;
          this.hasFile = !0, this.customerForm.avatar = e.savename, this.imageUrl = e.tmp;
        },
        beforeAvatarUpload: function (e) {
          var t = "image/jpeg" === e.type,
            r = e.size / 1024 / 1024 < 2;
          return t || this.$message.error(this.$lang.upload_jpg_format), r || this.$message.error(this.$lang.upload_exceed_2), t && r;
        },
        editCustomer: function () {
          var e = this;
          this.hasFile || (this.customerForm.avatar = ""), this.customerForm.custom = [], this.customList.forEach(function (t) {
            e.customerForm.custom[t.id] = e.customForm[t.id];
          }), this.$refs.customerFormRef.validate(function () {
            var t = Object(n["a"])(regeneratorRuntime.mark(function t(r) {
              var a, s;
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (!r) {
                      t.next = 10;
                      break;
                    }
                    return e.btnLoading = !0, t.next = 4, Object(i["n"])(e.$qs.stringify(e.customerForm));
                  case 4:
                    a = t.sent, s = a.data, 200 === s.status ? (e.$message({
                      message: e.$lang.update_success,
                      type: "success"
                    }), e.$router.push({
                      path: "/customer-view/abstract",
                      query: {
                        id: e.id
                      }
                    }), sessionStorage.setItem("navIndex", "abstract")) : e.$message({
                      message: s.msg,
                      type: "error"
                    }), e.btnLoading = !1, t.next = 11;
                    break;
                  case 10:
                    return t.abrupt("return", !1);
                  case 11:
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
          this.$refs.customerFormRef.resetFields(), this.$router.push({
            path: "/customer-view/abstract",
            query: {
              id: this.id
            }
          }), sessionStorage.setItem("navIndex", "abstract");
        },
        countryChange: function (e) {
          this.chooseCountry = e, this.customerForm.province = "", this.customerForm.city = "", this.customerForm.region = "", this.selectedOptions = [];
        },
        getTreeData: function (e) {
          for (var t = 0; t < e.length; t++) e[t].son.length < 1 ? e[t].son = void 0 : this.getTreeData(e[t].son);
          return e;
        },
        getCustomOption: function (e) {
          if ("" === e) return [];
          var t = e.split(",");
          return t;
        },
        getCustomData: function (e) {
          if (e === []) return {};
          var t = {};
          return e.forEach(function (e) {
            t[e.id] = e.value;
          }), t;
        },
        getGetways: function () {
          var e = this;
          return Object(n["a"])(regeneratorRuntime.mark(function t() {
            var r, a;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(l["d"])();
                case 2:
                  if (r = t.sent, a = r.data, 200 === a.status) {
                    t.next = 7;
                    break;
                  }
                  return e.$message.error(a.msg), t.abrupt("return");
                case 7:
                  e.gatewayOptions = a.gateway;
                case 8:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        getClientGroups: function () {
          var e = this;
          return Object(n["a"])(regeneratorRuntime.mark(function t() {
            var r, a;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(l["b"])();
                case 2:
                  if (r = t.sent, a = r.data, 200 === a.status) {
                    t.next = 7;
                    break;
                  }
                  return e.$message.error(a.msg), t.abrupt("return");
                case 7:
                  e.client_groupsOptions = a.client_groups;
                case 8:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        getSmsCountry: function () {
          var e = this;
          return Object(n["a"])(regeneratorRuntime.mark(function t() {
            var r, a;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(l["h"])();
                case 2:
                  if (r = t.sent, a = r.data, 200 === a.status) {
                    t.next = 7;
                    break;
                  }
                  return e.$message.error(a.msg), t.abrupt("return");
                case 7:
                  e.sms_countryOptions = a.sms_country;
                case 8:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        }
      },
      created: function () {
        this.getId(), this.getMsgData(), this.getGetways(), this.getClientGroups(), this.getSmsCountry();
      }
    },
    u = c,
    m = (r("89d6"), r("2877")),
    p = Object(m["a"])(u, a, s, !1, null, "f40d8fe4", null);
  t["default"] = p.exports;
}
</script>

<style scoped data-scope="data-v-f40d8fe4">
.customerperson {
  -webkit-box-sizing: border-box;
  box-sizing: border-box;
  overflow-y: auto;
  overflow-x: hidden;
  height: calc(100vh - 225px) !important;
  padding-bottom: 30px;
}
.previewImg {
  width: 100%;
}
.binded {
  position: absolute;
  top: 14px;
  right: -15px;
}
::v-deep .el-autocomplete {
  width: 200px !important;
}
@media screen and (max-width:768px) {
  .binded {
    top: 54px;
    right: 10px;
  }
  .binded-mobile {
    top: 93px;
  }
}
</style>
