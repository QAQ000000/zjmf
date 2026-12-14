<template>
<div class="productserver">
  <h5 class="mt-0">{{ $lang.product_server_tips }}</h5>
  <div class="productserver_header" style="display: flex; flex-wrap: wrap; gap: 8px; align-items: center">
    <el-button size="small" type="success" icon="el-icon-circle-plus-outline" @click="goToAddGroup">{{ $lang.the_new_grouping }}</el-button>
    <el-button size="small" type="success" icon="el-icon-plus" @click="showAddProduct">{{ $lang.the_new_goods }}</el-button>
    <el-button size="small" icon="el-icon-copy-document" @click="showCopyProduct">{{ $lang.copy_goods }}</el-button>
    <el-button size="small" type="primary" @click="asyncOsDialog = true">{{ $lang.synchronous_operating_system }}</el-button>
    <el-input class="ml-10" style="width: 200px" size="small" :disabled="batchSaving" :placeholder="$lang.please_enter_product_keyword" @keyup.enter.native="getData" v-model="search.keywords">
      <i class="el-input__icon el-icon-search cursor-pointer" slot="suffix" @click="getData"></i>
    </el-input>
    <el-button size="small" data-action="batch-select-all" :disabled="batchBusy || !batchProductIds.length" @click="batchSelectAll">全选</el-button>
    <el-button size="small" data-action="batch-invert" :disabled="batchBusy || !batchProductIds.length" @click="batchInvert">反选</el-button>
    <el-button size="small" data-action="batch-clear" :disabled="batchBusy || !batchSelectedIds.length" @click="clearBatchSelection">清空</el-button>
    <el-button size="small" type="primary" data-action="batch-open" :disabled="batchBusy || !batchSelectedIds.length" @click="openBatchEdit">批量操作</el-button>
    <span style="color: #666" data-batch-count>已选 {{ batchSelectedIds.length }} 个商品</span>
  </div>
  <div class="productserver_table">
    <el-table ref="singleTable" class="productserver_sTable" :data="tableData" :row-class-name="tableRowClassName" :header-row-class-name="headerRowClassName" :expand-row-keys="expandRows" border="" row-key="guid">
      <div slot="empty">
        <span v-if="!tableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
        <span v-if="!(tableData.length || tableLoading)">{{ $lang.no_data }}</span>
      </div>
      <el-table-column label="选择" width="70" align="center" class-name="product-batch-selection">
        <template slot="header" slot-scope="scope">
          <span class="product-batch-checkbox" data-batch-header style="position: relative; z-index: 2" @click.stop @mousedown.stop>
            <el-checkbox :value="batchAllSelected" :indeterminate="batchPartSelected" :disabled="batchBusy || !batchProductIds.length" aria-label="选择当前结果全部商品" @change="batchToggleAll"></el-checkbox>
          </span>
        </template>
        <template slot-scope="{ row }">
          <span class="product-batch-checkbox" :data-batch-row="batchRowKey(row)" style="position: relative; z-index: 2" @click.stop @mousedown.stop>
            <el-checkbox :value="batchRowState(row).checked" :indeterminate="batchRowState(row).indeterminate" :disabled="batchBusy || batchRowState(row).empty" :aria-label="'选择' + row.name" @change="batchToggleRow(row, $event)"></el-checkbox>
          </span>
        </template>
      </el-table-column>
      <el-table-column prop="guid" label="" width="40" type="index">
        <template>
          <i class="el-icon-rank cursor-grabbing" style="opacity: 0"></i>
        </template>
      </el-table-column>
      <el-table-column prop="name" :label="$lang.commodity_name" min-width="180">
        <template slot-scope="{ row: a }">
          <span v-if="a.groups || a.products">
            <span v-if="a.groups" :style='{   color: "#2c67ee" }'>{{ a.name }}</span>
            <span v-if="a.products" :style='{   color: "#333" }'>{{ a.name }}{{ a.hidden ? $lang.conceal_two : "" }}</span>
          </span>
          <span v-else class="color-999">
            <span class="mr-10 row_hover" style="display: inline-block; width: 2px; height: 2px; background: #999999; margin-bottom: 3px"></span>
            <span>{{ a.name }}</span>
          </span>
        </template>
      </el-table-column>
      <el-table-column prop="type_zh" :label="$lang.type">
        <template slot-scope="{ row: a }">
          <span :class='{   "color-999": !a.groups &amp;&amp; !a.products }'>{{ a.type_zh }}</span>
        </template>
      </el-table-column>
      <el-table-column prop="pay_type" :label="$lang.pricing" width="100" align="center">
        <template slot-scope="{ row: a }">
          <span :class='{   "color-999": !a.groups &amp;&amp; !a.products }'>{{ a.pay_type }}</span>
        </template>
      </el-table-column>
      <el-table-column prop="qty" :label="$lang.inventory" width="100" align="center">
        <template slot-scope="{ row: row }">
          <div v-if="!(row.groups || row.products)">
            <span v-if="!row.editStock" :class='{   "color-999": !row.groups &amp;&amp; !row.products }'>{{ row.stock_control ? row.newQty || row.qty : "-" }}</span>
            <el-input-number v-if="row.editStock" style="width: 70%" size="mini" :controls="false" :precision="0" v-model="row.newQty"></el-input-number>
            <i v-if="!(row.editStock || row.loading || !row.stock_control || 0 != row.zjmf_api_id)" class="el-icon-edit fr cursor-pointer" style="line-height: 17px" @click="row.editStock = true"></i>
            <i v-if="row.editStock &amp;&amp; !row.loading" class="el-icon-check fr cursor-pointer" style="line-height: 28px" @click="editStockHandleClick(row)"></i>
            <i v-if="row.editStock &amp;&amp; row.loading" class="el-icon-loading fr" style="line-height: 28px"></i>
          </div>
        </template>
      </el-table-column>
      <el-table-column prop="count" :label="$lang.available_total_quantity" width="120" align="center">
        <template slot-scope="{ row: a }">
          <span :class='{   "color-999": !a.groups &amp;&amp; !a.products }'>&#32;{{ a.count_active }}&#32;<span v-if="a.count_active || 0 === a.count_active">/</span>&#32;{{ a.count }}&#32;</span>
        </template>
      </el-table-column>
      <el-table-column prop="auto_setup" :label="$lang.automatic_opening" width="200" align="center">
        <template slot-scope="{ row: a }">
          <span :class='{   "color-999": !a.groups &amp;&amp; !a.products }'>
            <div v-if='"" === a.auto_setup'>{{ $lang.nonautomatic }}</div>
            <div v-else-if='"payment" === a.auto_setup'>{{ $lang.automatic_after_payment }}</div>
            <div v-else-if='"order" === a.auto_setup'>{{ $lang.open_order_without_payment }}</div>
          </span>
        </template>
      </el-table-column>
      <el-table-column :label="$lang.operation" width="150">
        <template slot-scope="{ row: a }">
          <template v-if="a.groups || a.products">
            <el-button style="color: #2c67ee" size="small" type="text" @click="editGroup(a)">{{ $lang.edit }}</el-button>
            <el-button v-if="a.products" class="span-success" size="small" type="text" @click="showAddProduct(a)">&#32;{{ $lang.the_new_goods }}&#32;</el-button>
            <el-button v-if="a.groups &amp;&amp; !a.groups.length &amp;&amp; 1 !== a.id" style="color: #ee5186" size="small" type="text" @click="deleteGroup(a)">{{ $lang.delete }}</el-button>
            <el-button v-if="a.products &amp;&amp; !a.products.length" style="color: #ee5186" size="small" type="text" @click="deleteGroup(a)">{{ $lang.delete }}</el-button>
          </template>
          <template v-else>
            <router-link class="mr-10" style="color: #2c67ee" :to='{   path: "/edit-product",   query: {     id: a.id,     prePage: a.type   } }'>{{ $lang.edit }}</router-link>
            <el-button style="color: #ee5186" size="small" type="text" @click="deleteProduct(a.id)">{{ $lang.delete }}</el-button>
          </template>
        </template>
      </el-table-column>
    </el-table>
  </div>
  <el-dialog class="product-batch-dialog" title="批量修改商品" width="640px" :visible="batchDialogVisible" :show-close="!batchSaving" :close-on-click-modal="!batchSaving" :close-on-press-escape="!batchSaving" :before-close="batchBeforeClose" @update:visible="batchDialogVisible = $event">
    <div style="padding-top: 20px">
      <p>将应用到已选的 {{ batchSelectedIds.length }} 个商品。只修改勾选的项目，其余设置保持不变。</p>
      <el-form label-width="210px" size="small">
        <el-form-item v-for="field in batchFields" :key="field.key" :data-batch-field="field.key">
          <span slot="label">
            <el-checkbox class="product-batch-enable" :disabled="batchSaving" v-model="batchEnabled[field.key]">{{ field.label }}</el-checkbox>
          </span>
          <el-input-number v-if="field.key === 'clientscount'" :key="'batch-count-' + (batchSaving || !batchEnabled[field.key])" class="product-batch-value" :min="0" :max="2147483647" :precision="0" :controls="false" :disabled="batchSaving || !batchEnabled[field.key]" v-model="batchValues[field.key]"></el-input-number>
          <el-select v-else class="product-batch-value" style="width: 260px" :disabled="batchSaving || !batchEnabled[field.key]" v-model="batchValues[field.key]">
            <el-option v-for="option in field.options" :key="option.value" :label="option.label" :value="option.value" :data-batch-value="option.value"></el-option>
          </el-select>
          <div v-if="field.key === 'clientscount'" style="color: #909399">0 表示不限制单个客户的购买数量</div>
          <div v-if="field.key === 'cancel_control'" style="color: #909399">仅控制客户申请入口，不会立即停用已有产品</div>
          <div v-if="field.key === 'catalog_publication'" style="color: #909399">开启时同步开启所属分组，同组其他“跟随分组”的商品也会公开；隐藏、停用和私有商品仍不会公开。关闭仅影响所选商品。</div>
        </el-form-item>
      </el-form>
      <el-alert v-if="batchErrorMessage" type="error" :closable="false" :title="batchErrorMessage"></el-alert>
      <ul v-if="batchErrors.length" data-batch-errors style="max-height: 160px; overflow: auto; padding-left: 20px">
        <li v-for="(item, index) in batchErrors" :key="index">{{ item.name || '商品' }}（ID: {{ item.id }}）：{{ item.reason }}</li>
      </ul>
    </div>
    <span slot="footer">
      <el-button size="small" data-action="batch-cancel" :disabled="batchSaving" @click="batchDialogVisible = false">取消</el-button>
      <el-button size="small" type="primary" data-action="batch-submit" :loading="batchSaving" :disabled="!batchCanSubmit" @click="submitBatchEdit">确定应用</el-button>
    </span>
  </el-dialog>
  <div class="productserver_dialog">
    <el-dialog :title="$lang.add_commodity" :visible="addProductDialog" @update:visible="addProductDialog = $event" @closed="closeAdd">
      <el-form ref="addProductRef" style="overflow: auto" :model="formData" :rules="addProductRules" label-width="120px">
        <el-row style="min-width: 380px">
          <el-col :span="23">
            <el-form-item :label="$lang.commodity_name" prop="productname">
              <el-input size="small" :placeholder="$lang.please_enter_commodity_name" clearable="" v-model="formData.productname"></el-input>
            </el-form-item>
          </el-col>
          <el-col :span="23">
            <el-form-item :label="$lang.commodity_type" prop="type">
              <el-select :style='{   width: "100%" }' size="small" :placeholder="$lang.please_select_commodity_type" v-model="formData.type">
                <el-option v-for="(e, t) in typeOptions" :key="t" :label="e.label" :value="e.value"></el-option>
              </el-select>
            </el-form-item>
          </el-col>
          <el-col :span="23">
            <el-form-item :label="$lang.commodity_group" prop="gid">
              <el-select :style='{   width: "100%" }' size="small" :placeholder="$lang.please_select_commodity_group" filterable="" v-model="formData.gid">
                <el-option v-for="(e, t) in gidOptions" :key="t" :label="e.name" :value="e.id"></el-option>
              </el-select>
            </el-form-item>
          </el-col>
          <el-col :span="23">
            <el-form-item :label="$lang.member_center_navigation_classification" prop="ptype">
              <el-select :style='{   width: "100%" }' size="small" :placeholder="$lang.please_select_center_addr" filterable="" v-model="formData.ptype">
                <el-option v-for="(e, t) in pTypeOptions" :key="t" :label="e.name" :value="e.id"></el-option>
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
  </div>
  <div class="copyproduct_dialog">
    <el-dialog :visible="copyProductDialog" :title="$lang.copy_goods" @update:visible="copyProductDialog = $event" @closed="closeCopy">
      <el-row :gutter="15">
        <el-form ref="copyProductFormRef" :model="copyProductFormData" :rules="copyProductFormRules" label-width="150px">
          <el-col :span="23">
            <el-row :gutter="15">
              <el-col :span="24">
                <el-form-item :label="$lang.available_goods" prop="existingproduct">
                  <el-select :style='{   width: "100%" }' size="small" filterable="" :placeholder="$lang.please_select_available_goods" v-model="copyProductFormData.existingproduct">
                    <el-option-group v-for="t in existingproductOptions" :key="t.id" :label="t.name">
                      <el-option v-for="(e, t) in t.product" :key='e.id + "a1bG" + t' :label="e.name" :value="e.id"></el-option>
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
  <el-dialog :title="addGroupForm.id ? $lang.editing_group : $lang.the_new_grouping" :visible="addGroupVis" :append-to-body="true" @update:visible="addGroupVis = $event" @open="getGroupDialogData" @close='addGroupClose("addGroupFormRef")'>
    <el-form ref="addGroupFormRef" :model="addGroupForm" label-width="100px" :rules="addGroupFormRules">
      <el-form-item :label="$lang.create_a_type" :placeholder="$lang.please_choose">
        <el-select size="small" :disabled="Boolean(addGroupForm.id)" @change='handleCreateTypeChange("addGroupFormRef")' v-model="createType">
          <el-option value="1" :label="$lang.commodity_grouping"></el-option>
          <el-option value="2" :label="$lang.primary_group"></el-option>
        </el-select>
        <el-button v-if='"1" == createType' style="float: right; margin-top: 10px" size="mini" @click="seniorFlag = !seniorFlag">高级</el-button>
      </el-form-item>
      <div v-if='"1" == createType'>
        <el-form-item :label="$lang.primary_group" prop="gid" :placeholder="$lang.please_choose">
          <el-select size="small" v-model="addGroupForm.gid">
            <el-option v-for="(e, t) in firstGroups" :key='"firstgroup" + t' :value="e.id" :label="e.name"></el-option>
          </el-select>
        </el-form-item>
        <el-form-item ref="nameFormItem" :label="$lang.commodity_group_name" prop="name">
          <el-input size="small" :placeholder="$lang.please_enter_commodity_group_name" v-model="addGroupForm.name"></el-input>
        </el-form-item>
        <el-form-item :label="$lang.whether_to_hide">
          <el-radio :label="1" v-model="addGroupForm.hidden">{{ $lang.conceal }}</el-radio>
          <el-radio :label="0" v-model="addGroupForm.hidden">{{ $lang.no_conceal }}</el-radio>
          <div v-if="1 === addGroupForm.hidden" class="hideMsg">{{ $lang.conceal_hint }}</div>
        </el-form-item>
        <el-form-item v-if="seniorFlag" ref="headlineFormItem" :label="$lang.commodity_group_title" prop="headline">
          <el-input size="small" :placeholder="$lang.commodity_group_title_pla" v-model="addGroupForm.headline"></el-input>
        </el-form-item>
        <el-form-item v-if="seniorFlag" ref="taglineFormItem" :label="$lang.merchandise_group_slogan" prop="tagline">
          <el-input size="small" :placeholder="$lang.such_as" v-model="addGroupForm.tagline"></el-input>
        </el-form-item>
        <el-form-item v-if="seniorFlag" :label="$lang.access_to_the_alias" prop="bm">
          <el-col :span="22">
            <span>&#32;{{ originUrl }}</span>
            <el-input :style='{   width: "150px" }' size="small" :placeholder="$lang.please_enter_an_access_alias" clearable="" @blur="bmVerify" v-model="addGroupForm.alias"></el-input>
            <span class="ml-10">
              <i v-if="bmVerifyLoding" class="el-icon-loading"></i>
              <el-tooltip v-if="addGroupForm.alias &amp;&amp; !bmVerifyLoding &amp;&amp; 1 === isUsed" effect="light" :content="$lang.the_alias_available" placement="right">
                <i class="el-icon-circle-check yes-icon"></i>
              </el-tooltip>
              <el-tooltip v-if="addGroupForm.alias &amp;&amp; !bmVerifyLoding &amp;&amp; 0 === isUsed" effect="light" :content="$lang.alias_not_available" placement="right">
                <i class="el-icon-circle-close no-icon"></i>
              </el-tooltip>
            </span>
          </el-col>
        </el-form-item>
        <el-form-item v-if="seniorFlag" :label="$lang.order_form_template">
          <el-radio-group v-model="addGroupForm.tpl_type">
            <el-radio label="default">{{ $lang.system_default }}</el-radio>
            <el-radio label="custom">{{ $lang.custom }}</el-radio>
          </el-radio-group>
        </el-form-item>
        <el-form-item v-if='"custom" === addGroupForm.tpl_type &amp;&amp; seniorFlag' label="" prop="order_frm_tpl">
          <el-radio-group @change="photoListFunc" v-model="addGroupForm.order_frm_tpl">
            <el-radio v-for="(t, a) in cart_themes" :key="a" :label="t">{{ t }}</el-radio>
          </el-radio-group>
        </el-form-item>
        <catalog-publication-settings v-model="addGroupForm.publication" entity="group" :record-id="addGroupForm.id" />
        <el-form-item v-if="seniorFlag" label="自定义字段">
          <span slot="label"> 自定义字段 <el-popover placement="top-start" title="" width="200" trigger="hover"> 用于在模板引擎中输出使用，正常用不到 <i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
          <el-button type="primary" size="mini" @click="addCustomFields">添加</el-button>
          <el-row v-for="(item, a) in customfields" :key="a" style="margin-bottom: 10px">
            <el-col :span="4">
              <el-input size="small" placeholder="字段名" v-model="item.name"></el-input>
            </el-col>
            <el-col style="margin-left: 10px" :span="8">
              <el-input type="textarea" :autosize="{   minRows: 5,   maxRows: 5 }" size="small" placeholder="值" v-model="item.value"></el-input>
            </el-col>
            <el-col :span="2">
              <i class="el-icon-remove-outline" @click="removeCustomFields(a)"></i>
            </el-col>
          </el-row>
        </el-form-item>
      </div>
      <div v-if='"2" == createType'>
        <el-form-item key="name" :label="$lang.grouping_name" prop="name">
          <el-input size="small" :placeholder="$lang.please_enter_commodity_group_name" v-model="addGroupForm.name"></el-input>
        </el-form-item>
        <el-form-item :label="$lang.whether_to_hide">
          <el-radio :label="1" v-model="addGroupForm.hidden">{{ $lang.conceal }}</el-radio>
          <el-radio :label="0" v-model="addGroupForm.hidden">{{ $lang.no_conceal }}</el-radio>
          <div v-if="1 === addGroupForm.hidden" class="hideMsg">{{ $lang.conceal_hint }}</div>
        </el-form-item>
      </div>
      <el-form-item v-if='"2" == createType' label="自定义字段">
        <span slot="label"> 自定义字段 <el-popover placement="top-start" title="" width="200" trigger="hover"> 用于在模板引擎中输出使用，正常用不到 <i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
        <el-button type="primary" size="mini" @click="addCustomFields">添加</el-button>
        <el-row v-for="(item, a) in customfields" :key="a">
          <el-col :span="4">
            <el-input size="small" placeholder="字段名" v-model="item.name"></el-input>
          </el-col>
          <el-col style="margin-left: 10px" :span="4">
            <el-input size="small" placeholder="值" v-model="item.value"></el-input>
          </el-col>
          <el-col :span="2">
            <i class="el-icon-remove-outline" @click="removeCustomFields(a)"></i>
          </el-col>
        </el-row>
      </el-form-item>
      <el-form-item v-if="addGroupForm.id" :label="$lang.visit_url">
        <div v-clipboard="calcUrl(addGroupForm.id,addGroupForm.gid)" v-clipboard:success="copySuc">&#32;{{ calcUrl(addGroupForm.id, addGroupForm.gid) }}&#32;<span class="urlCopy"><i class="el-icon-copy-document"></i></span></div>
      </el-form-item>
    </el-form>
    <div class="dialog-footer" slot="footer">
      <el-button size="small" type="primary" :loading="btnLoading" @click="editGroupSubmit">{{ $lang.confirm }}</el-button>
      <el-button size="small" @click="groupDialogCancel">{{ $lang.cancel }}</el-button>
    </div>
  </el-dialog>
  <el-dialog :title="$lang.synchronous_operating_system" :visible="asyncOsDialog" @update:visible="asyncOsDialog = $event" @open="getOsList">
    <div class="tar mb-20">
      <el-button size="small" type="primary" :loading="btnLoading" :disabled="!asyncSelectedData.length" @click="asyncOsPost">{{ $lang.synchronous_operating_system }}</el-button>
    </div>
    <el-table ref="multipleTable" style="width: 100%" :data="asyncOsTableData" tooltip-effect="dark" height="450" row-key="pid" @selection-change="handleSelectionChange">
      <div slot="empty">
        <span v-if="!asyncOsTableData.length &amp;&amp; asyncOsTableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
        <span v-if="!(asyncOsTableData.length || asyncOsTableLoading)">{{ $lang.no_data }}</span>
      </div>
      <el-table-column type="selection" width="55" align="center"></el-table-column>
      <el-table-column prop="name" :label="$lang.commodity_name"></el-table-column>
      <el-table-column prop="type" :label="$lang.type" show-overflow-tooltip="" width="150" align="center">
        <template slot-scope="{ row: a }">
          <span>{{ "dcim" === a.type ? $lang.bare_metal : $lang.cube_cloud }}</span>
        </template>
      </el-table-column>
      <el-table-column prop="msg" :label="$lang.synchronization_results" show-overflow-tooltip="" align="center">
        <template slot-scope="{ row: a }">
          <span v-if="a.loading" class="el-icon-loading"></span>
          <span v-else>{{ a.msg || "-" }}</span>
        </template>
      </el-table-column>
    </el-table>
  </el-dialog>
