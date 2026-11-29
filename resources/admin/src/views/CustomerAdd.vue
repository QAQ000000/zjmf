<template>
<div class="customeradd">
  <h2>{{ $lang.add_customer }}</h2>
  <el-form ref="customerAddFormRef" class="cutomerview_form" inline="" :model="customerAddForm" :rules="customerAddFormRules" label-position="top" :label-width="labelWidth">
    <el-row class="wrapper__add">
      <el-col :span="24">
        <div class="wrapper__from mb-20" :data-title="$lang.personal_data">
          <el-row class="max-1200 ml-23">
            <el-form-item :label="$lang.name" prop="username">
              <el-input :style='{   width: "200px" }' size="small" v-model="customerAddForm.username"></el-input>
            </el-form-item>
            <el-form-item :label="$lang.sex" prop="sex">
              <el-select :style='{   width: "200px" }' size="small" :placeholder="$lang.select_sex" v-model="customerAddForm.sex">
                <el-option v-for="t in sexOptions" :key="t.value" :label="t.label" :value="t.value"></el-option>
              </el-select>
            </el-form-item>
            <el-form-item :label="$lang.company" prop="companyname">
              <el-input :style='{   width: "200px" }' size="small" v-model="customerAddForm.companyname"></el-input>
            </el-form-item>
            <el-form-item :label="$lang.nation" prop="country">
              <el-input :style='{   width: "200px" }' size="small" v-model="customerAddForm.country"></el-input>
            </el-form-item>
            <el-form-item :label="$lang.province" prop="province">
              <el-input :style='{   width: "200px" }' size="small" v-model="customerAddForm.province"></el-input>
            </el-form-item>
            <el-form-item :label="$lang.address" prop="address1">
              <el-input :style='{   width: "200px" }' size="small" v-model="customerAddForm.address1"></el-input>
            </el-form-item>
            <el-form-item :label="$lang.postcode" prop="postcode">
              <el-input :style='{   width: "200px" }' size="small" v-model="customerAddForm.postcode"></el-input>
            </el-form-item>
            <template v-for="(item, r) in customList">
              <el-form-item :key="r" :label="item.fieldname" :required="1 === item.required">
                <el-input v-if='"text" === item.fieldtype || "link" === item.fieldtype' :style='{   width: "200px" }' size="small" :placeholder="item.description" v-model="customForm[item.id]"></el-input>
                <el-input v-else-if='"password" === item.fieldtype' :style='{   width: "200px" }' size="small" show-password="" v-model="customForm[item.id]"></el-input>
                <el-select v-else-if='"dropdown" === item.fieldtype' :style='{   width: "200px" }' size="small" :placeholder="item.description" v-model="customForm[item.id]">
                  <el-option v-for="t in getCustomOption(item.fieldoptions)" :key="t" :label="t" :value="t"></el-option>
                </el-select>
                <el-checkbox v-else-if='"tickbox" === item.fieldtype' true-label="true" false-label="false" v-model="customForm[item.id]"></el-checkbox>
                <el-input v-else :style='{   width: "200px" }' size="small" :placeholder="item.description" type="textarea" :autosize="{   minRows: 1,   maxRows: 6 }" v-model="customForm[item.id]"></el-input>
              </el-form-item>
            </template>
            <el-form-item :label="$lang.understand_way" prop="know_us">
              <el-input :style='{   width: "200px" }' size="small" v-model="customerAddForm.know_us"></el-input>
            </el-form-item>
          </el-row>
        </div>
      </el-col>
      <el-col :span="24">
        <div class="wrapper__from mb-20" :data-title="$lang.account_info">
          <el-row class="max-1200 ml-23">
            <el-form-item class="fixSelcet" :label="$lang.cellphone" prop="phonenumber">
              <el-input :style='{   width: "400px" }' size="small" :placeholder="$lang.enter_cellphone" v-model="customerAddForm.phonenumber">
                <el-select :style='{   width: "80px" }' slot="prepend" size="small" filterable="" v-model="customerAddForm.phone_code">
                  <el-option v-for="t in sms_countryOptions" :key="t.id" :label='"+" + t.phone_code' :value="t.phone_code"></el-option>
                </el-select>
              </el-input>
            </el-form-item>
            <el-form-item :label="$lang.email" prop="email">
              <el-input :style='{   width: "200px" }' size="small" v-model="customerAddForm.email"></el-input>
            </el-form-item>
            <el-form-item label="QQ" prop="qq">
              <el-input :style='{   width: "200px" }' size="small" v-model="customerAddForm.qq"></el-input>
            </el-form-item>
            <el-form-item :label="$lang.password" prop="password">
              <el-input :style='{   width: "200px" }' size="small" v-model="customerAddForm.password"></el-input>
            </el-form-item>
          </el-row>
        </div>
      </el-col>
      <el-col :span="24">
        <div class="wrapper__from mb-20" :data-title="$lang.other_set">
          <el-row class="max-1200 ml-23">
            <el-form-item :label="$lang.payment_mode" prop="defaultgateway">
              <span slot="label">&#32;{{ $lang.payment_mode }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.dropdown_gateway }}</el-col><el-col class="tar" :span="24"><router-link :to='{   path: "/payment-interface" }' target="_blank"><el-link type="primary">{{ $lang.set_payment }}</el-link></router-link></el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
              <el-select :style='{   width: "200px" }' size="small" :placeholder="$lang.select_payment" clearable="" v-model="customerAddForm.defaultgateway">
                <el-option v-for="t in gatewayOptions" :key="t.id" :label="t.title" :value="t.name"></el-option>
              </el-select>
            </el-form-item>
            <el-form-item :label="$lang.language" prop="language">
              <span slot="label">&#32;{{ $lang.language }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.dropdown_language }}</el-col><el-col class="tar" :span="24"><router-link :to='{   path: "/general-settings/local" }' target="_blank"><el-link type="primary">{{ $lang.set_language }}</el-link></router-link></el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
              <el-select :style='{   width: "200px" }' size="small" :placeholder="$lang.select_language" clearable="" v-model="customerAddForm.language">
                <el-option v-for="(t, e, r) in languageOptins" :key="r" :label="t.label" :value="t.value"></el-option>
              </el-select>
            </el-form-item>
            <el-form-item :label="$lang.sale" prop="sale_id">
              <span slot="label">&#32;{{ $lang.sale }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.select_diff_saler }}</el-col><el-col class="tar" :span="24"><router-link :to='{   path: "/sales-management" }' target="_blank"><el-link type="primary">{{ $lang.set_sale }}</el-link></router-link></el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
              <el-select :style='{   width: "200px" }' size="small" :placeholder="$lang.select_sales_person" clearable="" v-model="customerAddForm.sale_id">
                <el-option v-for="(t, e) in sale_idOptions" :key="e" :label="t.user_nickname" :value="t.id"></el-option>
              </el-select>
            </el-form-item>
            <el-form-item :label="$lang.customer_group" prop="groupid">
              <span slot="label">&#32;{{ $lang.customer_group }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.select_group }}</el-col><el-col class="tar" :span="24"><router-link :to='{   path: "/customer-group" }' target="_blank"><el-link type="primary">{{ $lang.set_customer_group }}</el-link></router-link></el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
              <el-select :style='{   width: "200px" }' size="small" :placeholder="$lang.select_customer_group" clearable="" v-model="customerAddForm.groupid">
                <el-option v-for="t in client_groupsOptions" :key="t.id" :style="{   color: t.group_colour }" :label="t.group_name" :value="t.id"></el-option>
              </el-select>
            </el-form-item>
            <el-form-item :label="$lang.state" prop="status">
              <span slot="label">&#32;{{ $lang.state }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.select_state_not_log }}</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
              <el-select :style='{   width: "200px" }' size="small" :placeholder="$lang.select_state" clearable="" v-model="customerAddForm.status">
                <el-option v-for="t in client_statusOptions" :key="t.id" :label="t.status" :value="t.id"></el-option>
              </el-select>
            </el-form-item>
            <el-form-item :label="$lang.admin_remark" prop="notes">
              <el-input :style='{   width: "420px" }' size="small" type="textarea" :autosize="{   minRows: 1,   maxRows: 6 }" v-model="customerAddForm.notes"></el-input>
            </el-form-item>
            <el-form-item label=" ">
              <el-switch :inactive-text="$lang.receive_market_message" :active-value="1" :inactive-value="0" v-model="customerAddForm.marketing_emails_opt_in"></el-switch>
            </el-form-item>
          </el-row>
        </div>
      </el-col>
    </el-row>
  </el-form>
  <div class="bottomOperationAdd">
    <el-col>
      <el-button size="small" type="primary" :loading="btnLoading" @click="addForm">{{ $lang.add_customer }}</el-button>
      <el-button size="small" @click="goBack">{{ $lang.return }}</el-button>
      <el-button size="small" @click="cancelAdd">{{ $lang.cancel_add }}</el-button>
    </el-col>
  </div>
