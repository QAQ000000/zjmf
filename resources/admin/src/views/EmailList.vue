<template>
<div class="emaillist">
  <h5 class="mt-0">{{ $lang.email_tips_text }}</h5>
  <div class="emaillist_header">
    <el-button size="small" type="success" icon="el-icon-circle-plus-outline" @click="getEmailData">{{ $lang.add_email_template }}</el-button>
    <el-button size="small" icon="el-icon-setting" @click="languageManage">{{ $lang.language_management }}</el-button>
    <el-select class="mr-10 ml-10" size="small" v-model="email_operator">
      <el-option v-for="(e, t) in mail" :key="t" :label="e.value" :value="e.label"></el-option>
    </el-select>
    <el-button size="small" :loading="btnLoading" @click="handleSwitchOperator">切换</el-button>
    <el-button size="small" type="primary" @click="testEmailHandler">邮件测试</el-button>
  </div>
  <div class="emaillist_table">
    <el-row :gutter="20">
      <el-col v-for="(t, n, l) in email_list" :key="l" :span="12" :xs="24" :sm="24" :md="12">
        <h5>{{ n }}</h5>
        <el-table style="width: 100%" :data="t" height="450" border="">
          <div slot="empty">
            <span v-if="!t.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
            <span v-if="!(t.length || tableLoading)">{{ $lang.no_data }}</span>
          </div>
          <el-table-column prop="id" label="ID" width="70" align="center"></el-table-column>
          <el-table-column :label="$lang.state" width="80" align="center">
            <template slot-scope="{ row: row }">
              <el-switch :active-value="0" :inactive-value="1" @change="disableEmail(row)" v-model="row.disabled"></el-switch>
            </template>
          </el-table-column>
          <el-table-column :label="$lang.template_name" min-width="300">
            <template slot-scope="t">
              <el-link @click='goToEdit(t.row.id, "view")'>{{ t.row.name }}</el-link>
              <el-tag v-if="0 === t.row.custom" size="small" type="success">{{ 0 === t.row.custom ? $lang.system_default : $lang.custom }}</el-tag>
              <el-tag v-else size="small" type="danger">{{ 0 === t.row.custom ? $lang.system_default : $lang.custom }}&#32;</el-tag>
            </template>
          </el-table-column>
          <el-table-column :label="$lang.operation" width="135" align="center">
            <template slot-scope="{ row: n }">
              <el-button class="span-primary" size="small" type="text" icon="el-icon-edit" @click="goToEdit(n.id)">{{ $lang.edit }}</el-button>
              <el-button class="span-danger" size="small" type="text" icon="el-icon-delete" :disabled="0 === n.custom" @click="deleteEmail(n.id)">{{ $lang.delete }}</el-button>
            </template>
          </el-table-column>
        </el-table>
      </el-col>
    </el-row>
  </div>
  <el-dialog :title="$lang.add_new_email_template" :visible="addEmailDialogVisible" :width="dialogWidth" @update:visible="addEmailDialogVisible = $event" @closed="closed">
    <el-form ref="addFormRef" :model="addEmailForm" label-position="top" :rules="addFormRules">
      <el-form-item label="Email Type">
        <el-select :style='{   width: "100%",   marginTop: "10px" }' size="small" :placeholder="$lang.select_message_type" v-model="addEmailForm.type">
          <el-option v-for="(e, t) in typeOptions" :key="t" :label="e" :value="t"></el-option>
        </el-select>
      </el-form-item>
      <el-form-item :label="$lang.email_identification_name" prop="name">
        <el-input :style='{   width: "100%",   marginTop: "10px" }' size="small" v-model="addEmailForm.name"></el-input>
      </el-form-item>
    </el-form>
    <span slot="footer">
      <el-button size="small" @click="cancel">{{ $lang.cancel }}</el-button>
      <el-button size="small" type="primary" :loading="btnLoading" @click="createEmail">{{ $lang.confirm }}</el-button>
    </span>
  </el-dialog>
  <el-dialog :title="$lang.language_management" :visible="languageDialogVisible" :width="dialogWidth" @update:visible="languageDialogVisible = $event" @closed="closeLang">
    <div>
      <h6>{{ $lang.selected_language }}</h6>
      <el-row v-for="t in langList" :key="t">
        <el-col :span="24">
          <span>{{ t }}</span>
          <el-button class="disabled_btn" size="small" type="danger" @click="disabled(t)">{{ $lang.forbidden }}</el-button>
        </el-col>
      </el-row>
    </div>
    <el-divider></el-divider>
    <el-form ref="langFormRef" :rules="langFormRules" :model="langForm" label-position="top">
      <el-form-item :label="$lang.select_language" prop="language">
        <el-select :style='{   width: "100%" }' size="small" :placeholder="$lang.select_language" v-model="langForm.language">
          <el-option v-for="e in languageOptions" :key="e" :label="e" :value="e"></el-option>
        </el-select>
      </el-form-item>
    </el-form>
    <span slot="footer">
      <el-button size="small" @click="cancelLang">{{ $lang.cancel }}</el-button>
      <el-button size="small" type="primary" :loading="btnLoading" @click="addLanguage">{{ $lang.confirm }}</el-button>
    </span>
  </el-dialog>
  <el-dialog title="邮件测试" :visible="testEmailDialog" :width="dialogWidth" @update:visible="testEmailDialog = $event" @closed="testEmailClosed">
    <el-form ref="testEmailForm" :model="testEmail" :rules="testEmailRules" label-width="60px" label-position="left">
      <el-form-item label="邮箱：" prop="email">
        <el-input size="small" placeholder="请输入邮箱" v-model="testEmail.email"></el-input>
      </el-form-item>
    </el-form>
    <span slot="footer">
      <el-button size="small" @click="testEmailClosed">{{ $lang.cancel }}</el-button>
      <el-button size="small" type="primary" :loading="emailLoading" @click="submitTestEmail">{{ $lang.confirm }}</el-button>
    </span>
  </el-dialog>
