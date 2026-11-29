<template>
<div class="dcim_product">
  <h2>{{ $lang.rubiks_cube_cloud_product_settings }}</h2>
  <el-divider></el-divider>
  <el-button size="small" type="success" icon="el-icon-circle-plus-outline" @click="goToAddGroup">{{ $lang.the_new_grouping }}</el-button>
  <el-button size="small" type="success" icon="el-icon-plus" @click="showAddProduct">{{ $lang.the_new_goods }}</el-button>
  <el-button size="small" icon="el-icon-copy-document" @click="showCopyProduct">{{ $lang.copy_goods }}</el-button>
  <div class="dicm_table mt-10">
    <el-table class="productserver_sTable" :data="tableData" :row-class-name="tableRowClassName" border="" row-key="uid">
      <div slot="empty">
        <span v-if="!tableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
        <span v-if="!(tableData.length || tableLoading)">{{ $lang.no_data }}</span>
      </div>
      <el-table-column prop="name" :label="$lang.commodity_name">
        <template slot-scope="{ row: r }">
          <el-row>
            <el-col :span="2">
              <i class="el-icon-rank cursor-grabbing"></i>
            </el-col>
            <el-col :span="22">
              <span v-if="r.products">&#32;{{ 1 === r.hidden ? r.name + $lang.already_hidden : r.name }}&#32;</span>
              <span v-if="!r.products" style="padding-left: 15px">{{ 1 === r.hidden ? r.name + $lang.already_hidden : r.name }}</span>
            </el-col>
          </el-row>
        </template>
      </el-table-column>
      <el-table-column prop="type_zh" :label="$lang.type"></el-table-column>
      <el-table-column prop="pay_type" :label="$lang.pricing" width="100"></el-table-column>
      <el-table-column prop="qty" :label="$lang.inventory" width="100"></el-table-column>
      <el-table-column prop="count" :label="$lang.available_total_quantity" width="120">
        <template slot-scope="{ row: r }">
          <span>{{ r.count_active }}&#32;<span v-if="r.count_active || 0 === r.count_active">/</span>&#32;{{ r.count }}&#32;</span>
        </template>
      </el-table-column>
      <el-table-column prop="auto_setup" :label="$lang.automatic_opening" width="200">
        <template slot-scope="{ row: r }">
          <div v-if='"" === r.auto_setup'>{{ $lang.nonautomatic }}</div>
          <div v-else-if='"payment" === r.auto_setup'>{{ $lang.automatic_after_payment }}</div>
          <div v-else-if='"order" === r.auto_setup'>{{ $lang.open_order_without_payment }}</div>
        </template>
      </el-table-column>
      <el-table-column :label="$lang.operation" width="150">
        <template slot-scope="{ row: r }">
          <el-button v-if="r.products" size="small" type="primary" icon="el-icon-edit" @click="editGroup(r.id)"></el-button>
          <el-button v-if="r.products &amp;&amp; !r.products.length" size="small" type="danger" icon="el-icon-delete" @click="deleteGroup(r.id)"></el-button>
          <el-button v-if="!r.products" size="small" type="primary" icon="el-icon-edit" @click="goToEditProduct(r.id)"></el-button>
          <el-button v-if="!r.products" size="small" type="danger" icon="el-icon-delete" @click="deleteProduct(r.id)"></el-button>
        </template>
      </el-table-column>
    </el-table>
  </div>
  <el-dialog :title="$lang.add_commodity" :visible="addProductDialog" @update:visible="addProductDialog = $event" @closed="closeAdd">
    <el-form ref="addProductRef" :model="formData" :rules="addProductRules" label-width="100px">
      <el-row :gutter="15">
        <el-col :span="23">
          <el-form-item :label="$lang.commodity_name" prop="productname">
            <el-input size="small" :placeholder="$lang.please_enter_commodity_name" clearable="" v-model="formData.productname"></el-input>
          </el-form-item>
        </el-col>
        <el-col :span="23">
          <el-form-item :label="$lang.commodity_type" prop="type">
            <el-select :style='{   width: "100%" }' size="small" :placeholder="$lang.please_select_commodity_type" v-model="formData.type">
              <el-option v-for="(t, e) in typeOptions" :key="e" :label="t.label" :value="t.value"></el-option>
            </el-select>
          </el-form-item>
        </el-col>
        <el-col :span="23">
          <el-form-item :label="$lang.commodity_grouping" prop="gid">
            <el-select :style='{   width: "100%" }' size="small" :placeholder="$lang.please_select_commodity_group" v-model="formData.gid">
              <el-option v-for="(t, e) in gidOptions" :key="e" :label="t.name" :value="t.id"></el-option>
            </el-select>
          </el-form-item>
        </el-col>
      </el-row>
    </el-form>
    <div class="dialog-footer" slot="footer">
      <el-button size="small" type="primary" :loading="btnLoading" @click="submitForm">{{ $lang.confirm }}</el-button>
      <el-button size="small" @click="cancelAdd">{{ $lang.cancel }}</el-button>
    </div>
  </el-dialog>
  <el-dialog :visible="copyProductDialog" :title="$lang.copy_goods" @update:visible="copyProductDialog = $event" @closed="closeCopy">
    <el-row :gutter="15">
      <el-form ref="copyProductFormRef" :model="copyProductFormData" :rules="copyProductFormRules" label-width="150px">
        <el-col :span="23">
          <el-row :gutter="15">
            <el-col :span="24">
              <el-form-item :label="$lang.available_goods" prop="existingproduct">
                <el-select :style='{   width: "100%" }' size="small" filterable="" :placeholder="$lang.please_select_available_goods" v-model="copyProductFormData.existingproduct">
                  <el-option-group v-for="e in existingproductOptions" :key="e.id" :label="e.name">
                    <el-option v-for="(t, e) in e.product" :key='t.id + "asd" + e' :label="t.name" :value="t.id"></el-option>
                  </el-option-group>
                </el-select>
              </el-form-item>
            </el-col>
            <el-col :span="24">
              <el-form-item :label="$lang.new_product_name" prop="newproductname">
                <el-input size="small" :placeholder="$lang.please_enter_new_product_name" clearable="" v-model="copyProductFormData.newproductname"></el-input>
              </el-form-item>
            </el-col>
          </el-row>
        </el-col>
      </el-form>
    </el-row>
    <div slot="footer">
      <el-button size="small" type="primary" :loading="btnLoading" @click="copyProduct">{{ $lang.confirm }}</el-button>
      <el-button size="small" @click="cancelCopy">{{ $lang.cancel }}</el-button>
    </div>
  </el-dialog>
