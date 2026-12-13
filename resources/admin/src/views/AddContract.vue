<template>
<div>
  <el-page-header :content="addContractForm.id ? $lang.edit_contract : $lang.add_contract" @back="goBack()"></el-page-header>
  <el-row>
    <el-form ref="addContractRef" size="small" :label-width="labelWidth" label-position="right" :model="addContractForm" :rules="addContractRules">
      <el-form-item ref="name" :label="$lang.contract_name" prop="name">
        <el-input :placeholder="$lang.enter_name_contract" v-model="addContractForm.name"></el-input>
      </el-form-item>
      <el-form-item ref="status" :label="$lang.contract_status" prop="status">
        <el-select :placeholder="$lang.select_contract_status" v-model="addContractForm.status">
          <el-option :label="$lang.start_using" :value="1"></el-option>
          <el-option :label="$lang.disable" :value="0"></el-option>
        </el-select>
      </el-form-item>
      <el-form-item :label="$lang.forced_sign">
        <el-row>
          <el-col>
            <el-switch :inactive-value="0" :active-value="1" v-model="addContractForm.force"></el-switch>
          </el-col>
        </el-row>
      </el-form-item>
      <el-form-item v-if="1 == addContractForm.force" :label="$lang.after_order_open">
        <div class="sign-contract">
          <div>
            <el-input v-model="addContractForm.suspended"></el-input>
          </div>
          <div class="contract2">
            <span>{{ $lang.day_no_contract }}</span>
          </div>
          <div>
            <el-select v-model="addContractForm.suspended_type">
              <el-option :label="$lang.product_suspension" value="suspended"></el-option>
              <el-option :label="$lang.content_page_not_accessible" value="noaccess"></el-option>
            </el-select>
          </div>
        </div>
      </el-form-item>
      <el-form-item :label="$lang.basic_contract">
        <span slot="label">&#32;{{ $lang.basic_contract }}&#32;<el-popover placement="top-start" trigger="hover"><el-row><el-col :span="24">{{ $lang.products_account_will_affect }}</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
        <el-switch :inactive-value="0" :active-value="1" v-model="addContractForm.base"></el-switch>
      </el-form-item>
      <el-form-item v-if="0 == addContractForm.base" ref="pids" :label="$lang.related_product" prop="pids">
        <el-select class="product" multiple="" filterable="" :placeholder="$lang.select_associated_product" v-model="addContractForm.pids">
          <el-option-group v-for="e in productList" :key="e.id" :label="e.name">
            <el-option v-for="t in e.child" :key="t.id" :label="t.name" :value="t.id"></el-option>
          </el-option-group>
        </el-select>
      </el-form-item>
      <el-form-item :label="$lang.contract_notes">
        <el-input :placeholder="$lang.enter_contract_nots" v-model="addContractForm.remark"></el-input>
      </el-form-item>
      <el-form-item ref="inscribe_custom" :label="$lang.contract_signing_our_information" prop="inscribe_custom">
        <el-radio-group @change="handleChange" v-model="addContractForm.inscribe_custom">
          <el-radio :label="0">{{ $lang.the_default }}</el-radio>
          <el-radio :label="1">{{ $lang.custom }}</el-radio>
        </el-radio-group>
      </el-form-item>
      <el-form-item ref="represent" :label="$lang.our_authorized_representative" prop="represent">
        <span v-if="0 == addContractForm.inscribe_custom">{{ represent }}</span>
        <el-input v-else :placeholder="$lang.enter_our_authorized_representative" v-model="addContractForm.represent"></el-input>
      </el-form-item>
      <el-form-item ref="phonenumber" :label="$lang.authorized_telephone" prop="phonenumber">
        <span v-if="0 == addContractForm.inscribe_custom">{{ phonenumber }}</span>
        <el-input v-else :placeholder="$lang.enter_authorized_telephone" v-model="addContractForm.phonenumber"></el-input>
      </el-form-item>
      <el-form-item :label="$lang.authorization_email">
        <span v-if="0 == addContractForm.inscribe_custom">{{ email }}</span>
        <el-input v-else :placeholder="$lang.enter_authorization_email" v-model="addContractForm.email"></el-input>
      </el-form-item>
      <el-form-item ref="content" :label="$lang.contract_content" prop="content">
        <tinymce-editor ref="replyEditor" :insertTxt="insertTxt" v-model="addContractForm.content"></tinymce-editor>
      </el-form-item>
      <el-form-item>
        <el-button type="primary" @click='handleSubmitContract("addContractRef")'>{{ $lang.submit }}</el-button>
        <el-button @click="$router.back(-1)">{{ $lang.cancel }}</el-button>
      </el-form-item>
      <el-form-item :label="$lang.variable_parameters">
        <div class="params">
          <div class="params-left">
            <div>{{ $lang.customer_relat }}</div>
            <table>
              <tr v-for="(e, r) in clintTableData.data" :key="r">
                <td>{{ e.name }}</td>
                <td style="cursor: pointer" @click="argHandleClick(e.arg)">{{ e.arg }}</td>
              </tr>
            </table>
          </div>
          <div v-if="0 == addContractForm.base" class="params-right">
            <div>{{ $lang.product_related }}</div>
            <table>
              <tr v-for="(e, r) in productTableData.data" :key="r">
                <td>{{ e.name }}</td>
                <td style="cursor: pointer" @click="argHandleClick(e.arg)">{{ e.arg }}</td>
              </tr>
            </table>
          </div>
        </div>
      </el-form-item>
    </el-form>
  </el-row>
