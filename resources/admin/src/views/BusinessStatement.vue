<template>
<div class="statement custom-tabs">
  <el-tabs @tab-click="tabsSearch" v-model="typeTabActive">
    <el-tab-pane v-for="(e, t) in typeOptions" :key="t" :label="e.label" :name="e.value"></el-tab-pane>
  </el-tabs>
  <h5 class="mt-0">{{ $lang.transaction_stream_water_hint }}</h5>
  <div class="features_warpper">
    <el-button size="small" :loading="flowloading" @click="changeFlowArea">{{ $lang.add_transaction_stream_water }}</el-button>
    <el-button size="small" @click="changeSearchArea">&#32;{{ searchArea ? $lang.pack_up_the_search : $lang.advanced_search }}&#32;</el-button>
  </div>
  <div style="margin-top: 15px">
    <transition name="el-zoom-in-top">
      <template v-if="searchArea">
        <el-form ref="elForm" class="unfold-search mt-10 mb-20" inline="" :model="search" label-width="100px">
          <el-form-item :label="$lang.show" prop="show">
            <el-select :style='{   width: "160px" }' size="small" clearable="" v-model="search.show">
              <el-option v-for="(e, t) in showOptions" :key="t" :label="e.label" :value="e.value" :disabled="e.disabled"></el-option>
            </el-select>
          </el-form-item>
          <el-form-item :label="$lang.describe" prop="description">
            <el-input :style='{   width: "160px" }' size="small" :placeholder="$lang.enter_describe" clearable="" @keyup.enter.native="getTableData" v-model="search.description"></el-input>
          </el-form-item>
          <el-form-item :label="$lang.sum" prop="amount">
            <el-input :style='{   width: "160px" }' size="small" :placeholder="$lang.please_enter_sum" clearable="" @keyup.enter.native="getTableData" v-model="search.amount"></el-input>
          </el-form-item>
          <el-form-item :label="$lang.payment_account_number" prop="trans_id">
            <el-input :style='{   width: "160px" }' size="small" :placeholder="$lang.please_enter_payment_account_number" clearable="" @keyup.enter.native="getTableData" v-model="search.trans_id"></el-input>
          </el-form-item>
          <el-form-item :label="$lang.start_time" prop="start_time">
            <el-date-picker :style='{   width: "180px" }' size="small" type="datetime" :placeholder="$lang.select_start_time" clearable="" v-model="search.start_time"></el-date-picker>
          </el-form-item>
          <el-form-item :label="$lang.end_time" prop="end_time">
            <el-date-picker :style='{   width: "180px" }' size="small" type="datetime" :placeholder="$lang.select_end_time" clearable="" v-model="search.end_time"></el-date-picker>
          </el-form-item>
          <el-form-item :label="$lang.payment_mode" prop="gateway">
            <el-select :style='{   width: "160px" }' size="small" :placeholder="$lang.select_payment" clearable="" v-model="search.gateway">
              <el-option v-for="(e, t) in paymentOptions" :key="t" :label="e.title" :value="e.name"></el-option>
            </el-select>
          </el-form-item>
          <el-form-item :label="$lang.sell" prop="sale_id">
            <el-select :style='{   width: "160px" }' size="small" :placeholder="$lang.select_sell" clearable="" v-model="search.sale_id">
              <el-option v-for="(e, t) in saleOptions" :key="t" :label="e.label" :value="e.value"></el-option>
            </el-select>
          </el-form-item>
          <el-form-item label=" ">
            <el-button size="mini" type="primary" :loading="btnLoading" @click="getTableData">{{ $lang.search }}</el-button>
            <el-button size="mini" @click="resetSearchForm">{{ $lang.empty }}</el-button>
          </el-form-item>
        </el-form>
      </template>
    </transition>
    <template v-if="flowArea">
      <el-row :gutter="100">
        <el-form ref="addForm" :model="addformData" :rules="addrules" label-width="85px">
          <el-col :xs="24" :span="12">
            <el-form-item :label="$lang.associated_with_user" :rules="[{   required: true }]">
              <el-autocomplete :style='{   width: "100%" }' :trigger-on-focus="true" size="small" :fetch-suggestions="querySearchAsync" :placeholder="$lang.enter_associated_with_user" @input="clearUid" @select="handleSelect" v-model="addformData.username">
                <template slot-scope="{ item: r }">
                  <el-row>
                    <el-col :span="24">
                      <span style="font-size: 14px">{{ r.username }}</span>
                      <span>{{ r.companyname ? " (" + r.companyname + ")" : "" }}</span>
                      <span>{{ r.id ? " - #" + r.id : "" }}</span>
                    </el-col>
                    <el-col style="margin-top: -10px" :span="24">
                      <span style="font-size: 12px; color: #999">{{ r.email }}</span>
                    </el-col>
                  </el-row>
                </template>
              </el-autocomplete>
            </el-form-item>
          </el-col>
          <el-col :xs="24" :span="12">
            <el-form-item :label="$lang.time" prop="pay_time">
              <el-date-picker :style='{   width: "100%" }' size="small" type="datetime" value-format="timestamp" :placeholder="$lang.select_time" clearable="" v-model="addformData.pay_time"></el-date-picker>
            </el-form-item>
          </el-col>
          <el-col :xs="24" :span="12">
            <el-form-item :label="$lang.describe" prop="description">
              <el-input :style='{   width: "100%" }' size="small" :placeholder="$lang.enter_describe" clearable="" v-model="addformData.description"></el-input>
            </el-form-item>
          </el-col>
          <el-col :xs="24" :span="12">
            <el-form-item :label="$lang.payment_account_number" prop="trans_id">
              <el-input :style='{   width: "100%" }' size="small" :placeholder="$lang.please_enter_payment_account_number" clearable="" v-model="addformData.trans_id"></el-input>
            </el-form-item>
          </el-col>
          <el-col :xs="24" :span="12">
            <el-form-item :label="$lang.bill_serial_number" prop="invoice_id">
              <el-select :style='{   width: "100%" }' size="small" :placeholder="$lang.select_bill_serial_number" filterable="" clearable="" v-model="addformData.invoice_id">
                <el-option v-for="(e, t) in invoiceOptions" :key="t" :label="e" :value="e"></el-option>
              </el-select>
            </el-form-item>
          </el-col>
          <el-col :xs="24" :span="12">
            <el-form-item :label="$lang.payment_term" prop="gateway">
              <el-select :style='{   width: "100%" }' size="small" :placeholder="$lang.select_payment_term" clearable="" v-model="addformData.gateway">
                <el-option v-for="(e, t) in gatewayOptions" :key="t" :label="e.title" :value="e.name" :disabled="e.disabled"></el-option>
              </el-select>
            </el-form-item>
          </el-col>
          <el-col :xs="24" :span="12">
            <el-form-item :label="$lang.income" prop="amount_in">
              <el-input-number :style='{   width: "100%" }' size="small" :controls="false" :precision="2" :placeholder="$lang.enter_income" clearable="" v-model="addformData.amount_in"></el-input-number>
            </el-form-item>
          </el-col>
          <el-col :xs="24" :span="12">
            <el-form-item :label="$lang.expenditure" prop="amount_out">
              <el-input-number :style='{   width: "100%" }' size="small" :controls="false" :precision="2" :placeholder="$lang.enter_expenditure" clearable="" v-model="addformData.amount_out"></el-input-number>
            </el-form-item>
          </el-col>
          <el-col :xs="24" :span="12">
            <el-form-item :label="$lang.currency_type" prop="currency">
              <el-select :style='{   width: "100%" }' size="small" :placeholder="$lang.select_currency_type" clearable="" v-model="addformData.currency">
                <el-option v-for="(e, t) in currencyOptions" :key="t" :label="e.code" :value="e.code" :disabled="e.disabled"></el-option>
              </el-select>
            </el-form-item>
          </el-col>
          <el-col :xs="24" :span="12">
            <el-form-item :label="$lang.advance" prop="refund">
              <el-checkbox true-label="1" false-label="0" v-model="addformData.refund">{{ $lang.add_to_user_balance }}&#32;</el-checkbox>
            </el-form-item>
          </el-col>
          <el-col class="tac" :span="24">
            <el-button size="small" type="primary" :loading="btnLoading" @click="addSubmitForm">{{ $lang.submit }}</el-button>
            <el-button size="small" @click="resetForm">{{ $lang.reset }}</el-button>
          </el-col>
        </el-form>
      </el-row>
    </template>
  </div>
  <el-table class="mt-20" style="width: 100%" :data="tableData" border="" @sort-change="sortChange">
    <div slot="empty">
      <span v-if="!tableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
      <span v-if="!(tableData.length || tableLoading)">{{ $lang.no_data }}</span>
    </div>
    <el-table-column :label="$lang.client_name" prop="username">
      <template slot-scope="t">
        <router-link :to='{   path: "/customer-view/abstract",   query: {     id: t.row.uid   } }'>
          <el-link @click="goToView(t.row.uid)">{{ t.row.username }}</el-link>
          <div :style='{   color: "#798494" }'>{{ t.row.companyname }}</div>
        </router-link>
      </template>
    </el-table-column>
    <el-table-column :label="$lang.time" prop="create_time" width="135" align="center">
      <template slot-scope="t">
        <span>{{ t.row.pay_time ? $moment(1e3 * t.row.pay_time).format("YYYY-MM-DD HH:mm") : "-" }}</span>
      </template>
    </el-table-column>
    <el-table-column :label="$lang.payment_term" prop="gateway"></el-table-column>
    <el-table-column :label="$lang.describe" prop="description"></el-table-column>
    <el-table-column :label="$lang.sum" prop="amount_in" sortable="">
      <template slot-scope="{ row: r }">
        <el-row>
          <el-col v-if="parseFloat(r.amount_in - r.amount_out) &gt; 0 || parseFloat(r.amount_in - r.amount_out) &lt; 0">&#32;{{ r.prefix }}{{ parseFloat(r.amount_in - r.amount_out).toFixed(2) }}{{ r.suffix }}&#32;</el-col>
          <el-col v-else-if="0 === parseFloat(r.amount_in - r.amount_out)">&#32;{{ r.prefix }}{{ parseFloat(r.amount_in).toFixed(2) }}{{ r.suffix }}&#32;</el-col>
        </el-row>
      </template>
    </el-table-column>
    <el-table-column :label="$lang.sell" prop="sale_id" width="110"></el-table-column>
    <el-table-column :label="$lang.serial_number" prop="trans_id" width="280">
      <template slot-scope="{ row: r }">
        <div class="flowtd">
          <div class="flowtd-top">{{ $lang.bill }}: <router-link :to='{   path: "/bill-detail",   query: {     id: r.invoice_id,     uid: r.uid   } }' tag="div"><el-link>({{ "#" + r.invoice_id }})</el-link></router-link></div>
          <div class="flowtd-bottom">{{ $lang.serial_number }}:{{ r.trans_id || "-" }}</div>
        </div>
      </template>
    </el-table-column>
    <el-table-column :label="$lang.type" prop="type_zh" width="80" align="center"></el-table-column>
    <el-table-column :label="$lang.operation" width="135" align="center">
      <template slot-scope="t">
        <el-button class="span-primary" size="small" type="text" icon="el-icon-edit" @click="editStatement(t.row)">{{ $lang.edit }}</el-button>
        <el-button class="span-danger" size="small" type="text" icon="el-icon-delete" @click="handleDelete(t.row)">{{ $lang.delete }}</el-button>
      </template>
    </el-table-column>
  </el-table>
  <div class="clearfix">
    <span class="mr-20 fr">
      <span class="total-label">{{ $lang.this_page_in_total }}: </span>
      <span>{{ price }}</span>
    </span>
  </div>
  <el-pagination class="mt-10 mb-10" :current-page="search.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="search.limit" layout="total, sizes, prev, pager, next, jumper" :total="total" @size-change="handleSizeChange" @current-change="currentChange" @update:currentPage='$set(search, "page", $event)' @update:current-page='$set(search, "page", $event)' @update:pageSize='$set(search, "limit", $event)' @update:page-size='$set(search, "limit", $event)'></el-pagination>
  <el-dialog v-on="$listeners" v-bind="$attrs" :visible="dialogVisible" :title="$lang.edit_flow_record" @open="onOpen" @close="onClose">
    <el-row :gutter="100">
      <el-form ref="editForm" :model="editformData" :rules="editrules" label-width="80px">
        <el-col :xs="24" :span="12">
          <el-form-item :label="$lang.running_water_id" prop="id">
            <el-input :style='{   width: "100%" }' size="small" :placeholder="$lang.enter_running_water_id" readonly="" clearable="" v-model="editformData.id"></el-input>
          </el-form-item>
        </el-col>
        <el-col :xs="24" :span="12">
          <el-form-item :label="$lang.payment_mode" prop="gateway">
            <el-select :style='{   width: "100%" }' size="small" :placeholder="$lang.select_payment" clearable="" v-model="editformData.gateway">
              <el-option v-for="(e, t) in gatewayDiaOptions" :key="t" :label="e.title" :value="e.name" :disabled="e.disabled"></el-option>
            </el-select>
          </el-form-item>
        </el-col>
        <el-col :xs="24" :span="12">
          <el-form-item :label="$lang.time" prop="pay_time">
            <el-date-picker :style='{   width: "100%" }' size="small" type="date" value-format="timestamp" :placeholder="$lang.select_time" clearable="" v-model="editformData.pay_time"></el-date-picker>
          </el-form-item>
        </el-col>
        <el-col :xs="24" :span="12">
          <el-form-item :label="$lang.income" prop="amount_in">
            <el-input-number :style='{   width: "100%" }' size="small" :controls="false" :precision="2" :placeholder="$lang.enter_income" clearable="" v-model="editformData.amount_in"></el-input-number>
          </el-form-item>
        </el-col>
        <el-col :xs="24" :span="12">
          <el-form-item :label="$lang.expenditure" prop="amount_out">
            <el-input-number :style='{   width: "100%" }' size="small" :controls="false" :precision="2" :placeholder="$lang.enter_expenditure" clearable="" v-model="editformData.amount_out"></el-input-number>
          </el-form-item>
        </el-col>
        <el-col :xs="24" :span="12">
          <el-form-item :label="$lang.bill_id" prop="invoice_id">
            <el-select :style='{   width: "100%" }' size="small" :placeholder="$lang.select_bill_serial_number" filterable="" clearable="" v-model="editformData.invoice_id">
              <el-option v-for="(e, t) in invoiceOptions" :key="t" :label="e" :value="e"></el-option>
            </el-select>
          </el-form-item>
        </el-col>
      </el-form>
    </el-row>
    <div slot="footer">
      <el-button size="small" @click="close">{{ $lang.cancel }}</el-button>
      <el-button size="small" type="primary" :loading="btnLoading" @click="handelConfirm">{{ $lang.confirm }}</el-button>
    </div>
  </el-dialog>
  <div class="summary">
    <h2>{{ $lang.summation }}</h2>
    <el-table :data="summary" border="">
      <div slot="empty">
        <span v-if="!summary.length &amp;&amp; tableLoading02"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
        <span v-if="!(summary.length || tableLoading02)">{{ $lang.no_data }}</span>
      </div>
      <el-table-column prop="code" :label="$lang.currency"></el-table-column>
      <el-table-column prop="info.amount_in" :label="$lang.total_income">
        <template slot-scope="t">&#32;{{ t.row.info.amount_in }}&#32;</template>
      </el-table-column>
      <el-table-column prop="info.amount_out" :label="$lang.total_spend">
        <template slot-scope="t">&#32;{{ t.row.info.amount_out }}&#32;</template>
      </el-table-column>
      <el-table-column prop="info.surplus" :label="$lang.total_surplus">
        <template slot-scope="t">&#32;{{ t.row.info.surplus }}&#32;</template>
      </el-table-column>
    </el-table>
  </div>
</div>
</template>

<script>
// @include ./BusinessStatement/business-statement.js
</script>

<style scoped data-scope="data-v-4b621598">
.statement::v-deep .el-input-number .el-input__inner {
  text-align: left;
}
.statement::v-deep .el-table td {
  height: 50px !important;
  padding: 0 !important;
}
.statement::v-deep .el-table .not_first_group td {
  padding: 0 !important;
}
.cli_box {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-pack: justify;
  -ms-flex-pack: justify;
  justify-content: space-between;
}
.flowtd .flowtd-top {
  -webkit-box-flex: 1;
  -ms-flex: 1;
  flex: 1;
  line-height: 22px;
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
  position: relative;
}
.flowtd .flowtd-top:after {
  -webkit-transition: all .2s;
  transition: all .2s;
  content: "";
  display: block;
  position: absolute;
  left: -10px;
  bottom: 0;
  background-color: #ebeef5;
  width: 110%;
  height: 1px;
}
.flowtd .flowtd-bottpm {
  -webkit-box-flex: 1;
  -ms-flex: 1;
  flex: 1;
  line-height: 22px;
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
}
.total-label {
  font-size: 12px;
}
</style>
