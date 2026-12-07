<template>
<div class="template">
  <el-row style="margin-top: 15px">
    <el-row style="margin-bottom: 15px">
      <el-col :span="12" :xs="24">
        <el-button style="margin-right: 15px" size="small" type="success" icon="el-icon-circle-plus-outline" @click="toAdd">{{ $lang.create_template }}</el-button>
        <el-select :style='{   width: "110px",   marginRight: "15px" }' size="small" :placeholder="$lang.sms_provider" clearable="" v-model="typeSelect">
          <el-option v-for="(e, t) in smsOptions" :key="t" :label="e.value" :value="e.label" :disabled="e.disabled"></el-option>
        </el-select>
        <el-button style="margin-right: 15px" size="small" type="primary" @click="changeSupplier">{{ $lang.switchover }}</el-button>
        <el-button class="mt-template" size="small" @click="searchChange">&#32;{{ search ? $lang.pack_up_the_search : $lang.advanced_search }}&#32;</el-button>
      </el-col>
    </el-row>
    <transition name="el-zoom-in-top">
      <el-form v-if="search" ref="elForm" class="unfold-search mt-10 mb-20" inline="" :model="initParams" label-width="95px">
        <el-form-item :label="$lang.template_id_search">
          <el-input size="small" :placeholder="$lang.template_id_search" @keyup.enter.native="templateInit" v-model="initParams.template_id"></el-input>
        </el-form-item>
        <el-form-item :label="$lang.template_title_search">
          <el-input size="small" :placeholder="$lang.template_title_search" @keyup.enter.native="templateInit" v-model="initParams.title"></el-input>
        </el-form-item>
        <el-form-item>
          <el-button size="mini" type="primary" @click="templateInit">{{ $lang.search }}</el-button>
          <el-button size="mini" @click='clearSearchHandleClick("elForm")'>{{ $lang.empty }}</el-button>
        </el-form-item>
      </el-form>
    </transition>
  </el-row>
  <el-table v-loading="tableLoading" ref="multipleTable" style="width: 100%" :data="tableData" tooltip-effect="dark" @selection-change="handleSelectionChange">
    <el-table-column type="selection" width="55"></el-table-column>
    <el-table-column sortable="" prop="id" :label="$lang.serial_num" width="75" align="center"></el-table-column>
    <el-table-column sortable="" prop="template_id" :label="$lang.template_id" width="135">
      <template slot-scope="{ row: a }">&#32;{{ a.template_id || "-" }}&#32;</template>
    </el-table-column>
    <el-table-column prop="range_type" :label="$lang.type" width="75" align="center">
      <template slot-scope="t">
        <span v-if="1 === t.row.range_type">{{ $lang.international }}</span>
        <span v-if="0 === t.row.range_type">{{ $lang.domestic }}</span>
        <span v-if="2 === t.row.range_type">{{ $lang.marketing }}</span>
      </template>
    </el-table-column>
    <el-table-column prop="title" :label="$lang.template_title" width="200"></el-table-column>
    <el-table-column prop="content" :label="$lang.template_centent"></el-table-column>
    <el-table-column prop="status" :label="$lang.audit_status" width="95" align="center">
      <template slot-scope="t">
        <span v-if="t.row.loading">
          <i class="el-icon-loading"></i>
        </span>
        <span v-else>
          <span v-if="0 === t.row.status">
            <el-tooltip class="item" effect="light" :content="$lang.not_submitted_audit" placement="right">
              <div class="status unsubmitted"></div>
            </el-tooltip>
          </span>
          <span v-else-if="1 === t.row.status">
            <el-tooltip class="item" effect="light" :content="$lang.being_audit" placement="right">
              <div class="status audit"></div>
            </el-tooltip>
          </span>
          <span v-else-if="2 === t.row.status">
            <el-tooltip class="item" effect="light" :content="$lang.audit_success" placement="right">
              <div class="status success"></div>
            </el-tooltip>
          </span>
          <span v-else-if="3 === t.row.status">
            <el-tooltip class="item" effect="light" :content="$lang.unapproved" placement="right">
              <div class="status failed"></div>
            </el-tooltip>
          </span>
        </span>
      </template>
    </el-table-column>
    <el-table-column :label="$lang.operation" width="135" align="center">
      <template slot-scope="t">
        <div v-if="0 === t.row.status || 3 === t.row.status">
          <el-button class="span-primary" size="small" type="text" :disabled="t.row.btnloading" @click="updateTemplate(t.$index, t.row)">{{ $lang.edit }}&#32;</el-button>
          <el-button class="span-warning" size="small" type="text" plain="" :loading="t.row.btnloading" @click="shRowTemp(t.row)">&#32;{{ $lang.audit }}</el-button>
          <el-button class="span-danger" size="small" type="text" :disabled="t.row.btnloading" @click="delRowTemp(t.row.id, t.row.sms_operator)">{{ $lang.delete }}</el-button>
        </div>
        <div v-else-if="1 === t.row.status"></div>
        <div v-else-if="2 === t.row.status">
          <el-button class="span-primary" size="small" type="text" @click="updateTemplate(t.$index, t.row)">{{ $lang.edit }}&#32;</el-button>
          <el-button class="span-danger" size="small" type="text" @click="delRowTemp(t.row.id, t.row.sms_operator)">{{ $lang.delete }}&#32;</el-button>
          <el-button class="span-primary" size="small" type="text" @click="testTemplate(t.$index, t.row)">{{ $lang.test }}&#32;</el-button>
        </div>
      </template>
    </el-table-column>
  </el-table>
  <el-row>
    <el-col style="margin: 10px 0 10px 0" :span="12">&#32;{{ $lang.selected_item }}： <el-button class="mt-template" size="small" type="primary" plain="" icon="el-icon-upload2" :loading="shLoading" :disabled="$valIsNull(typeSelect)" @click="shTemp">{{ $lang.submit_audit }}&#32;</el-button><el-button class="mt-template" size="small" type="danger" icon="el-icon-delete" plain="" :loading="delLoading" @click="delTemp">{{ $lang.deletes_selected_template }}&#32;</el-button><el-button class="mt-template" size="small" type="success" plain="" :loading="updateLoading" :disabled="$valIsNull(typeSelect)" @click="updateCheckStatus">{{ $lang.update_audit_status }}&#32;</el-button></el-col>
  </el-row>
  <div>
    <el-pagination class="mt-10" :current-page="initParams.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="initParams.limit" :total="total" layout="total, sizes, prev, pager, next, jumper" @size-change="handleSizeChange" @current-change="handleCurrentChange"></el-pagination>
  </div>
  <el-dialog v-on="$listeners" v-bind="$attrs" :visible="dialogVisible" :title="$lang.update_template" @open="onOpen" @close="onClose">
    <el-row :gutter="15">
      <el-form ref="elForm" :model="formData" :rules="rules" :label-width="labelWidth">
        <el-col :span="23">
          <el-row :gutter="15">
            <el-col :span="24">
              <el-form-item :label="$lang.template_id" prop="id">
                <el-input :style='{   width: "100%" }' size="small" :placeholder="$lang.enter_template_id" clearable="" v-model="formData.template_id"></el-input>
              </el-form-item>
            </el-col>
            <el-col :span="24">
              <el-form-item :label="$lang.template_status" prop="status">
                <el-select :style='{   width: "100%" }' size="small" :placeholder="$lang.select_template_status" clearable="" v-model="formData.status">
                  <el-option v-for="(e, t) in statusOptions" :key="t" :label="e.name" :value="e.id" :disabled="e.disabled"></el-option>
                </el-select>
              </el-form-item>
            </el-col>
            <el-col :span="24">
              <el-form-item :label="$lang.type" prop="range_type">
                <el-radio-group size="small" @change="typeChange" v-model="formData.range_type">
                  <el-radio-button v-for="(t, n) in range_typeOptions" :key="n" :label="t.value" :disabled="t.disabled">{{ t.label }}</el-radio-button>
                </el-radio-group>
              </el-form-item>
            </el-col>
            <el-col :span="24">
              <el-form-item :label="$lang.sms_operator" prop="sms_operator">
                <el-select :style='{   width: "100%" }' size="small" :placeholder="$lang.select_sms_operator" clearable="" v-model="formData.sms_operator">
                  <el-option v-for="(e, t) in smsOptionsForUpdate" :key="t" :label="e.value" :value="e.label" :disabled="e.disabled"></el-option>
                </el-select>
              </el-form-item>
            </el-col>
            <el-col :span="24">
              <el-form-item :label="$lang.title" prop="title">
                <el-input :style='{   width: "100%" }' size="small" :placeholder="$lang.enter_title" clearable="" v-model="formData.title"></el-input>
              </el-form-item>
            </el-col>
            <el-col :span="24">
              <el-form-item :label="$lang.content" prop="content">
                <el-input :style='{   width: "100%" }' size="small" type="textarea" :placeholder="$lang.enter_content" :autosize="{   minRows: 4,   maxRows: 4 }" v-model="formData.content"></el-input>
              </el-form-item>
            </el-col>
            <el-col :span="24">
              <el-form-item :label="$lang.remarks" prop="remark">
                <el-input :style='{   width: "100%" }' size="small" :placeholder="$lang.enter_remarks" clearable="" v-model="formData.remark"></el-input>
              </el-form-item>
            </el-col>
          </el-row>
        </el-col>
      </el-form>
    </el-row>
    <div slot="footer">
      <el-button size="small" @click="close">{{ $lang.cancel }}</el-button>
      <el-button size="small" type="primary" :loading="btnLoading" @click="handelConfirm">{{ $lang.confirm }}</el-button>
    </div>
  </el-dialog>
  <el-dialog v-on="$listeners" v-bind="$attrs" :visible="phoneVis" :title="$lang.enter_phone_number" @open="phoneOnOpen" @close="phoneOnClose">
    <el-row :gutter="15">
      <el-form ref="phoneForm" :model="phoneFormData" :rules="phoneRules" label-width="145px">
        <el-col :span="22">
          <el-row :gutter="15">
            <el-col :span="24">
              <el-form-item :label="$lang.cell_phone_number" prop="phoneVal">
                <el-input class="input-with-select" :style='{   width: "100%" }' size="small" :placeholder="$lang.enter_receive_sms_phone_number" clearable="" v-model="phoneFormData.phoneVal">
                  <el-select slot="prepend" size="small" filterable="" :placeholder="$lang.select_area_code" v-model="phoneFormData.areaCode">
                    <el-option v-for="(e, t) in areaCodeOptions" :key="t" :label="e.link" :value="e.phone_code" :disabled="e.disabled"></el-option>
                  </el-select>
                </el-input>
              </el-form-item>
            </el-col>
          </el-row>
        </el-col>
      </el-form>
    </el-row>
    <div slot="footer">
      <el-button size="small" @click="phoneClose">{{ $lang.cancel }}</el-button>
      <el-button size="small" type="primary" :loading="btnLoading" @click="phoneHandelConfirm">{{ $lang.confirm }}</el-button>
    </div>
  </el-dialog>
