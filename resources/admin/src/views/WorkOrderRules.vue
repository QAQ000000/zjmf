<template>
<div>
  <el-row class="mt-10">
    <el-col :md="24">
      <el-button size="small" type="success" @click="addHandleClick"><i class="el-icon-plus"></i>&#32;{{ $lang.add_rule }}&#32;</el-button>
    </el-col>
  </el-row>
  <el-table class="mt-10" style="width: 100%" :data="workOrderRulesTableData" :default-sort='{   prop: "order" }' border="">
    <div slot="empty">
      <span v-if="!workOrderRulesTableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
      <span v-if="!(workOrderRulesTableData.length || tableLoading)">{{ $lang.no_data }}</span>
    </div>
    <el-table-column prop="departments" :label="$lang.department" :formatter="formatterDepartments"></el-table-column>
    <el-table-column prop="products" :label="$lang.product" :formatter="formatterDepartments"></el-table-column>
    <el-table-column prop="mask_keywords" :label="$lang.shield_key" :formatter="formatterKeywords"></el-table-column>
    <el-table-column prop="is_open_auto_reply" width="120" :label="$lang.auto_reply" align="center">
      <template slot-scope="{ row: row }">
        <el-switch :active-value="1" :inactive-value="0" disabled="" v-model="row.is_open_auto_reply"></el-switch>
      </template>
    </el-table-column>
    <el-table-column :label="$lang.operation" width="130" align="center">
      <template slot-scope="e">
        <el-button class="span-primary" size="small" type="text" icon="el-icon-edit" @click="editHandleClick(e.row)">{{ $lang.edit }}</el-button>
        <el-button class="span-danger" size="small" type="text" icon="el-icon-delete" @click="deleteHandleClick(e.row.id)">{{ $lang.delete }}</el-button>
      </template>
    </el-table-column>
  </el-table>
  <el-dialog :title='"" === rulesId ? $lang.add_process_order_transfer_rule : $lang.modify_workorder_transfer_rule' :visible="dialogFormVisible" width="500px" @update:visible="dialogFormVisible = $event" @closed="dialogClosed">
    <el-form ref="elForm" :model="formData" :rules="rules" label-width="80px">
      <el-form-item :label="$lang.department" prop="departments">
        <el-select style="width: 85%" multiple="" filterable="" clearable="" :placeholder="$lang.please_choose" collapse-tags="" v-model="formData.departments">
          <el-option v-for="(t, e) in departmentList" :key="e" :label="t.name" :value="t.id"></el-option>
        </el-select>
      </el-form-item>
      <el-form-item :label="$lang.product" prop="products">
        <el-select style="width: 85%" multiple="" filterable="" clearable="" :placeholder="$lang.please_choose" collapse-tags="" v-model="formData.products">
          <el-option-group v-for="e in productList" :key="e.id" class="specWarpper" :label="e.name" @click.native='selectedGroup(productSecondArr, e.id, productList, "products", "product")'>
            <template v-for="(e, a) in e.product">
              <el-option v-if='"zjmf_api" === e.api_type' :key='e.id + "asd" + a' :label="e.name" :value="e.id"></el-option>
            </template>
          </el-option-group>
        </el-select>
      </el-form-item>
      <el-form-item :label="$lang.auto_reply" prop="is_open_auto_reply">
        <el-switch style="width: 100%" :active-value="1" :inactive-value="0" v-model="formData.is_open_auto_reply"></el-switch>
        <el-input v-if="1 === formData.is_open_auto_reply" style="width: 85%" type="textarea" :autosize="{   minRows: 4,   maxRows: 6 }" maxlength="100" show-word-limit="" v-model="formData.bz"></el-input>
      </el-form-item>
      <el-form-item :label="$lang.shield_key" prop="mask_keywords">
        <el-input style="width: 85%" type="textarea" :autosize="{   minRows: 4,   maxRows: 6 }" show-word-limit="" v-model="formData.mask_keywords"></el-input>
      </el-form-item>
    </el-form>
    <div class="dialog-footer" slot="footer">
      <el-button size="small" @click="dialogFormVisible = false">{{ $lang.cancel }}</el-button>
      <el-button size="small" type="primary" :loading="btnLoading" @click="submitForm">{{ $lang.confirm }}</el-button>
    </div>
  </el-dialog>
