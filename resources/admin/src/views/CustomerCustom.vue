<template>
<div class="custom">
  <h2>自定义客户字段</h2>
  <h5 class="mt-0">{{ $lang.set_custom_fields }}</h5>
  <el-row>
    <el-form ref="form" :model="form" label-width="80px">
      <div v-for="(item, a) in customfields" :key="a" class="wrapper__from h40">
        <div class="product_btnGroup">
          <el-button :style='{   color: "#fff",   border: "1px solid #e64a19" }' size="small" type="danger" @click="deleteCustom(item.id, item.type)">{{ $lang.delete }}&#32;</el-button>
        </div>
        <el-row>
          <el-col :md="18" :lg="12" :xl="12">
            <el-form-item :label="$lang.field_name">
              <el-input size="small" v-model="item.fieldname"></el-input>
            </el-form-item>
            <el-form-item :label="$lang.filed_type">
              <el-col>
                <el-select :style='{   width: "100%" }' size="small" :placeholder="$lang.select_filed_type" clearable="" v-model="item.fieldtype">
                  <el-option v-for="(e, t, a) in type_list" :key="a" :label="e" :value="t"></el-option>
                </el-select>
              </el-col>
            </el-form-item>
            <el-form-item :label="$lang.describe">
              <el-row>
                <el-col :sm="24" :md="15" :lg="15" :xl="15">
                  <el-input :style='{   width: "100%" }' size="small" clearable="" v-model="item.description"></el-input>
                </el-col>
                <el-col :style='{   color: "#999" }' :sm="24" :md="8" :lg="8" :xl="8" :offset="1">{{ $lang.customer_description }}</el-col>
              </el-row>
            </el-form-item>
            <el-form-item :label="$lang.validation">
              <el-row>
                <el-col :sm="24" :md="15" :lg="15" :xl="15">
                  <el-input size="small" clearable="" v-model="item.regexpr"></el-input>
                </el-col>
                <el-col :style='{   color: "#999" }' :sm="24" :md="8" :lg="8" :xl="8" :offset="1">{{ $lang.regular_expressions_validate_string }}</el-col>
              </el-row>
            </el-form-item>
            <el-form-item :label="$lang.option">
              <el-row>
                <el-col :sm="24" :md="15" :lg="15" :xl="15">
                  <el-input size="small" :disabled='"dropdown" !== item.fieldtype' v-model="item.fieldoptions"></el-input>
                </el-col>
                <el-col :style='{   color: "#999" }' :sm="24" :md="8" :lg="8" :xl="8" :offset="1">{{ $lang.only_valid_dropdown }}&#32;</el-col>
              </el-row>
            </el-form-item>
            <el-form-item :label="$lang.according_to_sorting">
              <el-input size="small" v-model="item.sortorder"></el-input>
            </el-form-item>
            <el-form-item :label="$lang.other_set">
              <el-checkbox :label="$lang.visible_only_admin" :true-label="1" :false-label="0" v-model="item.adminonly"></el-checkbox>
              <el-checkbox :label="$lang.must_fill_in" :true-label="1" :false-label="0" v-model="item.required"></el-checkbox>
              <el-checkbox :label="$lang.display_at_registration" :true-label="1" :false-label="0" v-model="item.showorder"></el-checkbox>
            </el-form-item>
          </el-col>
        </el-row>
      </div>
      <div class="custom_new">
        <div class="wrapper__from mt-20" :data-title="$lang.add_a_custom_field">
          <el-row>
            <el-col :md="18" :lg="12" :xl="12">
              <el-form-item :label="$lang.field_name">
                <el-input size="small" v-model="form.addfieldname"></el-input>
              </el-form-item>
              <el-form-item :label="$lang.filed_type">
                <el-select :style='{   width: "100%" }' size="small" :placeholder="$lang.select_filed_type" clearable="" v-model="form.addfieldtype">
                  <el-option v-for="(e, t, a) in type_list" :key="a" :label="e" :value="t"></el-option>
                </el-select>
              </el-form-item>
              <el-form-item :label="$lang.describe">
                <el-row>
                  <el-col :sm="24" :md="15" :lg="15" :xl="15">
                    <el-input size="small" clearable="" v-model="form.addcustomfielddesc"></el-input>
                  </el-col>
                  <el-col :style='{   color: "#999" }' :sm="24" :md="8" :lg="8" :xl="8" :offset="1">{{ $lang.customer_description }}</el-col>
                </el-row>
              </el-form-item>
              <el-form-item :label="$lang.validation">
                <el-row>
                  <el-col :sm="24" :md="15" :lg="15" :xl="15">
                    <el-input size="small" clearable="" v-model="form.addregexpr"></el-input>
                  </el-col>
                  <el-col :style='{   color: "#999" }' :sm="24" :md="8" :lg="8" :xl="8" :offset="1">{{ $lang.regular_expressions_validate_string }}</el-col>
                </el-row>
              </el-form-item>
              <el-form-item :label="$lang.option">
                <el-row>
                  <el-col :sm="24" :md="15" :lg="15" :xl="15">
                    <el-input size="small" :disabled='"dropdown" !== form.addfieldtype' v-model="form.addfieldoptions"></el-input>
                  </el-col>
                  <el-col :style='{   color: "#999" }' :sm="24" :md="8" :lg="8" :xl="8" :offset="1">{{ $lang.only_valid_dropdown }}&#32;</el-col>
                </el-row>
              </el-form-item>
              <el-form-item :label="$lang.according_to_sorting">
                <el-input size="small" v-model="form.addsortorder"></el-input>
              </el-form-item>
              <el-form-item :label="$lang.other_set">
                <el-checkbox :label="$lang.visible_only_admin" :true-label="1" :false-label="0" v-model="form.addadminonly"></el-checkbox>
                <el-checkbox :label="$lang.must_fill_in" :true-label="1" :false-label="0" v-model="form.addrequired"></el-checkbox>
                <el-checkbox :label="$lang.display_at_registration" :true-label="1" :false-label="0" v-model="form.addshoworder"></el-checkbox>
              </el-form-item>
            </el-col>
          </el-row>
        </div>
      </div>
      <div class="bottomOperationAdd">
        <el-col :span="24">
          <el-button size="small" type="primary" :loading="btnLoading" @click="editCustom">{{ $lang.submit }}</el-button>
        </el-col>
      </div>
    </el-form>
  </el-row>