</div>
</template>

<script>
// Baseline module 1cb9 in js/ProductServer~31ecd969.6ab821f9.js:1:718
export default function (e, t, r) {
  "use strict";

  // @include ./latest-query.js
  // @include ./product-server/product-dialogs.js

  r.r(t);
  var a = __adminRender0,
    n = __adminStaticRenderFns0,
    o = (r("99af"), r("4de4"), r("c740"), r("4160"), r("fb6a"), r("b0c0"), r("ac1f"), r("841c"), r("1276"), r("159b"), r("5530")),
    i = r("2909"),
    c = r("f421"),
    u = r("6a8e"),
    l = r("aa47"),
    d = r("2118"),
    batchClient = r("a27e"),
    p = {
      inject: ["reload"],
      components: {CatalogPublicationSettings: r("catalog-publication-settings").default},
      metaInfo: {
        title: window.zjmf_cw_lang.commodity_management
      },
      // @include ./product-server/catalog-state.js
      methods: {
        // @include ./product-server/batch-edit.js
        // @include ./product-server/custom-fields-domains-images-and-stock.js
        // @include ./product-server/catalog-list-and-groups.js
        // @include ./product-server/manage-products.js
        ...productDialogMethods({
          createProduct: c["c"],
          duplicateProduct: c["h"],
          fetchCopySourceProducts: u["f"]
        }),
        // @include ./product-server/catalog-sort.js
        // @include ./product-server/group-editor.js
        // @include ./product-server/operating-systems.js
        handleCreateTypeChange: function (e) {
          1 == this.createType && this.$refs[e].clearValidate("name");
        }
      },
      watch: {
        "search.keywords": {
          handler: function () {
            if (this.batchSaving) return;
            this.clearBatchSelection();
            this.batchDialogVisible = false;
            cancelLatestQuery(this, "productList");
            this.tableLoading = true;
            clearTimeout(this.search.timer);
            this.search.timer = setTimeout(() => {
              this.search.timer = null;
              this.getData();
            }, 200);
          },
          deep: !0
        }
      },
      created: function () {
        var e = location.href.split("searchObj")[1] ? this.$arrangeUrl(encodeURI(location.href.split("searchObj")[1])) : void 0;
        if (e) for (var t in JSON.parse(e)) this.search[t] = JSON.parse(e)[t];
        this.getData();
      },
      beforeDestroy() {
        clearTimeout(this.search.timer);
        cancelLatestQueries(this);
      },
      mounted: function () {
        this.rowDrag();
      },
      computed: {
        // @include ./product-server/batch-selection.js
        photoList: function () {
          var e = this,
            t = this.photos.concat(),
            r = t.findIndex(function (t) {
              return t === e.now;
            });
          if (r > -1) {
            var a = t.slice(0, r),
              n = t.slice(r);
            t = [].concat(Object(i["a"])(n), Object(i["a"])(a));
          }
          return t;
        }
      }
    },
    m = p,
    f = (r("bf45"), r("2877")),
    g = Object(f["a"])(m, a, n, !1, null, "43afaf0e", null);
  t["default"] = g.exports;
}
</script>