</div>
</template>

<script>
// Baseline module 47bf in js/WorkOrderRules~31ecd969.7b6cea4b.js:1:3628
export default function (t, e, r) {
  "use strict";

  r.r(e);
  var a = __adminRender0,
    n = __adminStaticRenderFns0,
    o = (r("99af"), r("4de4"), r("4160"), r("caad"), r("d81d"), r("13d5"), r("45fc"), r("a434"), r("b0c0"), r("d3b7"), r("ac1f"), r("6062"), r("2532"), r("3ca3"), r("1276"), r("159b"), r("ddb0"), r("96cf"), r("1da1")),
    i = r("2909"),
    c = r("a27e");
  function s() {
    return Object(c["a"])({
      url: "list_ticket_deliver",
      method: "post"
    });
  }
  function u(t) {
    return Object(c["a"])({
      url: "add_ticket_deliver",
      method: "post",
      data: t
    });
  }
  function l(t) {
    return Object(c["a"])({
      url: "save_ticket_deliver",
      method: "post",
      data: t
    });
  }
  function d(t) {
    return Object(c["a"])({
      url: "delete_ticket_deliver",
      method: "post",
      data: t
    });
  }
  var f = r("22fc"),
    m = r("6a8e"),
    p = {
      metaInfo: {
        title: window.zjmf_cw_lang.process_order_transfer
      },
      data: function () {
        return {
          productSecondArr: [],
          rulesId: "",
          tableLoading: !1,
          workOrderRulesTableData: [],
          departmentList: [],
          productList: [],
          dialogFormVisible: !1,
          formData: {
            id: null,
            departments: [],
            products: [],
            is_open_auto_reply: 0,
            bz: "",
            mask_keywords: ""
          },
          rules: {
            departments: [{
              required: !0,
              message: this.$lang.select_department,
              trigger: "blur"
            }],
            products: [{
              required: !0,
              message: this.$lang.select_product,
              trigger: "blur"
            }]
          },
          btnLoading: !1
        };
      },
      methods: {
        selectedGroup: function (t, e, r, a, n) {
          var o = this;
          if (t.includes(e)) (function () {
            for (var i = [], c = 0; c < r.length; c++) {
              var s = r[c];
              s.id === e && s[n].forEach(function (t) {
                i.push(t.id);
              });
            }
            var u = o.formData[a].concat(),
              l = u.filter(function (t) {
                return !i.includes(t);
              });
            o.formData[a] = l;
            for (var d = 0; d < t.length; d++) {
              var f = t[d];
              f === e && t.splice(d, 1);
            }
          })();else {
            t.push(e), t = Object(i["a"])(new Set(t));
            for (var c = r, s = 0; s < c.length; s++) {
              var u = c[s];
              if (e === u.id && u[n]) for (var l = 0; l < u[n].length; l++) {
                var d = u[n][l];
                "zjmf_api" === d.api_type && this.formData[a].push(d.id);
              }
            }
            this.formData[a] = Object(i["a"])(new Set(this.formData[a]));
          }
        },
        clickSelectGroup: function (t, e, r) {
          t.choose ? this.formData[e] = this.formData[e].filter(function (e) {
            return !t[r].some(function (t) {
              return e === t.id;
            });
          }) : this.formData[e] = Object(i["a"])(new Set(this.formData[e].concat(t[r].map(function (t) {
            return t.id && "zjmf_api" === t.api_type;
          })))), t.choose = !t.choose;
        },
        formatterKeywords: function (t) {
          var e = t.mask_keywords.split("\n"),
            r = (e || []).reduce(function (t, r, a) {
              return t + r + (e.length - 1 !== a ? "/" : "");
            }, "");
          return r;
        },
        formatterDepartments: function (t, e) {
          var r = (t[e.property] || []).reduce(function (r, a, n) {
            return r + a.name + (t[e.property].length - 1 !== n ? "/" : "");
          }, "");
          return r;
        },
        addHandleClick: function () {
          this.dialogFormVisible = !0, this.rulesId = "";
        },
        getData: function () {
          var t = this;
          return Object(o["a"])(regeneratorRuntime.mark(function e() {
            var r, a, n, o;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return t.tableLoading = !0, e.next = 3, s();
                case 3:
                  if (r = e.sent, a = r.data, 200 === a.status) {
                    e.next = 9;
                    break;
                  }
                  return t.$message.error(a.msg), t.tableLoading = !1, e.abrupt("return");
                case 9:
                  for (t.tableLoading = !1, n = 0; n < a.data.length; n++) o = a.data[n], o.isEdit = !1;
                  t.workOrderRulesTableData = a.data;
                case 12:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        getFormInfoById: function () {
          var t = this;
          return Object(o["a"])(regeneratorRuntime.mark(function e() {
            var r, a;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(f["i"])();
                case 2:
                  return r = e.sent, 200 === r.data.status && (t.departmentList = r.data.data.department), e.next = 6, Object(m["f"])();
                case 6:
                  a = e.sent, 200 === a.data.status && (t.productList = a.data.client_groups.map(function (t) {
                    return t.choose = !1, t;
                  }));
                case 8:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        editHandleClick: function (t) {
          this.rulesId = t.id, this.dialogFormVisible = !0, this.formData.id = t.id, this.formData.departments = t.departments.map(function (t) {
            return t.id;
          }), this.formData.products = t.products.map(function (t) {
            return t.id;
          }), this.formData.is_open_auto_reply = t.is_open_auto_reply, this.formData.bz = t.bz, this.formData.mask_keywords = t.mask_keywords;
        },
        submitForm: function () {
          var t = this;
          this.$refs.elForm.validate(function () {
            var e = Object(o["a"])(regeneratorRuntime.mark(function e(r) {
              var a, n, o, i;
              return regeneratorRuntime.wrap(function (e) {
                while (1) switch (e.prev = e.next) {
                  case 0:
                    if (r) {
                      e.next = 3;
                      break;
                    }
                    e.next = 20;
                    break;
                  case 3:
                    if ("" !== t.rulesId) {
                      e.next = 13;
                      break;
                    }
                    return t.btnLoading = !0, e.next = 7, u(t.formData);
                  case 7:
                    a = e.sent, n = a.data, 200 === n.status ? (t.$message({
                      message: n.msg,
                      type: "success"
                    }), t.getData(), t.dialogFormVisible = !1) : t.$message({
                      message: n.msg,
                      type: "error"
                    }), t.btnLoading = !1, e.next = 20;
                    break;
                  case 13:
                    return t.btnLoading = !0, e.next = 16, l(t.formData);
                  case 16:
                    o = e.sent, i = o.data, 200 === i.status ? (t.$message({
                      message: i.msg,
                      type: "success"
                    }), t.getData(), t.dialogFormVisible = !1) : t.$message({
                      message: i.msg,
                      type: "error"
                    }), t.btnLoading = !1;
                  case 20:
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
        deleteHandleClick: function (t) {
          var e = this;
          this.$confirm(this.$lang.action_remove_rule, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(Object(o["a"])(regeneratorRuntime.mark(function r() {
            var a, n;
            return regeneratorRuntime.wrap(function (r) {
              while (1) switch (r.prev = r.next) {
                case 0:
                  return r.next = 2, d({
                    id: t
                  });
                case 2:
                  a = r.sent, n = a.data, 200 !== n.status ? e.$message.error(n.msg) : (e.$message.success(n.msg), e.getData());
                case 5:
                case "end":
                  return r.stop();
              }
            }, r);
          }))).catch(function () {});
        },
        dialogClosed: function () {
          this.$refs.elForm.resetFields();
        }
      },
      created: function () {
        this.getData(), this.getFormInfoById();
      }
    },
    b = p,
    g = (r("2f6a"), r("2877")),
    _ = Object(g["a"])(b, a, n, !1, null, "06ccbe80", null);
  e["default"] = _.exports;
}
</script>

<style scoped data-scope="data-v-06ccbe80">
.specWarpper::v-deep .el-select-group__title {
  cursor: pointer;
  -webkit-user-select: none;
  -moz-user-select: none;
  -ms-user-select: none;
  user-select: none;
}
.specWarpper::v-deep .el-select-group__title:hover {
  background-color: #f5f7fa;
}
.yes-icon {
  color: #fff;
  font-size: 1rem;
  background-color: #55b335;
  border-radius: 50%;
}
.no-icon {
  color: #fff;
  font-size: 1rem;
  background-color: #9c9c9c;
  border-radius: 50%;
}
</style>
