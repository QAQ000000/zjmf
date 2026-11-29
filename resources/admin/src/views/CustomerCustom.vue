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
    r = (l("a4d3"), l("e01a"), l("4160"), l("159b"), l("96cf"), l("1da1")),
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
        getData: function () {
          var e = this;
          return Object(r["a"])(regeneratorRuntime.mark(function t() {
            var l, a;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, d();
                case 2:
                  if (l = t.sent, a = l.data, 200 === a.status) {
                    t.next = 6;
                    break;
                  }
                  return t.abrupt("return", !1);
                case 6:
                  e.type_list = a.data.type_list, e.customfields = a.data.customfields;
                case 8:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        editCustom: function () {
          var e = this;
          return Object(r["a"])(regeneratorRuntime.mark(function t() {
            var l, a, o, r, s;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  if (!e.form.addfieldname) {
                    t.next = 10;
                    break;
                  }
                  return e.btnLoading = !0, t.next = 4, i(e.form);
                case 4:
                  l = t.sent, a = l.data, 200 !== a.status ? e.$message.error(a.msg) : (e.$message({
                    message: a.msg,
                    type: "success"
                  }), e.getData(), e.form = {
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
                  }), e.btnLoading = !1, t.next = 29;
                  break;
                case 10:
                  return e.form.customfieldname = [], e.form.customfieldtype = [], e.form.customfielddesc = [], e.form.customfieldregexpr = [], e.form.customfieldoptions = [], e.form.customsortorder = [], e.form.customadminonly = [], e.form.customrequired = [], e.form.customshoworder = [], e.form.customshowinvoice = [], (e.customfields || []).forEach(function (t) {
                    e.form.customfieldname[t.id] = t.fieldname, e.form.customfieldtype[t.id] = t.fieldtype, e.form.customfielddesc[t.id] = t.description, e.form.customfieldregexpr[t.id] = t.regexpr, e.form.customfieldoptions[t.id] = t.fieldoptions, e.form.customsortorder[t.id] = t.sortorder, e.form.customadminonly[t.id] = t.adminonly, e.form.customrequired[t.id] = t.required, e.form.customshoworder[t.id] = t.showorder, e.form.customshowinvoice[t.id] = t.showinvoice;
                  }), o = e.$qs.stringify(e.form, {
                    arrayFormat: "indices"
                  }), e.btnLoading = !0, t.next = 25, i(o);
                case 25:
                  r = t.sent, s = r.data, 200 !== s.status ? e.$message.error(s.msg) : (e.$message({
                    message: s.msg,
                    type: "success"
                  }), e.getData()), e.btnLoading = !1;
                case 29:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        deleteCustom: function (e, t) {
          var l = this;
          this.$confirm(this.$lang.will_delete_custom_field, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(Object(r["a"])(regeneratorRuntime.mark(function a() {
            var o, r;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return a.next = 2, n({
                    id: e,
                    type: t
                  });
                case 2:
                  if (o = a.sent, r = o.data, 200 === r.status) {
                    a.next = 6;
                    break;
                  }
                  return a.abrupt("return", !1);
                case 6:
                  l.$message({
                    type: "success",
                    message: l.$lang.successfully_delete
                  }), l.getData();
                case 8:
                case "end":
                  return a.stop();
              }
            }, a);
          }))).catch(function () {});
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