</div>
</template>

<script>
// Baseline module 780a in js/taskQueue~31ecd969.cd10ea73.js:1:33593
export default function (t, e, a) {
  "use strict";

  a.r(e);
  var r = __adminRender0,
    n = __adminStaticRenderFns0,
    o = (a("d81d"), a("b0c0"), a("a9e3"), a("d3b7"), a("25f0"), a("ddb0")),
    s = a("ade3"),
    c = a("f32a"),
    i = {
      name: "addContract",
      data: function () {
        return {
          insertTxt: "",
          productList: [],
          contract_args: [],
          clintTableData: [],
          productTableData: [],
          labelWidth: window.document.body.clientWidth > 768 ? "120px" : "",
          email: "",
          represent: "",
          phonenumber: "",
          addContractForm: Object(s["a"])({
            id: void 0,
            name: void 0,
            status: void 0,
            force: 0,
            notes: 0,
            pids: [],
            represent: void 0,
            phonenumber: void 0,
            email: void 0,
            remark: void 0,
            content: void 0,
            suspended: void 0,
            suspended_type: "suspended",
            inscribe_custom: 0,
            base: 0
          }, "email", void 0),
          addContractRules: {
            name: [{
              required: !0,
              message: this.$lang.enter_name_contract,
              trigger: "blur"
            }, {
              max: 20,
              message: this.$lang.length_less_than_20,
              trigger: "blur"
            }],
            status: [{
              required: !0,
              message: this.$lang.select_contract_status,
              trigger: "change"
            }],
            pids: [{
              required: !0,
              message: this.$lang.select_associated_product,
              trigger: "change"
            }],
            inscribe_custom: [{
              required: !0,
              message: this.$lang.select_contract_signing_information,
              trigger: "change"
            }],
            represent: [{
              required: !0,
              message: this.$lang.enter_our_authorized_representative,
              trigger: "blur"
            }],
            phonenumber: [{
              required: !0,
              message: this.$lang.enter_authorized_telephone,
              trigger: "blur"
            }],
            content: [{
              required: !0,
              message: this.$lang.input_content_contract,
              trigger: "blur"
            }]
          }
        };
      },
      async created() {
        if (!this.$route.query.id) {
          this.getAddContractData();
          return;
        }
        this.addContractForm.id = this.$route.query.id;
        const response = await Object(c["f"])(this.addContractForm.id);
        const {data} = response;
        if (200 !== data.status) return this.$message.error(data.msg);
        this.addContractForm.notes = Number(data.data.contract.notes) || 0;
        this.addContractForm.name = data.data.contract.name;
        this.addContractForm.status = data.data.contract.status;
        this.addContractForm.force = data.data.contract.force;
        this.addContractForm.suspended = data.data.contract.suspended;
        this.addContractForm.suspended_type = data.data.contract.suspended_type;
        this.addContractForm.base = data.data.contract.base;
        this.$valIsNull(data.data.contract.product_id) || data.data.contract.product_id.map(e => {
          e && this.addContractForm.pids.push(Number(e));
        });
        this.addContractForm.remark = data.data.contract.remark;
        this.addContractForm.inscribe_custom = data.data.contract.inscribe_custom;
        if (1 == this.addContractForm.inscribe_custom) {
          this.addContractForm.represent = data.data.contract.represent;
          this.addContractForm.phonenumber = data.data.contract.phonenumber;
          this.addContractForm.email = data.data.contract.email;
        }
        this.addContractForm.content = this.$safeEditorHtml(data.data.contract.content);
        this.$valIsNull(data.data.products) ? this.productList = [] : this.productList = data.data.products;
        this.clintTableData = data.data.contract_args[0];
        this.productTableData = data.data.contract_args[1];
        this.email = data.data.contract.email;
        this.represent = data.data.contract.represent;
        this.phonenumber = data.data.contract.phonenumber;
      },
      methods: {
        async getAddContractData() {
          const response = await Object(c["c"])();
          const {data} = response;
          if (200 !== data.status) return this.$message.error(data.msg);
          this.productList = data.data.products;
          this.clintTableData = data.data.contract_args[0];
          this.productTableData = data.data.contract_args[1];
          this.email = data.data.contract.email;
          this.represent = data.data.contract.represent;
          this.phonenumber = data.data.contract.phonenumber;
        },
        handleChange: function () {
          1 == this.addContractForm.inscribe_custom && (this.addContractForm.email = this.email, this.addContractForm.represent = this.represent, this.addContractForm.phonenumber = this.phonenumber);
        },
        argHandleClick: function (t) {
          this.insertTxt = t;
        },
        handleSubmitContract(t) {
          1 == this.addContractForm.base && (this.addContractForm.pids = void 0);
          0 == this.addContractForm.inscribe_custom && (this.addContractForm.email = this.email, this.addContractForm.represent = this.represent, this.addContractForm.phonenumber = this.phonenumber);
          const validate = async valid => {
            if (!valid) {
              for (const key of Object.keys(this.addContractRules)) {
                let ref = this.$refs[key];
                "[object Object]" !== Object.prototype.toString.call(ref) && (ref = ref[0]);
                ref.$el.scrollIntoView({block: "center", behavior: "smooth"});
                break;
              }
              return !1;
            }
            const response = this.addContractForm.id ? await Object(c["e"])(this.addContractForm.id, this.addContractForm) : await Object(c["a"])(this.addContractForm);
            const {data} = response;
            if (200 !== data.status) return this.$message.error(data.msg);
            this.$message({message: this.addContractForm.id ? this.$lang.contract_template_modified_successful : this.$lang.contract_template_created_successful, type: "success"});
            this.$router.push({path: "/contracts_setting", query: {active: "second"}});
          };
          this.$refs[t].validate(validate);
        },
        goBack: function () {
          this.$router.push({
            path: "/contracts_setting",
            query: {
              active: "second"
            }
          });
        }
      }
    },
    l = i,
    u = (a("d2ac"), a("2877")),
    d = Object(u["a"])(l, r, n, !1, null, "3cef0fce", null);
  e["default"] = d.exports;
}
</script>
