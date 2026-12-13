<template>
<div>
  <h5 style="margin-top: 0">{{ $lang.customer_group_make_easy }}<el-link @click="openDoc">{{ $lang.help_document }}</el-link></h5>
  <el-tabs v-model="activeName">
    <el-tab-pane :label="$lang.customer_group" name="first">
      <el-button size="small" icon="el-icon-circle-plus-outline" type="success" @click="addGroupVis">&#32;{{ $lang.add_customer_group }}&#32;</el-button>
      <div class="customgroup_table">
        <el-table style="width: 100%" :data="customerGroupTableData" border="">
          <div slot="empty">
            <span v-if="!customerGroupTableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
            <span v-if="!(customerGroupTableData.length || tableLoading)">{{ $lang.no_data }}</span>
          </div>
          <el-table-column prop="group_name" :label="$lang.client_group_name"></el-table-column>
          <el-table-column :label="$lang.set_color">
            <template slot-scope="e">
              <span :style='{   color: "#fff",   "background-color": e.row.group_colour }'>&#32;{{ e.row.group_colour }}&#32;</span>
            </template>
          </el-table-column>
          <el-table-column :label="$lang.operation" width="140">
            <template slot-scope="e">
              <el-button class="span-primary" size="small" type="text" icon="el-icon-edit" @click="groupEdit(e.row)">{{ $lang.edit }}</el-button>
              <el-button class="span-danger" size="small" type="text" icon="el-icon-delete" @click="deletePrompt(e.row)">{{ $lang.delete }}&#32;</el-button>
            </template>
          </el-table-column>
        </el-table>
      </div>
      <el-dialog :title="(isFirstAdd ? $lang.add : $lang.edit) + $lang.customer_group" :visible="addDialogVisible" width="500px" @update:visible="addDialogVisible = $event" @closed="closed" @open="onFirstOpen">
        <el-form ref="addCustomerArray" :model="addCustomerArray" label-width="120px">
          <el-row>
            <el-col :span="23">
              <el-form-item :label="$lang.client_group_name" prop="name" :rules="[{   required: true,   message: $lang.name_not_empty }]">
                <el-input size="small" v-model="addCustomerArray.name"></el-input>
              </el-form-item>
            </el-col>
            <el-col :span="23">
              <el-row>
                <el-col :span="20">
                  <el-form-item :label="$lang.set_color" prop="color" :rules="[{   required: true,   message: $lang.color_not_empty }]">
                    <span slot="label">&#32;{{ $lang.set_color }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.set_group_color_different_group }}</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
                    <el-input size="small" v-model="addCustomerArray.color"></el-input>
                  </el-form-item>
                </el-col>
                <el-col :span="1" :offset="2">
                  <el-color-picker @change="pickerColor" v-model="addCustomerArray.color"></el-color-picker>
                </el-col>
              </el-row>
            </el-col>
          </el-row>
        </el-form>
        <span slot="footer">
          <el-button size="small" @click="cancel">{{ $lang.cancel }}</el-button>
          <el-button size="small" type="primary" :loading="btnLoading" @click='groupAdd("addCustomerArray")'>{{ $lang.save_the_changes }}&#32;</el-button>
        </span>
      </el-dialog>
    </el-tab-pane>
    <el-tab-pane v-if="$hiddenPromo" :label="$lang.commodity_grouping" name="second">
      <div style="margin-bottom: 15px">
        <el-button size="small" type="success" @click="addProduct">{{ $lang.add_a_group }}</el-button>
        <el-input class="ml-10" :style='{   width: "150px" }' size="small" :placeholder="$lang.please_search" clearable="" v-model="search.input"></el-input>
      </div>
      <el-table style="width: 100%" :data="tableData" border="">
        <div slot="empty">
          <span v-if="!tableData.length &amp;&amp; tableLoading02"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
          <span v-if="!(tableData.length || tableLoading02)">{{ $lang.no_data }}</span>
        </div>
        <el-table-column prop="group_name" :label="$lang.group_name"></el-table-column>
        <el-table-column prop="" :label="$lang.operation" width="140px">
          <template slot-scope="{ row: r }">
            <el-button class="span-primary" size="small" type="text" icon="el-icon-edit" @click="editPro(r)">&#32;{{ $lang.edit }}&#32;</el-button>
            <el-button class="span-danger" size="small" type="text" icon="el-icon-delete" @click="delPro(r)">&#32;{{ $lang.delete }}&#32;</el-button>
          </template>
        </el-table-column>
      </el-table>
      <el-pagination class="mt-10" :current-page="currentPage" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="limit" layout="total, sizes, prev, pager, next, jumper" :total="total" @size-change="handleSizeChange" @current-change="currentChange"></el-pagination>
      <el-dialog v-on="$listeners" v-bind="$attrs" width="600px" :visible="addProVis" :title="(isAdd ? $lang.add : $lang.edit) + $lang.commodity_grouping" @open="onOpen" @close="onClose">
        <el-row :gutter="15">
          <el-form ref="elForm" :model="formData" :rules="rules" size="medium" label-width="140px">
            <el-col :span="23">
              <el-row :gutter="15">
                <el-col :span="24">
                  <el-form-item :label="$lang.group_name" prop="group_name">
                    <el-input :style='{   width: "100%" }' :placeholder="$lang.enter_a_group_name" clearable="" v-model="formData.group_name"></el-input>
                  </el-form-item>
                </el-col>
                <el-col :span="24">
                  <el-form-item :label="$lang.select_commodity" prop="pids">
                    <el-select :style='{   width: "100%" }' size="small" :placeholder="$lang.select_product_keyword" clearable="" multiple="" filterable="" collapse-tags="" v-model="formData.pids">
                      <el-option-group v-for="e in pidsOptions" :key="e.id" :label="e.name">
                        <el-option v-for="t in e.children" :key="t.id" :label="t.name" :value="t.id"></el-option>
                      </el-option-group>
                    </el-select>
                  </el-form-item>
                </el-col>
              </el-row>
            </el-col>
          </el-form>
        </el-row>
        <div slot="footer">
          <el-button @click="close">{{ $lang.cancel }}</el-button>
          <el-button type="primary" @click="handelConfirm">{{ $lang.confirm }}</el-button>
        </div>
      </el-dialog>
    </el-tab-pane>
    <el-tab-pane v-if="$hiddenPromo" :label="$lang.discount_set" name="third">
      <div class="table_main">
        <table v-if="discountData.length &amp;&amp; discountData[0].child.length" class="tabletest" cellspacing="0" cellpadding="15">
          <tr class="th-title">
            <th>{{ $lang.group_name }}</th>
            <th v-for="(e, r) in discountData[0].child" :key="r">{{ e.group_name }}</th>
          </tr>
          <tr v-for="(e, r) in discountData" :key="r">
            <td class="tr-title">{{ e.group_name }}</td>
            <td v-for="(subitem, n) in e.child" :key="n">
              <el-row class="discount-input" :gutter="10">
                <el-col :span="13">
                  <el-select class="threeSelect w-100 mr-10" :popper-append-to-body="false" size="small" :placeholder="$lang.no" @change="changeTypr(subitem, e)" v-model="subitem.type">
                    <el-option v-for="(t, e) in typeOptions" :key="e" :label="t.label" :value="t.value" :disabled="t.disabled"></el-option>
                  </el-select>
                </el-col>
                <el-col :span="11">
                  <template v-if="1 === subitem.type">
                    <el-input-number class="threeInput w-100" style="position: relative" size="small" :min="1" :max="100" :controls="false" :precision="2" @change="changeTypr(subitem, e)" v-model="subitem.bates"></el-input-number>
                    <span style="position: absolute; right: 10px; top: 9px; font-size: 12px">%</span>
                  </template>
                  <el-input-number v-if="2 === subitem.type" class="threeInput w-100" size="small" :min="1" :controls="false" :precision="2" @change="changeTypr(subitem, e)" v-model="subitem.bates"></el-input-number>
                  <el-input-number v-if="3 === subitem.type" class="threeInput w-100" size="small" :min="1" :controls="false" :precision="2" @change="changeTypr(subitem, e)" v-model="subitem.bates"></el-input-number>
                </el-col>
              </el-row>
            </td>
          </tr>
        </table>
        <div v-else>{{ $lang.add_group_first }}</div>
      </div>
    </el-tab-pane>
  </el-tabs>