</div>
</template>

<script>
// Baseline module dd3a in js/SmsTemplateIndex~31ecd969.7907170b.js:1:4689
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var n = __adminRender0,
    r = __adminStaticRenderFns0,
    s = (a("99af"), a("4de4"), a("4160"), a("d81d"), a("45fc"), a("a9e3"), a("ac1f"), a("841c"), a("1276"), a("159b"), a("96cf"), a("1da1")),
    i = a("6770"),
    l = {
      metaInfo: {
        title: window.zjmf_cw_lang.sms_template
      },
      data: function () {
        return {
          shLoading: !1,
          delLoading: !1,
          updateLoading: !1,
          labelWidth: window.document.body.clientWidth > 768 ? "145px" : null,
          search: !1,
          typeSelect: "",
          searchIdInput: void 0,
          searchTitleInput: void 0,
          tableData: [],
          multipleSelection: [],
          delArr: [],
          test: {},
          phoneVis: !1,
          dialogVisible: !1,
          testTemp: {},
          tempRow: void 0,
          initParams: {
            sms_operator: void 0,
            page: 1,
            limit: Number(localStorage.getItem("limit")) || 50,
            order: "id",
            order_method: "asc",
            template_id: void 0,
            title: void 0
          },
          total: 0,
          formData: {
            id: void 0,
            template_id: void 0,
            range_type: void 0,
            sms_operator: void 0,
            status: void 0,
            title: void 0,
            content: void 0,
            remark: void 0
          },
          rules: {
            template_id: [{
              required: !0,
              message: this.$lang.enter_template_id,
              trigger: "blur"
            }],
            range_type: [{
              required: !0,
              message: this.$lang.type_cannot_be_empty,
              trigger: "change"
            }],
            sms_operator: [{
              required: !0,
              message: this.$lang.select_sms_operator,
              trigger: "change"
            }],
            title: [{
              required: !0,
              message: this.$lang.enter_title,
              trigger: "blur"
            }],
            content: [{
              required: !0,
              message: this.$lang.enter_content,
              trigger: "blur"
            }],
            remark: [{
              required: !0,
              message: this.$lang.enter_remarks,
              trigger: "blur"
            }],
            status: [{
              required: !0,
              message: this.$lang.select_template_status,
              trigger: "change"
            }]
          },
          range_typeOptions: [{
            label: this.$lang.domestic,
            value: 0
          }, {
            label: this.$lang.international,
            value: 1
          }],
          sms_operatorOptions: [],
          statusOptions: [],
          phoneFormData: {
            phoneVal: void 0,
            areaCode: "+86"
          },
          phoneRules: {
            phoneVal: [{
              required: !1,
              pattern: /^[0-9]{5,13}$/,
              message: this.$lang.enter_correct_phone,
              trigger: "blur"
            }],
            areaCode: []
          },
          areaCodeOptions: [],
          smsOptions: [],
          smsOptionsForUpdate: [],
          btnLoading: !1,
          tableLoading: !1
        };
      },
      methods: {
        searchChange: function () {
          this.search = !this.search;
        },
        clearSearchHandleClick: function (e) {
          this.$refs[e].resetFields(), this.initParams.title = "", this.initParams.template_id = "";
        },
        templateInit: function (e) {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function a() {
            var n, r, s, l;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return t.$urlUpdate(t.initParams, location.href, t.$route.query), t.tableLoading = !0, a.next = 4, Object(i["o"])(t.initParams);
                case 4:
                  if (n = a.sent, r = n.data, 200 === r.status) {
                    a.next = 11;
                    break;
                  }
                  t.$message.error(t.$lang.there_an_error), t.tableLoading = !1, a.next = 29;
                  break;
                case 11:
                  r.data = Array.isArray(r.data) ? r.data : [];
                  r.templates = Array.isArray(r.templates) ? r.templates : [];
                  if (!r.data.length) {
                    t.smsOptions = [], t.tableData = r.templates, t.total = r.total, t.tableLoading = !1, t.typeSelect = "";
                    (t.tableData || []).forEach(function (row) { row.loading = !1, row.btnloading = !1; });
                    return a.abrupt("return");
                  }
                  if (e ? (r.templates || []).forEach(function (e) {
                    e.loading = !1, e.btnloading = !1;
                  }) : (r.templates || []).forEach(function (e) {
                    e.loading = !0, e.btnloading = !1;
                  }), t.smsOptions = r.data, t.tableData = r.templates, t.total = r.total, t.tableLoading = !1, t.$valIsNull(t.typeSelect) && (t.typeSelect = r.data[0].label), "smsbao" !== t.typeSelect) {
                    a.next = 20;
                    break;
                  }
                  return (r.templates || []).forEach(function (e) {
                    e.loading = !1, e.btnloading = !1;
                  }), a.abrupt("return");
                case 20:
                  if (e) {
                    a.next = 29;
                    break;
                  }
                  return a.next = 23, Object(i["r"])({
                    sms_operator: t.initParams.sms_operator
                  });
                case 23:
                  return a.next = 25, Object(i["o"])(t.initParams);
                case 25:
                  s = a.sent, l = s.data, (l.templates || []).forEach(function (e) {
                    e.loading = !1, e.btnloading = !1;
                  }), t.tableData = l.templates;
                case 29:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        handleSizeChange: function (e) {
          window.cancel(), this.initParams.limit = e, this.templateInit();
        },
        handleCurrentChange: function (e) {
          window.cancel(), this.initParams.page = e, this.templateInit();
        },
        radioDefault: function () {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function t() {
            var a, n;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(i["k"])();
                case 2:
                  a = t.sent, n = a.data, e.typeSelect = n.msg_config.sms_operator, e.initParams.sms_operator = n.msg_config.sms_operator, e.templateInit();
                case 7:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        handleSelectionChange: function (e) {
          this.multipleSelection = e;
          var t = [],
            a = 0;
          for (var n in this.multipleSelection) {
            var r = this.multipleSelection[n];
            t[a] = r.id, a += 1;
          }
          this.delArr = t;
        },
        changeSupplier: function (e) {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function e() {
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  window.cancel(), t.initParams.sms_operator = t.typeSelect, t.templateInit();
                case 3:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        delTemp: function () {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function t() {
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  if (0 !== e.multipleSelection.length) {
                    t.next = 5;
                    break;
                  }
                  return e.$message.warning(e.$lang.no_choiceoptional_module), t.abrupt("return", !1);
                case 5:
                  e.$confirm(e.$lang.will_delete_data, e.$lang.hint, {
                    confirmButtonText: e.$lang.confirm,
                    cancelButtonText: e.$lang.cancel,
                    type: "warning"
                  }).then(Object(s["a"])(regeneratorRuntime.mark(function t() {
                    var a, n;
                    return regeneratorRuntime.wrap(function (t) {
                      while (1) switch (t.prev = t.next) {
                        case 0:
                          return e.delLoading = !0, t.next = 3, Object(i["n"])(e.delArr, e.initParams.sms_operator);
                        case 3:
                          a = t.sent, n = a.data, 200 === n.status && (e.$message({
                            type: "success",
                            message: e.$lang.delete_success
                          }), e.radioDefault()), e.delLoading = !1;
                        case 7:
                        case "end":
                          return t.stop();
                      }
                    }, t);
                  }))).catch(function () {});
                case 6:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        delRowTemp: function (e, t) {
          var a = this;
          return Object(s["a"])(regeneratorRuntime.mark(function n() {
            return regeneratorRuntime.wrap(function (n) {
              while (1) switch (n.prev = n.next) {
                case 0:
                  a.$confirm(a.$lang.will_delete_data, a.$lang.hint, {
                    confirmButtonText: a.$lang.confirm,
                    cancelButtonText: a.$lang.cancel,
                    type: "warning"
                  }).then(Object(s["a"])(regeneratorRuntime.mark(function n() {
                    var r, s;
                    return regeneratorRuntime.wrap(function (n) {
                      while (1) switch (n.prev = n.next) {
                        case 0:
                          return n.next = 2, Object(i["n"])(e, t);
                        case 2:
                          r = n.sent, s = r.data, 200 === s.status && (a.$message({
                            type: "success",
                            message: a.$lang.delete_success
                          }), a.radioDefault());
                        case 5:
                        case "end":
                          return n.stop();
                      }
                    }, n);
                  }))).catch(function () {});
                case 1:
                case "end":
                  return n.stop();
              }
            }, n);
          }))();
        },
        notifyAuditResult: function (message) {
          this.$notify({
            title: this.$lang.submit_audit_information,
            message: this.$createElement("span", {style: {whiteSpace: "pre-line"}}, [
              typeof message === "string" ? message.replace(/<br\s*\/?>/gi, "\n") : ""
            ])
          });
        },
        shTemp: function () {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function t() {
            var a, n, r, s;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  if (0 !== e.multipleSelection.length) {
                    t.next = 3;
                    break;
                  }
                  return e.$message.warning(e.$lang.no_choiceoptional_module), t.abrupt("return", !1);
                case 3:
                  if (a = e.multipleSelection.filter(function (e) {
                    return 2 !== e.status && 1 !== e.status;
                  }), n = [], a.forEach(function (e) {
                    n.push(e.id);
                  }), 0 !== n.length) {
                    t.next = 10;
                    break;
                  }
                  return e.$message.warning(e.$lang.no_submit_hint), e.templateInit(), t.abrupt("return", !1);
                case 10:
                  return e.shLoading = !0, t.next = 13, Object(i["b"])(n, e.initParams.sms_operator);
                case 13:
                  r = t.sent, s = r.data, 200 !== s.status && e.$message({
                    type: "error",
                    message: s.msg
                  }), e.notifyAuditResult(s.checkmsg), e.templateInit(), e.shLoading = !1;
                case 19:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        shRowTemp: function (e) {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function a() {
            var n, r;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return e.btnloading = !0, a.next = 3, Object(i["b"])(e.id, e.sms_operator);
                case 3:
                  n = a.sent, r = n.data, 200 !== r.status ? t.$message({
                    type: "error",
                    message: r.msg
                  }) : (t.notifyAuditResult(r.checkmsg), t.templateInit()), e.btnloading = !1;
                case 7:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        updateCheckStatus: function () {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function t() {
            var a, n;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return (e.tableData || []).forEach(function (e) {
                    e.loading = !0;
                  }), e.updateLoading = !0, t.next = 4, Object(i["r"])({
                    sms_operator: e.initParams.sms_operator
                  });
                case 4:
                  a = t.sent, n = a.data, 200 !== n.status ? e.$message.error(n.msg) : (e.$message.success(n.msg), e.templateInit("e")), e.updateLoading = !1;
                case 8:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        toAdd: function () {
          this.$router.push({
            name: "smsCreateTemplate"
          });
        },
        testTemplate: function (e, t) {
          var a = this;
          return Object(s["a"])(regeneratorRuntime.mark(function e() {
            var n;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(i["a"])({
                    sms_operator: t.sms_operator
                  });
                case 2:
                  if (n = e.sent, 200 === n.data.status) {
                    e.next = 6;
                    break;
                  }
                  return a.$message.error(n.data.msg), e.abrupt("return");
                case 6:
                  a.areaCodeOptions = n.data.sms, a.tempRow = t, a.phoneVis = !0;
                case 9:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        updateTemplate: function (e, t) {
          var a = this;
          return Object(s["a"])(regeneratorRuntime.mark(function e() {
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  a.$router.push({
                    path: "/sms-create-template",
                    query: {
                      id: t.id
                    }
                  });
                case 1:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        onOpen: function () {},
        onClose: function () {
          this.$refs.elForm.resetFields(), this.dialogVisible = !1;
        },
        close: function () {
          this.$emit("update:visible", !1), this.dialogVisible = !1;
        },
        handelConfirm: function () {
          var e = this;
          this.$refs.elForm.validate(function () {
            var t = Object(s["a"])(regeneratorRuntime.mark(function t(a) {
              var n, r;
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (a) {
                      t.next = 5;
                      break;
                    }
                    return e.$message.error(e.$lang.please_complete_relevant_information), t.abrupt("return");
                  case 5:
                    return e.btnLoading = !0, t.next = 8, Object(i["s"])(e.formData);
                  case 8:
                    n = t.sent, r = n.data, 200 !== r.status ? e.$message.error(r.msg) : (e.$message.success(r.msg), e.templateInit()), e.btnLoading = !1;
                  case 12:
                    e.close();
                  case 13:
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
        phoneOnOpen: function () {},
        phoneOnClose: function () {
          this.$refs.phoneForm.resetFields(), this.phoneVis = !1;
        },
        phoneClose: function () {
          this.$emit("update:visible", !1), this.phoneVis = !1;
        },
        phoneHandelConfirm: function () {
          var e = this;
          this.$refs.phoneForm.validate(function () {
            var t = Object(s["a"])(regeneratorRuntime.mark(function t(a) {
              var n, r;
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (a) {
                      t.next = 5;
                      break;
                    }
                    return e.$message.warning(e.$lang.enter_correct_phone), t.abrupt("return");
                  case 5:
                    return n = "".concat(e.phoneFormData.areaCode).concat(e.phoneFormData.phoneVal), e.testTemp.phone = n, e.testTemp.id = e.tempRow.id, e.btnLoading = !0, t.next = 11, Object(i["q"])(e.testTemp);
                  case 11:
                    r = t.sent, 200 !== r.data.status ? e.$message.error(r.data.msg) : e.$message.success(r.data.msg), e.btnLoading = !1;
                  case 14:
                    e.close();
                  case 15:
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
        typeChange: function (e) {
          var t = this,
            a = "国内";
          1 == e && (a = "国际"), this.smsOptions.map(function (e) {
            var n = e.sms_type.some(function (e) {
              if (e.name_zh == a) return !0;
            });
            n && t.smsOptionsForUpdate.push(e);
          });
        }
      },
      created: function () {
        var e = this;
        return Object(s["a"])(regeneratorRuntime.mark(function t() {
          var a, n;
          return regeneratorRuntime.wrap(function (t) {
            while (1) switch (t.prev = t.next) {
              case 0:
                if (a = location.href.split("searchObj")[1] ? e.$arrangeUrl(encodeURI(location.href.split("searchObj")[1])) : void 0, a) for (n in JSON.parse(a)) e.initParams[n] = JSON.parse(a)[n];
                e.templateInit(), e.radioDefault();
              case 4:
              case "end":
                return t.stop();
            }
          }, t);
        }))();
      },
      computed: {
        idEmpty: function () {
          return this.initParams.template_id;
        },
        titleEmpty: function () {
          return this.initParams.title;
        }
      },
      watch: {
        idEmpty: function (e, t) {},
        titleEmpty: function (e, t) {}
      }
    },
    o = l,
    c = (a("6fcc"), a("2877")),
    u = Object(c["a"])(o, n, r, !1, null, "2c92182e", null);
  t["default"] = u.exports;
}
</script>

<style scoped data-scope="data-v-2c92182e">
.template::v-deep .el-input-group__prepend {
  width: 135px;
}
@media screen and (max-width:768px) {
  .template::v-deep .el-dialog {
    width: 90%;
  }
  .mt-template {
    margin-top: 20px;
    margin-left: 0;
  }
}
.status {
  margin: 0 auto;
  width: 16px;
  height: 16px;
  background: url(../img/approval-status.7578f06a.svg) no-repeat;
  background-size: cover;
}
.success {
  background-position-y: 0;
}
.audit {
  background-position-y: -54px;
}
.unsubmitted {
  background-position-y: -36px;
}
.failed {
  background-position-y: -18px;
}
</style>