</div>
</template>

<script>
// Baseline module 9094 in js/CustomerCustom~f71cff67.2ca452c2.js:1:93
export default function (e, t, l) {
  "use strict";

  l.r(t);
  var a = __adminRender0,
    o = __adminStaticRenderFns0,
    r = (l("a4d3"), l("e01a"), l("4160"), l("159b")),
    s = l("a27e");
  function d() {
    return Object(s["a"])({
      url: "custom_fields"
    });
  }
  function i(e) {
    return Object(s["a"])({
      url: "custom_fields",
      method: "post",
      data: e
    });
  }
  function n(e) {
    return Object(s["a"])({
      url: "del_custom_fields",
      method: "post",
      data: e
    });
  }
  var m = {
      metaInfo: {
        title: window.zjmf_cw_lang.custom_customer_fields
      },
      data: function () {
        return {
          type_list: {},
          customfields: [],
          form: {
            addfieldname: void 0,
            addfieldtype: "dropdown",
            addcustomfielddesc: void 0,
            addregexpr: void 0,
            addfieldoptions: void 0,
            addsortorder: void 0,
            addadminonly: 0,
            addrequired: 0,
            addshoworder: 0,
            addshowinvoice: 0
          },
          btnLoading: !1
        };
      },
      methods: {
        async getData() {
          const response = await d();
          const {data} = response;
          if (200 !== data.status) return !1;
          this.type_list = data.data.type_list;
          this.customfields = data.data.customfields;
        },
        async editCustom() {
          if (this.form.addfieldname) {
            this.btnLoading = !0;
            const response = await i(this.form);
            const {data} = response;
            200 !== data.status ? this.$message.error(data.msg) : (this.$message({message: data.msg, type: "success"}), this.getData(), this.form = {
              addfieldname: void 0,
              addfieldtype: "dropdown",
              addcustomfielddesc: void 0,
              addregexpr: void 0,
              addfieldoptions: void 0,
              addsortorder: void 0,
              addadminonly: 0,
              addrequired: 0,
              addshoworder: 0,
              addshowinvoice: 0
            });
            this.btnLoading = !1;
            return;
          }
          this.form.customfieldname = [];
          this.form.customfieldtype = [];
          this.form.customfielddesc = [];
          this.form.customfieldregexpr = [];
          this.form.customfieldoptions = [];
          this.form.customsortorder = [];
          this.form.customadminonly = [];
          this.form.customrequired = [];
          this.form.customshoworder = [];
          this.form.customshowinvoice = [];
          (this.customfields || []).forEach(field => {
            this.form.customfieldname[field.id] = field.fieldname;
            this.form.customfieldtype[field.id] = field.fieldtype;
            this.form.customfielddesc[field.id] = field.description;
            this.form.customfieldregexpr[field.id] = field.regexpr;
            this.form.customfieldoptions[field.id] = field.fieldoptions;
            this.form.customsortorder[field.id] = field.sortorder;
            this.form.customadminonly[field.id] = field.adminonly;
            this.form.customrequired[field.id] = field.required;
            this.form.customshoworder[field.id] = field.showorder;
            this.form.customshowinvoice[field.id] = field.showinvoice;
          });
          const payload = this.$qs.stringify(this.form, {arrayFormat: "indices"});
          this.btnLoading = !0;
          const response = await i(payload);
          const {data} = response;
          200 !== data.status ? this.$message.error(data.msg) : (this.$message({message: data.msg, type: "success"}), this.getData());
          this.btnLoading = !1;
        },
        deleteCustom: function (e, t) {
          this.$confirm(this.$lang.will_delete_custom_field, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(async () => {
            const response = await n({id: e, type: t});
            const {data} = response;
            if (200 !== data.status) return !1;
            this.$message({type: "success", message: this.$lang.successfully_delete});
            this.getData();
          }).catch(function () {});
        }

      },
      created: function () {
        this.getData();
      }
    },
    c = m,
    f = (l("deda"), l("2877")),
    u = Object(f["a"])(c, a, o, !1, null, "3653e051", null);
  t["default"] = u.exports;
}
</script>

<style scoped data-scope="data-v-3653e051">
.custom {
  -webkit-box-sizing: border-box;
  box-sizing: border-box;
  overflow-y: auto;
  overflow-x: hidden;
  height: calc(100vh - 220px) !important;
  padding-bottom: 10px;
}
.custom_item {
  border: 3px solid #eee;
  padding: 5px;
  margin-bottom: 10px;
  -webkit-box-sizing: border-box;
  box-sizing: border-box;
}
</style>
