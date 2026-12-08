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

  r.r(t);
  var a = __adminRender0,
    n = __adminStaticRenderFns0,
    o = (r("99af"), r("4de4"), r("c740"), r("4160"), r("fb6a"), r("b0c0"), r("ac1f"), r("841c"), r("1276"), r("159b"), r("5530")),
    i = r("2909"),
    s = (r("96cf"), r("1da1")),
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
      data: function () {
        return {
          seniorFlag: !1,
          customfields: [],
          pTypeOptions: [],
          isUsed: null,
          originUrl: "",
          alias: "",
          bmVerifyLoding: !1,
          baseAdd: sessionStorage.getItem("domain"),
          now: "",
          photos: [r("a6ea"), r("baaf"), r("07c1")],
          tableLoading: !1,
          batchSelectedIds: [],
          batchDialogVisible: !1,
          batchSaving: !1,
          batchListRequest: 0,
          batchEnabled: {},
          batchValues: {},
          batchErrors: [],
          batchErrorMessage: "",
          batchFields: [
            {key: "allow_qty", label: "允许一次购买多数量", options: [{label: "开启", value: 1}, {label: "关闭", value: 0}]},
            {key: "hidden", label: "商品显示状态", options: [{label: "显示", value: 0}, {label: "隐藏", value: 1}]},
            {key: "is_truename", label: "购买需要实名认证", options: [{label: "开启", value: 1}, {label: "关闭", value: 0}]},
            {key: "is_bind_phone", label: "购买需要绑定手机", options: [{label: "开启", value: 1}, {label: "关闭", value: 0}]},
            {key: "clientscount", label: "单个客户最大购买数量"},
            {key: "clientscount_rule", label: "购买数量计算规则", options: [{label: "账户中任意状态的产品数量", value: 0}, {label: "账户中激活状态的产品数量", value: 1}]},
            {key: "cancel_control", label: "允许客户申请停用", options: [{label: "允许", value: 1}, {label: "禁止", value: 0}]},
            {key: "catalog_publication", label: "公开介绍（SEO/GEO）", defaultValue: 1, options: [{label: "开启（同时开启所属分组）", value: 1}, {label: "关闭（仅所选商品）", value: 0}]}
          ],
          search: {
            keywords: "",
            timer: null
          },
          tableData: [],
          expandRows: [],
          addProductDialog: !1,
          formData: {
            productname: void 0,
            type: void 0,
            gid: void 0,
            ptype: void 0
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
            }],
            ptype: [{
              required: !0,
              message: this.$lang.please_select_member_center_navigation_classification,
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
          btnLoading: !1,
          addGroupVis: !1,
          addGroupForm: {
            publication: undefined,
            type: 1,
            name: "",
            headline: "",
            tagline: "",
            order_frm_tpl: void 0,
            tpl_type: "default",
            hidden: 0,
            id: void 0,
            gid: void 0,
            alias: "",
            is_upstream: "",
            zjmf_api_id: ""
          },
          cart_themes: [],
          addGroupFormRules: {
            name: [{
              required: !0,
              message: this.$lang.please_enter_a_group_name,
              trigger: "blur"
            }],
            gid: [{
              required: !0,
              message: this.$lang.please_select_the_first_level_group,
              trigger: "change"
            }]
          },
          createType: "1",
          firstGroups: [],
          asyncOsDialog: !1,
          asyncOsTableLoading: !1,
          asyncOsTableData: [],
          asyncSelectedData: []
        };
      },
      methods: {
        batchLeafIds: function (rows) {
          var ids = [];
          function visit(row) {
            var children = row.groups || row.products || row.children;
            if (Array.isArray(children)) {
              children.forEach(visit);
            } else {
              var id = Number(row.id);
              if (Number.isInteger(id) && id > 0 && ids.indexOf(id) === -1) ids.push(id);
            }
          }
          (rows || []).forEach(visit);
          return ids;
        },
        batchRowKey: function (row) {
          return (row.groups ? "first-" : row.products ? "group-" : "product-") + row.id;
        },
        batchRowState: function (row) {
          var selected = this.batchSelectedIds;
          var ids = this.batchLeafIds([row]);
          var count = ids.filter(function (id) { return selected.indexOf(id) !== -1; }).length;
          return {checked: ids.length > 0 && count === ids.length, indeterminate: count > 0 && count < ids.length, empty: ids.length === 0};
        },
        clearBatchSelection: function () {
          if (!this.batchSaving) this.batchSelectedIds = [];
        },
        batchSelectAll: function () {
          if (!this.batchBusy) this.batchSelectedIds = this.batchProductIds.slice();
        },
        batchToggleAll: function (checked) {
          if (this.batchBusy) return;
          this.batchSelectedIds = checked ? this.batchProductIds.slice() : [];
        },
        batchInvert: function () {
          if (this.batchBusy) return;
          var selected = this.batchSelectedIds;
          this.batchSelectedIds = this.batchProductIds.filter(function (id) { return selected.indexOf(id) === -1; });
        },
        batchToggleRow: function (row, checked) {
          if (this.batchBusy) return;
          var ids = this.batchLeafIds([row]);
          var selected = this.batchSelectedIds.filter(function (id) { return ids.indexOf(id) === -1; });
          this.batchSelectedIds = checked ? selected.concat(ids) : selected;
        },
        openBatchEdit: function () {
          if (this.batchBusy || !this.batchSelectedIds.length) return;
          var enabled = {}, values = {};
          this.batchFields.forEach(function (field) { enabled[field.key] = false; values[field.key] = field.defaultValue === undefined ? 0 : field.defaultValue; });
          this.batchEnabled = enabled;
          this.batchValues = values;
          this.batchErrors = [];
          this.batchErrorMessage = "";
          this.batchDialogVisible = true;
        },
        batchBeforeClose: function (done) {
          if (!this.batchSaving) done();
        },
        submitBatchEdit: async function () {
          if (!this.batchCanSubmit) return;
          var changes = {}, self = this;
          this.batchFields.forEach(function (field) {
            if (self.batchEnabled[field.key]) changes[field.key] = self.batchValues[field.key];
          });
          var payload = {ids: this.batchSelectedIds.slice().sort(function (a, b) { return a - b; }), changes: changes};
          this.batchSaving = true;
          this.batchErrors = [];
          this.batchErrorMessage = "";
          try {
            var response = await Object(batchClient["a"])({url: "batch_edit_product", method: "post", data: payload, localStatuses: [401, 406]});
            var data = response.data;
            if (data.status !== 200) {
              this.batchErrorMessage = data.msg || "批量修改失败，请检查后重试";
              this.batchErrors = Array.isArray(data.data && data.data.invalid_products) ? data.data.invalid_products : [];
              return;
            }
            this.batchSaving = false;
            this.batchDialogVisible = false;
            this.clearBatchSelection();
            this.$message.success("已修改 " + Number(data.data.updated_count) + " 个商品");
            await this.getData();
          } catch (error) {
            this.batchErrorMessage = error.response && error.response.data && error.response.data.msg || "请求失败，请稍后重试";
          } finally {
            this.batchSaving = false;
          }
        },
        addCustomFields: function () {
          this.customfields.push({
            name: "",
            value: ""
          });
        },
        removeCustomFields: function (e) {
          this.customfields = this.customfields.filter(function (t, r) {
            return r != e;
          });
        },
        bmVerify: function () {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function t() {
            var r, a, n;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  if (!e.addGroupForm.alias) {
                    t.next = 10;
                    break;
                  }
                  return e.bmVerifyLoding = !0, r = {}, r = "1" == e.createType ? {
                    alias: e.addGroupForm.alias,
                    id: e.addGroupForm.id
                  } : {
                    alias: e.addGroupForm.alias
                  }, t.next = 6, Object(u["a"])(r);
                case 6:
                  a = t.sent, n = a.data, 200 !== n.status ? e.$message.error(n.msg) : (e.isUsed = n.data, e.bmVerifyLoding = !1), e.bmVerifyLoding = !1;
                case 10:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        copySuc: function () {
          this.$message.success(this.$lang.copu_success);
        },
        calcUrl: function (e, t) {
          var r = this.baseAdd + "/cart?",
            a = "";
          return e && (a += "gid=" + e), t && (a += a ? "&first_gid=" + t : "first_gid=" + t), r + a;
        },
        photoListFunc: function () {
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
        },
        saveClickPicSrc: function (e) {
          this.now = e;
        },
        editStockHandleClick: function (e) {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function r() {
            var a, n;
            return regeneratorRuntime.wrap(function (r) {
              while (1) switch (r.prev = r.next) {
                case 0:
                  return e.loading = !0, r.next = 3, Object(c["r"])({
                    id: e.id,
                    qty: e.newQty
                  });
                case 3:
                  a = r.sent, n = a.data, e.loading = !1, 200 !== n.status ? t.$message.error(n.msg) : (t.$message.success(n.msg), e.editStock = !1);
                case 7:
                case "end":
                  return r.stop();
              }
            }, r);
          }))();
        },
        getData: function (e) {
          if (this.batchSaving) return Promise.resolve();
          this.clearBatchSelection();
          this.batchDialogVisible = false;
          var requestId = ++this.batchListRequest;
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function r() {
            var a, n;
            return regeneratorRuntime.wrap(function (r) {
              while (1) switch (r.prev = r.next) {
                case 0:
                  return t.$urlUpdate(t.search, location.href, t.$route.query), t.tableLoading = !0, r.next = 4, Object(c["x"])({
                    keywords: t.search.keywords
                  });
                case 4:
                  a = r.sent, n = a.data;
                  if (requestId !== t.batchListRequest) return r.abrupt("return", !1);
                  if (t.tableLoading = !1, 200 === n.status) {
                    r.next = 9;
                    break;
                  }
                  return r.abrupt("return", !1);
                case 9:
                  t.expandRows = [], (n.data || []).forEach(function (r) {
                    r.children = r.groups, r.guid = Object(d["a"])(), t.expandRows.push(r.guid), (r.groups || []).forEach(function (a) {
                      a.children = a.products, a.guid = Object(d["a"])(), (r.groups.length <= 15 || a.id === e) && t.expandRows.push(a.guid), (a.products || []).forEach(function (e) {
                        e.guid = Object(d["a"])(), e.newQty = e.qty, e.editStock = !1, e.loading = !1;
                      });
                    });
                  }), t.tableData = n.data;
                case 12:
                case "end":
                  return r.stop();
              }
            }, r);
          }))();
        },
        tableRowClassName: function (e) {
          var t = e.row;
          e.rowIndex;
          if (!t.groups) return "not_first_group";
        },
        headerRowClassName: function () {
          return "hearder_row_class";
        },
        editGroup: function (e) {
          this.originUrl = window.location.origin + "/buy/", this.createType = e.groups ? "2" : "1", this.addGroupForm.id = e.id, this.addGroupForm.gid = e.gid || void 0, this.addGroupVis = !0;
        },
        deleteGroup: function (e) {
          var t = this;
          e.groups ? this.$confirm(this.$lang.forever_del_one_group, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(Object(s["a"])(regeneratorRuntime.mark(function r() {
            var a, n;
            return regeneratorRuntime.wrap(function (r) {
              while (1) switch (r.prev = r.next) {
                case 0:
                  return r.next = 2, Object(c["i"])({
                    id: e.id
                  });
                case 2:
                  a = r.sent, n = a.data, 200 !== n.status ? t.$message.error(n.msg) : (t.$message.success(n.msg), t.getData());
                case 5:
                case "end":
                  return r.stop();
              }
            }, r);
          }))).catch(function () {}) : this.$confirm(this.$lang.delete_item_group_confirm, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(Object(s["a"])(regeneratorRuntime.mark(function r() {
            var a, n;
            return regeneratorRuntime.wrap(function (r) {
              while (1) switch (r.prev = r.next) {
                case 0:
                  return r.next = 2, Object(c["l"])(e.id);
                case 2:
                  a = r.sent, n = a.data, 200 !== n.status ? t.$message.error(n.msg) : (t.$message.success(n.msg), t.getData());
                case 5:
                case "end":
                  return r.stop();
              }
            }, r);
          }))).catch(function () {});
        },
        goToEditProduct: function (e) {
          this.$router.push({
            path: "/edit-product",
            query: {
              id: e.id,
              prePage: e.type
            }
          });
        },
        deleteProduct: function (e) {
          var t = this;
          this.$confirm(this.$lang.delete_the_goods_confirm, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(Object(s["a"])(regeneratorRuntime.mark(function r() {
            var a, n;
            return regeneratorRuntime.wrap(function (r) {
              while (1) switch (r.prev = r.next) {
                case 0:
                  return r.next = 2, Object(c["m"])(e);
                case 2:
                  a = r.sent, n = a.data, 200 !== n.status ? t.$message.error(n.msg) : (t.$message.success(n.msg), t.getData());
                case 5:
                case "end":
                  return r.stop();
              }
            }, r);
          }))).catch(function () {});
        },
        goToAddGroup: function () {
          this.originUrl = window.location.origin + "/buy/", this.addGroupVis = !0;
        },
        showAddProduct: function (e) {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function r() {
            var a, n, o;
            return regeneratorRuntime.wrap(function (r) {
              while (1) switch (r.prev = r.next) {
                case 0:
                  return e && (t.formData.gid = e.id), r.next = 3, Object(c["s"])({
                    type: 1
                  });
                case 3:
                  if (a = r.sent, n = a.data, 200 === n.status) {
                    r.next = 7;
                    break;
                  }
                  return r.abrupt("return", !1);
                case 7:
                  for (o in t.gidOptions = n.data.groupdata, t.typeOptions = [], n.data.type) t.typeOptions.push({
                    value: o,
                    label: n.data.type[o]
                  }), t.pTypeOptions = n.data.ptype;
                  t.addProductDialog = !0;
                case 11:
                case "end":
                  return r.stop();
              }
            }, r);
          }))();
        },
        submitForm: function () {
          var e = this;
          this.$refs.addProductRef.validate(function () {
            var t = Object(s["a"])(regeneratorRuntime.mark(function t(r) {
              var a, n;
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (!r) {
                      t.next = 10;
                      break;
                    }
                    return e.btnLoading = !0, t.next = 4, Object(c["c"])(e.formData);
                  case 4:
                    a = t.sent, n = a.data, 200 !== n.status ? e.$message.error(n.msg) : (e.productId = n.id, e.$message({
                      type: "success",
                      message: e.$lang.successfully_added
                    }), e.addProductDialog = !1, e.$refs.addProductRef.resetFields(), e.$router.push({
                      path: "/edit-product",
                      query: {
                        id: e.productId
                      }
                    })), e.btnLoading = !1, t.next = 11;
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
        cancelAdd: function () {
          this.addProductDialog = !1, this.$refs.addProductRef.resetFields();
        },
        showCopyProduct: function () {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function t() {
            var r, a;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.copyProductDialog = !0, t.next = 3, Object(u["f"])();
                case 3:
                  if (r = t.sent, a = r.data, 200 === a.status) {
                    t.next = 8;
                    break;
                  }
                  return e.$message.error(a.msg), t.abrupt("return");
                case 8:
                  e.existingproductOptions = a.client_groups;
                case 9:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        cancelCopy: function () {
          this.copyProductDialog = !1, this.$refs.copyProductFormRef.resetFields();
        },
        copyProduct: function () {
          var e = this;
          this.$refs.copyProductFormRef.validate(function () {
            var t = Object(s["a"])(regeneratorRuntime.mark(function t(r) {
              var a, n;
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (!r) {
                      t.next = 10;
                      break;
                    }
                    return e.btnLoading = !0, t.next = 4, Object(c["h"])(e.copyProductFormData);
                  case 4:
                    a = t.sent, n = a.data, 200 !== n.status ? e.$message.error(n.msg) : (e.pid = n.pid, e.$message({
                      type: "success",
                      message: n.msg
                    }), e.copyProductDialog = !1, e.$refs.copyProductFormRef.resetFields(), e.$router.push({
                      path: "/edit-product",
                      query: {
                        id: e.pid
                      }
                    })), e.btnLoading = !1, t.next = 11;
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
        closeCopy: function () {
          this.$refs.copyProductFormRef.resetFields();
        },
        closeAdd: function () {
          this.$refs.addProductRef.resetFields();
        },
        rowDrag: function () {
          var e = this,
            t = document.querySelector(".el-table__body-wrapper tbody");
          setTimeout(function () {
            l["a"].create(t, {
              animation: 500,
              handle: ".el-icon-rank",
              onStart: function () { e.clearBatchSelection(); },
              onMove: function () { return !e.batchBusy; },
              onEnd: function () {
                var t = Object(s["a"])(regeneratorRuntime.mark(function t(r) {
                  var a, n, o, i, s, c, u;
                  return regeneratorRuntime.wrap(function (t) {
                    while (1) switch (t.prev = t.next) {
                      case 0:
                        if (a = [], (e.tableData || []).forEach(function (e) {
                          a.push(e), (e.children || []).forEach(function (e) {
                            a.push(e), (e.children || []).forEach(function (e) {
                              a.push(e);
                            });
                          });
                        }), n = a[r.oldIndex], o = a[r.newIndex], r.newIndex !== r.oldIndex) {
                          t.next = 6;
                          break;
                        }
                        return t.abrupt("return", !1);
                      case 6:
                        if (!(r.newIndex > r.oldIndex)) {
                          t.next = 52;
                          break;
                        }
                        if (o = a[r.newIndex], !n.groups) {
                          t.next = 28;
                          break;
                        }
                        if (!o.groups) {
                          t.next = 13;
                          break;
                        }
                        e.firstGroupSortApi(n.id, o.id), t.next = 26;
                        break;
                      case 13:
                        if (!o.products) {
                          t.next = 20;
                          break;
                        }
                        if (n.id !== o.gid) {
                          t.next = 17;
                          break;
                        }
                        return e.getData(), t.abrupt("return", !1);
                      case 17:
                        e.firstGroupSortApi(n.id, o.gid), t.next = 26;
                        break;
                      case 20:
                        if (i = 0, (e.tableData || []).forEach(function (e) {
                          (e.groups || []).forEach(function (e) {
                            o.gid === e.id && (i = e.gid);
                          });
                        }), n.id !== i) {
                          t.next = 25;
                          break;
                        }
                        return e.getData(), t.abrupt("return", !1);
                      case 25:
                        e.firstGroupSortApi(n.id, i);
                      case 26:
                        t.next = 52;
                        break;
                      case 28:
                        if (!n.products) {
                          t.next = 45;
                          break;
                        }
                        if (!o.groups) {
                          t.next = 33;
                          break;
                        }
                        e.proGroupSortApi(n.id, n.gid, 0, o.id), t.next = 43;
                        break;
                      case 33:
                        if (!o.products) {
                          t.next = 37;
                          break;
                        }
                        e.proGroupSortApi(n.id, n.gid, o.id, o.gid), t.next = 43;
                        break;
                      case 37:
                        if (n.id !== o.gid) {
                          t.next = 40;
                          break;
                        }
                        return e.getData(), t.abrupt("return", !1);
                      case 40:
                        s = 0, (e.tableData || []).forEach(function (e) {
                          (e.groups || []).forEach(function (e) {
                            o.gid === e.id && (s = e.gid);
                          });
                        }), e.proGroupSortApi(n.id, n.gid, o.gid, s);
                      case 43:
                        t.next = 52;
                        break;
                      case 45:
                        if (!o.groups) {
                          t.next = 51;
                          break;
                        }
                        return e.$message.warning(e.$lang.please_drag_correct_group), e.getData(), t.abrupt("return", !1);
                      case 51:
                        o.products ? e.proSortApi(n.id, n.gid, 0, o.id) : e.proSortApi(n.id, n.gid, o.id, o.gid);
                      case 52:
                        if (!(r.newIndex < r.oldIndex)) {
                          t.next = 86;
                          break;
                        }
                        if (0 !== r.newIndex) {
                          t.next = 70;
                          break;
                        }
                        if (o = {
                          id: 0,
                          gid: 0
                        }, !n.groups) {
                          t.next = 59;
                          break;
                        }
                        e.firstGroupSortApi(n.id, o.id), t.next = 68;
                        break;
                      case 59:
                        if (!n.products) {
                          t.next = 65;
                          break;
                        }
                        return e.$message.warning(e.$lang.please_drag_correct_group), e.getData(), t.abrupt("return", !1);
                      case 65:
                        return e.$message.warning(e.$lang.please_drag_correct_group), e.getData(), t.abrupt("return", !1);
                      case 68:
                        t.next = 86;
                        break;
                      case 70:
                        if (o = a[r.newIndex - 1], !n.groups) {
                          t.next = 75;
                          break;
                        }
                        o.groups ? e.firstGroupSortApi(n.id, o.id) : o.products ? e.firstGroupSortApi(n.id, o.gid) : (c = 0, (e.tableData || []).forEach(function (e) {
                          (e.groups || []).forEach(function (e) {
                            o.gid === e.id && (c = e.gid);
                          });
                        }), e.firstGroupSortApi(n.id, c)), t.next = 86;
                        break;
                      case 75:
                        if (!n.products) {
                          t.next = 79;
                          break;
                        }
                        o.groups ? e.proGroupSortApi(n.id, n.gid, 0, o.id) : o.products ? e.proGroupSortApi(n.id, n.gid, o.id, o.gid) : (u = 0, (e.tableData || []).forEach(function (e) {
                          (e.groups || []).forEach(function (e) {
                            o.gid === e.id && (u = e.gid);
                          });
                        }), e.proGroupSortApi(n.id, n.gid, o.gid, u)), t.next = 86;
                        break;
                      case 79:
                        if (!o.groups) {
                          t.next = 85;
                          break;
                        }
                        return e.$message.warning(e.$lang.please_drag_correct_group), e.getData(), t.abrupt("return", !1);
                      case 85:
                        o.products ? e.proSortApi(n.id, n.gid, 0, o.id) : e.proSortApi(n.id, n.gid, o.id, o.gid);
                      case 86:
                      case "end":
                        return t.stop();
                    }
                  }, t);
                }));
                function r(e) {
                  return t.apply(this, arguments);
                }
                return r;
              }()
            });
          }, 500);
        },
        proSortApi: function (e, t, r, a) {
          var n = this;
          return Object(s["a"])(regeneratorRuntime.mark(function o() {
            var i, s, u;
            return regeneratorRuntime.wrap(function (o) {
              while (1) switch (o.prev = o.next) {
                case 0:
                  return i = {
                    pid: e,
                    gid: t,
                    pre_pid: r,
                    current_gid: a
                  }, o.next = 3, Object(c["F"])(i);
                case 3:
                  s = o.sent, u = s.data, 200 !== u.status ? n.$message.error(u.msg) : (n.$message.success(u.msg), n.getData(t));
                case 6:
                case "end":
                  return o.stop();
              }
            }, o);
          }))();
        },
        proGroupSortApi: function (e, t, r, a) {
          var n = this;
          return Object(s["a"])(regeneratorRuntime.mark(function o() {
            var i, s, u;
            return regeneratorRuntime.wrap(function (o) {
              while (1) switch (o.prev = o.next) {
                case 0:
                  return i = {
                    pid: e,
                    gid: t,
                    pre_pid: r,
                    current_gid: a
                  }, o.next = 3, Object(c["E"])(i);
                case 3:
                  s = o.sent, u = s.data, 200 !== u.status ? n.$message.error(u.msg) : (n.$message.success(u.msg), n.getData());
                case 6:
                case "end":
                  return o.stop();
              }
            }, o);
          }))();
        },
        firstGroupSortApi: function (e, t) {
          var r = this;
          return Object(s["a"])(regeneratorRuntime.mark(function a() {
            var n, o, i;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return n = {
                    gid: e,
                    pre_gid: t
                  }, a.next = 3, Object(c["D"])(n);
                case 3:
                  o = a.sent, i = o.data, 200 !== i.status ? r.$message.error(i.msg) : (r.$message.success(i.msg), r.getData());
                case 6:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        getGroupDialogData: function () {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function t() {
            var r, a, n, o, i, s;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  if (!e.addGroupForm.id) {
                    t.next = 27;
                    break;
                  }
                  if ("1" != e.createType) {
                    t.next = 14;
                    break;
                  }
                  return t.next = 4, Object(c["w"])(e.addGroupForm.id);
                case 4:
                  if (r = t.sent, a = r.data, 200 === a.status) {
                    t.next = 8;
                    break;
                  }
                  return t.abrupt("return", !1);
                case 8:
                  e.addGroupForm = a.data.productgroup, e.customfields = a.data.productgroup.customfields, e.firstGroups = a.data.firstGroups, e.cart_themes = a.data.cart_themes, t.next = 25;
                  break;
                case 14:
                  return t.next = 16, Object(c["o"])({
                    id: e.addGroupForm.id
                  });
                case 16:
                  if (n = t.sent, o = n.data, 200 === o.status) {
                    t.next = 20;
                    break;
                  }
                  return t.abrupt("return", !1);
                case 20:
                  e.addGroupForm.name = o.data.productfirstgroup.name, e.addGroupForm.hidden = o.data.productfirstgroup.hidden, e.addGroupForm.is_upstream = o.data.productfirstgroup.is_upstream, e.addGroupForm.zjmf_api_id = o.data.productfirstgroup.zjmf_api_id, e.customfields = o.data.productfirstgroup.customfields || [];
                case 25:
                  t.next = 36;
                  break;
                case 27:
                  return t.next = 29, Object(c["w"])();
                case 29:
                  if (i = t.sent, s = i.data, 200 === s.status) {
                    t.next = 33;
                    break;
                  }
                  return t.abrupt("return", !1);
                case 33:
                  e.firstGroups = s.data.firstGroups, e.addGroupForm.gid = s.data.firstGroups.length ? s.data.firstGroups[0].id : void 0, e.cart_themes = s.data.cart_themes;
                case 36:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        editGroupSubmit: function () {
          var e = this;
          this.$refs.addGroupFormRef.validate(function () {
            var t = Object(s["a"])(regeneratorRuntime.mark(function t(r) {
              var a, n, i, s, u, l;
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (r) {
                      t.next = 2;
                      break;
                    }
                    return t.abrupt("return", !1);
                  case 2:
                    if ("1" != e.createType) {
                      t.next = 14;
                      break;
                    }
                    return "default" === e.addGroupForm.tpl_type && (e.addGroupForm.order_frm_tpl = "default"), a = Object(o["a"])({}, e.addGroupForm, {
                      customfields: e.customfields
                    }), e.btnLoading = !0, t.next = 8, Object(c["p"])(a);
                  case 8:
                    n = t.sent, i = n.data, 200 !== i.status ? e.$message.error(i.msg) : (e.getData(), e.$message.success(i.msg), e.addGroupVis = !1), e.btnLoading = !1, t.next = 22;
                    break;
                  case 14:
                    return s = Object(o["a"])({}, e.addGroupForm, {
                      customfields: e.customfields
                    }), e.btnLoading = !0, t.next = 18, Object(c["B"])(s);
                  case 18:
                    u = t.sent, l = u.data, 200 !== l.status ? e.$message.error(l.msg) : (e.getData(), e.$message.success(l.msg), e.addGroupVis = !1), e.btnLoading = !1;
                  case 22:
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
        groupDialogCancel: function () {
          this.addGroupVis = !1;
        },
        addGroupClose: function (e) {
          this.addGroupForm.publication = undefined;
          this.addGroupForm.headline = void 0, this.addGroupForm.tagline = void 0, this.addGroupForm.alias = void 0, this.seniorFlag = !1, this.addGroupForm.alias = "", this.isUsed = null, this.bmVerifyLoding = !1, this.createType = "1", this.addGroupForm.id = void 0, this.customfields = [], this.addGroupForm.name = "", this.$refs["addGroupFormRef"].resetFields(), this.$refs.addGroupFormRef.clearValidate(), this.addGroupForm.is_upstream = "", this.addGroupForm.zjmf_api_id = "";
        },
        getOsList: function () {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function t() {
            var r, a;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.asyncOsTableLoading = !0, t.next = 3, Object(c["f"])();
                case 3:
                  r = t.sent, a = r.data, e.asyncOsTableLoading = !1, 200 !== a.status ? e.$message.error(a.msg) : ((a.products || []).forEach(function (e) {
                    e.loading = !1, e.status = 200, e.msg = "";
                  }), e.asyncOsTableData = a.products);
                case 7:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        handleSelectionChange: function (e) {
          this.asyncSelectedData = e;
        },
        asyncOsPost: function () {
          var e = this;
          (this.asyncSelectedData || []).forEach(function (t) {
            e.OsPostApi(t);
          });
        },
        OsPostApi: function (e) {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function r() {
            var a, n;
            return regeneratorRuntime.wrap(function (r) {
              while (1) switch (r.prev = r.next) {
                case 0:
                  return t.btnLoading = !0, e.loading = !0, r.next = 4, Object(c["g"])(e.pid);
                case 4:
                  a = r.sent, n = a.data, t.btnLoading = !1, e.loading = !1, e.msg = n.msg, e.status = n.status;
                case 10:
                case "end":
                  return r.stop();
              }
            }, r);
          }))();
        },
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
            this.batchListRequest++;
            this.tableLoading = true;
            var e = this;
            this.search.timer && clearTimeout(this.search.timer), this.search.timer = setTimeout(function () {
              e.getData();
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
      mounted: function () {
        this.rowDrag();
      },
      computed: {
        batchBusy: function () {
          return this.batchSaving || this.tableLoading;
        },
        batchProductIds: function () {
          return this.batchLeafIds(this.tableData);
        },
        batchAllSelected: function () {
          return this.batchProductIds.length > 0 && this.batchProductIds.every(function (id) { return this.batchSelectedIds.indexOf(id) !== -1; }, this);
        },
        batchPartSelected: function () {
          return this.batchSelectedIds.length > 0 && !this.batchAllSelected;
        },
        batchCanSubmit: function () {
          var fields = this.batchFields.filter(function (field) { return this.batchEnabled[field.key]; }, this);
          return !this.batchBusy && this.batchSelectedIds.length > 0 && fields.length > 0 && fields.every(function (field) {
            var value = this.batchValues[field.key];
            return field.key === "clientscount" ? Number.isInteger(value) && value >= 0 && value <= 2147483647 : value === 0 || value === 1;
          }, this);
        },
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
