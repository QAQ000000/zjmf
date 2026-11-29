<template>
<div>
  <h2>{{ orderId ? $lang.editorial_department : $lang.add_a_new_department }}</h2>
  <el-row class="topform_wrap">
    <el-form ref="elForm" :model="formData" :rules="rules" :label-width='"US" === $lang.display_flag ? "200px" : "110px"'>
      <el-tabs @tab-click="tabClickHandler" v-model="activeName">
        <el-tab-pane :label="$lang.detail" name="details">
          <el-form-item :label="$lang.department_name" prop="name">
            <el-input :style='{   width: "260px" }' size="small" :placeholder="$lang.enter_department_name" clearable="" v-model="formData.name"></el-input>
          </el-form-item>
          <el-form-item :label="$lang.describe" prop="description">
            <el-input :style='{   width: "260px" }' size="small" :placeholder="$lang.enter_describe" clearable="" v-model="formData.description"></el-input>
          </el-form-item>
          <el-form-item :label="$lang.need_activate_product" prop="is_product_order">
            <el-switch :active-value="1" :inactive-value="0" :active-text="$lang.open_create_work_order" v-model="formData.is_product_order"></el-switch>
          </el-form-item>
          <el-form-item :label="$lang.submit_need_realname" prop="is_certifi">
            <el-switch :active-value="1" :inactive-value="0" :active-text="$lang.open_validate_realname" v-model="formData.is_certifi"></el-switch>
          </el-form-item>
          <el-form-item :label="$lang.auto_reply" prop="is_open_auto_reply">
            <el-switch :active-text="$lang.open_automatic_reply" :active-value="1" :inactive-value="0" v-model="formData.is_open_auto_reply"></el-switch>
          </el-form-item>
          <template v-if="formData.is_open_auto_reply">
            <el-form-item :label="$lang.auto_reply_set">
              <span style="color: #333; font-size: 12px">{{ $lang.auto_reply_will_reply_follow }}</span>
            </el-form-item>
          </template>
          <template v-if="formData.is_open_auto_reply">
            <el-form-item :label="$lang.reply_content">
              <el-input :style='{   width: "260px" }' type="textarea" :placeholder="$lang.enter_reply_content" :maxlength="200" :autosize="{   minRows: 5,   maxRows: 5 }" show-word-limit="" v-model="formData.bz"></el-input>
            </el-form-item>
          </template>
          <el-form-item :label="$lang.repair_order_score" prop="feedback_request">
            <el-switch :active-value="1" :inactive-value="0" :active-text="$lang.customer_can_score" v-model="formData.feedback_request"></el-switch>
          </el-form-item>
          <el-form-item :label="$lang.conceal" prop="hidden">
            <el-switch :active-value="1" :inactive-value="0" :active-text="$lang.hide_user_center" v-model="formData.hidden"></el-switch>
          </el-form-item>
        </el-tab-pane>
        <el-tab-pane v-if="orderId" :label="$lang.custom_field" name="fields">
          <el-row class="mt-10">
            <el-col :md="24">
              <el-button size="small" type="success" @click="addNewFields"><i class="el-icon-plus"></i>&#32;{{ $lang.add_fields }}&#32;</el-button>
            </el-col>
          </el-row>
          <el-table class="mt-10" style="width: 100%" :data="fieldsData" :default-sort='{   prop: "id",   order: "descending" }' border="">
            <div slot="empty">
              <span v-if="!fieldsData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
              <span v-if="!(fieldsData.length || tableLoading)">{{ $lang.no_data }}</span>
            </div>
            <el-table-column prop="sortorder" :label="$lang.sort"></el-table-column>
            <el-table-column prop="fieldname" :label="$lang.field_name"></el-table-column>
            <el-table-column prop="fieldtype" :label="$lang.filed_type"></el-table-column>
            <el-table-column prop="description" :label="$lang.describe"></el-table-column>
            <el-table-column prop="regexpr" :label="$lang.validation"></el-table-column>
            <el-table-column prop="fieldoptions" :label="$lang.content"></el-table-column>
            <el-table-column :label="$lang.operation" width="135" align="center">
              <template slot-scope="t">
                <el-button class="span-danger" size="small" type="text" icon="el-icon-delete" @click="deleteFields(t.row.id)">{{ $lang.delete }}</el-button>
                <el-button class="span-primary" size="small" type="text" icon="el-icon-edit" @click="updateFields(t.row.id)">{{ $lang.modification }}</el-button>
              </template>
            </el-table-column>
          </el-table>
        </el-tab-pane>
        <el-tab-pane :label="$lang.process_order_transfer" name="pass">
          <el-form-item :label="$lang.connecting_upstream_department" prop="hidden">
            <el-switch :active-value="1" :inactive-value="0" :active-text="$lang.can_pass_upstream" v-model="formData.is_related_upstream"></el-switch>
          </el-form-item>
          <template v-if="1 === formData.is_related_upstream">
            <el-form-item v-for="upstream in financeOptions" :key="upstream.id" :label="upstream.name">
              <el-select :placeholder="$lang.please_choose" v-model="formData.upstreams[upstream.id]">
                <el-option v-for="e in upstream.children" :key="e.id" :label="e.name" :value="e.id"></el-option>
              </el-select>
            </el-form-item>
          </template>
        </el-tab-pane>
      </el-tabs>
    </el-form>
  </el-row>
  <div class="bottomOperationAdd">
    <el-button size="small" type="primary" :loading="btnLoading" @click="submitForm">{{ orderId ? $lang.save_the_changes : $lang.add_a_new_department }}&#32;</el-button>
    <el-button size="small" @click="goBack">{{ $lang.get_back }}</el-button>
    <el-button size="small" @click="resetForm">{{ $lang.cancel }}</el-button>
  </div>
