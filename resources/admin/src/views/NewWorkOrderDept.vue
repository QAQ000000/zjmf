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
    o = (a("a4d3"), a("e01a"), a("4160"), a("13d5"), a("a434"), a("b0c0"), a("159b")),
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
          this.$confirm(this.$lang.will_delete_file, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(async () => {
            const response = await Object(i["c"])({fieldId: e});
            const {data} = response;
            200 === data.status ? (this.$message.success(data.msg), this.getFormInfoById()) : this.$message.error(data.msg);
          }).catch(function () {});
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
        async getFormInfo() {
          const response = await Object(i["g"])();
          const {data} = response;
          200 === data.status ? (this.adminsOptions = data.data.admin_list, this.financeOptions = data.data.zjmf_finance_api, this.getUpstreamConfigOptions()) : this.$message({message: data.msg, type: "error"});
        },
        async getFormInfoById() {
          this.tableLoading = !0;
          const response = await Object(i["k"])(this.orderId);
          const {data} = response;
          if (200 === data.status) {
            (data.data.customfields.list || []).forEach(field => {
              field.adminonly = Boolean(field.adminonly);
              field.required = Boolean(field.required);
            });
            this.fieldsData = data.data.customfields.list || [];
            this.tableLoading = !1;
            this.formData = data.data;
          } else {
            this.$message({message: data.msg, type: "error"});
            this.tableLoading = !1;
          }
        },
        deleteCustomerField: function (e) {
          this.formData.customfields.splice(e, 1);
        },
        submitForm: function () {
          this.$refs.elForm.validate(async valid => {
            if (!valid) return this.$message.error(this.$lang.field_are_filled);
            if (1 === this.formData.is_related_upstream) for (const key in this.formData.upstreams) Object.hasOwnProperty.call(this.formData.upstreams, key) && (this.formData.upstreams[key] || delete this.formData.upstreams[key]);else delete this.formData.upstreams;
            if (!this.orderId) {
              this.btnLoading = !0;
              const response = await Object(i["b"])(this.formData);
              const {data} = response;
              200 === data.status ? (this.$message({message: data.msg, type: "success"}), this.$router.push({path: "/work-order-dept"})) : this.$message({message: data.msg, type: "error"});
              this.btnLoading = !1;
              return;
            }
            this.formData.customfieldname = [], this.formData.customsortorder = [], this.formData.customfieldtype = [], this.formData.customcfdesc = [], this.formData.customregexpr = [], this.formData.customfieldoptions = [], this.formData.customadminonly = [], this.formData.customrequired = [];
            (this.formData.customfields.list || []).forEach(field => {
              this.formData.customfieldname[field.id] = field.fieldname, this.formData.customsortorder[field.id] = field.sortorder, this.formData.customfieldtype[field.id] = field.fieldtype, this.formData.customcfdesc[field.id] = field.description, this.formData.customregexpr[field.id] = field.regexpr, this.formData.customfieldoptions[field.id] = field.fieldoptions, this.formData.customadminonly[field.id] = field.adminonly, this.formData.customrequired[field.id] = field.required;
            });
            this.formData.customfields = [];
            const formData = this.$qs.stringify(this.formData, {arrayFormat: "indices"});
            this.btnLoading = !0;
            const response = await Object(i["f"])(formData);
            const {data} = response;
            200 === data.status ? (this.$message({message: data.msg, type: "success"}), this.$router.push({path: "/work-order-dept"})) : this.$message({message: data.msg, type: "error"});
            this.btnLoading = !1;
          });
        },
        resetForm: function () {
          this.$refs.elForm.resetFields();
        },
        goBack: function () {
          this.$router.go(-1);
        },
        async getUpstreamConfigOptions() {
          const ids = this.financeOptions.reduce((result, option) => {
            result.push(option.id);
            return result;
          }, []);
          const response = await Object(s["i"])(ids);
          const {data} = response;
          (this.financeOptions || []).forEach(option => {
            this.$set(option, "children", data.upstream_ticket_departments[option.id] ? data.upstream_ticket_departments[option.id].data.data : []);
            this.$set(this.formData.upstreams, option.id, this.formData.upstreams[option.id] ? this.formData.upstreams[option.id] : null);
          });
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
