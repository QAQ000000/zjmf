<template>
<div class="sales">
  <h5 class="mt-0">&#32;{{ $lang.set_product_commission_ratio }}&#32;<el-link type="primary" href="https://www.idcsmart.com/wiki_list/660.html" target="blank">{{ $lang.help_document }}</el-link></h5>
  <el-tabs v-model="activeName">
    <el-tab-pane :label="$lang.commodity_commission" name="grouping">
      <span slot="label">&#32;{{ $lang.commodity_commission }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.divid_same_group }}</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
      <div class="title">
        <el-button size="small" type="success" @click="addGroup">{{ $lang.add_a_group }}</el-button>
      </div>
      <el-table style="width: 100%" :data="tableData">
        <div slot="empty">
          <span v-if="!tableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.load_data }}&#32;</span>
          <span v-if="!(tableData.length || tableLoading)">{{ $lang.no_data }}</span>
        </div>
        <el-table-column prop="group_name" :label="$lang.group_name"></el-table-column>
        <el-table-column prop="bates" :label="$lang.new_purchase_commission_ratio" align="center">
          <template slot="header">
            <span class="mr-5">{{ $lang.new_purchase_commission_ratio }}</span>
            <el-popover placement="top-start" title="" width="200" trigger="hover">
              <el-row>
                <el-col :span="24">{{ $lang.proportion_will_calculat }}</el-col>
              </el-row>
              <i class="el-icon-question blue_qus" slot="reference"></i>
            </el-popover>
          </template>
          <template slot-scope="{ row: r }">
            <span>&#32;{{ r.bates }}% </span>
          </template>
        </el-table-column>
        <el-table-column prop="bates" :label="$lang.renewal_royalty_ratio" align="center">
          <template slot="header">
            <span class="mr-5">{{ $lang.renewal_royalty_ratio }}</span>
            <el-popover placement="top-start" title="" width="200" trigger="hover">
              <el-row>
                <el-col :span="24">{{ $lang.renewal_will_calculated }}</el-col>
              </el-row>
              <i class="el-icon-question blue_qus" slot="reference"></i>
            </el-popover>
          </template>
          <template slot-scope="{ row: r }">
            <span>&#32;{{ r.renew_bates }}% </span>
          </template>
        </el-table-column>
        <el-table-column prop="bates" :label="$lang.promotion_and_demotion" align="center">
          <template slot="header">
            <span class="mr-5">{{ $lang.promotion_and_demotion }}</span>
            <el-popover placement="top-start" title="" width="200" trigger="hover">
              <el-row>
                <el-col :span="24">{{ $lang.downgrade_will_calculat }}</el-col>
              </el-row>
              <i class="el-icon-question blue_qus" slot="reference"></i>
            </el-popover>
          </template>
          <template slot-scope="{ row: r }">
            <span>&#32;{{ r.upgrade_bates }}% </span>
          </template>
        </el-table-column>
        <el-table-column prop="is_renew" :label="$lang.include_renewal_calculation" align="center">
          <template slot-scope="{ row: t }">
            <i v-if="1 === t.is_renew" class="el-icon-circle-check yes-icon "></i>
            <i v-else class="el-icon-circle-close no-icon"></i>
          </template>
        </el-table-column>
        <el-table-column prop="updategrade" :label="$lang.calculate_promotion_and_demotion" align="center">
          <template slot-scope="{ row: t }">
            <i v-if="1 === t.updategrade" class="el-icon-circle-check yes-icon "></i>
            <i v-else class="el-icon-circle-close no-icon"></i>
          </template>
        </el-table-column>
        <el-table-column :label="$lang.operation" width="140">
          <template slot-scope="{ row: r }">
            <el-button class="span-primary" size="small" type="text" icon="el-icon-edit" @click="editRow(r)">{{ $lang.edit }}&#32;</el-button>
            <el-button class="span-danger" size="small" type="text" icon="el-icon-delete" @click="deleteRow(r)">{{ $lang.delete }}&#32;</el-button>
          </template>
        </el-table-column>
      </el-table>
      <el-pagination class="mt-10" :current-page="currentPage" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="limit" layout="total, sizes, prev, pager, next, jumper" :total="total" @size-change="handleSizeChange" @current-change="currentChange"></el-pagination>
      <el-dialog v-on="$listeners" v-bind="$attrs" :visible="dialogVis" :title="isAdd ? $lang.add : $lang.modify" @opened="onOpen" @close="onClose">
        <el-row :gutter="15">
          <el-form ref="elForm" :model="formData" :rules="rules" label-width="107px">
            <el-col :span="23">
              <el-row>
                <el-col style="display: none" :span="24">
                  <el-form-item label="ID" prop="id">
                    <el-input :style='{   width: "100%" }' size="small" :placeholder="$lang.enter_ID" clearable="" v-model="formData.id"></el-input>
                  </el-form-item>
                </el-col>
                <el-col :span="24">
                  <el-form-item :label="$lang.group_name" prop="group_name">
                    <el-input :style='{   width: "100%" }' size="small" :placeholder="$lang.enter_a_group_name" clearable="" v-model="formData.group_name"></el-input>
                  </el-form-item>
                </el-col>
                <el-col :span="24">
                  <el-form-item :label="$lang.new_order_ratio" prop="bates">
                    <div class="limit">
                      <el-input-number :style='{   width: "100%" }' size="small" :min="1" :max="100" :precision="2" :placeholder="$lang.enter_scale" :controls="false" clearable="" v-model="formData.bates"></el-input-number>
                      <div class="percentage">%</div>
                    </div>
                  </el-form-item>
                </el-col>
                <el-col v-if="formData.is_renew" :span="24">
                  <el-form-item :label="$lang.proportion_of_renewal" prop="renew_bates">
                    <div class="limit">
                      <el-input-number :style='{   width: "100%" }' size="small" :min="1" :max="100" :precision="2" :placeholder="$lang.enter_scale" :controls="false" clearable="" v-model="formData.renew_bates"></el-input-number>
                      <div class="percentage">%</div>
                    </div>
                  </el-form-item>
                </el-col>
                <el-col v-if="formData.updategrade" :span="24">
                  <el-form-item :label="$lang.promotion_and_demotion_ratio" prop="upgrade_bates">
                    <div class="limit">
                      <el-input-number :style='{   width: "100%" }' size="small" :min="1" :max="100" :precision="2" :placeholder="$lang.enter_scale" :controls="false" clearable="" v-model="formData.upgrade_bates"></el-input-number>
                      <div class="percentage">%</div>
                    </div>
                  </el-form-item>
                </el-col>
                <el-col :span="12">
                  <el-form-item :label="$lang.include_renewal_calculation" prop="is_renew" required="">
                    <el-switch :active-value="1" :inactive-value="0" v-model="formData.is_renew"></el-switch>
                  </el-form-item>
                </el-col>
                <el-col :span="12">
                  <el-form-item :label="$lang.calculate_promotion_and_demotion" prop="updategrade" required="">
                    <el-switch :active-value="1" :inactive-value="0" v-model="formData.updategrade"></el-switch>
                  </el-form-item>
                </el-col>
                <el-col :span="24">
                  <el-form-item :label="$lang.product_set" prop="pids">
                    <el-select :style='{   width: "100%" }' size="small" :placeholder="$lang.select_product_keyword" clearable="" multiple="" filterable="" v-model="formData.pids">
                      <el-option-group v-for="t in pidsOptions" :key="t.id" :label="t.name">
                        <el-option v-for="e in t.children" :key="e.id" :label="e.name" :value="e.id"></el-option>
                      </el-option-group>
                    </el-select>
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
    </el-tab-pane>
    <el-tab-pane :label="$lang.ladder_set" name="ladder">
      <span slot="label">&#32;{{ $lang.ladder_set }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.sales_reach_turnover_X }}</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
      <div class="title">
        <el-button size="small" type="success" @click="addLadder">{{ $lang.add_ladder }}</el-button>
      </div>
      <el-table style="width: 100%" :data="tableData02">
        <div slot="empty">
          <span v-if="!tableData02.length &amp;&amp; tableLoading02"><i class="el-icon-loading"></i>&#32;{{ $lang.load_data }}&#32;</span>
          <span v-if="!(tableData02.length || tableLoading02)">{{ $lang.no_data }}</span>
        </div>
        <el-table-column prop="turnover" :label="$lang.turnover">
          <template slot="header">
            <span class="mr-5">{{ $lang.turnover }}</span>
            <el-popover placement="top-start" title="" width="200" trigger="hover">
              <el-row>
                <el-col :span="24">{{ $lang.under_sale_name }}</el-col>
              </el-row>
              <i class="el-icon-question blue_qus" slot="reference"></i>
            </el-popover>
          </template>
        </el-table-column>
        <el-table-column prop="bates" :label="$lang.additional_commission_incentive">
          <template slot="header">
            <span class="mr-5">{{ $lang.additional_commission_incentive }}</span>
            <el-popover placement="top-start" title="" width="200" trigger="hover">
              <el-row>
                <el-col :span="24">{{ $lang.set_percentage }}</el-col>
              </el-row>
              <i class="el-icon-question blue_qus" slot="reference"></i>
            </el-popover>
          </template>
          <template slot-scope="{ row: r }">
            <span>&#32;{{ r.bates }}% </span>
          </template>
        </el-table-column>
        <el-table-column :label="$lang.operation" width="140">
          <template slot-scope="{ row: r }">
            <el-button class="span-primary" size="small" type="text" icon="el-icon-edit" @click="editRow02(r)">{{ $lang.edit }}&#32;</el-button>
            <el-button class="span-danger" size="small" type="text" icon="el-icon-delete" @click="deleteRow02(r)">{{ $lang.delete }}&#32;</el-button>
          </template>
        </el-table-column>
      </el-table>
      <el-pagination class="mt-10" :current-page="currentPage02" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="limit02" layout="total, sizes, prev, pager, next, jumper" :total="total02" @size-change="handleSizeChange02" @current-change="currentChange02"></el-pagination>
      <el-dialog v-on="$listeners" v-bind="$attrs" :visible="ladderVis" :title="isLadderAdd ? $lang.add : $lang.modify" @open="onLadderOpen" @close="onLadderClose">
        <el-row :gutter="15">
          <el-form ref="elLadderForm" :model="ladderFormData" :rules="addRules" label-width="107px">
            <el-col :span="22">
              <el-row>
                <el-col :span="24">
                  <el-form-item :label="$lang.turnover" prop="turnover">
                    <el-input-number :style='{   width: "100%" }' size="small" :min="1" :max="9999999" :precision="2" :controls="false" :placeholder="$lang.enter_turnover_tips_text" clearable="" v-model="ladderFormData.turnover"></el-input-number>
                  </el-form-item>
                </el-col>
                <el-col :span="24">
                  <el-form-item :label="$lang.additional_commission_incentive" prop="bates">
                    <div class="limit">
                      <el-input-number :style='{   width: "100%" }' size="small" :precision="2" :min="0" :max="100" :controls="false" :placeholder="$lang.enter_additional_commission_incentive" clearable="" v-model="ladderFormData.bates"></el-input-number>
                      <div class="percentage">%</div>
                    </div>
                  </el-form-item>
                </el-col>
              </el-row>
            </el-col>
          </el-form>
        </el-row>
        <div slot="footer">
          <el-button size="small" @click="ladderclose">{{ $lang.cancel }}</el-button>
          <el-button size="small" type="primary" :loading="btnLoading" @click="handelLadderConfirm">{{ $lang.confirm }}</el-button>
        </div>
      </el-dialog>
    </el-tab-pane>
    <el-tab-pane :label="$lang.worker_set" name="personSet">
      <span slot="label">&#32;{{ $lang.worker_set }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.give_permission }}</el-col><el-col class="tar" :span="24"><router-link :to='{   path: "/admin-management" }' target="_blank"><el-link type="primary">{{ $lang.inbound_personnel_setup }}</el-link></router-link></el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
      <el-table :data="tableData03">
        <div slot="empty">
          <span v-if="!tableData03.length &amp;&amp; tableLoading03"><i class="el-icon-loading"></i>&#32;{{ $lang.load_data }}&#32;</span>
          <span v-if="!(tableData03.length || tableLoading03)">{{ $lang.no_data }}</span>
        </div>
        <el-table-column prop="id" label="ID" width="60" align="center"></el-table-column>
        <el-table-column prop="user_nickname" :label="$lang.real_user_name"></el-table-column>
        <el-table-column prop="user_email" :label="$lang.email"></el-table-column>
        <el-table-column prop="user_login" :label="$lang.user_name"></el-table-column>
        <el-table-column prop="role" :label="$lang.admin_group"></el-table-column>
        <el-table-column prop="is_sale" :label="$lang.is_sale" align="center" width="100">
          <template slot="header">
            <span class="mr-5">{{ $lang.is_sale }}</span>
            <el-popover placement="top-start" title="" width="auto" trigger="hover">
              <el-row>
                <el-col :span="24">{{ $lang.set_admin }}</el-col>
              </el-row>
              <i class="el-icon-question blue_qus" slot="reference"></i>
            </el-popover>
          </template>
          <template slot-scope="{ row: row }">
            <div>
              <el-switch :active-value="1" :inactive-value="0" @change="changeSettings(row)" v-model="row.is_sale"></el-switch>
            </div>
          </template>
        </el-table-column>
        <el-table-column prop="sale_is_use" :label="$lang.optional_place_order" align="center" width="125">
          <template slot="header">
            <span class="mr-5">{{ $lang.optional_place_order }}</span>
            <el-popover placement="top-start" title="" width="200" trigger="hover">
              <el-row>
                <el-col :span="24">{{ $lang.user_choose_salesperson }}</el-col>
              </el-row>
              <i class="el-icon-question blue_qus" slot="reference"></i>
            </el-popover>
          </template>
          <template slot-scope="{ row: row }">
            <div>
              <el-switch :active-value="1" :inactive-value="0" :disabled="!Boolean(row.is_sale)" @change="changeSettings(row)" v-model="row.sale_is_use"></el-switch>
            </div>
          </template>
        </el-table-column>
        <el-table-column prop="only_mine" :label="$lang.only_view_your_customer" width="165" align="center">
          <template slot="header">
            <span class="mr-5">{{ $lang.only_view_your_customer }}</span>
            <el-popover placement="top-start" title="" width="200" trigger="hover">
              <el-row>
                <el-col :span="24">{{ $lang.sale_customer_only_view }}</el-col>
              </el-row>
              <i class="el-icon-question blue_qus" slot="reference"></i>
            </el-popover>
          </template>
          <template slot-scope="{ row: row }">
            <div>
              <el-switch :active-value="1" :inactive-value="0" :disabled="!Boolean(row.is_sale)" @change="changeSettings(row)" v-model="row.only_mine"></el-switch>
            </div>
          </template>
        </el-table-column>
        <el-table-column prop="cat_ownerless" :label="$lang.unassign_customer_visible" width="180" align="center">
          <template slot="header">
            <span class="mr-5">{{ $lang.unassign_customer_visible }}</span>
            <el-popover placement="top-start" title="" width="200" trigger="hover">
              <el-row>
                <el-col :span="24">{{ $lang.open_unassociated_sale }}</el-col>
              </el-row>
              <i class="el-icon-question blue_qus" slot="reference"></i>
            </el-popover>
          </template>
          <template slot-scope="{ row: row }">
            <div>
              <el-switch :active-value="1" :inactive-value="0" :disabled="!Boolean(row.is_sale)" @change="changeSettings(row)" v-model="row.cat_ownerless"></el-switch>
            </div>
          </template>
        </el-table-column>
        <el-table-column prop="all_sale" :label="$lang.look_performance" align="center" width="145">
          <template slot="header">
            <span class="mr-5">{{ $lang.look_performance }}</span>
            <el-popover placement="top-start" title="" width="200" trigger="hover">
              <el-row>
                <el-col :span="24">{{ $lang.open_view_information }}</el-col>
              </el-row>
              <i class="el-icon-question blue_qus" slot="reference"></i>
            </el-popover>
          </template>
          <template slot-scope="{ row: row }">
            <div>
              <el-switch :active-value="1" :inactive-value="0" :disabled="!Boolean(row.is_sale)" @change="changeSettings(row)" v-model="row.all_sale"></el-switch>
            </div>
          </template>
        </el-table-column>
        <el-table-column prop="only_oneself_notice" :label="$lang.only_own_work_reminder" align="center">
          <template slot="header">
            <span class="mr-5">{{ $lang.only_own_work_reminder }}</span>
            <el-popover placement="top-start" title="" width="200" trigger="hover">
              <el-row>
                <el-col :span="24">{{ $lang.only_receive_work_order }}</el-col>
              </el-row>
              <i class="el-icon-question blue_qus" slot="reference"></i>
            </el-popover>
          </template>
          <template slot-scope="{ row: row }">
            <div>
              <el-switch :active-value="1" :inactive-value="0" :disabled="!Boolean(row.is_sale)" @change="changeSettings(row)" v-model="row.only_oneself_notice"></el-switch>
            </div>
          </template>
        </el-table-column>
      </el-table>
      <el-pagination class="mt-10" :current-page="currentPage03" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="limit03" layout="total, sizes, prev, pager, next, jumper" :total="total03" @size-change="handleSizeChange03" @current-change="currentChange03"></el-pagination>
    </el-tab-pane>
    <el-tab-pane :label="$lang.set_up" name="settings">
      <el-form ref="settingsForm" :model="settingsFormData" :rules="settingsRules" size="small" :label-width="labelWidth">
        <el-form-item :label="$lang.order_sale_distribution">
          <el-select :style='{   width: "260px" }' :placeholder="$lang.select_allocation_logic" v-model="settingsFormData.sale_setting">
            <el-option v-for="(e, t) in sale_settingOptions" :key="t" :label="e.label" :value="e.value" :disabled="e.disabled"></el-option>
          </el-select>
        </el-form-item>
        <el-form-item :label="$lang.register_sale_allocation">
          <el-select :style='{   width: "260px" }' :placeholder="$lang.select_allocation_logic" v-model="settingsFormData.sale_reg_setting">
            <el-option v-for="(e, t) in sale_settingOptions" :key="t" :label="e.label" :value="e.value" :disabled="e.disabled"></el-option>
          </el-select>
        </el-form-item>
        <el-form-item :label="$lang.automatic_allocation_logic">
          <el-select :style='{   width: "260px" }' :placeholder="$lang.select_allocation_logic" v-model="settingsFormData.sale_auto_setting">
            <el-option v-for="(e, t) in sale_auto_settingOptions" :key="t" :label="e.label" :value="e.value" :disabled="e.disabled"></el-option>
          </el-select>
        </el-form-item>
        <el-form-item>
          <el-col :span="24">
            <el-button size="small" type="primary" @click="submitForm">{{ $lang.submit }}</el-button>
          </el-col>
        </el-form-item>
      </el-form>
    </el-tab-pane>
  </el-tabs>