</div>
</template>

<script>
// Baseline module 40ef in js/NewWorkOrderDept~31ecd969.46560e2f.js:1:2154
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var r = __adminRender0,
    n = __adminStaticRenderFns0,
    o = (a("a4d3"), a("e01a"), a("4160"), a("13d5"), a("a434"), a("b0c0"), a("159b"), a("96cf"), a("1da1")),
    i = a("22fc"),
    s = a("6a8e"),
    l = {
      metaInfo: {
        title: window.zjmf_cw_lang.edit_work_order_department
      },
      data: function () {
        return {
          fieldsData: [],
          tableLoading: !1,
          orderId: this.$route.query.id,
          formData: {
            is_certifi: 0,
            bz: this.$lang.receive_your_question,
            is_open_auto_reply: 1,
            name: "",
            description: "",
            email: "test@qq.com",
            admins: [],
            is_product_order: 0,
            feedback_request: 1,
            hidden: 0,
            host: "",
            port: "",
            login: "",
            password: "",
            is_related_upstream: "",
            customfieldname: [""],
            customsortorder: [0],
            customfieldtype: [""],
            customcfdesc: [""],
            customregexpr: [""],
            customfieldoptions: [""],
            customadminonly: [!1],
            customrequired: [!0],
            addfieldname: "",
            addsortorder: 0,
            addfieldtype: "",
            addcfdesc: "",
            addregexpr: "",
            addfieldoptions: "",
            addadminonly: "",
            addrequired: "",
            upstreams: {}
          },
          rules: {
            name: [{
              required: !0,
              message: this.$lang.enter_department_name,
              trigger: "blur"
            }],
            description: [],
            is_open_auto_reply: [],
            email: [{
              required: !0,
              message: this.$lang.enter_email,
              trigger: "blur"
            }, {
              required: !0,
              pattern: /^([0-9a-zA-Z]([-.\w]*[0-9a-zA-Z])*@(([0-9a-zA-Z])+([-\w]*[0-9a-zA-Z])*\.)+[a-zA-Z]{2,9})$/,
              message: this.$lang.enter_correct_email,
              trigger: "blur"
            }],
            admins: [],
            only_reg_client: [],
            feedback_request: [],
            hidden: [],
            host: [],
            port: [],
            login: [],
            password: []
          },
          adminsOptions: [{
            id: 1,
            user_login: "admin",
            user_nickname: "admin"
          }],
          financeOptions: [],
          activeName: sessionStorage.getItem("active-tab") ? sessionStorage.getItem("active-tab") : "details",
          customfieldtypeOptions: [{
            label: this.$lang.the_text_box,
            value: "text"
          }, {
            label: this.$lang.link_URL,
            value: "link"
          }, {
            label: this.$lang.password,
            value: "password"
          }, {
            label: this.$lang.dropdown,
            value: "dropdown"
          }, {
            label: this.$lang.option_dialog,
            value: "tickbox"
          }, {
            label: this.$lang.text_area,
            value: "textarea"
          }],
          btnLoading: !1
        };
      },
      methods: {
        tabClickHandler: function (e) {
          sessionStorage.setItem("active-tab", e.name);
        },
        deleteFields: function (e) {
          var t = this;
          this.$confirm(this.$lang.will_delete_file, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(Object(o["a"])(regeneratorRuntime.mark(function a() {
            var r, n;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return a.next = 2, Object(i["c"])({
                    fieldId: e
                  });
                case 2:
                  r = a.sent, n = r.data, 200 === n.status ? (t.$message.success(n.msg), t.getFormInfoById()) : t.$message.error(n.msg);
                case 5:
                case "end":
                  return a.stop();
              }
            }, a);
          }))).catch(function () {});
        },
        updateFields: function (e) {
          this.$router.push({
            path: "/add-custom-fields",
            query: {
              ticketId: this.$route.query.id,
              fieldId: e
            }
          });
        },
        addNewFields: function () {
          this.$router.push({
            path: "/add-custom-fields",
            query: {
              ticketId: this.$route.query.id
            }
          });
        },
        getFormInfo: function () {
          var e = this;
          return Object(o["a"])(regeneratorRuntime.mark(function t() {
            var a, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(i["g"])();
                case 2:
                  a = t.sent, r = a.data, 200 === r.status ? (e.adminsOptions = r.data.admin_list, e.financeOptions = r.data.zjmf_finance_api, e.getUpstreamConfigOptions()) : e.$message({
                    message: r.msg,
                    type: "error"
                  });
                case 5:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        getFormInfoById: function () {
          var e = this;
          return Object(o["a"])(regeneratorRuntime.mark(function t() {
            var a, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.tableLoading = !0, t.next = 3, Object(i["k"])(e.orderId);
                case 3:
                  a = t.sent, r = a.data, 200 === r.status ? ((r.data.customfields.list || []).forEach(function (e) {
                    e.adminonly = Boolean(e.adminonly), e.required = Boolean(e.required);
                  }), e.fieldsData = r.data.customfields.list || [], e.tableLoading = !1, e.formData = r.data) : (e.$message({
                    message: r.msg,
                    type: "error"
                  }), e.tableLoading = !1);
                case 6:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        deleteCustomerField: function (e) {
          this.formData.customfields.splice(e, 1);
        },
        submitForm: function () {
          var e = this;
          this.$refs.elForm.validate(function () {
            var t = Object(o["a"])(regeneratorRuntime.mark(function t(a) {
              var r, n, o, s, l, c, u;
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (a) {
                      t.next = 5;
                      break;
                    }
                    return e.$message.error(e.$lang.field_are_filled), t.abrupt("return", !1);
                  case 5:
                    if (1 === e.formData.is_related_upstream) for (r in e.formData.upstreams) Object.hasOwnProperty.call(e.formData.upstreams, r) && (n = e.formData.upstreams[r], n || delete e.formData.upstreams[r]);else delete e.formData.upstreams;
                    if (e.orderId) {
                      t.next = 16;
                      break;
                    }
                    return e.btnLoading = !0, t.next = 10, Object(i["b"])(e.formData);
                  case 10:
                    o = t.sent, s = o.data, 200 === s.status ? (e.$message({
                      message: s.msg,
                      type: "success"
                    }), e.$router.push({
                      path: "/work-order-dept"
                    })) : e.$message({
                      message: s.msg,
                      type: "error"
                    }), e.btnLoading = !1, t.next = 34;
                    break;
                  case 16:
                    return e.formData.customfieldname = [], e.formData.customsortorder = [], e.formData.customfieldtype = [], e.formData.customcfdesc = [], e.formData.customregexpr = [], e.formData.customfieldoptions = [], e.formData.customadminonly = [], e.formData.customrequired = [], (e.formData.customfields.list || []).forEach(function (t, a) {
                      e.formData.customfieldname[t.id] = t.fieldname, e.formData.customsortorder[t.id] = t.sortorder, e.formData.customfieldtype[t.id] = t.fieldtype, e.formData.customcfdesc[t.id] = t.description, e.formData.customregexpr[t.id] = t.regexpr, e.formData.customfieldoptions[t.id] = t.fieldoptions, e.formData.customadminonly[t.id] = t.adminonly, e.formData.customrequired[t.id] = t.required;
                    }), e.formData.customfields = [], l = e.$qs.stringify(e.formData, {
                      arrayFormat: "indices"
                    }), e.btnLoading = !0, t.next = 30, Object(i["f"])(l);
                  case 30:
                    c = t.sent, u = c.data, 200 === u.status ? (e.$message({
                      message: u.msg,
                      type: "success"
                    }), e.$router.push({
                      path: "/work-order-dept"
                    })) : e.$message({
                      message: u.msg,
                      type: "error"
                    }), e.btnLoading = !1;
                  case 34:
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
        resetForm: function () {
          this.$refs.elForm.resetFields();
        },
        goBack: function () {
          this.$router.go(-1);
        },
        getUpstreamConfigOptions: function () {
          var e = this;
          return Object(o["a"])(regeneratorRuntime.mark(function t() {
            var a, r, n;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return a = e.financeOptions.reduce(function (e, t) {
                    return e.push(t.id), e;
                  }, []), t.next = 3, Object(s["i"])(a);
                case 3:
                  r = t.sent, n = r.data, (e.financeOptions || []).forEach(function (t) {
                    e.$set(t, "children", n.upstream_ticket_departments[t.id] ? n.upstream_ticket_departments[t.id].data.data : []), e.$set(e.formData.upstreams, t.id, e.formData.upstreams[t.id] ? e.formData.upstreams[t.id] : null);
                  });
                case 6:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        }
      },
      mounted: function () {
        this.getFormInfo(), this.orderId && this.getFormInfoById();
      }
    },
    c = l,
    u = (a("2d9e"), a("2877")),
    d = Object(u["a"])(c, r, n, !1, null, "2d15bf9e", null);
  t["default"] = d.exports;
}
</script>

<style scoped data-scope="data-v-2d15bf9e">
::v-deep .el-textarea .el-input__count {
  background: transparent;
}
.el-tab-pane {
  overflow: auto;
}
::v-deep .el-switch .el-switch__core {
  min-width: 40px;
}
</style>