</div>
</template>

<script>
// Baseline module 916f in js/DCloudProduct~31ecd969.529282b1.js:1:6502
export default function (t, e, n) {
  "use strict";

  n.r(e);
  var r = __adminRender0,
    a = __adminStaticRenderFns0,
    o = (n("4160"), n("159b"), n("96cf"), n("1da1")),
    c = n("6a8e"),
    i = n("f421"),
    u = n("aa47"),
    s = n("2118"),
    l = {
      inject: ["reload"],
      metaInfo: {
        title: window.zjmf_cw_lang.rubiks_cube_cloud_product_settings
      },
      data: function () {
        return {
          tableLoading: !1,
          currentPage: 1,
          limit: 20,
          total: 0,
          tableData: [],
          addProductDialog: !1,
          formData: {
            productname: void 0,
            type: "dcimcloud",
            gid: void 0
          },
          addProductRules: {
            productname: [{
              required: !0,
              message: this.$lang.please_enter_commodity_name,
              trigger: "blur"
            }],
            type: [{
              required: !0,
              message: this.$lang.please_select_commodity_type,
              trigger: "change"
            }],
            gid: [{
              required: !0,
              message: this.$lang.please_select_commodity_group,
              trigger: "change"
            }]
          },
          typeOptions: [],
          gidOptions: [],
          productId: void 0,
          copyProductDialog: !1,
          copyProductFormData: {
            existingproduct: void 0,
            newproductname: void 0
          },
          copyProductFormRules: {
            existingproduct: [{
              required: !0,
              message: this.$lang.please_select_available_goods,
              trigger: "change"
            }],
            newproductname: [{
              required: !0,
              message: this.$lang.please_enter_new_product_name,
              trigger: "blur"
            }]
          },
          existingproductOptions: [],
          pid: void 0,
          btnLoading: !1
        };
      },
      methods: {
        getData: function () {
          var t = this;
          return Object(o["a"])(regeneratorRuntime.mark(function e() {
            var n, r, a;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return t.tableLoading = !0, e.next = 3, Object(i["x"])({
                    type: "dcimcloud"
                  });
                case 3:
                  if (n = e.sent, r = n.data, 200 === r.status) {
                    e.next = 7;
                    break;
                  }
                  return e.abrupt("return", !1);
                case 7:
                  t.tableLoading = !1, t.tableData = r.data, a = [], r.data.length && r.data.forEach(function (t) {
                    t.uid = Object(s["a"])(), a.push(t), (t.products || []).forEach(function (t) {
                      t.uid = Object(s["a"])(), a.push(t);
                    });
                  }), t.tableData = a, t.total = r.total;
                case 13:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        tableRowClassName: function (t) {
          var e = t.row;
          t.rowIndex;
          return e.products ? "group-row" : "product-row";
        },
        handleSizeChange: function (t) {
          this.limit = t, this.getData();
        },
        arraySpanMethod: function (t) {
          var e = t.row,
            n = (t.column, t.rowIndex, t.columnIndex);
          if (e.products) {
            if (0 === n) return [1, 2];
            if (1 === n) return [0, 0];
          }
        },
        goToEditProduct: function (t) {
          this.$router.push({
            path: "/edit-product",
            query: {
              id: t,
              prePage: "dcimcloud"
            }
          });
        },
        deleteProduct: function (t) {
          var e = this;
          this.$confirm(this.$lang.delete_the_goods_confirm, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(Object(o["a"])(regeneratorRuntime.mark(function n() {
            var r, a;
            return regeneratorRuntime.wrap(function (n) {
              while (1) switch (n.prev = n.next) {
                case 0:
                  return n.next = 2, Object(i["m"])(t);
                case 2:
                  r = n.sent, a = r.data, 200 !== a.status ? e.$message.error(a.msg) : (e.$message.success(a.msg), e.getData());
                case 5:
                case "end":
                  return n.stop();
              }
            }, n);
          }))).catch(function () {});
        },
        editGroup: function (t) {
          this.$router.push({
            path: "/add-product-group",
            query: {
              id: t,
              prePage: "dcimcloud"
            }
          });
        },
        deleteGroup: function (t) {
          var e = this;
          this.tableData.forEach(function (n) {
            if (n.products && n.id === t) {
              if (n.products.length) return e.$message({
                type: "error",
                message: e.$lang.not_delete_group
              }), !1;
              e.$confirm(e.$lang.delete_item_group_confirm, e.$lang.hint, {
                confirmButtonText: e.$lang.confirm,
                cancelButtonText: e.$lang.cancel,
                type: "warning"
              }).then(Object(o["a"])(regeneratorRuntime.mark(function n() {
                var r, a;
                return regeneratorRuntime.wrap(function (n) {
                  while (1) switch (n.prev = n.next) {
                    case 0:
                      return n.next = 2, Object(i["l"])(t);
                    case 2:
                      if (r = n.sent, a = r.data, 200 === a.status) {
                        n.next = 9;
                        break;
                      }
                      return e.$message.error(a.msg), n.abrupt("return", !1);
                    case 9:
                      e.$message.success(a.msg), e.getData();
                    case 11:
                    case "end":
                      return n.stop();
                  }
                }, n);
              }))).catch(function () {});
            }
          });
        },
        goToAddGroup: function () {
          this.$router.push({
            path: "/add-product-group",
            query: {
              prePage: "dcimcloud"
            }
          });
        },
        showAddProduct: function () {
          var t = this;
          return Object(o["a"])(regeneratorRuntime.mark(function e() {
            var n, r, a, o;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return e.next = 2, Object(i["s"])({
                    type: 3
                  });
                case 2:
                  if (n = e.sent, r = n.data, 200 === r.status) {
                    e.next = 6;
                    break;
                  }
                  return e.abrupt("return", !1);
                case 6:
                  for (a in t.gidOptions = r.data.groupdata, t.typeOptions = [], r.data.type) o = {
                    value: a,
                    label: r.data.type[a]
                  }, "dcimcloud" === a && t.typeOptions.push(o);
                  t.addProductDialog = !0;
                case 10:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        submitForm: function () {
          var t = this;
          this.$refs.addProductRef.validate(function () {
            var e = Object(o["a"])(regeneratorRuntime.mark(function e(n) {
              var r, a;
              return regeneratorRuntime.wrap(function (e) {
                while (1) switch (e.prev = e.next) {
                  case 0:
                    if (!n) {
                      e.next = 10;
                      break;
                    }
                    return t.btnLoading = !0, e.next = 4, Object(i["c"])(t.formData);
                  case 4:
                    r = e.sent, a = r.data, 200 !== a.status ? t.$message.error(a.msg) : (t.productId = a.id, t.$message({
                      type: "success",
                      message: t.$lang.successfully_added + "!"
                    }), t.addProductDialog = !1, t.$refs.addProductRef.resetFields(), t.$router.push({
                      path: "/edit-product",
                      query: {
                        id: t.productId
                      }
                    })), t.btnLoading = !1, e.next = 11;
                    break;
                  case 10:
                    return e.abrupt("return", !1);
                  case 11:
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
          this.addProductDialog = !1, this.$refs.addProductRef.resetFields();
        },
        showCopyProduct: function () {
          var t = this;
          return Object(o["a"])(regeneratorRuntime.mark(function e() {
            var n, r;
            return regeneratorRuntime.wrap(function (e) {
              while (1) switch (e.prev = e.next) {
                case 0:
                  return t.copyProductDialog = !0, e.next = 3, Object(c["f"])();
                case 3:
                  if (n = e.sent, r = n.data, 200 === r.status) {
                    e.next = 8;
                    break;
                  }
                  return t.$message.error(r.msg), e.abrupt("return");
                case 8:
                  t.existingproductOptions = r.client_groups;
                case 9:
                case "end":
                  return e.stop();
              }
            }, e);
          }))();
        },
        cancelCopy: function () {
          this.copyProductDialog = !1, this.$refs.copyProductFormRef.resetFields();
        },
        copyProduct: function () {
          var t = this;
          this.$refs.copyProductFormRef.validate(function () {
            var e = Object(o["a"])(regeneratorRuntime.mark(function e(n) {
              var r, a;
              return regeneratorRuntime.wrap(function (e) {
                while (1) switch (e.prev = e.next) {
                  case 0:
                    if (!n) {
                      e.next = 10;
                      break;
                    }
                    return t.btnLoading = !0, e.next = 4, Object(i["h"])(t.copyProductFormData);
                  case 4:
                    r = e.sent, a = r.data, 200 !== a.status ? t.$message.error(a.msg) : (t.pid = a.pid, t.$message({
                      type: "success",
                      message: a.msg
                    }), t.copyProductDialog = !1, t.$refs.copyProductFormRef.resetFields(), t.$router.push({
                      path: "/edit-product",
                      query: {
                        id: t.pid
                      }
                    })), t.btnLoading = !1, e.next = 11;
                    break;
                  case 10:
                    return e.abrupt("return", !1);
                  case 11:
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
        closeCopy: function () {
          this.$refs.copyProductFormRef.resetFields();
        },
        closeAdd: function () {
          this.$refs.addProductRef.resetFields();
        },
        rowDrag: function () {
          var t = this,
            e = document.querySelector(".el-table__body-wrapper tbody");
          setTimeout(function () {
            u["a"].create(e, {
              animation: 500,
              handle: ".el-icon-rank",
              onEnd: function () {
                var e = Object(o["a"])(regeneratorRuntime.mark(function e(n) {
                  var r, a, o, c, u, s, l, d;
                  return regeneratorRuntime.wrap(function (e) {
                    while (1) switch (e.prev = e.next) {
                      case 0:
                        if (r = t.tableData[n.oldIndex], a = t.tableData[n.newIndex], n.newIndex !== n.oldIndex) {
                          e.next = 4;
                          break;
                        }
                        return e.abrupt("return", !1);
                      case 4:
                        if (n.newIndex > n.oldIndex && (a = t.tableData[n.newIndex]), !(n.newIndex < n.oldIndex)) {
                          e.next = 18;
                          break;
                        }
                        if (0 !== n.newIndex) {
                          e.next = 17;
                          break;
                        }
                        if (!r.gid || r.products) {
                          e.next = 14;
                          break;
                        }
                        return a = {
                          id: 0,
                          gid: r.gid
                        }, t.$message.warning(t.$lang.drag_to_the_correct_product_group), t.getData(), e.abrupt("return", !1);
                      case 14:
                        a = {
                          id: 0,
                          gid: 0
                        };
                      case 15:
                        e.next = 18;
                        break;
                      case 17:
                        a = t.tableData[n.newIndex - 1];
                      case 18:
                        if (!r.gid || r.products) {
                          e.next = 28;
                          break;
                        }
                        return o = {
                          pid: r.id,
                          gid: r.gid,
                          pre_pid: a.id,
                          current_gid: a.gid
                        }, a.gid && !a.products || (o.pre_pid = void 0, o.current_gid = a.id), e.next = 23, Object(i["F"])(o);
                      case 23:
                        c = e.sent, u = c.data, 200 !== u.status ? t.$message.error(u.msg) : (t.$message.success(u.msg), t.getData()), e.next = 38;
                        break;
                      case 28:
                        if (s = {
                          gid: r.id,
                          pre_gid: a.gid
                        }, !a.gid || r.id !== a.gid) {
                          e.next = 32;
                          break;
                        }
                        return t.getData(), e.abrupt("return", !1);
                      case 32:
                        return a.gid && !a.products || (s.pre_gid = a.id), e.next = 35, Object(i["E"])(s);
                      case 35:
                        l = e.sent, d = l.data, 200 !== d.status ? t.$message.error(d.msg) : (t.$message.success(d.msg), t.getData());
                      case 38:
                      case "end":
                        return e.stop();
                    }
                  }, e);
                }));
                function n(t) {
                  return e.apply(this, arguments);
                }
                return n;
              }()
            });
          }, 500);
        }
      },
      created: function () {
        this.getData();
      },
      mounted: function () {
        this.rowDrag();
      }
    },
    d = l,
    p = (n("6875"), n("2877")),
    m = Object(p["a"])(d, r, a, !1, null, "37c1e0e8", null);
  e["default"] = m.exports;
}
</script>
