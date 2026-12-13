<template>
<div class="dcimTraffic">
  <h5 class="mt-0">{{ $lang.data_package_hint }}</h5>
  <div class="dcimTraffic_title">
    <div>
      <el-button size="small" type="success" icon="el-icon-plus" @click="showDialog">{{ $lang.add_data_package }}</el-button>
      <el-input :style='{   width: "200px",   marginLeft: "10px" }' size="small" :placeholder="$lang.search_by_name" clearable="" v-model="search">
        <el-button slot="append" size="small" icon="el-icon-search" @click="searchData"></el-button>
      </el-input>
    </div>
  </div>
  <div class="dcimTraffic_box">
    <el-table style="width: 100%" :data="tableData" border="" @sort-change="changeSort">
      <el-table-column prop="id" label="ID" width="70" sortable="custom" align="center"></el-table-column>
      <el-table-column prop="name" :label="$lang.data_package_name"></el-table-column>
      <el-table-column prop="capacity" :label="$lang.flux_gb" sortable="custom" width="130"></el-table-column>
      <el-table-column prop="price" :label="$lang.price" sortable="custom"></el-table-column>
      <el-table-column prop="status" :label="$lang.start_using" width="90" align="center">
        <template slot-scope="{ row: row }">
          <el-switch active-color="#13ce66" inactive-color="#ff4949" :active-value="1" :inactive-value="0" @change="changeSataus($event, row.id)" v-model="row.status"></el-switch>
        </template>
      </el-table-column>
      <el-table-column prop="sale_times" :label="$lang.sold_stocked">
        <template slot-scope="{ row: a }">&#32;{{ a.sale_times + "/" + (a.stock ? a.stock : $lang.unlimited) }}&#32;</template>
      </el-table-column>
      <el-table-column prop="create_time" :label="$lang.create_time" width="135" align="center" sortable="custom">
        <template slot-scope="{ row: a }">&#32;{{ a.create_time ? $moment(1e3 * a.create_time).format("YYYY-MM-DD HH:mm") : "-" }}&#32;</template>
      </el-table-column>
      <el-table-column :label="$lang.management" width="140" align="center">
        <template slot-scope="{ row: r }">
          <el-button class="span-primary" size="small" type="text" icon="el-icon-edit" @click="showEditDialog(r.id)">{{ $lang.edit }}</el-button>
          <el-button class="span-danger" size="small" type="text" icon="el-icon-delete" @click="deleteTraffic(r.id)">{{ $lang.delete }}</el-button>
        </template>
      </el-table-column>
    </el-table>
  </div>
  <el-pagination :current-page="page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="limit" layout="total, sizes, prev, pager, next, jumper" :total="total" @size-change="handleSizeChange" @current-change="handleCurrentChange"></el-pagination>
  <el-dialog :title="$lang.add_data_package" :visible="addDialogVisible" width="50%" @update:visible="addDialogVisible = $event" @close='onClose("addTrafficFormRef")'>
    <el-row :gutter="15">
      <el-form ref="addTrafficFormRef" :model="addTrafficFormData" :rules="addTrafficFormRules" label-width="auto">
        <el-col :span="23">
          <el-row :gutter="15">
            <el-col :span="23">
              <el-form-item :label="$lang.name_designation" prop="name">
                <el-input size="small" :placeholder="$lang.please_enter_name" clearable="" v-model="addTrafficFormData.name"></el-input>
              </el-form-item>
            </el-col>
            <el-col :span="23">
              <el-form-item :label="$lang.flow_packet_size" prop="capacity">
                <el-row>
                  <el-col :span="11">
                    <el-input-number style="width: 100%" size="small" :min="1" :controls="false" v-model="addTrafficFormData.capacity"></el-input-number>
                  </el-col>
                  <el-col :span="12" :offset="1"> G </el-col>
                </el-row>
              </el-form-item>
            </el-col>
            <el-col :span="23">
              <el-form-item :label="$lang.price" prop="price">
                <el-row>
                  <el-col :span="11">
                    <el-input-number style="width: 100%" size="small" :min=".01" :controls="false" :precision="2" v-model="addTrafficFormData.price"></el-input-number>
                  </el-col>
                  <el-col :span="12" :offset="1"></el-col>
                </el-row>
              </el-form-item>
            </el-col>
            <el-col :span="23">
              <el-form-item :label="$lang.state" prop="status">
                <el-switch :active-value="1" :inactive-value="0" :active-text="$lang.when_selected_enabled" v-model="addTrafficFormData.status"></el-switch>
              </el-form-item>
            </el-col>
            <el-col :span="23">
              <el-form-item :label="$lang.inventory" prop="stock">
                <el-row>
                  <el-col :span="11">
                    <el-input-number style="width: 100%" size="small" :min="0" :controls="false" v-model="addTrafficFormData.stock"></el-input-number>
                  </el-col>
                  <el-col :span="12" :offset="1">&#32;{{ $lang.zero_means_no_restriction }}&#32;</el-col>
                </el-row>
              </el-form-item>
            </el-col>
            <el-col :span="23">
              <el-form-item :label="$lang.bindable_products" prop="allow_products">
                <el-select :style='{   width: "100%" }' size="small" filterable="" collapse-tags="" multiple="" :placeholder="$lang.please_select_bindable_products" v-model="addTrafficFormData.allow_products">
                  <el-option-group v-for="t in options" :key="t.id" :label="t.name">
                    <el-option v-for="(e, t) in t.product" :key='e.id + "assd" + t' :label="e.name" :value="e.id"></el-option>
                  </el-option-group>
                </el-select>
              </el-form-item>
            </el-col>
          </el-row>
        </el-col>
      </el-form>
    </el-row>
    <div slot="footer">
      <el-button size="small" @click="addCancel">{{ $lang.cancel_changes }}</el-button>
      <el-button size="small" type="primary" @click="addTraffic">{{ $lang.save_the_changes }}</el-button>
    </div>
  </el-dialog>
  <el-dialog :title="$lang.edit_data_package" :visible="editDialogVisible" width="50%" @update:visible="editDialogVisible = $event" @close="onCloseEdit">
    <el-row :gutter="15">
      <el-form ref="editTrafficFormRef" :model="editTrafficFormData" :rules="addTrafficFormRules" label-width="auto">
        <el-col :span="23">
          <el-row :gutter="15">
            <el-col :span="23">
              <el-form-item :label="$lang.name_designation" prop="name">
                <el-input size="small" :placeholder="$lang.please_enter_name" clearable="" v-model="editTrafficFormData.name"></el-input>
              </el-form-item>
            </el-col>
            <el-col :span="23">
              <el-form-item :label="$lang.flow_packet_size" prop="capacity">
                <el-row>
                  <el-col :span="11">
                    <el-input-number style="width: 100%" size="small" :min="1" :controls="false" v-model="editTrafficFormData.capacity"></el-input-number>
                  </el-col>
                  <el-col :span="12" :offset="1"> G </el-col>
                </el-row>
              </el-form-item>
            </el-col>
            <el-col :span="23">
              <el-form-item :label="$lang.price" prop="price">
                <el-row>
                  <el-col :span="11">
                    <el-input-number style="width: 100%" size="small" :min=".01" :controls="false" :precision="2" v-model="editTrafficFormData.price"></el-input-number>
                  </el-col>
                  <el-col :span="12" :offset="1"></el-col>
                </el-row>
              </el-form-item>
            </el-col>
            <el-col :span="23">
              <el-form-item :label="$lang.state" prop="status">
                <el-switch :active-value="1" :inactive-value="0" :active-text="$lang.when_selected_enabled" v-model="editTrafficFormData.status"></el-switch>
              </el-form-item>
            </el-col>
            <el-col :span="23">
              <el-form-item :label="$lang.inventory" prop="stock">
                <el-row>
                  <el-col :span="11">
                    <el-input-number style="width: 100%" size="small" :min="0" :controls="false" v-model="editTrafficFormData.stock"></el-input-number>
                  </el-col>
                  <el-col :span="12" :offset="1">&#32;{{ $lang.zero_means_no_restriction }}&#32;</el-col>
                </el-row>
              </el-form-item>
            </el-col>
            <el-col :span="23">
              <el-form-item :label="$lang.bindable_products" prop="allow_products">
                <el-select :style='{   width: "100%" }' size="small" filterable="" collapse-tags="" multiple="" :placeholder="$lang.please_select_bindable_products" clearable="" v-model="editTrafficFormData.allow_products">
                  <el-option-group v-for="t in editOptions" :key="t.id" :label="t.name">
                    <el-option v-for="(e, t) in t.product" :key='e.id + "a2sd" + t' :label="e.name" :value="e.id"></el-option>
                  </el-option-group>
                </el-select>
              </el-form-item>
            </el-col>
          </el-row>
        </el-col>
      </el-form>
    </el-row>
    <div slot="footer">
      <el-button size="small" @click="editCancel">{{ $lang.cancel_changes }}</el-button>
      <el-button size="small" type="primary" @click="editTraffic">{{ $lang.save_the_changes }}</el-button>
    </div>
  </el-dialog>
