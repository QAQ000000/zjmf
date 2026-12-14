<template>
<div class="dcim_product">
  <h2>{{ $lang.bare_metal_goods_set }}</h2>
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
        <template slot-scope="{ row: n }">
          <el-row>
            <el-col :span="2">
              <i class="el-icon-rank cursor-grabbing"></i>
            </el-col>
            <el-col :span="22">
              <span v-if="n.products">&#32;{{ 1 === n.hidden ? n.name + $lang.already_hidden : n.name }}&#32;</span>
              <span v-if="!n.products" style="padding-left: 15px">{{ 1 === n.hidden ? n.name + $lang.already_hidden : n.name }}</span>
            </el-col>
          </el-row>
        </template>
      </el-table-column>
      <el-table-column prop="type_zh" :label="$lang.type"></el-table-column>
      <el-table-column prop="pay_type" :label="$lang.pricing" width="100"></el-table-column>
      <el-table-column prop="qty" :label="$lang.inventory" width="100"></el-table-column>
      <el-table-column prop="count" :label="$lang.available_total_quantity" width="120">
        <template slot-scope="{ row: n }">
          <span>{{ n.count_active }}&#32;<span v-if="n.count_active || 0 === n.count_active">/</span>&#32;{{ n.count }}&#32;</span>
        </template>
      </el-table-column>
      <el-table-column prop="auto_setup" :label="$lang.automatic_opening" width="200">
        <template slot-scope="{ row: n }">
          <div v-if='"" === n.auto_setup'>{{ $lang.nonautomatic }}</div>
          <div v-else-if='"payment" === n.auto_setup'>{{ $lang.automatic_after_payment }}</div>
          <div v-else-if='"order" === n.auto_setup'>{{ $lang.open_order_without_payment }}</div>
        </template>
      </el-table-column>
      <el-table-column :label="$lang.operation" width="150">
        <template slot-scope="{ row: n }">
          <el-button v-if="n.products" size="small" type="primary" icon="el-icon-edit" @click="editGroup(n.id)"></el-button>
          <el-button v-if="n.products &amp;&amp; !n.products.length" size="small" type="danger" icon="el-icon-delete" @click="deleteGroup(n.id)"></el-button>
          <el-button v-if="!n.products" size="small" type="primary" icon="el-icon-edit" @click="goToEditProduct(n.id)"></el-button>
          <el-button v-if="!n.products" size="small" type="danger" icon="el-icon-delete" @click="deleteProduct(n.id)"></el-button>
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
          <el-form-item :label="$lang.commodity_group" prop="gid">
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
// Baseline module 9897 in js/ProductManagement~f71cff67.979a03dd.js:1:1634
export default function (module, exports, require) {
  "use strict";

  require.r(exports);
  require("4160"), require("159b");
  const { f: fetchCopySourceProducts } = require("6a8e");
  const {
    x: fetchProductGroups,
    m: deleteCatalogProduct,
    l: deleteProductGroup,
    s: fetchProductCreationOptions,
    c: createProduct,
    h: duplicateProduct,
    F: updateProductSort,
    E: updateProductGroupSort
  } = require("f421");
  const { a: Sortable } = require("aa47");
  const { a: createRowKey } = require("2118");
  const componentOptions = {
      inject: ["reload"],
      metaInfo: {
        title: window.zjmf_cw_lang.bare_metal_goods_set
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
            type: "dcim",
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
        async getData() {
          this.tableLoading = true;
          const { data } = await fetchProductGroups({ type: "dcim" });
          if (data.status !== 200) return false;
          this.tableLoading = false;
          this.tableData = data.data;
          const rows = [];
          if (data.data.length) data.data.forEach(group => {
            group.uid = createRowKey();
            rows.push(group);
            (group.products || []).forEach(product => {
              product.uid = createRowKey();
              rows.push(product);
            });
          });
          this.tableData = rows;
          this.total = data.total;
        },
        tableRowClassName: function ({ row }) {
          return row.products ? "group-row" : "product-row";
        },
        handleSizeChange: function (limit) {
          this.limit = limit, this.getData();
        },
        arraySpanMethod: function ({ row, columnIndex }) {
          if (row.products) {
            if (0 === columnIndex) return [1, 2];
            if (1 === columnIndex) return [0, 0];
          }
        },
        goToEditProduct: function (productId) {
          this.$router.push({
            path: "/edit-product",
            query: {
              id: productId,
              prePage: "dcim"
            }
          });
        },
        deleteProduct(id) {
          this.$confirm(this.$lang.delete_the_goods_confirm, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(async () => {
            const { data } = await deleteCatalogProduct(id);
            if (data.status !== 200) {
              this.$message.error(data.msg);
            } else {
              this.$message.success(data.msg);
              this.getData();
            }
          }).catch(() => {});
        },
        editGroup: function (groupId) {
          this.$router.push({
            path: "/add-product-group",
            query: {
              id: groupId,
              prePage: "dcim"
            }
          });
        },
        deleteGroup(id) {
          this.tableData.forEach(row => {
            if (!row.products || row.id !== id) return;
            if (row.products.length) {
              this.$message({ type: "error", message: this.$lang.not_delete_group });
              return false;
            }
            this.$confirm(this.$lang.delete_item_group_confirm, this.$lang.hint, {
              confirmButtonText: this.$lang.confirm,
              cancelButtonText: this.$lang.cancel,
              type: "warning"
            }).then(async () => {
              const { data } = await deleteProductGroup(id);
              if (data.status !== 200) {
                this.$message.error(data.msg);
                return false;
              }
              this.$message.success(data.msg);
              this.getData();
            }).catch(() => {});
          });
        },
        goToAddGroup: function () {
          this.$router.push({
            path: "/add-product-group",
            query: {
              prePage: "dcim"
            }
          });
        },
        async showAddProduct() {
          const { data } = await fetchProductCreationOptions({ type: 2 });
          if (data.status !== 200) return false;
          this.gidOptions = data.data.groupdata;
          this.typeOptions = [];
          for (const value in data.data.type) {
            const option = { value, label: data.data.type[value] };
            if (value === "dcim") this.typeOptions.push(option);
          }
          this.addProductDialog = true;
        },
        submitForm() {
          this.$refs.addProductRef.validate(async valid => {
            if (!valid) return false;
            this.btnLoading = true;
            const { data } = await createProduct(this.formData);
            if (data.status !== 200) {
              this.$message.error(data.msg);
            } else {
              this.productId = data.id;
              this.$message({ type: "success", message: this.$lang.successfully_added });
              this.addProductDialog = false;
              this.$refs.addProductRef.resetFields();
              this.$router.push({ path: "/edit-product", query: { id: this.productId } });
            }
            this.btnLoading = false;
          });
        },
        cancelAdd: function () {
          this.addProductDialog = !1, this.$refs.addProductRef.resetFields();
        },
        async showCopyProduct() {
          this.copyProductDialog = true;
          const { data } = await fetchCopySourceProducts();
          if (data.status !== 200) {
            this.$message.error(data.msg);
            return;
          }
          this.existingproductOptions = data.client_groups;
        },
        cancelCopy: function () {
          this.copyProductDialog = !1, this.$refs.copyProductFormRef.resetFields();
        },
        copyProduct() {
          this.$refs.copyProductFormRef.validate(async valid => {
            if (!valid) return false;
            this.btnLoading = true;
            const { data } = await duplicateProduct(this.copyProductFormData);
            if (data.status !== 200) {
              this.$message.error(data.msg);
            } else {
              this.pid = data.pid;
              this.$message({ type: "success", message: data.msg });
              this.copyProductDialog = false;
              this.$refs.copyProductFormRef.resetFields();
              this.$router.push({ path: "/edit-product", query: { id: this.pid } });
            }
            this.btnLoading = false;
          });
        },
        closeCopy: function () {
          this.$refs.copyProductFormRef.resetFields();
        },
        closeAdd: function () {
          this.$refs.addProductRef.resetFields();
        },
        rowDrag() {
          const body = document.querySelector(".el-table__body-wrapper tbody");
          setTimeout(() => {
            Sortable.create(body, {
              animation: 500,
              handle: ".el-icon-rank",
              onEnd: async ({ oldIndex, newIndex }) => {
                const row = this.tableData[oldIndex];
                let target = this.tableData[newIndex];
                if (newIndex === oldIndex) return false;
                if (newIndex < oldIndex) {
                  if (newIndex === 0 && row.gid && !row.products) {
                    this.$message.warning(this.$lang.drag_to_the_correct_product_group);
                    this.getData();
                    return false;
                  }
                  target = newIndex === 0 ? { id: 0, gid: 0 } : this.tableData[newIndex - 1];
                }
                let response;
                if (row.gid && !row.products) {
                  const payload = { pid: row.id, gid: row.gid, pre_pid: target.id, current_gid: target.gid };
                  if (!target.gid || target.products) {
                    payload.pre_pid = undefined;
                    payload.current_gid = target.id;
                  }
                  response = await updateProductSort(payload);
                } else {
                  const payload = { gid: row.id, pre_gid: target.gid };
                  if (target.gid && row.id === target.gid) {
                    this.getData();
                    return false;
                  }
                  if (!target.gid || target.products) payload.pre_gid = target.id;
                  response = await updateProductGroupSort(payload);
                }
                const { data } = response;
                if (data.status !== 200) {
                  this.$message.error(data.msg);
                } else {
                  this.$message.success(data.msg);
                  this.getData();
                }
              }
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
    };
  require("752a");
  const { a: normalizeComponent } = require("2877");
  const component = normalizeComponent(componentOptions, __adminRender0, __adminStaticRenderFns0, !1, null, "4c07c5a1", null);
  exports.default = component.exports;
}
</script>

<style scoped data-scope="data-v-4c07c5a1">
.productserver_fTable::v-deep .el-table__row {
  background-color: #e9e9e9;
}
.productserver_sTable::v-deep .el-table__row {
  background-color: #fff;
}
::v-deep .el-table .group-row {
  background: #f3f3f3;
}
::v-deep .el-table .group-row td {
  padding: 0 !important;
}
@media screen and (max-width:600px) {
  .dcim_product::v-deep .el-button {
    padding: 12px 9px;
  }
  ::v-deep .el-dialog {
    width: 90% !important;
  }
}
</style>
