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
// @include ./SmsTemplateIndex/sms-template-management.js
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