<style scoped data-scope="data-v-43afaf0e">
.productserver_table {
  margin: 10px 0;
}
::v-deep .el-table__expanded-cell {
  padding: 10px;
}
@media screen and (max-width:600px) {
  .productserver_header::v-deep .el-button {
    padding: 12px 5px;
  }
  ::v-deep .el-dialog {
    width: 90% !important;
  }
}
::v-deep .el-table__expand-icon {
  float: right;
}
::v-deep .el-table__placeholder {
  width: 0;
}
::v-deep .el-table td {
  height: 25px !important;
  padding: 0 !important;
}
::v-deep .el-table .not_first_group {
  background: #f9f9fb;
}
::v-deep .el-table .not_first_group td {
  padding: 0 !important;
}
::v-deep .el-table--enable-row-hover .el-table__body tr:hover>td .cursor-grabbing {
  opacity: 1 !important;
}
::v-deep .el-table__expand-icon--expanded {
  color: #2c67ee !important;
}
::v-deep .hearder_row_class {
  background: #dbe1ed !important;
  font-size: 14px;
}
::v-deep .hearder_row_class th {
  background-color: #dbe1ed !important;
  text-align: center;
  height: 35px;
}
::v-deep .el-table thead {
  color: #666;
}
::v-deep .el-table__expand-icon:after {
  content: "";
  width: 1400px;
  height: 1400px;
  position: absolute;
  top: 0;
  right: 0;
}
::v-deep .el-dialog__body {
  padding-top: 0;
}
.color-999 {
  color: #999;
}
.order_page_img {
  width: 600px;
}
.hideMsg {
  line-height: 15px;
}
.urlCopy {
  display: -webkit-inline-box;
  display: -ms-inline-flexbox;
  display: inline-flex;
  margin-left: 10px;
  cursor: pointer;
  -webkit-transition: all .2s ease;
  transition: all .2s ease;
}
.urlCopy:hover {
  color: #2c67ee;
}
@media screen and (max-width:725px) {
  .order_page_img {
    width: 260px;
  }
}
.el-icon-remove-outline {
  margin-left: 10px;
  cursor: pointer;
  font-size: 18px;
  padding-top: 10px;
}
</style>