</div>
</template>

<script>
// Baseline module 8e8d in js/DcimTraffic~31ecd969.41484962.js:1:802
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var r = __adminRender0,
    s = __adminStaticRenderFns0,
    i = (a("4160"), a("a434"), a("b0c0"), a("a9e3"), a("ac1f"), a("841c"), a("1276"), a("159b"), a("a27e"));
  function n(e, t, a, r, s) {
    return Object(i["a"])({
      url: "dcim/flowpacket",
      params: {
        page: e,
        limit: t,
        orderby: a,
        sort: r,
        search: s
      }
    });
  }
  function c() {
    return Object(i["a"])({
      url: "dcim/flowpacket_page"
    });
  }
  function o(e) {
    return Object(i["a"])({
      url: "dcim/flowpacket",
      method: "post",
      data: e
    });
  }
  function u(e) {
    return Object(i["a"])({
      url: "dcim/flowpacket_page/".concat(e)
    });
  }
  function d(e) {
    return Object(i["a"])({
      url: "dcim/flowpacket",
      method: "put",
      data: e
    });
  }
  function f(e) {
    return Object(i["a"])({
      url: "dcim/flowpacket",
      method: "delete",
      data: {
        id: e
      }
    });
  }
  var p = {
      metaInfo: {
        title: window.zjmf_cw_lang.flow_package_management
      },
      data: function () {
        return {
          tableData: [],
          page: 1,
          limit: Number(localStorage.getItem("limit")) || 50,
          total: 0,
          orderby: "id",
          sort: "desc",
          search: "",
          addDialogVisible: !1,
          addTrafficFormData: {
            name: null,
            capacity: null,
            price: null,
            status: null,
            stock: null,
            allow_products: []
          },
          addTrafficFormRules: {
            name: [{
              required: !0,
              message: this.$lang.please_enter_name,
              trigger: "blur"
            }],
            capacity: [{
              required: !0,
              message: this.$lang.please_enter_flow_packet_size,
              trigger: "blur"
            }],
            price: [{
              required: !0,
              message: this.$lang.please_enter_price,
              trigger: "blur"
            }]
          },
          options: [],
          editDialogVisible: !1,
          editTrafficFormData: {
            id: null,
            name: "",
            capacity: null,
            price: null,
            status: null,
            stock: null,
            allow_products: []
          },
          editOptions: []
        };
      },
      methods: {
        getData: async function () {
          this.$urlUpdate({ search: this.search }, location.href, this.$route.query);
          const { data } = await n(this.page, this.limit, this.orderby, this.sort, this.search);
          if (data.status !== 200) return false;
          this.tableData = data.data.list;
          this.total = data.data.sum;
          this.orderby = data.data.orderby;
        },
        handleSizeChange: function (e) {
          this.limit = e, this.getData();
        },
        handleCurrentChange: function (e) {
          this.page = e, this.getData();
        },
        changeSort: function (e) {
          "descending" === e.order ? (this.orderby = e.prop, this.sort = "desc") : (this.orderby = e.prop, this.sort = "asc"), this.getData();
        },
        searchData: function () {
          this.getData();
        },
        changeSataus: async function (status, id) {
          const { data } = await d({ id, status });
          if (data.status !== 200) {
            this.$message({ message: data.msg, type: "error" });
            return false;
          }
          this.$message({ message: data.msg, type: "success" });
          this.getData();
        },
        showDialog: async function () {
          const { data } = await c();
          if (data.status !== 200) return false;
          this.options = data.data.products;
          this.addDialogVisible = true;
        },
        addCancel: function () {
          this.$refs["addTrafficFormRef"].clearValidate(), this.addDialogVisible = !1;
        },
        onClose: function () {
          this.$refs["addTrafficFormRef"].clearValidate();
        },
        addTraffic: function () {
          this.$refs.addTrafficFormRef.validate(async valid => {
            if (!valid) return false;
            const { data } = await o(this.addTrafficFormData);
            if (data.status !== 200) {
              this.$message({ message: data.msg, type: "error" });
              return false;
            }
            this.addDialogVisible = false;
            this.$message({ message: data.msg, type: "success" });
            this.getData();
          });
        },
        deleteTraffic: function (id) {
          this.$confirm(this.$lang.delete_data_package_hint, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(async () => {
            const { data } = await f(id);
            if (data.status !== 200) {
              this.$message({ type: "error", message: data.msg });
              return false;
            }
            this.$message({ type: "success", message: this.$lang.successfully_delete });
            this.getData();
          }).catch(() => {
            this.$message({ type: "info", message: this.$lang.cancel_operation });
          });
        },
        showEditDialog: async function (id) {
          const { data } = await u(id);
          if (data.status !== 200) {
            this.$message({ type: "error", message: data.msg });
            return false;
          }
          const { flowpacket } = data;
          this.editTrafficFormData.id = flowpacket.id;
          this.editTrafficFormData.name = flowpacket.name;
          this.editTrafficFormData.capacity = flowpacket.capacity;
          this.editTrafficFormData.price = flowpacket.price;
          this.editTrafficFormData.status = flowpacket.status;
          this.editTrafficFormData.stock = flowpacket.stock;
          (flowpacket.allow_products || []).forEach(function (product, index) {
            if (product === 0) flowpacket.allow_products.splice(index, 1);
          });
          this.editTrafficFormData.allow_products = flowpacket.allow_products;
          this.editOptions = data.products;
          this.editDialogVisible = true;
        },
        editCancel: function () {
          this.$refs.editTrafficFormRef.resetFields(), this.editDialogVisible = !1;
        },
        onCloseEdit: function () {
          this.$refs["editTrafficFormRef"].clearValidate();
        },
        editTraffic: function () {
          this.$refs.editTrafficFormRef.validate(async valid => {
            if (!valid) return false;
            const { data } = await d(this.editTrafficFormData);
            if (data.status !== 200) {
              this.$message({ type: "error", message: data.msg });
              return false;
            }
            this.$message({ type: "success", message: data.msg });
            this.editDialogVisible = false;
            this.getData();
          });
        }
      },
      created: function () {
        var e = location.href.split("searchObj")[1] ? this.$arrangeUrl(encodeURI(location.href.split("searchObj")[1])) : void 0;
        e && (this.search = JSON.parse(e)["search"]), this.getData();
      },
      watch: {
        search: function (e) {
          "" === e && this.getData();
        }
      }
    },
    m = p,
    g = (a("9365"), a("2877")),
    b = Object(g["a"])(m, r, s, !1, null, "0298b91a", null);
  t["default"] = b.exports;
}
</script>

<style scoped data-scope="data-v-0298b91a">
.fr {
  float: right;
}
.dcimTraffic_box {
  margin: 20px 0;
}
@media screen and (max-width:767px) {
  .dcimTraffic_title .el-input-group {
    margin-top: 20px;
  }
  ::v-deep .el-dialog {
    width: 90% !important;
  }
}
</style>