</div>
</template>

<script>
// Baseline module 7542 in js/CustomerAdd~31ecd969.16507cba.js:1:1739
export default function (t, e, a) {
  "use strict";

  a.r(e);
  var r = __adminRender0,
    s = __adminStaticRenderFns0,
    n = (a("4160"), a("b0c0"), a("ac1f"), a("1276"), a("159b"), a("96cf"), a("1da1")),
    o = a("6a8e"),
    i = a("f6b0"),
    l = {
      metaInfo: {
        title: window.zjmf_cw_lang.add_customer
      },
      data: function () {
        return {
          labelWidth: window.document.body.clientWidth > 768 ? "120px" : null,
          customerAddForm: {
            marketing_emails_opt_in: 1,
            password: "",
            status: 1,
            language: "zh-cn",
            phone_code: 86,
            defaultgateway: void 0,
            groupid: "",
            country: this.$lang.china,
            province: "",
            sale_id: 0,
            initiative_renew: 0,
            username: "",
            sex: "",
            companyname: "",
            address1: "",
            postcode: "",
            know_us: "",
            phonenumber: "",
            email: "",
            qq: "",
            notes: ""
          },
          sexOptions: [{
            value: "0",
            label: this.$lang.unknown
          }, {
            value: "1",
            label: this.$lang.male
          }, {
            value: "2",
            label: this.$lang.female
          }],
          currencyOptions: [],
          gatewayOptions: [],
          client_groupsOptions: [],
          client_statusOptions: [],
          languageOptins: {},
          sms_countryOptions: [],
          chooseCountry: "".concat(this.$lang.china),
          provinceOptions: [],
          defaultParams: {
            label: "name",
            value: "name",
            children: "son"
          },
          selectedOptions: [],
          customList: [],
          customForm: {},
          customerAddFormRules: {
            username: [{
              required: !0,
              message: this.$lang.enter_name,
              trigger: "blur"
            }],
            password: [{
              required: !1,
              message: this.$lang.enter_password,
              trigger: "blur"
            }, {
              pattern: /^.{6,100}$/,
              message: this.$lang.password_less_6,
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
          previewDialogVisible: !1,
          previewPath: "",
          hasFile: !1,
          imageUrl: "",
          sale_idOptions: [],
          btnLoading: !1
        };
      },
      methods: {
        getAddMsgData: function () {
          var t = this;
          return Object(n["a"])(regeneratorRuntime.mark(function e() {
            var a, r, s, n;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(i["o"])();
                case 2:
                  if (a = e.sent, r = a.data, 200 === r.status) {
                    e.next = 6;
                    break;
                  }
                  return e.abrupt("return", !1);
                case 6:
                  for (s in t.currencyOptions = r.currencies, t.customerAddForm.currency = t.currencyOptions.length ? t.currencyOptions[0].id : "", t.client_statusOptions = r.client_status, t.languageOptins = [], r.language) n = {
                    value: s,
                    label: r.language[s]
                  }, t.languageOptins.push(n);
                  t.customerAddForm.language = t.languageOptins.length ? t.languageOptins[0].value : "", t.customList = r.customs, t.sale_idOptions = r.sale, t.customerAddForm.sale_id = r.sale.length ? r.sale[0].id : void 0;
                case 15:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        handlePreview: function (t) {
          this.previewPath = t.response.tmp, this.previewDialogVisible = !0;
        },
        handleExceed: function () {
          return this.$message({
            message: this.$lang.upload_one_avatar,
            type: "warning"
          }), !1;
        },
        handleSuccess: function (t) {
          if (200 !== t.status) return this.$message({
            message: this.$lang.upload_avatar_fail,
            type: "error"
          }), !1;
          this.hasFile = !0, this.customerAddForm.avatar = t.savename, this.imageUrl = t.tmp;
        },
        beforeAvatarUpload: function (t) {
          var e = "image/jpeg" === t.type,
            a = t.size / 1024 / 1024 < 2;
          return e || this.$message.error(this.$lang.upload_jpg_format), a || this.$message.error(this.$lang.upload_exceed_2), e && a;
        },
        countryChange: function (t) {
          this.chooseCountry = t;
        },
        getTreeData: function (t) {
          for (var e = 0; e < t.length; e++) t[e].son.length < 1 ? t[e].son = void 0 : this.getTreeData(t[e].son);
          return t;
        },
        getCustomOption: function (t) {
          if ("" === t) return [];
          var e = t.split(",");
          return e;
        },
        addForm: function () {
          var t = this;
          this.hasFile || (this.customerAddForm.avatar = ""), this.customerAddForm.custom = [], this.customList.forEach(function (e) {
            t.customerAddForm.custom[e.id] = t.customForm[e.id];
          }), this.$refs.customerAddFormRef.validate(function () {
            var e = Object(n["a"])(regeneratorRuntime.mark(function e(a) {
              var r, s, n;
              return regeneratorRuntime.wrap(function (e) {
                while (1) switch (e.prev = e.next) {
                  case 0:
                    if (!a) {
                      e.next = 11;
                      break;
                    }
                    return r = t.$qs.stringify(t.customerAddForm), t.btnLoading = !0, e.next = 5, Object(i["a"])(r);
                  case 5:
                    s = e.sent, n = s.data, 200 !== n.status ? t.$message.error(n.msg) : (t.$message({
                      message: n.msg,
                      type: "success"
                    }), t.$router.push("/customer-list")), t.btnLoading = !1, e.next = 12;
                    break;
                  case 11:
                    return e.abrupt("return", !1);
                  case 12:
                  case "end":
                    return e.stop();
                }
              }, e);
            }));
            return function (t) {
              return e.apply(this, arguments);
            };
          }());
        },
        cancelAdd: function () {
          this.$refs.customerAddFormRef.resetFields();
        },
        goBack: function () {
          this.$router.push("/customer-list");
        },
        getGetways: function () {
          var t = this;
          return Object(n["a"])(regeneratorRuntime.mark(function e() {
            var a, r;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(o["d"])();
                case 2:
                  if (a = e.sent, r = a.data, 200 === r.status) {
                    e.next = 7;
                    break;
                  }
                  return t.$message.error(r.msg), e.abrupt("return");
                case 7:
                  t.gatewayOptions = r.gateway, t.customerAddForm.defaultgateway = r.gateway.length ? r.gateway[0].name : void 0;
                case 9:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        getClientGroups: function () {
          var t = this;
          return Object(n["a"])(regeneratorRuntime.mark(function e() {
            var a, r;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(o["b"])();
                case 2:
                  if (a = e.sent, r = a.data, 200 === r.status) {
                    e.next = 7;
                    break;
                  }
                  return t.$message.error(r.msg), e.abrupt("return");
                case 7:
                  t.client_groupsOptions = r.client_groups, t.customerAddForm.groupid = r.client_groups.length ? r.client_groups[0].id : void 0;
                case 9:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        getSmsCountry: function () {
          var t = this;
          return Object(n["a"])(regeneratorRuntime.mark(function e() {
            var a, r;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(o["h"])();
                case 2:
                  if (a = e.sent, r = a.data, 200 === r.status) {
                    e.next = 7;
                    break;
                  }
                  return t.$message.error(r.msg), e.abrupt("return");
                case 7:
                  t.sms_countryOptions = r.sms_country;
                case 8:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        }
      },
      created: function () {
        this.getAddMsgData(), this.getGetways(), this.getClientGroups(), this.getSmsCountry();
      }
    },
    c = l,
    u = (a("4800"), a("2877")),
    d = Object(u["a"])(c, r, s, !1, null, "4dd45467", null);
  e["default"] = d.exports;
}
</script>