</div>
</template>

<script>
// @include ./CustomerGroup/customer-groups.js
</script>

<style scoped data-scope="data-v-4cbdc738">
.customgroup_table {
  margin: 10px 0;
}
.table_main {
  width: 100%;
  overflow-x: scroll;
  -webkit-box-sizing: border-box;
  box-sizing: border-box;
  padding: 10px;
  min-height: calc(100vh - 280px);
}
.table_main::-webkit-scrollbar {
  width: 10px;
  height: 8px;
}
.table_main::-webkit-scrollbar-thumb {
  border-radius: 10px;
  background-color: #a6cfe7;
  background-image: -webkit-linear-gradient(45deg,hsla(0,0%,100%,.2) 25%,transparent 0,transparent 50%,hsla(0,0%,100%,.2) 0,hsla(0,0%,100%,.2) 75%,transparent 0,transparent);
}
.tabletest {
  margin-top: 20px;
}
table,table tr td,table tr th {
  border: 1px solid #e4e7ee;
}
td {
  min-width: 195px;
  max-width: auto;
  vertical-align: top;
}
.threeSelect {
  margin-bottom: 6px;
}
tr {
  margin-bottom: 20px !important;
  border: 1px solid #e4e7ee;
  -webkit-transition: all .2s;
  transition: all .2s;
}
tr:hover {
  background-color: #d4e6ff;
}
tr:hover td {
  border: 1px solid #d4e6ff;
}
th {
  -webkit-user-select: none;
  -moz-user-select: none;
  -ms-user-select: none;
  user-select: none;
  font-weight: 400;
}
table {
  border-collapse: collapse;
}
.tr-title {
  vertical-align: middle;
  min-width: 100px;
  font-size: 14px;
  word-break: break-all;
}
.th-title {
  background-color: #dbe1ed;
  font-size: 14px;
  font-weight: 400;
}
.th-title:hover {
  background-color: #dbe1ed;
}
.discount-input {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-pack: center;
  -ms-flex-pack: center;
  justify-content: center;
}
@media screen and (max-width:768px) {
  .threeInput,.threeSelect {
    width: 120px;
  }
}
</style>