</div>
</template>

<script>
// Baseline module 8de4 in js/SalesManagement~f71cff67.48087607.js:1:160
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var r = __adminRender0,
    s = __adminStaticRenderFns0,
    n = (a("a9e3"), a("96cf"), a("1da1")),
    l = a("a27e");
  function i(e, t, a, r, s, n) {
    return Object(l["a"])({
      url: "salegroup",
      params: {
        page: e,
        limit: t,
        order: a,
        sort: r,
        group_name: s,
        bates: n
      }
    });
  }
  function o(e) {
    return Object(l["a"])({
      url: "sale/edit_salegrouppage",
      params: {
        id: e
      }
    });
  }
  function c() {
    return Object(l["a"])({
      url: "sale/add_salegrouppage"
    });
  }
  function u(e) {
    return Object(l["a"])({
      url: "sale/edit_salegroup",
      method: "post",
      data: e
    });
  }
  function d(e) {
    return Object(l["a"])({
      url: "sale/add_salegroup",
      method: "post",
      data: e
    });
  }
  function g(e) {
    return Object(l["a"])({
      url: "sale/del_salegroup",
      method: "delete",
      data: {
        id: e
      }
    });
  }
  function p(e, t, a, r) {
    return Object(l["a"])({
      url: "saleladder",
      params: {
        page: e,
        limit: t,
        order: a,
        sort: r
      }
    });
  }
  function m(e) {
    return Object(l["a"])({
      url: "sale/del_saleladder",
      method: "delete",
      data: {
        id: e
      }
    });
  }
  function _(e) {
    return Object(l["a"])({
      url: "sale/add_saleladder",
      method: "post",
      data: e
    });
  }
  function b(e) {
    return Object(l["a"])({
      url: "sale/edit_saleladderpage",
      params: {
        id: e
      }
    });
  }
  function f(e) {
    return Object(l["a"])({
      url: "sale/edit_saleladder",
      method: "post",
      data: e
    });
  }
  function v(e, t, a) {
    return Object(l["a"])({
      url: "sale/adminlist",
      params: {
        page: e,
        limit: t,
        search: a
      }
    });
  }
  function h(e) {
    return Object(l["a"])({
      url: "sale/edit_adminlist",
      method: "post",
      data: e
    });
  }
  function w(e) {
    return Object(l["a"])({
      url: "sale/sale_enble",
      method: "post",
      data: e
    });
  }
  function $() {
    return Object(l["a"])({
      url: "sale/get_sale_enble"
    });
  }
  var k = {
      metaInfo: {
        title: window.zjmf_cw_lang.sales_settings
      },
      data: function () {
        return {
          tableLoading03: !1,
          tableLoading02: !1,
          tableLoading: !1,
          labelWidth: window.document.body.clientWidth > 768 ? "130px" : null,
          settingsFormData: {
            sale_setting: void 0,
            sale_reg_setting: void 0,
            sale_auto_setting: void 0
          },
          settingsRules: {},
          activeName: "grouping",
          toData: [],
          title: [this.$lang.our_product, this.$lang.product_of_choice],
          dialogVis: !1,
          ladderVis: !1,
          isEdit: !1,
          isAdd: !1,
          isLadderEdit: !1,
          isLadderAdd: !1,
          tableData: [],
          tableData02: [],
          tableData03: [],
          total: 0,
          limit: Number(localStorage.getItem("limit")) || 50,
          currentPage: 1,
          total02: 0,
          limit02: 50,
          currentPage02: 1,
          total03: 0,
          limit03: 50,
          currentPage03: 1,
          formData: {
            id: void 0,
            group_name: void 0,
            bates: void 0,
            renew_bates: void 0,
            upgrade_bates: void 0,
            is_renew: !1,
            updategrade: !1,
            pids: []
          },
          ladderFormData: {
            turnover: void 0,
            bates: void 0,
            is_flag: !1
          },
          defaultProps: {
            label: "name",
            children: "children"
          },
          rules: {
            id: [],
            group_name: [{
              required: !0,
              message: this.$lang.enter_a_group_name,
              trigger: "blur"
            }],
            bates: [{
              required: !0,
              message: this.$lang.enter_scale,
              trigger: "blur"
            }],
            pids: [{
              required: !0,
              message: this.$lang.select_a_product_set,
              trigger: "change"
            }]
          },
          addRules: {
            turnover: [{
              required: !0,
              message: this.$lang.enter_turnover,
              trigger: "blur"
            }],
            bates: [{
              required: !0,
              message: this.$lang.enter_commission,
              trigger: "blur"
            }]
          },
          pidsOptions: [],
          btnLoading: !1,
          sale_settingOptions: [{
            label: this.$lang.not_assign,
            value: "0"
          }, {
            label: this.$lang.system_automatic_allocation,
            value: "1"
          }, {
            label: this.$lang.customer_choose,
            value: "2"
          }],
          sale_auto_settingOptions: [{
            label: this.$lang.random_assign,
            value: "1"
          }, {
            label: this.$lang.circulation_distribution,
            value: "2"
          }]
        };
      },
      methods: {
        getFourTabsData: function () {
          var e = this;
          return Object(n["a"])(regeneratorRuntime.mark(function t() {
            var a, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, $();
                case 2:
                  a = t.sent, r = a.data, e.settingsFormData = r.data.config_value;
                case 5:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        submitForm: function () {
          var e = this;
          this.$refs.settingsForm.validate(function () {
            var t = Object(n["a"])(regeneratorRuntime.mark(function t(a) {
              var r, s;
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (a) {
                      t.next = 2;
                      break;
                    }
                    return t.abrupt("return", !1);
                  case 2:
                    return t.next = 4, w(e.settingsFormData);
                  case 4:
                    r = t.sent, s = r.data, 200 !== s.status ? e.$message.error(s.msg) : (e.$message.success(s.msg), e.getFourTabsData());
                  case 7:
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
        getData: function () {
          var e = this;
          return Object(n["a"])(regeneratorRuntime.mark(function t() {
            var a, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.tableLoading = !0, t.next = 3, i(e.currentPage, e.limit);
                case 3:
                  a = t.sent, r = a.data, 200 !== r.status ? e.$message.error(r.msg) : (e.total = r.total, e.tableData = r.list), e.tableLoading = !1;
                case 7:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        getLadder: function () {
          var e = this;
          return Object(n["a"])(regeneratorRuntime.mark(function t() {
            var a, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.tableLoading02 = !0, t.next = 3, p(e.currentPage02, e.limit02);
                case 3:
                  if (a = t.sent, r = a.data, 200 === r.status) {
                    t.next = 9;
                    break;
                  }
                  return e.$message.error(r.msg), e.tableLoading02 = !1, t.abrupt("return");
                case 9:
                  e.tableLoading02 = !1, e.tableData02 = r.list, e.total02 = r.total;
                case 12:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        getSetting: function () {
          var e = this;
          return Object(n["a"])(regeneratorRuntime.mark(function t() {
            var a, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.tableLoading03 = !0, t.next = 3, v(e.currentPage03, e.limit03);
                case 3:
                  if (a = t.sent, r = a.data, 200 === r.status) {
                    t.next = 9;
                    break;
                  }
                  return e.$message.error(r.msg), e.tableLoading03 = !1, t.abrupt("return");
                case 9:
                  e.tableLoading03 = !1, e.tableData03 = r.list, e.total03 = r.count;
                case 12:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        handleSizeChange: function (e) {
          var t = this;
          return Object(n["a"])(regeneratorRuntime.mark(function a() {
            var r, s;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return t.limit = e, a.next = 3, i(t.currentPage, t.limit);
                case 3:
                  if (r = a.sent, s = r.data, 200 === s.status) {
                    a.next = 8;
                    break;
                  }
                  return t.$message.error(s.msg), a.abrupt("return");
                case 8:
                  t.total = s.total, t.tableData = s.list;
                case 10:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        currentChange: function (e) {
          var t = this;
          return Object(n["a"])(regeneratorRuntime.mark(function a() {
            var r, s;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return t.currentPage = e, a.next = 3, i(t.currentPage, t.limit);
                case 3:
                  if (r = a.sent, s = r.data, 200 === s.status) {
                    a.next = 8;
                    break;
                  }
                  return t.$message.error(t.$lang.something_error), a.abrupt("return");
                case 8:
                  t.total = s.total, t.tableData = s.list;
                case 10:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        handleSizeChange02: function (e) {
          var t = this;
          return Object(n["a"])(regeneratorRuntime.mark(function a() {
            var r, s;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return t.limit02 = e, a.next = 3, p(t.currentPage02, t.limit02);
                case 3:
                  if (r = a.sent, s = r.data, 200 === s.status) {
                    a.next = 8;
                    break;
                  }
                  return t.$message.error(s.msg), a.abrupt("return");
                case 8:
                  t.total02 = s.total, t.tableData02 = s.list;
                case 10:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        currentChange02: function (e) {
          var t = this;
          return Object(n["a"])(regeneratorRuntime.mark(function a() {
            var r, s;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return t.currentPage02 = e, a.next = 3, p(t.currentPage02, t.limit02);
                case 3:
                  if (r = a.sent, s = r.data, 200 === s.status) {
                    a.next = 8;
                    break;
                  }
                  return t.$message.error(t.$lang.something_error), a.abrupt("return");
                case 8:
                  t.total02 = s.total, t.tableData02 = s.list;
                case 10:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        handleSizeChange03: function (e) {
          var t = this;
          return Object(n["a"])(regeneratorRuntime.mark(function a() {
            var r, s;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return t.limit03 = e, a.next = 3, v(t.currentPage03, t.limit03);
                case 3:
                  r = a.sent, s = r.data, 200 !== s.status && t.$message.error(s.msg), t.total03 = s.count, t.tableData03 = s.list;
                case 8:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        currentChange03: function (e) {
          var t = this;
          return Object(n["a"])(regeneratorRuntime.mark(function a() {
            var r, s;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return t.currentPage03 = e, a.next = 3, v(t.currentPage03, t.limit03);
                case 3:
                  if (r = a.sent, s = r.data, 200 === s.status) {
                    a.next = 8;
                    break;
                  }
                  return t.$message.error(t.$lang.something_error), a.abrupt("return");
                case 8:
                  t.total03 = s.count, t.tableData03 = s.list;
                case 10:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        editRow: function (e) {
          var t = this;
          return Object(n["a"])(regeneratorRuntime.mark(function a() {
            var r, s;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return t.isEdit = !0, t.isAdd = !1, t.dialogVis = !0, a.next = 5, o(e.id);
                case 5:
                  if (r = a.sent, s = r.data, 200 === s.status) {
                    a.next = 10;
                    break;
                  }
                  return t.$message.error(s.msg), a.abrupt("return", !1);
                case 10:
                  t.pidsOptions = s.data.group, t.formData = s.data.spg;
                case 12:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        deleteRow: function (e) {
          var t = this;
          this.$confirm(this.$lang.group_will_delete, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(function () {
            g(e.id).then(function (e) {
              200 !== e.data.status ? t.$message.error(e.data.msg) : (t.$message.success(t.$lang.group_deleted), t.getData());
            });
          }).catch(function () {});
        },
        editRow02: function (e) {
          var t = this;
          return Object(n["a"])(regeneratorRuntime.mark(function a() {
            var r, s;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return t.isLadderEdit = !0, t.isAdd = !1, t.ladderVis = !0, a.next = 5, b(e.id);
                case 5:
                  if (r = a.sent, s = r.data, 200 === s.status) {
                    a.next = 10;
                    break;
                  }
                  return t.$message.error(s.msg), a.abrupt("return");
                case 10:
                  t.ladderFormData = s.data.ladder;
                case 11:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        deleteRow02: function (e) {
          var t = this;
          this.$confirm(this.$lang.ladder_will_delete, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(function () {
            m(e.id).then(function (e) {
              200 !== e.data.status ? t.$message.error(e.data.msg) : (t.$message.success(t.$lang.ladder_delete), t.getLadder());
            });
          }).catch(function () {});
        },
        onOpen: function () {
          this.isAdd && (this.$refs.elForm.resetFields(), this.formData.renew_bates = void 0, this.formData.upgrade_bates = void 0);
        },
        onClose: function () {
          this.$refs.elForm.clearValidate(), this.dialogVis = !1, this.isEdit = !1, this.isAdd = !1, this.pidsOptions = [];
        },
        close: function () {
          this.$emit("update:visible", !1), this.dialogVis = !1, this.isEdit = !1, this.isAdd = !1, this.pidsOptions = [];
        },
        onLadderOpen: function () {},
        onLadderClose: function () {
          this.$refs.elLadderForm.clearValidate(), this.ladderVis = !1, this.isLadderEdit = !1, this.isLadderAdd = !1;
        },
        ladderclose: function () {
          this.$emit("update:visible", !1), this.ladderVis = !1, this.isLadderEdit = !1, this.isLadderAdd = !1;
        },
        addGroup: function () {
          var e = this;
          return Object(n["a"])(regeneratorRuntime.mark(function t() {
            var a, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.isAdd = !0, e.pidsOptions = [], e.dialogVis = !0, t.next = 5, c();
                case 5:
                  if (a = t.sent, r = a.data, 200 === r.status) {
                    t.next = 10;
                    break;
                  }
                  return e.$message.error(r.msg), t.abrupt("return");
                case 10:
                  e.pidsOptions = r.data.group;
                case 11:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        addLadder: function () {
          var e = this;
          return Object(n["a"])(regeneratorRuntime.mark(function t() {
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  e.isLadderAdd = !0, e.ladderVis = !0;
                case 2:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        handelConfirm: function () {
          var e = this;
          this.isEdit ? this.$refs.elForm.validate(function () {
            var t = Object(n["a"])(regeneratorRuntime.mark(function t(a) {
              var r, s;
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (a) {
                      t.next = 2;
                      break;
                    }
                    return t.abrupt("return");
                  case 2:
                    return e.btnLoading = !0, e.formData.is_renew || (e.formData.renew_bates = ""), e.formData.updategrade || (e.formData.upgrade_bates = ""), t.next = 7, u(e.formData);
                  case 7:
                    r = t.sent, s = r.data, 200 !== s.status ? e.$message.error(s.msg) : (e.getData(), e.getLadder(), e.$message.success(s.msg), e.onClose()), e.btnLoading = !1;
                  case 11:
                  case "end":
                    return t.stop();
                }
              }, t);
            }));
            return function (e) {
              return t.apply(this, arguments);
            };
          }()) : this.isAdd && this.$refs.elForm.validate(function () {
            var t = Object(n["a"])(regeneratorRuntime.mark(function t(a) {
              var r, s;
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (a) {
                      t.next = 2;
                      break;
                    }
                    return t.abrupt("return");
                  case 2:
                    return e.btnLoading = !0, t.next = 5, d(e.formData);
                  case 5:
                    r = t.sent, s = r.data, 200 !== s.status ? e.$message.error(s.msg) : (e.getData(), e.getLadder(), e.$message.success(s.msg), e.onClose()), e.btnLoading = !1;
                  case 9:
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
        handelLadderConfirm: function () {
          var e = this;
          this.isLadderAdd ? this.$refs.elLadderForm.validate(function () {
            var t = Object(n["a"])(regeneratorRuntime.mark(function t(a) {
              var r, s;
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (a) {
                      t.next = 2;
                      break;
                    }
                    return t.abrupt("return");
                  case 2:
                    return e.btnLoading = !0, t.next = 5, _(e.ladderFormData);
                  case 5:
                    r = t.sent, s = r.data, 200 !== s.status ? e.$message.error(s.msg) : (e.$message.success(s.msg), e.getLadder(), e.onLadderClose()), e.btnLoading = !1;
                  case 9:
                  case "end":
                    return t.stop();
                }
              }, t);
            }));
            return function (e) {
              return t.apply(this, arguments);
            };
          }()) : this.isLadderEdit && this.$refs.elLadderForm.validate(function () {
            var t = Object(n["a"])(regeneratorRuntime.mark(function t(a) {
              var r, s;
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (a) {
                      t.next = 2;
                      break;
                    }
                    return t.abrupt("return");
                  case 2:
                    return e.btnLoading = !0, t.next = 5, f(e.ladderFormData);
                  case 5:
                    r = t.sent, s = r.data, 200 !== s.status ? e.$message.error(s.msg) : (e.$message.success(s.msg), e.getLadder(), e.onLadderClose()), e.btnLoading = !1;
                  case 9:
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
        changeSettings: function (e) {
          var t = this;
          return Object(n["a"])(regeneratorRuntime.mark(function a() {
            var r, s, n;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return e.is_sale || (e.sale_is_use = 0, e.only_mine = 0, e.all_sale = 0, e.only_oneself_notice = 0), r = {
                    id: e.id,
                    is_sale: e.is_sale,
                    sale_is_use: e.sale_is_use,
                    only_mine: e.only_mine,
                    all_sale: e.all_sale,
                    only_oneself_notice: e.only_oneself_notice,
                    cat_ownerless: e.cat_ownerless
                  }, a.next = 4, h(r);
                case 4:
                  s = a.sent, n = s.data, 200 !== n.status ? (t.$message.error(n.msg), t.getSetting(t.currentPage03, t.limit03)) : (t.$message.success(n.msg), t.getSetting(t.currentPage03, t.limit03));
                case 7:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        }
      },
      created: function () {
        this.getData(), this.getLadder(), this.getSetting(), this.getFourTabsData();
      }
    },
    y = k,
    x = (a("6654"), a("2877")),
    D = Object(x["a"])(y, r, s, !1, null, "6f8689fc", null);
  t["default"] = D.exports;
}
</script>

<style scoped data-scope="data-v-6f8689fc">
.title {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
  margin-bottom: 30px;
}
.limit {
  position: relative;
}
.limit .percentage {
  position: absolute;
  right: 15px;
  top: 50%;
  -webkit-transform: translateY(-50%);
  transform: translateY(-50%);
  -webkit-user-select: none;
  -moz-user-select: none;
  -ms-user-select: none;
  user-select: none;
  cursor: text;
}
.el-form {
  overflow: auto;
}
</style>