</div>
</template>

<script>
// Baseline module bd23 in js/EmailList~31ecd969.979ba646.js:1:2517
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var n = __adminRender0,
    l = __adminStaticRenderFns0,
    i = (a("99af"), a("96cf"), a("1da1")),
    r = a("2f11"),
    s = {
      metaInfo: {
        title: window.zjmf_cw_lang.mail_template
      },
      data: function () {
        return {
          emailLoading: !1,
          testEmail: {
            email: void 0
          },
          testEmailDialog: !1,
          email_operator: "",
          mail: [],
          tableLoading: !1,
          dialogWidth: window.document.body.clientWidth > 768 ? "30%" : "90%",
          email_list: {},
          addEmailDialogVisible: !1,
          languageDialogVisible: !1,
          typeOptions: [],
          languageOptions: [],
          langList: [],
          addFormRules: {
            name: [{
              required: !0,
              message: this.$lang.please_enter_email_identification_name,
              trigger: "blur"
            }]
          },
          langFormRules: {
            language: [{
              required: !0,
              message: this.$lang.select_language,
              trigger: "change"
            }]
          },
          addEmailForm: {
            type: "general",
            name: ""
          },
          testEmailRules: {
            email: [{
              required: !0,
              message: "请输入邮箱",
              trigger: "blur"
            }]
          },
          langForm: {
            language: null
          },
          id: "",
          btnLoading: !1
        };
      },
      methods: {
        submitTestEmail: function () {
          var e = this;
          this.$refs["testEmailForm"].validate(function (t) {
            t && (e.emailLoading = !0, Object(r["k"])(e.testEmail).then(function (t) {
              200 === t.data.status ? e.$message.success(t.data.msg) : e.$message.error(t.data.msg), e.emailLoading = !1;
            }));
          });
        },
        testEmailClosed: function () {
          this.testEmail.email = void 0, this.$refs["testEmailForm"].resetFields(), this.testEmailDialog = !1;
        },
        testEmailHandler: function () {
          this.testEmailDialog = !0;
        },
        getData: function () {
          var e = this;
          return Object(i["a"])(regeneratorRuntime.mark(function t() {
            var a, n;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.tableLoading = !0, t.next = 3, Object(r["i"])();
                case 3:
                  if (a = t.sent, n = a.data, 200 === n.status) {
                    t.next = 7;
                    break;
                  }
                  return t.abrupt("return", !1);
                case 7:
                  e.email_list = n.email_list, e.mail = n.mail, e.email_operator = n.email_operator, e.tableLoading = !1;
                case 11:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        getEmailData: function () {
          var e = this;
          return Object(i["a"])(regeneratorRuntime.mark(function t() {
            var a, n;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(r["a"])();
                case 2:
                  if (a = t.sent, n = a.data, 200 === n.status) {
                    t.next = 6;
                    break;
                  }
                  return t.abrupt("return", !1);
                case 6:
                  e.addEmailDialogVisible = !0, e.typeOptions = n.type;
                case 8:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        createEmail: function () {
          var e = this;
          this.$refs.addFormRef.validate(function () {
            var t = Object(i["a"])(regeneratorRuntime.mark(function t(a) {
              var n, l;
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (!a) {
                      t.next = 17;
                      break;
                    }
                    return e.btnLoading = !0, t.next = 4, Object(r["c"])(e.addEmailForm);
                  case 4:
                    if (n = t.sent, l = n.data, 400 !== l.status) {
                      t.next = 10;
                      break;
                    }
                    return e.$message({
                      message: l.msg,
                      type: "error"
                    }), e.btnLoading = !1, t.abrupt("return", !1);
                  case 10:
                    e.id = l.id, e.$message({
                      message: l.msg,
                      type: "success"
                    }), e.addEmailDialogVisible = !1, e.$router.push("/email-edit?id=".concat(e.id)), e.btnLoading = !1, t.next = 18;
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
        cancel: function () {
          this.$refs.addFormRef.resetFields(), this.addEmailDialogVisible = !1;
        },
        closed: function () {
          this.$refs.addFormRef.resetFields();
        },
        deleteEmail: function (e) {
          var t = this;
          this.$confirm(this.$lang.del_email_template_go_on, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(Object(i["a"])(regeneratorRuntime.mark(function a() {
            var n, l;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return a.next = 2, Object(r["d"])(e);
                case 2:
                  if (n = a.sent, l = n.data, 200 === l.status) {
                    a.next = 6;
                    break;
                  }
                  return a.abrupt("return", !1);
                case 6:
                  t.$message({
                    type: "success",
                    message: t.$lang.successfully_delete
                  }), t.getData();
                case 8:
                case "end":
                  return a.stop();
              }
            }, a);
          }))).catch(function () {});
        },
        disableEmail: function (e) {
          var t = this;
          this.$confirm("".concat(this.$lang.confirm).concat(e.disabled ? this.$lang.forbidden : this.$lang.start_using).concat(this.$lang.this_template_text), this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(function () {
            var a = Object(i["a"])(regeneratorRuntime.mark(function a(n) {
              var l, i;
              return regeneratorRuntime.wrap(function (a) {
                while (1) switch (a.prev = a.next) {
                  case 0:
                    return a.next = 2, Object(r["f"])({
                      id: e.id,
                      disabled: e.disabled ? 1 : 0
                    });
                  case 2:
                    l = a.sent, i = l.data, 200 !== i.status ? t.$message.error(i.msg) : (t.$message.success(i.msg), t.getData());
                  case 5:
                  case "end":
                    return a.stop();
                }
              }, a);
            }));
            return function (e) {
              return a.apply(this, arguments);
            };
          }()).catch(function () {
            e.disabled = e.disabled ? 0 : 1;
          });
        },
        languageManage: function () {
          var e = this;
          return Object(i["a"])(regeneratorRuntime.mark(function t() {
            var a, n;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(r["j"])();
                case 2:
                  if (a = t.sent, n = a.data, 200 === n.status) {
                    t.next = 6;
                    break;
                  }
                  return t.abrupt("return", !1);
                case 6:
                  e.languageOptions = n.langs, e.langList = n.lang_used, e.languageDialogVisible = !0, e.langForm.language = e.languageOptions ? e.languageOptions[0] : void 0;
                case 10:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        disabled: function (e) {
          var t = this;
          return Object(i["a"])(regeneratorRuntime.mark(function a() {
            var n, l;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return a.next = 2, Object(r["e"])({
                    language: e
                  });
                case 2:
                  if (n = a.sent, l = n.data, 200 === l.status) {
                    a.next = 6;
                    break;
                  }
                  return a.abrupt("return", !1);
                case 6:
                  t.$message({
                    type: "success",
                    message: t.$lang.disable_successfully
                  }), t.languageDialogVisible = !1;
                case 8:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        addLanguage: function () {
          var e = this;
          this.$refs.langFormRef.validate(function () {
            var t = Object(i["a"])(regeneratorRuntime.mark(function t(a) {
              var n, l;
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (!a) {
                      t.next = 10;
                      break;
                    }
                    return e.btnLoading = !0, t.next = 4, Object(r["b"])(e.langForm);
                  case 4:
                    n = t.sent, l = n.data, 200 !== l.status ? e.$message.error(l.msg) : (e.$message({
                      type: "success",
                      message: e.$lang.add_language_success
                    }), e.languageDialogVisible = !1), e.btnLoading = !1, t.next = 11;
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
        cancelLang: function () {
          this.$refs.langFormRef.resetFields(), this.languageDialogVisible = !1;
        },
        closeLang: function () {
          this.$refs.langFormRef.resetFields();
        },
        goToEdit: function (e, t) {
          this.$router.push({
            path: "/email-edit",
            query: {
              id: e,
              type: t
            }
          });
        },
        handleSwitchOperator: function () {
          var e = this;
          return Object(i["a"])(regeneratorRuntime.mark(function t() {
            var a, n;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.btnLoading = !0, t.next = 3, Object(r["l"])({
                    email_operator: e.email_operator
                  });
                case 3:
                  if (a = t.sent, n = a.data, 200 === n.status) {
                    t.next = 7;
                    break;
                  }
                  return t.abrupt("return", e.$message.error(n.msg));
                case 7:
                  e.$message.success(n.msg), e.getData(), e.btnLoading = !1;
                case 10:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        }
      },
      created: function () {
        this.getData();
      }
    },
    o = s,
    c = (a("f17e"), a("2877")),
    u = Object(c["a"])(o, n, l, !1, null, "fa7fa6b4", null);
  t["default"] = u.exports;
}
</script>

<style scoped data-scope="data-v-fa7fa6b4">
.emaillist_table .el-tag {
  margin-left: 10px;
}
.emaillist_table i {
  margin-left: 5px;
}
.el-row {
  margin: 5px 0;
}
.disabled_btn {
  margin-left: 10px;
}
</style>
