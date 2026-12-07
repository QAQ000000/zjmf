<template>
<div class="editproduct">
  <h2>{{ $lang.edit_commodity }}</h2>
  <el-divider></el-divider>
  <el-row class="topform_wrap pb-20">
    <el-form ref="editProductFormRef" :model="editProductFormData" :rules="editProductFormRules" :label-width="labelWidth">
      <el-tabs @tab-click="tabClick" v-model="activeName">
        <el-tab-pane :label="$lang.particulars" name="details">
          <el-form-item :label="$lang.member_center_navigation_classification" prop="ptype">
            <el-select :style='{   width: "260px" }' size="small" :placeholder="$lang.navigation_classification_placeholder" filterable="" v-model="editProductFormData.ptype">
              <el-option v-for="(e, t) in pTypeOptions" :key="t" :label="e.name" :value="e.id"></el-option>
            </el-select>
          </el-form-item>
          <el-form-item label="商品名称" prop="name">
            <span slot="label">&#32;{{ $lang.commodity_name }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.commodity_name_hint }}</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
            <el-input :style='{   width: "260px" }' size="small" :placeholder="$lang.please_enter_commodity_name" clearable="" v-model="editProductFormData.name"></el-input>
          </el-form-item>
          <el-form-item label="商品类型" prop="type">
            <span slot="label">&#32;{{ $lang.commodity_type }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.commodity_type_hint }}</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
            <el-select :style='{   width: "260px" }' size="small" :placeholder="$lang.please_select_commodity_type" :disabled='1 == isResource || "zjmf_api" === savedApiType' v-model="editProductFormData.type">
              <el-option v-for="(e, t) in typeOptions" :key="t" :label="e.label" :value="e.value"></el-option>
            </el-select>
          </el-form-item>
          <el-form-item label="商品组" prop="gid">
            <span slot="label">&#32;{{ $lang.commodity_group }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.commodity_group_hint }}</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
            <el-select :style='{   width: "260px" }' size="small" :placeholder="$lang.please_select_commodity_group" v-model="editProductFormData.gid">
              <el-option v-for="(e, t) in gidOptions" :key="t" :label="e.name" :value="e.id"></el-option>
            </el-select>
          </el-form-item>
          <el-form-item label="商品描述" prop="description">
            <span slot="label">&#32;{{ $lang.product_description }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.product_description_hint }}</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
            <el-input :style='{   width: "260px" }' size="small" type="textarea" :placeholder="$lang.支持HTML" :autosize="{   minRows: 5,   maxRows: 5 }" v-model="editProductFormData.description"></el-input>
          </el-form-item>
          <el-form-item prop="host_show">
            <span slot="label">&#32;{{ $lang.host_name }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.host_name_hint }}</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
            <el-switch active-value="1" inactive-value="0" :disabled='1 == isResource || "zjmf_api" === savedApiType' v-model="editProductFormData.host_show"></el-switch>
          </el-form-item>
          <template v-if='"1" === editProductFormData.host_show'>
            <el-form-item class="pl-150" :label="$lang.prefix" prop="host_prefix">
              <el-input class="mr-10" :style='{   width: "260px" }' size="small" v-model="editProductFormData.host_prefix"></el-input>
              <span>{{ $lang.please_enter_letter }}</span>
            </el-form-item>
            <el-form-item class="pl-150" :label="$lang.allowable_string" prop="host_rule_num">
              <span class="mr-20">
                <el-checkbox true-label="1" false-label="0" v-model="editProductFormData.host_rule_num">{{ $lang.figure }}&#32;</el-checkbox>
                <el-checkbox true-label="1" false-label="0" v-model="editProductFormData.host_rule_upper">{{ $lang.majuscule }}&#32;</el-checkbox>
                <el-checkbox true-label="1" false-label="0" v-model="editProductFormData.host_rule_lower">{{ $lang.small_letter }}&#32;</el-checkbox>
              </span>
              <span>{{ $lang.choose_least_one }}</span>
            </el-form-item>
            <el-form-item class="pl-150" :label="$lang.hostname_length" prop="host_rule_len_num">
              <el-input-number class="mr-10" size="small" :controls="false" :precision="0" v-model="editProductFormData.host_rule_len_num"></el-input-number>
              <span>{{ $lang.figure_4_200 }}</span>
            </el-form-item>
          </template>
          <el-form-item>
            <el-alert v-if='"zjmf_api" === zjmfApitypeShow' class="alertHint" :title="$lang.failed_open_hint" :closable="false" type="warning"></el-alert>
          </el-form-item>
          <el-form-item :label="$lang.password" prop="password_show">
            <el-switch active-value="1" inactive-value="0" :disabled='"zjmf_api" === zjmfApitypeShow &amp;&amp; 1 == isResource || "zjmf_api" === savedApiType' v-model="editProductFormData.password_show"></el-switch>
          </el-form-item>
          <template v-if='"1" === editProductFormData.password_show'>
            <el-form-item class="pl-150" :label="$lang.default_password_length" prop="password_rule_len_num">
              <el-input-number class="mr-10" :style='{   width: "260px" }' :disabled='"zjmf_api" === zjmfApitypeShow' size="small" :placeholder="$lang.enter_default_password_length" :controls="false" :precision="0" v-model="editProductFormData.password_rule_len_num"></el-input-number>
              <span class="form-item-tip">{{ $lang.set_password_6_20 }}</span>
            </el-form-item>
            <el-form-item class="pl-150" :label="$lang.password_rules" prop="password_rule_upper">
              <el-checkbox :true-label="1" :false-label="0" :disabled='"zjmf_api" === zjmfApitypeShow' v-model="editProductFormData.password_rule_upper">{{ $lang.majuscule }}&#32;</el-checkbox>
              <el-checkbox :true-label="1" :false-label="0" :disabled='"zjmf_api" === zjmfApitypeShow' v-model="editProductFormData.password_rule_lower">{{ $lang.small_letter }}&#32;</el-checkbox>
              <el-checkbox :true-label="1" :false-label="0" :disabled='"zjmf_api" === zjmfApitypeShow' v-model="editProductFormData.password_rule_num">{{ $lang.figure }}&#32;</el-checkbox>
              <el-checkbox :true-label="1" :false-label="0" :disabled='"zjmf_api" === zjmfApitypeShow' v-model="editProductFormData.password_rule_special">&#32;{{ $lang.special_character }}</el-checkbox>
              <span class="ml-20">{{ $lang.choose_least_one }}</span>
            </el-form-item>
          </template>
          <el-form-item label="商品开通邮件" prop="welcome_email">
            <span slot="label">&#32;{{ $lang.email_product_opening }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.email_product_opening_hint }}</el-col><el-col class="tar" :span="24"><router-link :to='{   path: "/email-list" }' target="_blank"><el-link type="primary">{{ $lang.set_email_template }}</el-link></router-link></el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
            <el-select :style='{   width: "260px" }' size="small" :placeholder="$lang.select_email_product_opening" v-model="editProductFormData.welcome_email">
              <el-option v-for="(e, t) in welcomeemailOptions" :key="t" :label="e.name" :value="e.id"></el-option>
            </el-select>
          </el-form-item>
          <el-form-item label="库存控制" prop="stock_control">
            <span slot="label">&#32;{{ $lang.stock_control }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.stock_control_hint }}</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
            <el-switch :active-value="1" :inactive-value="0" :disabled='"zjmf_api" === zjmfApitypeShow &amp;&amp; 1 == isResource || "zjmf_api" === savedApiType' v-model="editProductFormData.stock_control"></el-switch>
          </el-form-item>
          <el-form-item v-if="1 == editProductFormData.stock_control" :label="$lang.quantity_stock" prop="qty">
            <el-input-number :style='{   width: "50%" }' size="small" clearable="" :disabled='(0 === editProductFormData.stock_control || "zjmf_api" === zjmfApitypeShow) &amp;&amp; 1 == isResource || "zjmf_api" === savedApiType' :min="0" v-model="editProductFormData.qty"></el-input-number>
          </el-form-item>
          <el-form-item :label="$lang.whether_multiple_purchases_allowed" prop="allow_qty">
            <el-switch :active-value="1" :inactive-value="0" :active-text="$lang.whether_multiple_purchases_allowed_active" :disabled='"zjmf_api" === zjmfApitypeShow &amp;&amp; 1 == isResource || "zjmf_api" === savedApiType &amp;&amp; "payment" != upstream_auto_setup' v-model="editProductFormData.allow_qty"></el-switch>
          </el-form-item>
          <template v-if="$hiddenFunc">
            <el-form-item :label="$lang.display_not_feature" prop="is_featured">
              <el-switch :active-value="1" :inactive-value="0" :active-text="$lang.display_not_feature_active" :disabled='1 == isResource || "zjmf_api" === savedApiType &amp;&amp; "payment" != upstream_auto_setup' v-model="editProductFormData.is_featured"></el-switch>
            </el-form-item>
          </template>
          <el-form-item :label="$lang.whether_to_hide" prop="hidden">
            <el-switch :active-value="1" :inactive-value="0" :active-text="$lang.whether_to_hide_active" :disabled='1 == isResource || "zjmf_api" === savedApiType &amp;&amp; "payment" != upstream_auto_setup' v-model="editProductFormData.hidden"></el-switch>
          </el-form-item>
          <el-form-item :label="$lang.purchase_whether_need_real_name" prop="is_truename">
            <el-switch :active-value="1" :inactive-value="0" :active-text="$lang.purchase_whether_need_real_name_active" :disabled='1 == isResource || "zjmf_api" === savedApiType &amp;&amp; "payment" != upstream_auto_setup' v-model="editProductFormData.is_truename"></el-switch>
          </el-form-item>
          <template v-if="$hiddenFunc">
            <el-form-item :label="$lang.whether_the_shelves" prop="retired">
              <el-switch :active-value="1" :inactive-value="0" :active-text="$lang.whether_the_shelves_active" :disabled='1 == isResource || "zjmf_api" === savedApiType &amp;&amp; "payment" != upstream_auto_setup' v-model="editProductFormData.retired"></el-switch>
            </el-form-item>
          </template>
          <el-form-item :label="$lang.purchase_binding_mobile_phone" prop="is_bind_phone">
            <el-switch :active-value="1" :inactive-value="0" :active-text="$lang.purchase_binding_mobile_phone_active" :disabled='1 == isResource || "zjmf_api" === savedApiType &amp;&amp; "payment" != upstream_auto_setup' v-model="editProductFormData.is_bind_phone"></el-switch>
          </el-form-item>
          <el-form-item :label="$lang.maximum_customer_purchase_quantity_hint" prop="clientscount">
            <span slot="label">&#32;{{ $lang.maximum_customer_purchase_quantity }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.maximum_customer_purchase_quantity_hint }}</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
            <el-input-number size="small" :min="0" :controls="false" :disabled='1 == isResource || "zjmf_api" === savedApiType &amp;&amp; "payment" != upstream_auto_setup' v-model="editProductFormData.clientscount"></el-input-number>
            <span class="ml-5">{{ $lang.an }}</span>
          </el-form-item>
          <el-form-item :label="$lang.product_num_calc_rules" prop="">
            <el-select :style='{   width: "220px" }' :disabled='0 == zjmf_cw_license_type &amp;&amp; 1 == isResource || "zjmf_api" === savedApiType &amp;&amp; "payment" != upstream_auto_setup' size="small" :placeholder="$lang.product_num_calc_rules_tip" v-model="editProductFormData.clientscount_rule">
              <el-option v-for="(e, t) in productNumCalcRules" :key="t" :label="e.name" :value="e.id"></el-option>
            </el-select>
          </el-form-item>
          <el-form-item :label="$lang.client_apply_stopping" prop="cancel_control">
            <el-switch :active-value="1" :inactive-value="0" :active-text="$lang.client_apply_stopping_active" :disabled='1 == isResource || "zjmf_api" === savedApiType &amp;&amp; "payment" != upstream_auto_setup' @change="freeChange" v-model="editProductFormData.cancel_control"></el-switch>
          </el-form-item>
        </el-tab-pane>
        <el-tab-pane :label="$lang.pricing_two" name="pricing">
          <el-row class="pricing-box" :gutter="15">
            <el-col v-if='"zjmf_api" === zjmfApitypeShow' :span="24">
              <el-form-item :label="$lang.pricing_scheme" prop="pay_type">
                <el-select size="small" @change="priceTypeChange" v-model="editProductFormData.upstream_price_type">
                  <el-option value="percent" :label="$lang.percentage"></el-option>
                  <el-option value="custom" :label="$lang.custom"></el-option>
                </el-select>
              </el-form-item>
            </el-col>
            <el-col v-if='"percent" === editProductFormData.upstream_price_type &amp;&amp; "zjmf_api" === zjmfApitypeShow' :span="24">
              <el-form-item :label="$lang.percentage" prop="pay_type">
                <span style="position: relative">
                  <el-input-number size="small" :controls="false" v-model="editProductFormData.upstream_price_value"></el-input-number>
                  <span style="position: absolute; right: 5px">%</span>
                </span>
              </el-form-item>
            </el-col>
            <el-col v-if='"zjmf_api" === zjmfApitypeShow &amp;&amp; flag.bates' :span="24">
              <el-form-item :label="$lang.agent_discount">
                <span style="position: relative">
                  <el-input style="width: 170px" size="small" disabled="" v-model="flag.bates"></el-input>
                  <span v-if="1 === flag.type" style="position: absolute; right: 5px">%</span>
                </span>
              </el-form-item>
            </el-col>
            <el-col class="pay_type" :span="24">
              <el-form-item :label="$lang.type_payment" prop="pay_type">
                <el-radio-group :disabled='"zjmf_api" === zjmfApitypeShow' v-model="editProductFormData.pay_type">
                  <el-radio v-for="(t, l) in pay_typeOptions" :key="l" :label="t.value">{{ t.label }}&#32;</el-radio>
                </el-radio-group>
              </el-form-item>
            </el-col>
            <el-col v-if='"onetime" === editProductFormData.pay_type' class="onetime_table" :xs="24" :sm="24" :md="{   span: 2 === optType ? 24 : 20,   offset: 2 === optType ? 0 : 2 }" :lg="{   span: 2 === optType ? 18 : 16,   offset: 2 }" :xl="{   span: 2 === optType ? 12 : 10,   offset: 2 }">
              <el-table style="width: 100%" :data="tableData" border="">
                <el-table-column v-if="3 === optType" key="1" :label="$lang.currency" width="80" align="center">
                  <template slot-scope="{ row: l }">
                    <span v-if="l.currency">{{ l.currency.code }}</span>
                  </template>
                </el-table-column>
                <el-table-column v-if="1 === optType" key="2" :label="$lang.currency" width="80" align="center">
                  <template slot-scope="{ row: l }">
                    <span v-if="l.currencyCost">{{ l.currencyCost.code }}</span>
                  </template>
                </el-table-column>
                <el-table-column v-if="2 === optType" key="3" :label="$lang.currency" width="80" align="center">
                  <template slot-scope="{ row: l }">
                    <span v-if="l.currencyCost">{{ l.currencyCost.code }}/{{ l.currency.code }}</span>
                  </template>
                </el-table-column>
                <el-table-column v-if="1 === optType" key="5" :label="$lang.initial_installation_cost" align="center">
                  <template slot-scope="{ row: row }">
                    <el-input-number class="w-100" size="small" :precision="2" :min="0" :controls="false" :disabled="true" v-model="row.currencyCost.osetupfee"></el-input-number>
                  </template>
                </el-table-column>
                <el-table-column v-if="2 === optType" key="6" :label="$lang.initial_installation_cost_installation_fee" align="center">
                  <template slot-scope="{ row: row }"><el-input-number class="w-100" size="small" :precision="2" :min="0" :controls="false" :disabled="true" v-model="row.currencyCost.osetupfee"></el-input-number> / <el-input-number class="w-100" size="small" :precision="2" :min="0" :controls="false" :disabled="!row.checkedOne" v-model="row.currency.osetupfee"></el-input-number></template>
                </el-table-column>
                <el-table-column v-if="3 === optType" key="7" :label="$lang.installation_fee" align="center">
                  <template slot-scope="{ row: row }">
                    <el-input-number class="w-100" size="small" :precision="2" :min="0" :controls="false" :disabled="!row.checkedOne" v-model="row.currency.osetupfee"></el-input-number>
                  </template>
                </el-table-column>
                <el-table-column v-if="1 === optType" key="8" :label="$lang.price_cost" align="center">
                  <template slot-scope="{ row: row }">
                    <el-input-number class="w-100" size="small" :precision="2" :min="0" :controls="false" :disabled="true" v-model="row.currencyCost.onetime"></el-input-number>
                  </template>
                </el-table-column>
                <el-table-column v-if="2 === optType" key="9" :label="$lang.price_cost_price" align="center">
                  <template slot-scope="{ row: row }"><el-input-number class="w-100" size="small" :precision="2" :min="0" :controls="false" :disabled="true" v-model="row.currencyCost.onetime"></el-input-number> / <el-input-number class="w-100" size="small" :precision="2" :min="0" :controls="false" :disabled="!row.checkedOne" v-model="row.currency.onetime"></el-input-number></template>
                </el-table-column>
                <el-table-column v-if="3 === optType" key="10" :label="$lang.price" align="center">
                  <template slot-scope="{ row: row }">
                    <el-input-number class="w-100" size="small" :precision="2" :min="0" :controls="false" :disabled="!row.checkedOne" v-model="row.currency.onetime"></el-input-number>
                  </template>
                </el-table-column>
                <el-table-column key="11" :label="$lang.start_using" width="60" align="center">
                  <template slot-scope="{ row: row }">
                    <el-checkbox :disabled='"percent" === editProductFormData.upstream_price_type &amp;&amp; "zjmf_api" === zjmfApitypeShow' @change="changeOne($event, row)" v-model="row.checkedOne"></el-checkbox>
                  </template>
                </el-table-column>
              </el-table>
            </el-col>
            <el-col v-if='"recurring" === editProductFormData.pay_type' class="recurring_table" :xs="24" :sm="24" :md="{   span: 2 === optType ? 24 : 20,   offset: 2 === optType ? 0 : 2 }" :lg="{   span: 2 === optType ? 18 : 16,   offset: 2 }" :xl="{   span: 2 === optType ? 12 : 10,   offset: 2 }">
              <div class="tar mb-10 fz-14">
                <i class="el-icon-refresh"></i>
                <el-link class="cursor-pointer" style="color: #2F54EA; font-size: 14px" :disabled="1 == isResource" @click="resetPrice">{{ $lang.replacement_price_1 }}&#32;</el-link>
              </div>
              <el-table :key="timer" style="width: 100%" :data="tableData" border="">
                <el-table-column v-if="3 === optType" key="1" :label="$lang.currency" width="80" align="center">
                  <template slot-scope="{ row: l }">
                    <span v-if="l.currency">{{ l.currency.code }}</span>
                  </template>
                </el-table-column>
                <el-table-column v-if="1 === optType" key="2" :label="$lang.currency" width="80" align="center">
                  <template slot-scope="{ row: l }">
                    <span v-if="l.currencyCost">{{ l.currencyCost.code }}</span>
                  </template>
                </el-table-column>
                <el-table-column v-if="2 === optType" key="3" :label="$lang.currency" width="80" align="center">
                  <template slot-scope="{ row: l }">
                    <span v-if="l.currencyCost">{{ l.currencyCost.code }}/{{ l.currency.code }}</span>
                  </template>
                </el-table-column>
                <el-table-column key="4" width="120" align="center">
                  <template>
                    <div :class='{   tablebox: screenWidth &gt;= 768 || 2 !== optType,   "tablebox-mobile-cycle": screenWidth &lt; 768 &amp;&amp; 2 === optType }'>&#32;{{ $lang.monthly_payment }}</div>
                    <div :class='{   tablebox: screenWidth &gt;= 768 || 2 !== optType,   "tablebox-mobile-cycle": screenWidth &lt; 768 &amp;&amp; 2 === optType }'>&#32;{{ $lang.quarterly_payment }}</div>
                    <div :class='{   tablebox: screenWidth &gt;= 768 || 2 !== optType,   "tablebox-mobile-cycle": screenWidth &lt; 768 &amp;&amp; 2 === optType }'>&#32;{{ $lang.half_a_year }}</div>
                    <div :class='{   tablebox: screenWidth &gt;= 768 || 2 !== optType,   "tablebox-mobile-cycle": screenWidth &lt; 768 &amp;&amp; 2 === optType }'>&#32;{{ $lang.annual_payment }}</div>
                    <div :class='{   tablebox: screenWidth &gt;= 768 || 2 !== optType,   "tablebox-mobile-cycle": screenWidth &lt; 768 &amp;&amp; 2 === optType }'>&#32;{{ $lang.two_years_limit }}</div>
                    <div :class='{   tablebox: screenWidth &gt;= 768 || 2 !== optType,   "tablebox-mobile-cycle": screenWidth &lt; 768 &amp;&amp; 2 === optType }'>&#32;{{ $lang.three_years_limit }}</div>
                    <div :class='{   tablebox: screenWidth &gt;= 768 || 2 !== optType,   "tablebox-mobile-cycle": screenWidth &lt; 768 &amp;&amp; 2 === optType }'>&#32;{{ $lang.four_years_limit }}</div>
                    <div :class='{   tablebox: screenWidth &gt;= 768 || 2 !== optType,   "tablebox-mobile-cycle": screenWidth &lt; 768 &amp;&amp; 2 === optType }'>&#32;{{ $lang.five_years_limit }}</div>
                    <div :class='{   tablebox: screenWidth &gt;= 768 || 2 !== optType,   "tablebox-mobile-cycle": screenWidth &lt; 768 &amp;&amp; 2 === optType }'>&#32;{{ $lang.six_years_limit }}</div>
                    <div :class='{   tablebox: screenWidth &gt;= 768 || 2 !== optType,   "tablebox-mobile-cycle": screenWidth &lt; 768 &amp;&amp; 2 === optType }'>&#32;{{ $lang.seven_years_limit }}</div>
                    <div :class='{   tablebox: screenWidth &gt;= 768 || 2 !== optType,   "tablebox-mobile-cycle": screenWidth &lt; 768 &amp;&amp; 2 === optType }'>&#32;{{ $lang.eight_year_limit }}</div>
                    <div :class='{   tablebox: screenWidth &gt;= 768 || 2 !== optType,   "tablebox-mobile-cycle": screenWidth &lt; 768 &amp;&amp; 2 === optType }'>&#32;{{ $lang.nine_year_limit }}</div>
                    <div :class='{   tablebox: screenWidth &gt;= 768 || 2 !== optType,   "tablebox-mobile-cycle": screenWidth &lt; 768 &amp;&amp; 2 === optType }'>&#32;{{ $lang.ten_year_limit }}</div>
                    <div class="dayhour" :class='{   tablebox: screenWidth &gt;= 768 || 2 !== optType,   "tablebox-mobile-cycle": screenWidth &lt; 768 &amp;&amp; 2 === optType }'>
                      <el-input-number style="width: 50%" size="small" :controls="false" :disabled='"zjmf_api" === savedApiType &amp;&amp; "payment" != upstream_auto_setup' v-model="editProductFormData.pay_day_cycle"></el-input-number>
                      <span class="ml-5">{{ $lang.day }}</span>
                    </div>
                    <div class="dayhour" :class='{   tablebox: screenWidth &gt;= 768 || 2 !== optType,   "tablebox-mobile-cycle": screenWidth &lt; 768 &amp;&amp; 2 === optType }'>
                      <el-input-number style="width: 50%" size="small" :controls="false" :precision="0" :disabled='"zjmf_api" === savedApiType &amp;&amp; "payment" != upstream_auto_setup' v-model="editProductFormData.pay_hour_cycle"></el-input-number>
                      <span class="ml-5">{{ $lang.hour }}</span>
                    </div>
                  </template>
                </el-table-column>
                <el-table-column v-if="1 === optType" key="5" :label="$lang.initial_installation_cost" align="center">
                  <template slot-scope="{ row: row }">
                    <div class="tablebox">
                      <el-input-number v-if="row.currencyCost" class="w-100" size="small" :precision="2" :min="0" :controls="false" :disabled="true" v-model="row.currencyCost.msetupfee"></el-input-number>
                    </div>
                    <div class="tablebox">
                      <el-input-number v-if="row.currencyCost" class="w-100" size="small" :precision="2" :min="0" :controls="false" :disabled="true" v-model="row.currencyCost.qsetupfee"></el-input-number>
                    </div>
                    <div class="tablebox">
                      <el-input-number v-if="row.currencyCost" class="w-100" size="small" :precision="2" :min="0" :controls="false" :disabled="true" v-model="row.currencyCost.ssetupfee"></el-input-number>
                    </div>
                    <div class="tablebox">
                      <el-input-number v-if="row.currencyCost" class="w-100" size="small" :precision="2" :min="0" :controls="false" :disabled="true" v-model="row.currencyCost.asetupfee"></el-input-number>
                    </div>
                    <div class="tablebox">
                      <el-input-number v-if="row.currencyCost" class="w-100" size="small" :precision="2" :min="0" :controls="false" :disabled="true" v-model="row.currencyCost.bsetupfee"></el-input-number>
                    </div>
                    <div class="tablebox">
                      <el-input-number v-if="row.currencyCost" class="w-100" size="small" :precision="2" :min="0" :controls="false" :disabled="true" v-model="row.currencyCost.tsetupfee"></el-input-number>
                    </div>
                    <div class="tablebox">
                      <el-input-number v-if="row.currencyCost" class="w-100" size="small" :precision="2" :min="0" :controls="false" :disabled="true" v-model="row.currencyCost.foursetupfee"></el-input-number>
                    </div>
                    <div class="tablebox">
                      <el-input-number v-if="row.currencyCost" class="w-100" size="small" :precision="2" :min="0" :controls="false" :disabled="true" v-model="row.currencyCost.fivesetupfee"></el-input-number>
                    </div>
                    <div class="tablebox">
                      <el-input-number v-if="row.currencyCost" class="w-100" size="small" :precision="2" :min="0" :controls="false" :disabled="true" v-model="row.currencyCost.sixsetupfee"></el-input-number>
                    </div>
                    <div class="tablebox">
                      <el-input-number v-if="row.currencyCost" class="w-100" size="small" :precision="2" :min="0" :controls="false" :disabled="true" v-model="row.currencyCost.sevensetupfee"></el-input-number>
                    </div>
                    <div class="tablebox">
                      <el-input-number v-if="row.currencyCost" class="w-100" size="small" :precision="2" :min="0" :controls="false" :disabled="true" v-model="row.currencyCost.eightsetupfee"></el-input-number>
                    </div>
                    <div class="tablebox">
                      <el-input-number v-if="row.currencyCost" class="w-100" size="small" :precision="2" :min="0" :controls="false" :disabled="true" v-model="row.currencyCost.ninesetupfee"></el-input-number>
                    </div>
                    <div class="tablebox">
                      <el-input-number v-if="row.currencyCost" class="w-100" size="small" :precision="2" :min="0" :controls="false" :disabled="true" v-model="row.currencyCost.tensetupfee"></el-input-number>
                    </div>
                    <div class="tablebox">
                      <el-input-number v-if="row.currencyCost" class="w-100" size="small" :precision="2" :min="0" :controls="false" :disabled="true" v-model="row.currencyCost.dsetupfee"></el-input-number>
                    </div>
                    <div class="tablebox">
                      <el-input-number v-if="row.currencyCost" class="w-100" size="small" :precision="2" :min="0" :controls="false" :disabled="true" v-model="row.currencyCost.hsetupfee"></el-input-number>
                    </div>
                  </template>
                </el-table-column>
                <el-table-column v-if="2 === optType" key="6" :label="$lang.initial_installation_cost_installation_fee" align="center">
                  <template slot-scope="{ row: row }">
                    <div :class='{   tablebox: screenWidth &gt;= 768,   "tablebox-mobile-price": screenWidth &lt; 768 }'><el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="true" v-model="row.currencyCost.msetupfee"></el-input> / <el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="!row.checkedMonth" @input="monthlySetfeeChange(row)" v-model="row.currency.msetupfee"></el-input></div>
                    <div :class='{   tablebox: screenWidth &gt;= 768,   "tablebox-mobile-price": screenWidth &lt; 768 }'><el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="true" v-model="row.currencyCost.qsetupfee"></el-input> / <el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="!row.checkedQuarter" @input="function (t) {   quarterlySetfeeChange(row); }" v-model="row.currency.qsetupfee"></el-input></div>
                    <div :class='{   tablebox: screenWidth &gt;= 768,   "tablebox-mobile-price": screenWidth &lt; 768 }'><el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="true" v-model="row.currencyCost.ssetupfee"></el-input> / <el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="!row.checkedHafe" @input="semiannuallySetfeeChange(row)" v-model="row.currency.ssetupfee"></el-input></div>
                    <div :class='{   tablebox: screenWidth &gt;= 768,   "tablebox-mobile-price": screenWidth &lt; 768 }'><el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="true" v-model="row.currencyCost.asetupfee"></el-input> / <el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="!row.checkedYear" @input="annuallySetfeeChange(row)" v-model="row.currency.asetupfee"></el-input></div>
                    <div :class='{   tablebox: screenWidth &gt;= 768,   "tablebox-mobile-price": screenWidth &lt; 768 }'><el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="true" v-model="row.currencyCost.bsetupfee"></el-input> / <el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="!row.checkedTwo" @input="bienniallySetfeeChange(row)" v-model="row.currency.bsetupfee"></el-input></div>
                    <div :class='{   tablebox: screenWidth &gt;= 768,   "tablebox-mobile-price": screenWidth &lt; 768 }'><el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="true" v-model="row.currencyCost.tsetupfee"></el-input> / <el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="!row.checkedThree" @input="trienniallySetfeeChange(row)" v-model="row.currency.tsetupfee"></el-input></div>
                    <div :class='{   tablebox: screenWidth &gt;= 768,   "tablebox-mobile-price": screenWidth &lt; 768 }'><el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="true" v-model="row.currencyCost.foursetupfee"></el-input> / <el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="!row.checkedFour" @input="fourlySetfeeChange(row)" v-model="row.currency.foursetupfee"></el-input></div>
                    <div :class='{   tablebox: screenWidth &gt;= 768,   "tablebox-mobile-price": screenWidth &lt; 768 }'><el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="true" v-model="row.currencyCost.fivesetupfee"></el-input> / <el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="!row.checkedFive" @input="fivelySetfeeChange(row)" v-model="row.currency.fivesetupfee"></el-input></div>
                    <div :class='{   tablebox: screenWidth &gt;= 768,   "tablebox-mobile-price": screenWidth &lt; 768 }'><el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="true" v-model="row.currencyCost.sixsetupfee"></el-input> / <el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="!row.checkedSix" @input="sixlySetfeeChange(row)" v-model="row.currency.sixsetupfee"></el-input></div>
                    <div :class='{   tablebox: screenWidth &gt;= 768,   "tablebox-mobile-price": screenWidth &lt; 768 }'><el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="true" v-model="row.currencyCost.sevensetupfee"></el-input> / <el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="!row.checkedSeven" @input="sevenlySetfeeChange(row)" v-model="row.currency.sevensetupfee"></el-input></div>
                    <div :class='{   tablebox: screenWidth &gt;= 768,   "tablebox-mobile-price": screenWidth &lt; 768 }'><el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="true" v-model="row.currencyCost.eightsetupfee"></el-input> / <el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="!row.checkedEight" @input="eightlySetfeeChange(row)" v-model="row.currency.eightsetupfee"></el-input></div>
                    <div :class='{   tablebox: screenWidth &gt;= 768,   "tablebox-mobile-price": screenWidth &lt; 768 }'><el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="true" v-model="row.currencyCost.ninesetupfee"></el-input> / <el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="!row.checkedNine" @input="ninelySetfeeChange(row)" v-model="row.currency.ninesetupfee"></el-input></div>
                    <div :class='{   tablebox: screenWidth &gt;= 768,   "tablebox-mobile-price": screenWidth &lt; 768 }'><el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="true" v-model="row.currencyCost.tensetupfee"></el-input> / <el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="!row.checkedTen" v-model="row.currency.tensetupfee"></el-input></div>
                    <div :class='{   tablebox: screenWidth &gt;= 768,   "tablebox-mobile-price": screenWidth &lt; 768 }'><el-input v-if="row.currencyCost" type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="true" v-model="row.currencyCost.dsetupfee"></el-input> / <el-input v-if="row.currency" type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="!row.checkedDay" v-model="row.currency.dsetupfee"></el-input></div>
                    <div :class='{   tablebox: screenWidth &gt;= 768,   "tablebox-mobile-price": screenWidth &lt; 768 }'><el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="true" v-model="row.currencyCost.hsetupfee"></el-input> / <el-input v-if="row.currency" type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="!row.checkedHour" v-model="row.currency.hsetupfee"></el-input></div>
                  </template>
                </el-table-column>
                <el-table-column v-if="3 === optType" key="7" :label="$lang.installation_fee" align="center">
                  <template slot-scope="{ row: row }">
                    <div class="tablebox">
                      <el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="!row.checkedMonth" @input="monthlySetfeeChange(row)" v-model="row.currency.msetupfee"></el-input>
                    </div>
                    <div class="tablebox">
                      <el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="!row.checkedQuarter" @input="quarterlySetfeeChange(row)" v-model="row.currency.qsetupfee"></el-input>
                    </div>
                    <div class="tablebox">
                      <el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="!row.checkedHafe" @input="semiannuallySetfeeChange(row)" v-model="row.currency.ssetupfee"></el-input>
                    </div>
                    <div class="tablebox">
                      <el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="!row.checkedYear" @input="annuallySetfeeChange(row)" v-model="row.currency.asetupfee"></el-input>
                    </div>
                    <div class="tablebox">
                      <el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="!row.checkedTwo" @input="bienniallySetfeeChange(row)" v-model="row.currency.bsetupfee"></el-input>
                    </div>
                    <div class="tablebox">
                      <el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="!row.checkedThree" @input="trienniallySetfeeChange(row)" v-model="row.currency.tsetupfee"></el-input>
                    </div>
                    <div class="tablebox">
                      <el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="!row.checkedFour" @input="fourlySetfeeChange(row)" v-model="row.currency.foursetupfee"></el-input>
                    </div>
                    <div class="tablebox">
                      <el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="!row.checkedFive" @input="fivelySetfeeChange(row)" v-model="row.currency.fivesetupfee"></el-input>
                    </div>
                    <div class="tablebox">
                      <el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="!row.checkedSix" @input="sixlySetfeeChange(row)" v-model="row.currency.sixsetupfee"></el-input>
                    </div>
                    <div class="tablebox">
                      <el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="!row.checkedSeven" @input="sevenlySetfeeChange(row)" v-model="row.currency.sevensetupfee"></el-input>
                    </div>
                    <div class="tablebox">
                      <el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="!row.checkedEight" @input="eightlySetfeeChange(row)" v-model="row.currency.eightsetupfee"></el-input>
                    </div>
                    <div class="tablebox">
                      <el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="!row.checkedNine" @input="ninelySetfeeChange(row)" v-model="row.currency.ninesetupfee"></el-input>
                    </div>
                    <div class="tablebox">
                      <el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="!row.checkedTen" v-model="row.currency.tensetupfee"></el-input>
                    </div>
                    <div class="tablebox">
                      <el-input v-if="row.currency" type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="!row.checkedDay" v-model="row.currency.dsetupfee"></el-input>
                    </div>
                    <div class="tablebox">
                      <el-input v-if="row.currency" type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="!row.checkedHour" v-model="row.currency.hsetupfee"></el-input>
                    </div>
                  </template>
                </el-table-column>
                <el-table-column v-if="1 === optType" key="8" :label="$lang.price_cost" align="center">
                  <template slot-scope="{ row: row }" v-if="row.currencyCost">
                    <div class="tablebox">
                      <el-input-number class="w-100" size="small" :precision="2" :min="0" :controls="false" :disabled="true" v-model="row.currencyCost.monthly"></el-input-number>
                    </div>
                    <div class="tablebox">
                      <el-input-number class="w-100" size="small" :precision="2" :min="0" :controls="false" :disabled="true" v-model="row.currencyCost.quarterly"></el-input-number>
                    </div>
                    <div class="tablebox">
                      <el-input-number class="w-100" size="small" :precision="2" :min="0" :controls="false" :disabled="true" v-model="row.currencyCost.semiannually"></el-input-number>
                    </div>
                    <div class="tablebox">
                      <el-input-number class="w-100" size="small" :precision="2" :min="0" :controls="false" :disabled="true" v-model="row.currencyCost.annually"></el-input-number>
                    </div>
                    <div class="tablebox">
                      <el-input-number class="w-100" size="small" :precision="2" :min="0" :controls="false" :disabled="true" v-model="row.currencyCost.biennially"></el-input-number>
                    </div>
                    <div class="tablebox">
                      <el-input-number class="w-100" size="small" :precision="2" :min="0" :controls="false" :disabled="true" v-model="row.currencyCost.triennially"></el-input-number>
                    </div>
                    <div class="tablebox">
                      <el-input-number class="w-100" size="small" :precision="2" :min="0" :controls="false" :disabled="true" v-model="row.currencyCost.fourly"></el-input-number>
                    </div>
                    <div class="tablebox">
                      <el-input-number class="w-100" size="small" :precision="2" :min="0" :controls="false" :disabled="true" v-model="row.currencyCost.fively"></el-input-number>
                    </div>
                    <div class="tablebox">
                      <el-input-number class="w-100" size="small" :precision="2" :min="0" :controls="false" :disabled="true" v-model="row.currencyCost.sixly"></el-input-number>
                    </div>
                    <div class="tablebox">
                      <el-input-number class="w-100" size="small" :precision="2" :min="0" :controls="false" :disabled="true" v-model="row.currencyCost.sevenly"></el-input-number>
                    </div>
                    <div class="tablebox">
                      <el-input-number class="w-100" size="small" :precision="2" :min="0" :controls="false" :disabled="true" v-model="row.currencyCost.eightly"></el-input-number>
                    </div>
                    <div class="tablebox">
                      <el-input-number class="w-100" size="small" :precision="2" :min="0" :controls="false" :disabled="true" v-model="row.currencyCost.ninely"></el-input-number>
                    </div>
                    <div class="tablebox">
                      <el-input-number class="w-100" size="small" :precision="2" :min="0" :controls="false" :disabled="true" v-model="row.currencyCost.tenly"></el-input-number>
                    </div>
                    <div class="tablebox">
                      <el-input-number class="w-100" size="small" :precision="2" :min="0" :controls="false" :disabled="true" v-model="row.currencyCost.day"></el-input-number>
                    </div>
                    <div class="tablebox">
                      <el-input-number class="w-100" size="small" :precision="2" :min="0" :controls="false" :disabled="true" v-model="row.currencyCost.hour"></el-input-number>
                    </div>
                  </template>
                </el-table-column>
                <el-table-column v-if="2 === optType" key="9" :label="$lang.price_cost_price" align="center">
                  <template slot-scope="{ row: row }">
                    <div :class='{   tablebox: screenWidth &gt;= 768,   "tablebox-mobile-price": screenWidth &lt; 768 }'><el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="true" v-model="row.currencyCost.monthly"></el-input> / <el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="!row.checkedMonth" @input="monthlyPriceChange(row)" v-model="row.currency.monthly"></el-input></div>
                    <div :class='{   tablebox: screenWidth &gt;= 768,   "tablebox-mobile-price": screenWidth &lt; 768 }'><el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="true" v-model="row.currencyCost.quarterly"></el-input> / <el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="!row.checkedQuarter" @input="quarterlyPriceChange(row)" v-model="row.currency.quarterly"></el-input></div>
                    <div :class='{   tablebox: screenWidth &gt;= 768,   "tablebox-mobile-price": screenWidth &lt; 768 }'><el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="true" v-model="row.currencyCost.semiannually"></el-input> / <el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="!row.checkedHafe" @input="semiannuallyPriceChange(row)" v-model="row.currency.semiannually"></el-input></div>
                    <div :class='{   tablebox: screenWidth &gt;= 768,   "tablebox-mobile-price": screenWidth &lt; 768 }'><el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="true" v-model="row.currencyCost.annually"></el-input> / <el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="!row.checkedYear" @input="annuallyPriceChange(row)" v-model="row.currency.annually"></el-input></div>
                    <div :class='{   tablebox: screenWidth &gt;= 768,   "tablebox-mobile-price": screenWidth &lt; 768 }'><el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="true" v-model="row.currencyCost.biennially"></el-input> / <el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="!row.checkedTwo" @input="bienniallyPriceChange(row)" v-model="row.currency.biennially"></el-input></div>
                    <div :class='{   tablebox: screenWidth &gt;= 768,   "tablebox-mobile-price": screenWidth &lt; 768 }'><el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="true" v-model="row.currencyCost.triennially"></el-input> / <el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="!row.checkedThree" @input="trienniallyPriceChange(row)" v-model="row.currency.triennially"></el-input></div>
                    <div :class='{   tablebox: screenWidth &gt;= 768,   "tablebox-mobile-price": screenWidth &lt; 768 }'><el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="true" v-model="row.currencyCost.fourly"></el-input> / <el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="!row.checkedFour" @input="fourlyPriceChange(row)" v-model="row.currency.fourly"></el-input></div>
                    <div :class='{   tablebox: screenWidth &gt;= 768,   "tablebox-mobile-price": screenWidth &lt; 768 }'><el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="true" v-model="row.currencyCost.fively"></el-input> / <el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="!row.checkedFive" @input="fivelyPriceChange(row)" v-model="row.currency.fively"></el-input></div>
                    <div :class='{   tablebox: screenWidth &gt;= 768,   "tablebox-mobile-price": screenWidth &lt; 768 }'><el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="true" v-model="row.currencyCost.sixly"></el-input> / <el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="!row.checkedSix" @input="sixlyPriceChange(row)" v-model="row.currency.sixly"></el-input></div>
                    <div :class='{   tablebox: screenWidth &gt;= 768,   "tablebox-mobile-price": screenWidth &lt; 768 }'><el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="true" v-model="row.currencyCost.sevenly"></el-input> / <el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="!row.checkedSeven" @input="sevenlyPriceChange(row)" v-model="row.currency.sevenly"></el-input></div>
                    <div :class='{   tablebox: screenWidth &gt;= 768,   "tablebox-mobile-price": screenWidth &lt; 768 }'><el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="true" v-model="row.currencyCost.eightly"></el-input> / <el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="!row.checkedEight" @input="eightlyPriceChange(row)" v-model="row.currency.eightly"></el-input></div>
                    <div :class='{   tablebox: screenWidth &gt;= 768,   "tablebox-mobile-price": screenWidth &lt; 768 }'><el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="true" v-model="row.currencyCost.ninely"></el-input> / <el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="!row.checkedNine" @input="ninelyPriceChange(row)" v-model="row.currency.ninely"></el-input></div>
                    <div :class='{   tablebox: screenWidth &gt;= 768,   "tablebox-mobile-price": screenWidth &lt; 768 }'><el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="true" v-model="row.currencyCost.tenly"></el-input> / <el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="!row.checkedTen" v-model="row.currency.tenly"></el-input></div>
                    <div :class='{   tablebox: screenWidth &gt;= 768,   "tablebox-mobile-price": screenWidth &lt; 768 }'><el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="true" v-model="row.currencyCost.day"></el-input> / <el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="!row.checkedDay" v-model="row.currency.day"></el-input></div>
                    <div :class='{   tablebox: screenWidth &gt;= 768,   "tablebox-mobile-price": screenWidth &lt; 768 }'><el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="true" v-model="row.currencyCost.hour"></el-input> / <el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="!row.checkedHour" v-model="row.currency.hour"></el-input></div>
                  </template>
                </el-table-column>
                <el-table-column v-if="3 === optType" key="10" :label="$lang.price" align="center">
                  <template slot-scope="{ row: row }">
                    <div class="tablebox">
                      <el-input type="number" size="small" :precision="2" oninput="if(value&lt;0) {value = 0}" :disabled="!row.checkedMonth" @input="monthlyPriceChange(row)" v-model="row.currency.monthly"></el-input>
                    </div>
                    <div class="tablebox">
                      <el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="!row.checkedQuarter" @input="quarterlyPriceChange(row)" v-model="row.currency.quarterly"></el-input>
                    </div>
                    <div class="tablebox">
                      <el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="!row.checkedHafe" @input="semiannuallyPriceChange(row)" v-model="row.currency.semiannually"></el-input>
                    </div>
                    <div class="tablebox">
                      <el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="!row.checkedYear" @input="annuallyPriceChange(row)" v-model="row.currency.annually"></el-input>
                    </div>
                    <div class="tablebox">
                      <el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="!row.checkedTwo" @input="bienniallyPriceChange(row)" v-model="row.currency.biennially"></el-input>
                    </div>
                    <div class="tablebox">
                      <el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="!row.checkedThree" @input="trienniallyPriceChange(row)" v-model="row.currency.triennially"></el-input>
                    </div>
                    <div class="tablebox">
                      <el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="!row.checkedFour" @input="fourlyPriceChange(row)" v-model="row.currency.fourly"></el-input>
                    </div>
                    <div class="tablebox">
                      <el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="!row.checkedFive" @input="fivelyPriceChange(row)" v-model="row.currency.fively"></el-input>
                    </div>
                    <div class="tablebox">
                      <el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="!row.checkedSix" @input="sixlyPriceChange(row)" v-model="row.currency.sixly"></el-input>
                    </div>
                    <div class="tablebox">
                      <el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="!row.checkedSeven" @input="sevenlyPriceChange(row)" v-model="row.currency.sevenly"></el-input>
                    </div>
                    <div class="tablebox">
                      <el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="!row.checkedEight" @input="eightlyPriceChange(row)" v-model="row.currency.eightly"></el-input>
                    </div>
                    <div class="tablebox">
                      <el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="!row.checkedNine" @input="ninelyPriceChange(row)" v-model="row.currency.ninely"></el-input>
                    </div>
                    <div class="tablebox">
                      <el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="!row.checkedTen" v-model="row.currency.tenly"></el-input>
                    </div>
                    <div class="tablebox">
                      <el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="!row.checkedDay" v-model="row.currency.day"></el-input>
                    </div>
                    <div class="tablebox">
                      <el-input type="number" size="small" :precision="2" :min="0" :controls="false" :disabled="!row.checkedHour" v-model="row.currency.hour"></el-input>
                    </div>
                  </template>
                </el-table-column>
                <el-table-column key="12" label="" width="120" align="center">
                  <template v-slot:header>
                    <el-select style="width: 100px" size="mini" :placeholder="$lang.please_set_price_automatically" :disabled='1 == isResource || "zjmf_api" === savedApiType &amp;&amp; "payment" != upstream_auto_setup' @change="planSelectChange" v-model="pricePlan">
                      <el-option v-for="(t, l) in plans" :key='"plan" + l' :value="t.value" :label='"close" === t.value ? $lang.closed_text : t.label'>&#32;{{ t.label }}</el-option>
                    </el-select>
                    <el-popover placement="top-start" title="" width="200" trigger="hover">
                      <el-row>
                        <el-col :span="24">{{ $lang.automatic_price_calculation_tips_text }}&#32;</el-col>
                      </el-row>
                      <i class="el-icon-question blue_qus" slot="reference"></i>
                    </el-popover>
                  </template>
                  <template slot-scope="{ row: row }">
                    <div class="tablebox">
                      <el-input class="w-100" size="small" disabled="" @change="monthlyPlanChange(row)" v-model="row.price_plan.monthly"></el-input>
                    </div>
                    <div class="tablebox">
                      <el-input class="w-100" size="small" disabled="" @change="quarterlyPlanChange(row)" v-model="row.price_plan.quarterly"></el-input>
                    </div>
                    <div class="tablebox">
                      <el-input class="w-100" size="small" disabled="" @change="semiannuallyPlanChange(row)" v-model="row.price_plan.semiannually"></el-input>
                    </div>
                    <div class="tablebox">
                      <el-input class="w-100" size="small" disabled="" @change="annuallyPlanChange(row)" v-model="row.price_plan.annually"></el-input>
                    </div>
                    <div class="tablebox">
                      <el-input class="w-100" size="small" disabled="" @change="bienniallyPlanChange(row)" v-model="row.price_plan.biennially"></el-input>
                    </div>
                    <div class="tablebox">
                      <el-input class="w-100" size="small" disabled="" @change="trienniallyPlanChange(row)" v-model="row.price_plan.triennially"></el-input>
                    </div>
                    <div class="tablebox">
                      <el-input class="w-100" size="small" disabled="" @change="fourlyPlanChange(row)" v-model="row.price_plan.fourly"></el-input>
                    </div>
                    <div class="tablebox">
                      <el-input class="w-100" size="small" disabled="" @change="fivelyPlanChange(row)" v-model="row.price_plan.fively"></el-input>
                    </div>
                    <div class="tablebox">
                      <el-input class="w-100" size="small" disabled="" @change="sixlyPlanChange(row)" v-model="row.price_plan.sixly"></el-input>
                    </div>
                    <div class="tablebox">
                      <el-input class="w-100" size="small" disabled="" @change="sevenlyPlanChange(row)" v-model="row.price_plan.sevenly"></el-input>
                    </div>
                    <div class="tablebox">
                      <el-input class="w-100" size="small" disabled="" @change="eightlyPlanChange(row)" v-model="row.price_plan.eightly"></el-input>
                    </div>
                    <div class="tablebox">
                      <el-input class="w-100" size="small" disabled="" @change="ninelyPlanChange(row)" v-model="row.price_plan.ninely"></el-input>
                    </div>
                    <div class="tablebox">
                      <el-input class="w-100" size="small" disabled="" @change="tenlyPlanChange(row)" v-model="row.price_plan.tenly"></el-input>
                    </div>
                    <div class="tablebox">
                      <el-input class="w-100" size="small" disabled="" v-model="zero"></el-input>
                    </div>
                    <div class="tablebox">
                      <el-input class="w-100" size="small" disabled="" v-model="zero"></el-input>
                    </div>
                  </template>
                </el-table-column>
                <el-table-column key="11" :label="$lang.start_using" width="60" align="center">
                  <template slot-scope="{ row: row }">
                    <div :class='{   tablebox: screenWidth &gt;= 768 || 2 !== optType,   "tablebox-mobile-cycle": screenWidth &lt; 768 &amp;&amp; 2 === optType }'>
                      <el-checkbox :disabled='"percent" === editProductFormData.upstream_price_type &amp;&amp; "zjmf_api" === zjmfApitypeShow' @change="changeMonth($event, row)" v-model="row.checkedMonth"></el-checkbox>
                    </div>
                    <div :class='{   tablebox: screenWidth &gt;= 768 || 2 !== optType,   "tablebox-mobile-cycle": screenWidth &lt; 768 &amp;&amp; 2 === optType }'>
                      <el-checkbox :disabled='"percent" === editProductFormData.upstream_price_type &amp;&amp; "zjmf_api" === zjmfApitypeShow' @change="changeQuarter($event, row)" v-model="row.checkedQuarter"></el-checkbox>
                    </div>
                    <div :class='{   tablebox: screenWidth &gt;= 768 || 2 !== optType,   "tablebox-mobile-cycle": screenWidth &lt; 768 &amp;&amp; 2 === optType }'>
                      <el-checkbox :disabled='"percent" === editProductFormData.upstream_price_type &amp;&amp; "zjmf_api" === zjmfApitypeShow' @change="changeHafe($event, row)" v-model="row.checkedHafe"></el-checkbox>
                    </div>
                    <div :class='{   tablebox: screenWidth &gt;= 768 || 2 !== optType,   "tablebox-mobile-cycle": screenWidth &lt; 768 &amp;&amp; 2 === optType }'>
                      <el-checkbox :disabled='"percent" === editProductFormData.upstream_price_type &amp;&amp; "zjmf_api" === zjmfApitypeShow' @change="changeYear($event, row)" v-model="row.checkedYear"></el-checkbox>
                    </div>
                    <div :class='{   tablebox: screenWidth &gt;= 768 || 2 !== optType,   "tablebox-mobile-cycle": screenWidth &lt; 768 &amp;&amp; 2 === optType }'>
                      <el-checkbox :disabled='"percent" === editProductFormData.upstream_price_type &amp;&amp; "zjmf_api" === zjmfApitypeShow' @change="changeTwo($event, row)" v-model="row.checkedTwo"></el-checkbox>
                    </div>
                    <div :class='{   tablebox: screenWidth &gt;= 768 || 2 !== optType,   "tablebox-mobile-cycle": screenWidth &lt; 768 &amp;&amp; 2 === optType }'>
                      <el-checkbox :disabled='"percent" === editProductFormData.upstream_price_type &amp;&amp; "zjmf_api" === zjmfApitypeShow' @change="changeThree($event, row)" v-model="row.checkedThree"></el-checkbox>
                    </div>
                    <div :class='{   tablebox: screenWidth &gt;= 768 || 2 !== optType,   "tablebox-mobile-cycle": screenWidth &lt; 768 &amp;&amp; 2 === optType }'>
                      <el-checkbox :disabled='"percent" === editProductFormData.upstream_price_type &amp;&amp; "zjmf_api" === zjmfApitypeShow' @change="changeFour($event, row)" v-model="row.checkedFour"></el-checkbox>
                    </div>
                    <div :class='{   tablebox: screenWidth &gt;= 768 || 2 !== optType,   "tablebox-mobile-cycle": screenWidth &lt; 768 &amp;&amp; 2 === optType }'>
                      <el-checkbox :disabled='"percent" === editProductFormData.upstream_price_type &amp;&amp; "zjmf_api" === zjmfApitypeShow' @change="changeFive($event, row)" v-model="row.checkedFive"></el-checkbox>
                    </div>
                    <div :class='{   tablebox: screenWidth &gt;= 768 || 2 !== optType,   "tablebox-mobile-cycle": screenWidth &lt; 768 &amp;&amp; 2 === optType }'>
                      <el-checkbox :disabled='"percent" === editProductFormData.upstream_price_type &amp;&amp; "zjmf_api" === zjmfApitypeShow' @change="changeSix($event, row)" v-model="row.checkedSix"></el-checkbox>
                    </div>
                    <div :class='{   tablebox: screenWidth &gt;= 768 || 2 !== optType,   "tablebox-mobile-cycle": screenWidth &lt; 768 &amp;&amp; 2 === optType }'>
                      <el-checkbox :disabled='"percent" === editProductFormData.upstream_price_type &amp;&amp; "zjmf_api" === zjmfApitypeShow' @change="changeSeven($event, row)" v-model="row.checkedSeven"></el-checkbox>
                    </div>
                    <div :class='{   tablebox: screenWidth &gt;= 768 || 2 !== optType,   "tablebox-mobile-cycle": screenWidth &lt; 768 &amp;&amp; 2 === optType }'>
                      <el-checkbox :disabled='"percent" === editProductFormData.upstream_price_type &amp;&amp; "zjmf_api" === zjmfApitypeShow' @change="changeEight($event, row)" v-model="row.checkedEight"></el-checkbox>
                    </div>
                    <div :class='{   tablebox: screenWidth &gt;= 768 || 2 !== optType,   "tablebox-mobile-cycle": screenWidth &lt; 768 &amp;&amp; 2 === optType }'>
                      <el-checkbox :disabled='"percent" === editProductFormData.upstream_price_type &amp;&amp; "zjmf_api" === zjmfApitypeShow' @change="changeNine($event, row)" v-model="row.checkedNine"></el-checkbox>
                    </div>
                    <div :class='{   tablebox: screenWidth &gt;= 768 || 2 !== optType,   "tablebox-mobile-cycle": screenWidth &lt; 768 &amp;&amp; 2 === optType }'>
                      <el-checkbox :disabled='"percent" === editProductFormData.upstream_price_type &amp;&amp; "zjmf_api" === zjmfApitypeShow' @change="changeTen($event, row)" v-model="row.checkedTen"></el-checkbox>
                    </div>
                    <div :class='{   tablebox: screenWidth &gt;= 768 || 2 !== optType,   "tablebox-mobile-cycle": screenWidth &lt; 768 &amp;&amp; 2 === optType }'>
                      <el-checkbox :disabled='"percent" === editProductFormData.upstream_price_type &amp;&amp; "zjmf_api" === zjmfApitypeShow' @change="changeDay($event, row)" v-model="row.checkedDay"></el-checkbox>
                    </div>
                    <div :class='{   tablebox: screenWidth &gt;= 768 || 2 !== optType,   "tablebox-mobile-cycle": screenWidth &lt; 768 &amp;&amp; 2 === optType }'>
                      <el-checkbox :disabled='"percent" === editProductFormData.upstream_price_type &amp;&amp; "zjmf_api" === zjmfApitypeShow' @change="changeHour($event, row)" v-model="row.checkedHour"></el-checkbox>
                    </div>
                  </template>
                </el-table-column>
              </el-table>
            </el-col>
            <el-col v-if="$hiddenFunc" :span="24">
              <el-form-item :label="$lang.way_payment" prop="pay_method">
                <el-radio-group v-model="editProductFormData.pay_method">
                  <el-radio v-for="(t, l) in pay_methodOptions" :key="l" :label="t.value">{{ t.label }}&#32;</el-radio>
                </el-radio-group>
              </el-form-item>
            </el-col>
            <el-col v-if="$hiddenFunc" :xs="23" :sm="12" :md="11" :lg="10" :xl="9">
              <el-form-item :label="$lang.product_deletion_notification_mail" prop="auto_terminate_email">
                <el-select :style='{   width: "100%" }' size="small" :placeholder="$lang.select_product_deletion_notification_mail" v-model="editProductFormData.auto_terminate_email">
                  <el-option v-for="(e, t) in auto_terminate_emailOptions" :key="t" :label="e.name" :value="e.id"></el-option>
                </el-select>
              </el-form-item>
            </el-col>
          </el-row>
        </el-tab-pane>
        <el-tab-pane :label="$lang.trial" name="ontrial">
          <el-row class="ontrial-box" :gutter="15">
            <el-col :xs="24" :sm="24" :md="24" :lg="24" :xl="24">
              <el-form-item :label="$lang.allow_or_not_trial" prop="pay_ontrial_status">
                <el-switch v-if='"free" !== editProductFormData.pay_type' :active-value="1" :inactive-value="0" :disabled="disablePayOntrialStatus" v-model="editProductFormData.pay_ontrial_status"></el-switch>
                <el-tooltip v-else-if='"free" === editProductFormData.pay_type' class="item" effect="light" :content="$lang.free_goods_cannot_be_tried" placement="right">
                  <el-switch disabled=""></el-switch>
                </el-tooltip>
              </el-form-item>
            </el-col>
            <el-col class="onetime_table" :xs="24" :sm="24" :md="{   span: 2 === optType ? 24 : 20,   offset: 2 === optType ? 0 : 2 }" :lg="{   span: 2 === optType ? 18 : 16,   offset: 2 }" :xl="{   span: 2 === optType ? 12 : 10,   offset: 2 }">
              <el-table style="width: 100%" :data="tableData" border="">
                <el-table-column v-if="3 === optType" key="1" :label="$lang.currency" width="80" align="center">
                  <template slot-scope="{ row: l }">
                    <span v-if="l.currency">{{ l.currency.code }}</span>
                  </template>
                </el-table-column>
                <el-table-column v-if="1 === optType" key="2" :label="$lang.currency" width="80" align="center">
                  <template slot-scope="{ row: l }">
                    <span v-if="l.currencyCost">{{ l.currencyCost.code }}</span>
                  </template>
                </el-table-column>
                <el-table-column v-if="2 === optType" key="3" :label="$lang.currency" width="80" align="center">
                  <template slot-scope="{ row: l }">
                    <span v-if="l.currencyCost">{{ l.currencyCost.code }}/{{ l.currency.code }}</span>
                  </template>
                </el-table-column>
                <el-table-column v-if="1 === optType" key="5" :label="$lang.initial_installation_cost" align="center">
                  <template slot-scope="{ row: row }">
                    <el-input-number v-if="row.currencyCost" class="w-100" size="small" :precision="2" :min="0" :controls="false" :disabled="true" v-model="row.currencyCost.ontrialfee"></el-input-number>
                  </template>
                </el-table-column>
                <el-table-column v-if="2 === optType" key="6" :label="$lang.initial_installation_cost_installation_fee" align="center">
                  <template slot-scope="{ row: row }"><el-input-number v-if="row.currencyCost" class="w-100" size="small" :precision="2" :min="0" :controls="false" :disabled="true" v-model="row.currencyCost.ontrialfee"></el-input-number> / <el-input-number v-if="row.currency" class="w-100" size="small" :precision="2" :min="0" :controls="false" :disabled="0 === editProductFormData.pay_ontrial_status" v-model="row.currency.ontrialfee"></el-input-number></template>
                </el-table-column>
                <el-table-column v-if="3 === optType" key="7" :label="$lang.installation_fee" align="center">
                  <template slot-scope="{ row: row }">
                    <el-input-number v-if="row.currency" class="w-100" size="small" :precision="2" :min="0" :controls="false" :disabled="0 === editProductFormData.pay_ontrial_status" v-model="row.currency.ontrialfee"></el-input-number>
                  </template>
                </el-table-column>
                <el-table-column v-if="1 === optType" key="8" :label="$lang.price_cost" align="center">
                  <template slot-scope="{ row: row }">
                    <el-input-number v-if="row.currencyCost" class="w-100" size="small" :precision="2" :min="0" :controls="false" :disabled="true" v-model="row.currencyCost.ontrial"></el-input-number>
                  </template>
                </el-table-column>
                <el-table-column v-if="2 === optType" key="9" :label="$lang.price_cost_price" align="center">
                  <template slot-scope="{ row: row }"><el-input-number v-if="row.currencyCost" class="w-100" size="small" :precision="2" :min="0" :controls="false" :disabled="true" v-model="row.currencyCost.ontrial"></el-input-number> / <el-input-number v-if="row.currency" class="w-100" size="small" :precision="2" :min="0" :controls="false" :disabled="0 === editProductFormData.pay_ontrial_status" v-model="row.currency.ontrial"></el-input-number></template>
                </el-table-column>
                <el-table-column v-if="3 === optType" key="10" :label="$lang.price" align="center">
                  <template slot-scope="{ row: row }">
                    <el-input-number v-if="row.currency" class="w-100" size="small" :precision="2" :min="0" :controls="false" :disabled="0 === editProductFormData.pay_ontrial_status" v-model="row.currency.ontrial"></el-input-number>
                  </template>
                </el-table-column>
              </el-table>
              <el-col v-if='"zjmf_api" === zjmfApitypeShow &amp;&amp; 1 === editProductFormData.pay_ontrial_status' class="try-tip" :span="8">&#32;{{ $lang.upstream_products_trial_condition }}: </el-col>
            </el-col>
            <el-col class="condition-options" :xs="24" :sm="24" :md="24" :lg="24" :xl="24">
              <el-form-item :label="$lang.trial_condition" prop="pay_ontrial_condition">
                <el-col :span="8">
                  <el-checkbox-group :disabled='0 === editProductFormData.pay_ontrial_status &amp;&amp; 1 == isResource || "zjmf_api" === savedApiType' @change="test" v-model="editProductFormData.pay_ontrial_condition">
                    <el-checkbox v-for="(t, l) in pay_ontrial_conditionOptions" :key="l" :label="l">&#32;{{ t }}</el-checkbox>
                  </el-checkbox-group>
                </el-col>
              </el-form-item>
            </el-col>
            <el-col :xs="24" :sm="24" :md="24" :lg="24" :xl="24">
              <el-form-item :label="$lang.trial_time">
                <el-row>
                  <el-col :xs="8" :sm="3" :md="2" :lg="2" :xl="1">
                    <el-input-number style="width: 100%" size="small" :disabled='0 === editProductFormData.pay_ontrial_status || "zjmf_api" === zjmfApitypeShow || "zjmf_api" === savedApiType' :controls="false" v-model="editProductFormData.pay_ontrial_cycle"></el-input-number>
                  </el-col>
                  <el-col style="margin-left: 15px" :span="12">
                    <el-radio-group :disabled='1 == isResource || "zjmf_api" === savedApiType' v-model="editProductFormData.pay_ontrial_cycle_type">
                      <el-radio label="day">{{ $lang.day }}</el-radio>
                      <el-radio label="hour">{{ $lang.hour }}</el-radio>
                    </el-radio-group>
                  </el-col>
                </el-row>
              </el-form-item>
            </el-col>
            <el-col :xs="24" :sm="24" :md="24" :lg="24" :xl="24">
              <el-form-item :label="$lang.allowed_number_creation">
                <el-row>
                  <el-col :xs="8" :sm="3" :md="2" :lg="2" :xl="1">
                    <el-input-number style="width: 100%" size="small" :disabled='0 === editProductFormData.pay_ontrial_status || "zjmf_api" === zjmfApitypeShow || "zjmf_api" === savedApiType' :controls="false" v-model="editProductFormData.pay_ontrial_num"></el-input-number>
                  </el-col>
                  <el-col style="margin-left: 15px" :span="12">{{ $lang.an }}</el-col>
                </el-row>
              </el-form-item>
            </el-col>
            <el-col :xs="24" :sm="24" :md="24" :lg="24" :xl="24">
              <el-form-item :label="$lang.pre_use_num_calc_rules" prop="">
                <el-select class="use-rules" style="width: 240px" :disabled='0 === editProductFormData.pay_ontrial_status || "zjmf_api" === zjmfApitypeShow || 0 == zjmf_cw_license_type || "zjmf_api" === savedApiType' size="small" :placeholder="$lang.pre_use_num_calc_rules_tip" v-model="editProductFormData.pay_ontrial_num_rule">
                  <el-option v-for="(e, t) in productNumCalcRules" :key="t" :label="e.name" :value="e.id"></el-option>
                </el-select>
              </el-form-item>
            </el-col>
          </el-row>
        </el-tab-pane>
        <el-tab-pane :label="$lang.automatic_opening" name="module">
          <div class="wrapper__from mb-20" data-title="">
            <el-row class="max-1200 ml-23">
              <el-form-item :label="$lang.open_mode" prop="api_type">
                <span slot="label">&#32;{{ $lang.open_mode }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">&#32;{{ $lang.not_adding_proxy_item_select_automation_interface }}</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
                <el-select class="mr-10" style="width: 50%" size="small" :disabled='"zjmf_api" === savedApiType &amp;&amp; 1 == isResource || "zjmf_api" === savedApiType' :placeholder="$lang.select_interface_type" clearable="" @change='apiTypeChange("handle")' v-model="editProductFormData.api_type">
                  <el-option v-for="(e, t) in api_typeOptions" :key="t" :label="e.name_zh" :value="e.name"></el-option>
                </el-select>
              </el-form-item>
              <el-form-item :label='"normal" === editProductFormData.api_type ? $lang.interface_group : $lang.supplier' prop="server_group">
                <span v-if='"normal" === editProductFormData.api_type' slot="label">&#32;{{ $lang.the_interface_group }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.the_interface_group_hint }}</el-col><el-col class="tar" :span="24"><router-link v-if='"dcim" === editProductFormData.type' :to='{   path: "/dcim" }' target="_blank"><el-link type="primary">{{ $lang.access_interface_settings }}</el-link></router-link><router-link v-else-if='"dcimcloud" == editProductFormData.type' :to='{   path: "/zjmfcloud" }' target="_blank"><el-link type="primary">{{ $lang.access_interface_settings }}</el-link></router-link><router-link v-else :to='{   path: "/server-settings" }' target="_blank"><el-link type="primary">{{ $lang.access_interface_settings }}</el-link></router-link></el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
                <span v-else slot="label">&#32;{{ $lang.supplier }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.select_supplier_hint }}</el-col><el-col class="tar" :span="24"><router-link :to='{   path: "/zjmf-api" }' target="_blank"><el-link type="primary">{{ $lang.to_set }}</el-link></router-link></el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
                <el-select class="mr-10" style="width: 50%" size="small" :placeholder='"normal" === editProductFormData.api_type ? $lang.select_the_interface_group : $lang.select_suppliers' clearable="" :disabled='1 == isResource || "zjmf_api" === savedApiType' @change="groupChange" v-model="editProductFormData.server_group">
                  <el-option v-for="(e, t) in server_groupOptions" :key="t" :label="e.name" :value="e.id"></el-option>
                </el-select>
                <el-link v-if="moduleMeta.HelpDoc" type="primary" :href="moduleMeta.HelpDoc" target="blank">&#32;{{ $lang.help_document }}&#32;</el-link>
              </el-form-item>
              <el-form-item v-if='"zjmf_api" === zjmfApitypeShow &amp;&amp; !$valIsNull(UpstreamProductsOptions) || "zjmf_api" === savedApiType' label="供应商商品" prop="api_type">
                <span slot="label">&#32;{{ $lang.supplier_goods }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.supplier_goods_hint }}</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
                <el-select class="mr-10" style="width: 50%" size="small" :placeholder="$lang.select_supplier_goods" filterable="" clearable="" :no-data-text="pullingFlag ? $lang.the_pull : $lang.no_data_tow" :disabled='1 == isResource || "zjmf_api" === savedApiType' v-model="editProductFormData.upstream_pid">
                  <el-option-group v-for="t in UpstreamProductsOptions" :key='"group" + t.id' :label="t.name">
                    <el-option v-for="t in t.products" :key='"products" + t.id' :label="t.name" :value="t.id">
                      <div class="fl w-50">{{ t.name }}</div>
                      <div class="fl w-50 tar">{{ product_type[t.type] }}</div>
                    </el-option>
                  </el-option-group>
                </el-select>
                <el-button size="small" type="primary" :loading="syncLoading" @click="syncApiData">&#32;{{ $lang.synchronous_data }}</el-button>
              </el-form-item>
            </el-row>
          </div>
          <div v-if='modulesList.length &amp;&amp; "normal" === editProductFormData.api_type' class="wrapper__from mb-20" data-title="">
            <el-row class="max-1200 ml-23">
              <el-row>
                <el-col v-for="(item, l) in modulesList" :key='l + "moudle"' :xl="12" :lg="12" :sm="24" :xs="24">
                  <el-form-item :label="item.name">
                    <el-row>
                      <el-col :lg="12" :sm="24">
                        <el-input v-if='"text" === item.type' size="small" :placeholder="item.placeholder" :disabled='"zjmf_api" === savedApiType' v-model="item.default"></el-input>
                        <el-input v-else-if='"password" === item.type' size="small" :placeholder="item.placeholder" show-password="" :disabled='"zjmf_api" === savedApiType' v-model="item.default"></el-input>
                        <el-checkbox v-else-if='"yesno" === item.type' true-label="1" false-label="0" :disabled='"zjmf_api" === savedApiType' v-model="item.default">{{ item.description }}&#32;</el-checkbox>
                        <el-radio-group v-else-if='"radio" === item.type' :disabled='"zjmf_api" === savedApiType' v-model="item.default">
                          <el-radio v-for="t in item.options" :key="t.value" :label="t.value">&#32;{{ t.name }}</el-radio>
                        </el-radio-group>
                        <el-select v-else-if='"dropdown" === item.type' :style='{   width: "100%" }' size="small" :placeholder="item.placeholder" :disabled='"zjmf_api" === savedApiType' v-model="item.default">
                          <el-option v-for="e in item.options" :key="e.value" :label="e.name" :value="e.value"></el-option>
                        </el-select>
                        <el-input v-else size="small" type="textarea" :rows="item.rows" :placeholder="item.placeholder" :disabled='"zjmf_api" === savedApiType' v-model="item.default"></el-input>
                      </el-col>
                      <el-col v-if='"yesno" !== item.type' class="ml-10" :lg="11" :sm="24">&#32;{{ item.description }}&#32;</el-col>
                    </el-row>
                  </el-form-item>
                </el-col>
              </el-row>
            </el-row>
          </div>
          <div class="wrapper__from" data-title="">
            <el-row class="max-1200 ml-23">
              <el-form-item :label="$lang.open_mode" prop="auto_setup">
                <el-radio-group :disabled='1 == isResource || "zjmf_api" === savedApiType &amp;&amp; "payment" != upstream_auto_setup' v-model="editProductFormData.auto_setup">
                  <el-radio v-for="(t, l) in auto_setupOptions" :key="l" :label="t.value" :disabled="t.disabled">{{ t.label }}</el-radio>
                </el-radio-group>
              </el-form-item>
            </el-row>
          </div>
        </el-tab-pane>
        <el-tab-pane :label="$lang.product_configuration" name="configuration">
          <el-button size="small" :loading="btnLoading" :disabled='!defaultTableData.length &amp;&amp; tableLoading || 1 == isResource || "zjmf_api" === savedApiType' @click="addOptionHandlePre">&#32;{{ $lang.add_configuration_item }}</el-button>
          <el-button class="fr" size="small" type="success" :disabled='1 == isResource || "zjmf_api" === savedApiType' @click="toSenior">&#32;{{ $lang.advanced_configuration }}</el-button>
          <h4>{{ $lang.default_setting }}</h4>
          <el-row class="mt-20 mb-20">
            <el-col :span="24">
              <el-table class="mt-10" style="width: 100%" :data="defaultTableData" :default-sort='{   prop: "order" }'>
                <div slot="empty">
                  <span v-if="!defaultTableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
                  <span v-if="!(defaultTableData.length || tableLoading)">{{ $lang.no_data }}</span>
                </div>
                <el-table-column fixed="" prop="id" label="ID" sortable="" width="100"></el-table-column>
                <el-table-column fixed="" prop="gid" :label="$lang.group_id" sortable="" width="100"></el-table-column>
                <el-table-column prop="option_name" :label="$lang.configuration_item_name" sortable=""></el-table-column>
                <el-table-column prop="option_type" :label="$lang.configuration_item_type" sortable="">
                  <template slot-scope="t">
                    <span>{{ _f("typeFilter")(t.row.option_type) }}</span>
                  </template>
                </el-table-column>
                <el-table-column prop="order" :label="$lang.sort" sortable="">
                  <template slot-scope="scope">
                    <el-input :style='{   width: "50%" }' size="small" :disabled='"percent" === editProductFormData.upstream_price_type &amp;&amp; "zjmf_api" === zjmfApitypeShow &amp;&amp; 1 == isResource || "zjmf_api" === savedApiType' v-model="scope.row.order"></el-input>
                  </template>
                </el-table-column>
                <el-table-column prop="hidden" :label="$lang.conceal" sortable="">
                  <template slot="header">
                    <span class="mr-5">{{ $lang.conceal }}</span>
                    <el-popover placement="top-start" title="" width="200" trigger="hover">
                      <el-row>
                        <el-col :span="24">{{ $lang.conceal_hint_two }}</el-col>
                      </el-row>
                      <i class="el-icon-question blue_qus" slot="reference"></i>
                    </el-popover>
                  </template>
                  <template slot-scope="scope">
                    <el-checkbox :true-label="1" :false-label="0" :disabled='"percent" === editProductFormData.upstream_price_type &amp;&amp; "zjmf_api" === zjmfApitypeShow &amp;&amp; 1 == isResource || "zjmf_api" === savedApiType' v-model="scope.row.hidden"></el-checkbox>
                  </template>
                </el-table-column>
                <el-table-column prop="upgrade" :label="$lang.upgrade_and_downgrade_allowed" sortable="">
                  <template slot-scope="scope">
                    <el-checkbox :true-label="1" :false-label="0" :disabled='("percent" === editProductFormData.upstream_price_type &amp;&amp; "zjmf_api" === zjmfApitypeShow || 20 == scope.row.option_type) &amp;&amp; 1 == isResource || "zjmf_api" === savedApiType' v-model="scope.row.upgrade"></el-checkbox>
                  </template>
                </el-table-column>
                <el-table-column prop="is_discount" :label="$lang.application_discount_code" sortable="">
                  <template slot-scope="scope">
                    <el-checkbox :true-label="1" :false-label="0" :disabled='"percent" === editProductFormData.upstream_price_type &amp;&amp; "zjmf_api" === zjmfApitypeShow &amp;&amp; 1 == isResource || "zjmf_api" === savedApiType' v-model="scope.row.is_discount"></el-checkbox>
                  </template>
                </el-table-column>
                <el-table-column v-if="1 == edition" prop="is_rebate" :label="$lang.customer_group_discount" sortable="">
                  <template slot-scope="scope">
                    <el-checkbox :true-label="1" :false-label="0" :disabled='1 == isResource || "zjmf_api" === savedApiType' v-model="scope.row.is_rebate"></el-checkbox>
                  </template>
                </el-table-column>
                <el-table-column prop="title" :label="$lang.operate" width="135" align="center">
                  <template slot-scope="t">
                    <el-button class="span-primary" size="small" type="text" icon="el-icon-edit" :disabled='1 == isResource || "zjmf_api" === savedApiType' @click="editOptionHanleClick(t.row)">&#32;{{ $lang.edit }}&#32;</el-button>
                    <el-button class="span-danger" size="small" type="text" icon="el-icon-delete" :disabled='"percent" === editProductFormData.upstream_price_type &amp;&amp; "zjmf_api" === editProductFormData.api_type &amp;&amp; 1 == isResource || "zjmf_api" === savedApiType' @click="deleteOptionHandleClick(t.row.id)">&#32;{{ $lang.delete }}</el-button>
                  </template>
                </el-table-column>
              </el-table>
            </el-col>
            <el-col v-if="defaultTableData.length" class="mt-20 tac" :span="24">
              <el-button size="small" type="primary" :disabled='1 == isResource || "zjmf_api" === savedApiType' @click="saveConfig(defaultGroup, defaultPid, defaultTableData)">&#32;{{ $lang.save_default_setting }}&#32;</el-button>
            </el-col>
          </el-row>
          <h4 v-if="globalConfig.length">{{ $lang.global_configuration }}</h4>
          <el-row>
            <el-col v-for="(t, l) in globalConfig" :key='"global" + l' :span="24">
              <span v-if="t.data.length" class="mt-10 mb-10" style="font-size: 14px; font-weight: bold">{{ t.group.name }}</span>
              <el-table v-if="t.data.length" class="mt-10 mb-10" style="width: 100%" :data="t.data" :default-sort='{   prop: "order" }' :show-header="0 === l" border="">
                <div slot="empty">
                  <span v-if="!globalTableData.length &amp;&amp; tableLoading"><i class="el-icon-loading"></i>&#32;{{ $lang.loading }} ... </span>
                  <span v-if="!(globalTableData.length || tableLoading)">{{ $lang.no_data }}</span>
                </div>
                <el-table-column prop="id" label="ID" width="100"></el-table-column>
                <el-table-column prop="gid" :label="$lang.group_id" width="100"></el-table-column>
                <el-table-column prop="option_name" :label="$lang.configuration_item_name"></el-table-column>
                <el-table-column prop="option_type" :label="$lang.configuration_item_type">
                  <template slot-scope="t">
                    <span>{{ _f("typeFilter")(t.row.option_type) }}</span>
                  </template>
                </el-table-column>
                <el-table-column prop="order" :label="$lang.sort">
                  <template slot-scope="scope">
                    <el-input :style='{   width: "50%" }' size="small" :disabled='"percent" === editProductFormData.upstream_price_type &amp;&amp; "zjmf_api" === zjmfApitypeShow &amp;&amp; 1 == isResource || "zjmf_api" === savedApiType' v-model="scope.row.order"></el-input>
                  </template>
                </el-table-column>
                <el-table-column prop="hidden" :label="$lang.whether_to_hide">
                  <template slot-scope="scope">
                    <el-checkbox :true-label="1" :false-label="0" :disabled='"percent" === editProductFormData.upstream_price_type &amp;&amp; "zjmf_api" === zjmfApitypeShow &amp;&amp; 1 == isResource || "zjmf_api" === savedApiType' v-model="scope.row.hidden"></el-checkbox>
                  </template>
                </el-table-column>
                <el-table-column prop="upgrade" :label="$lang.upgrade_and_downgrade_allowed">
                  <template slot-scope="scope">
                    <el-checkbox :true-label="1" :false-label="0" :disabled='"percent" === editProductFormData.upstream_price_type &amp;&amp; "zjmf_api" === zjmfApitypeShow &amp;&amp; 1 == isResource || "zjmf_api" === savedApiType' v-model="scope.row.upgrade"></el-checkbox>
                  </template>
                </el-table-column>
                <el-table-column prop="is_discount" :label="$lang.application_discount_code">
                  <template slot-scope="scope">
                    <el-checkbox :true-label="1" :false-label="0" :disabled='"percent" === editProductFormData.upstream_price_type &amp;&amp; "zjmf_api" === zjmfApitypeShow &amp;&amp; 1 == isResource || "zjmf_api" === savedApiType' v-model="scope.row.is_discount"></el-checkbox>
                  </template>
                </el-table-column>
                <el-table-column v-if="1 == edition" prop="is_rebate" :label="$lang.customer_group_discount" sortable="">
                  <template slot-scope="scope">
                    <el-checkbox :true-label="1" :false-label="0" :disabled='"zjmf_api" === savedApiType' v-model="scope.row.is_rebate"></el-checkbox>
                  </template>
                </el-table-column>
                <el-table-column prop="title" :label="$lang.operate" width="135" align="center">
                  <template slot-scope="t">
                    <el-button class="span-primary" size="small" type="text" icon="el-icon-edit" :disabled='"zjmf_api" === savedApiType' @click="editOptionHanleClick(t.row)">&#32;{{ $lang.edit }}&#32;</el-button>
                    <el-button class="span-danger" size="small" type="text" icon="el-icon-delete" :disabled='"percent" === editProductFormData.upstream_price_type &amp;&amp; "zjmf_api" === zjmfApitypeShow &amp;&amp; 1 == isResource || "zjmf_api" === savedApiType' @click="deleteOptionHandleClick(t.row.id)">&#32;{{ $lang.delete }}</el-button>
                  </template>
                </el-table-column>
              </el-table>
            </el-col>
          </el-row>
          <el-col v-if="globalTableData.length" class="mt-20 tac" :span="24">
            <el-button size="small" type="primary" :disabled='1 == isResource || "zjmf_api" === savedApiType' @click="saveConfig(globalGroup, globalPid, globalTableData, globalConfig)">&#32;{{ $lang.save_global_configuration_item }}&#32;</el-button>
          </el-col>
        </el-tab-pane>
        <el-tab-pane :label="$lang.upgrade_options" name="upgrade">
          <el-form-item label="套餐升级">
            <span slot="label">&#32;{{ $lang.plans_to_upgrade }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.plans_to_upgrade_hint }}</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
            <el-select :style='{   width: "260px" }' size="small" filterable="" collapse-tags="" multiple="" :placeholder="$lang.select_plans_to_upgrade" :disabled='1 == isResource || "zjmf_api" === savedApiType' v-model="editProductFormData.upgradepackages">
              <el-option-group v-for="t in upgradepackagesOptions" :key="t.id" :label="t.name">
                <el-option v-for="(e, t) in t.product" :key='e.id + "sss" + t' :label="e.name" :value="e.id"></el-option>
              </el-option-group>
            </el-select>
          </el-form-item>
          <el-form-item :label="$lang.product_configuration">
            <el-switch :active-value="1" :inactive-value="0" :active-text="$lang.product_configuration_active" :disabled='"zjmf_api" === zjmfApitypeShow || "zjmf_api" === savedApiType' v-model="editProductFormData.config_options_upgrade"></el-switch>
          </el-form-item>
          <el-form-item :label="$lang.upgrade_notification_email">
            <el-select :style='{   width: "260px" }' size="small" :placeholder="$lang.select_upgrade_notification_email" v-model="editProductFormData.upgrade_email">
              <el-option v-for="(e, t) in upgradeemailOptions" :key="t" :label="e.name" :value="e.id"></el-option>
            </el-select>
          </el-form-item>
        </el-tab-pane>
        <el-tab-pane :label="$lang.custom_field" name="custom">
          <div v-for="(item, l) in customfields" :key="l" class="wrapper__from mb-20 h40" :data-title="item.fieldname">
            <div class="product_btnGroup">
              <el-button style="color: #fff; border: solid 1px #E64A19" size="small" type="danger" :disabled='"zjmf_api" === zjmfApitypeShow || "zjmf_api" === savedApiType' @click="deleteCustom(item.id)">&#32;{{ $lang.delete }}</el-button>
            </div>
            <el-row class="max-1200 ml-23">
              <el-form-item :label="$lang.field_name">
                <el-input :style='{   width: "260px" }' size="small" :disabled='"zjmf_api" === zjmfApitypeShow || "zjmf_api" === savedApiType' v-model="item.fieldname"></el-input>
              </el-form-item>
              <el-form-item :label="$lang.filed_type">
                <el-select :style='{   width: "260px" }' size="small" :placeholder="$lang.please_select_field_type" :disabled='"zjmf_api" === zjmfApitypeShow || "zjmf_api" === savedApiType' v-model="item.fieldtype">
                  <el-option v-for="(e, t, l) in type_listOption" :key="l" :label="e" :value="t"></el-option>
                </el-select>
              </el-form-item>
              <el-form-item :label="$lang.describe">
                <el-row>
                  <el-input :style='{   width: "260px" }' size="small" clearable="" :disabled='"zjmf_api" === zjmfApitypeShow || "zjmf_api" === savedApiType' v-model="item.description"></el-input>
                  <span class="ml-20">{{ $lang.customer_description }}</span>
                </el-row>
              </el-form-item>
              <el-form-item :label="$lang.validation">
                <el-row>
                  <el-input :style='{   width: "260px" }' size="small" clearable="" :disabled='"zjmf_api" === zjmfApitypeShow || "zjmf_api" === savedApiType' v-model="item.regexpr"></el-input>
                  <span class="ml-20">{{ $lang.validation_hint }}</span>
                </el-row>
              </el-form-item>
              <el-form-item :label="$lang.option">
                <el-row>
                  <el-input :style='{   width: "260px" }' size="small" :disabled='"dropdown" !== item.fieldtype || "zjmf_api" === zjmfApitypeShow || "zjmf_api" === savedApiType' v-model="item.fieldoptions"></el-input>
                  <span class="ml-20">{{ $lang.only_valid_dropdown }}</span>
                </el-row>
              </el-form-item>
              <el-form-item :label="$lang.according_to_sorting">
                <el-input :style='{   width: "260px" }' size="small" :disabled='"zjmf_api" === zjmfApitypeShow || "zjmf_api" === savedApiType' v-model="item.sortorder"></el-input>
              </el-form-item>
              <el-form-item class="other-settings" :label="$lang.other_set">
                <el-checkbox :label="$lang.visible_only_admin" :true-label="1" :false-label="0" :disabled='"zjmf_api" === zjmfApitypeShow || 1 == item.showorder || 1 == item.showdetail || "zjmf_api" === savedApiType' v-model="item.adminonly"></el-checkbox>
                <el-checkbox :label="$lang.show_the_order_bill" :true-label="1" :false-label="0" :disabled='"zjmf_api" === zjmfApitypeShow || 1 == item.adminonly || "zjmf_api" === savedApiType' v-model="item.showorder"></el-checkbox>
                <el-checkbox :label="$lang.pages_related_product_show" :true-label="1" :false-label="0" :disabled='"zjmf_api" === zjmfApitypeShow || 1 == item.adminonly || "zjmf_api" === savedApiType' v-model="item.showdetail "></el-checkbox>
                <el-checkbox :label="$lang.must_fill_in" :true-label="1" :false-label="0" :disabled='"zjmf_api" === zjmfApitypeShow || "zjmf_api" === savedApiType' v-model="item.required"></el-checkbox>
              </el-form-item>
            </el-row>
          </div>
          <div class="wrapper__from mb-20" :data-title="$lang.add_a_custom_field">
            <el-row class="max-1200 ml-23">
              <el-form-item :label="$lang.field_name">
                <el-input :style='{   width: "260px" }' size="small" :disabled='"zjmf_api" === zjmfApitypeShow || "zjmf_api" === savedApiType' v-model="editProductFormData.addfieldname"></el-input>
              </el-form-item>
              <el-form-item :label="$lang.filed_type">
                <el-select :style='{   width: "260px" }' size="small" :placeholder="$lang.select_filed_type" :disabled='"zjmf_api" === zjmfApitypeShow || "zjmf_api" === savedApiType' v-model="editProductFormData.addfieldtype">
                  <el-option v-for="(e, t, l) in type_listOption" :key="l" :label="e" :value="t"></el-option>
                </el-select>
              </el-form-item>
              <el-form-item :label="$lang.describe">
                <el-row>
                  <el-input :style='{   width: "260px" }' size="small" clearable="" :disabled='"zjmf_api" === zjmfApitypeShow || "zjmf_api" === savedApiType' v-model="editProductFormData.addcustomfielddesc"></el-input>
                  <span class="ml-20">{{ $lang.customer_description }}</span>
                </el-row>
              </el-form-item>
              <el-form-item :label="$lang.validation">
                <el-row>
                  <el-input :style='{   width: "260px" }' size="small" clearable="" :disabled='"zjmf_api" === zjmfApitypeShow || "zjmf_api" === savedApiType' v-model="editProductFormData.addregexpr"></el-input>
                  <span class="ml-20">{{ $lang.validation_hint }}</span>
                </el-row>
              </el-form-item>
              <el-form-item :label="$lang.option">
                <el-row>
                  <el-input :style='{   width: "260px" }' size="small" :disabled='"dropdown" !== editProductFormData.addfieldtype || "zjmf_api" === zjmfApitypeShow || "zjmf_api" === savedApiType' v-model="editProductFormData.addfieldoptions"></el-input>
                  <span class="ml-20">{{ $lang.only_valid_dropdown }}</span>
                </el-row>
              </el-form-item>
              <el-form-item :label="$lang.according_to_sorting">
                <el-input :style='{   width: "260px" }' size="small" :disabled='"zjmf_api" === zjmfApitypeShow || "zjmf_api" === savedApiType' v-model="editProductFormData.addsortorder"></el-input>
              </el-form-item>
              <el-form-item class="other-settings" :label="$lang.other_set">
                <el-checkbox :label="$lang.visible_only_admin" :true-label="1" :false-label="0" :disabled='"zjmf_api" === zjmfApitypeShow || 1 == editProductFormData.addshoworder || 1 == editProductFormData.addshowdetail || "zjmf_api" === savedApiType' v-model="editProductFormData.addadminonly"></el-checkbox>
                <el-checkbox :label="$lang.display_when_order_bill" :true-label="1" :false-label="0" :disabled='"zjmf_api" === zjmfApitypeShow || 1 == editProductFormData.addadminonly || "zjmf_api" === savedApiType' v-model="editProductFormData.addshoworder"></el-checkbox>
                <el-checkbox :label="$lang.pages_related_product_show" :true-label="1" :false-label="0" :disabled='"zjmf_api" === zjmfApitypeShow || 1 == editProductFormData.addadminonly || "zjmf_api" === savedApiType' v-model="editProductFormData.addshowdetail"></el-checkbox>
                <el-checkbox :label="$lang.must_fill_in" :true-label="1" :false-label="0" :disabled='"zjmf_api" === zjmfApitypeShow || "zjmf_api" === savedApiType' v-model="editProductFormData.addrequired"></el-checkbox>
              </el-form-item>
            </el-row>
          </div>
        </el-tab-pane>
        <el-tab-pane v-if="1 != isResource" :label="$lang.product_promotion_rogram" name="proRecommend">
          <el-form-item label="是否启用推介">
            <span slot="label">&#32;{{ $lang.enable_promotion_not }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ _f("openProRecommend")(editProductFormData.affiliate_enabled) }}&#32;</el-col><el-col class="tar" :span="24"><router-link :to='{   path: "/promotion_plan" }' target="_blank"><el-link type="primary">{{ $lang.travel_to_referral_settings }}</el-link></router-link></el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
            <el-radio-group :disabled='"zjmf_api" === savedApiType' v-model="editProductFormData.affiliate_enabled">
              <el-radio :label="0">{{ $lang.follow_system }}</el-radio>
              <el-radio :label="1">{{ $lang.custom }}</el-radio>
              <el-radio :label="2">{{ $lang.shut_down }}</el-radio>
            </el-radio-group>
          </el-form-item>
          <template v-if="1 == editProductFormData.affiliate_enabled">
            <el-form-item :label="$lang.referral_plan_type" prop="affiliate_type">
              <el-col :span="24">
                <el-row :gutter="15">
                  <el-col :span="22" :xs="20" :sm="20" :md="22" :lg="22" :xl="22">
                    <el-select :style='{   width: "100%" }' size="small" :placeholder="$lang.select_proportion_type" :disabled='"zjmf_api" === savedApiType' v-model="editProductFormData.affiliate_type">
                      <el-option v-for="(e, t) in affiliateOptions" :key="t" :label="e.label" :value="e.value"></el-option>
                    </el-select>
                  </el-col>
                </el-row>
              </el-col>
            </el-form-item>
            <el-form-item prop="affiliate_bates" :label="2 == editProductFormData.affiliate_type ? $lang.referral_plan_proportion : $lang.recommend_scheme_amount">
              <el-col :span="24">
                <el-row :gutter="15">
                  <el-col :span="22" :xs="20" :sm="20" :md="22" :lg="22" :xl="22">
                    <el-input-number :style='{   width: "100%" }' :disabled='"zjmf_api" === savedApiType' :precision="2" size="small" :min="0" :max="100" :label="$lang.referral_plan_proportion" :controls="false" v-model="editProductFormData.affiliate_bates"></el-input-number>
                  </el-col>
                  <el-col :span="2">
                    <span class="unit">{{ 2 === editProductFormData.affiliate_type ? "%" : $lang.yuan }}</span>
                  </el-col>
                </el-row>
              </el-col>
            </el-form-item>
            <el-form-item :label="$lang.whether_open_renewal">
              <el-switch :active-value="1" :inactive-value="0" v-model.number="editProductFormData.affiliate_is_renew"></el-switch>
            </el-form-item>
            <template v-if="editProductFormData.affiliate_is_renew">
              <el-form-item :label="$lang.renewal_way" prop="affiliate_renew_type">
                <el-col :span="24">
                  <el-row :gutter="15">
                    <el-col :span="22" :xs="20" :sm="20" :md="22" :lg="22" :xl="22">
                      <el-select :style='{   width: "100%" }' size="small" :disabled='"zjmf_api" === savedApiType' :placeholder="$lang.select_proportion_type" v-model="editProductFormData.affiliate_renew_type">
                        <el-option v-for="(e, t) in affiliate_renewOptions" :key="t" :label="e.label" :value="e.value"></el-option>
                      </el-select>
                    </el-col>
                  </el-row>
                </el-col>
              </el-form-item>
              <el-form-item prop="affiliate_renew" :label="2 == editProductFormData.affiliate_renew_type ? $lang.proportion_of_renewal : $lang.renewal_amount">
                <el-col :span="24">
                  <el-row :gutter="15">
                    <el-col :span="22" :xs="20" :sm="20" :md="22" :lg="22" :xl="22">
                      <el-input-number :style='{   width: "100%" }' :disabled='"zjmf_api" === savedApiType' :precision="2" size="small" :min="0" :max="100" :label="$lang.proportion_of_renewal" :controls="false" v-model.number="editProductFormData.affiliate_renew"></el-input-number>
                    </el-col>
                    <el-col :span="2">
                      <span class="unit">{{ 2 === editProductFormData.affiliate_renew_type ? "%" : $lang.yuan }}</span>
                    </el-col>
                  </el-row>
                </el-col>
              </el-form-item>
            </template>
          </template>
        </el-tab-pane>
        <el-tab-pane :label="$lang.file_download" name="serviceSupport">
          <h5 style="text-indent: 22px">{{ $lang.file_download_hint }}</h5>
          <service></service>
        </el-tab-pane>
        <el-tab-pane :label="$lang.link" name="link">
          <div class="url_msg">{{ $lang.conceal_hint }}</div>
          <el-row type="flex" justify="center">
            <el-col>
              <el-form-item class="item_wrapper" :label="$lang.quick_order_links">
                <el-input size="small" readonly="" :disabled='"zjmf_api" === savedApiType' v-model="editProductFormData.product_shopping_url"></el-input>
                <i v-clipboard="editProductFormData.product_shopping_url" v-clipboard:success="onCopy" v-clipboard:error="onError" class="el-icon-copy-document"></i>
              </el-form-item>
            </el-col>
            <el-col>
              <el-form-item class="item_wrapper" :label="$lang.product_group_links">
                <el-input size="small" readonly="" :disabled='"zjmf_api" === savedApiType' v-model="editProductFormData.product_group_url"></el-input>
                <i v-clipboard="editProductFormData.product_group_url" v-clipboard:success="onCopy" v-clipboard:error="onError" class="el-icon-copy-document"></i>
              </el-form-item>
            </el-col>
          </el-row>
        </el-tab-pane>
        <el-tab-pane label="公开介绍" name="publication">
          <catalog-publication-settings v-model="editProductFormData.publication" entity="product" :record-id="productId" />
        </el-tab-pane>
      </el-tabs>
    </el-form>
  </el-row>
  <div v-if='"configuration" !== activeName &amp;&amp; "serviceSupport" !== activeName' class="bottomOperationAdd">
    <el-button size="small" type="primary" :loading="saveLoading" @click="editProduct">&#32;{{ $lang.save_the_changes }}&#32;</el-button>
    <el-button size="small" @click="goBack">{{ $lang.get_back }}</el-button>
    <el-button size="small" @click="cancelSubmit">{{ $lang.cancel_changes }}</el-button>
  </div>
  <div class="addClass_dialog">
    <el-dialog :visible="addClassDialog" :title="$lang.add_classify" @update:visible="addClassDialog = $event" @closed="addClassClose">
      <el-row :gutter="15">
        <el-form ref="addClassFormRef" :model="addClassFormData" :rules="addClassFormRules" label-width="150px">
          <el-col :span="23">
            <el-row :gutter="15">
              <el-col :span="24">
                <el-form-item :label="$lang.category" prop="catid">
                  <el-select :style='{   width: "100%" }' size="small" :placeholder="$lang.select_category" v-model="addClassFormData.catid">
                    <el-option-group v-for="(t, l) in hierarchy_cats" :key="l" :label="t.name">
                      <el-option v-for="(e, t) in t.child" :key="t" :label="e.name" :value="e.id"></el-option>
                    </el-option-group>
                  </el-select>
                </el-form-item>
              </el-col>
              <el-col :span="24">
                <el-form-item :label="$lang.classify_name" prop="title">
                  <el-input size="small" :placeholder="$lang.enter_classify_name" clearable="" v-model="addClassFormData.title"></el-input>
                </el-form-item>
              </el-col>
              <el-col :span="24">
                <el-form-item :label="$lang.classify_describe" prop="description">
                  <el-input size="small" :placeholder="$lang.enter_classify_describe" clearable="" v-model="addClassFormData.description"></el-input>
                </el-form-item>
              </el-col>
            </el-row>
          </el-col>
        </el-form>
      </el-row>
      <div slot="footer">
        <el-button size="small" type="primary" @click="addClass">{{ $lang.confirm }}</el-button>
        <el-button size="small" @click="addCancel">{{ $lang.cancel }}</el-button>
      </div>
    </el-dialog>
  </div>
  <div class="upload_dialog">
    <el-dialog :visible="uploadDialog" :title="$lang.quick_upload" @update:visible="uploadDialog = $event" @closed="uploadClose">
      <el-row :gutter="15">
        <el-form ref="uploadFormRef" :model="uploadFormData" :rules="uploadFormRules" label-width="150px">
          <el-col :span="23">
            <el-row :gutter="15">
              <el-col :span="24">
                <el-form-item :label="$lang.category" prop="catid">
                  <el-select :style='{   width: "100%" }' size="small" :placeholder="$lang.select_category" v-model="uploadFormData.catid">
                    <el-option-group v-for="(t, l) in hierarchy_cats" :key="l" :label="t.name">
                      <el-option v-for="(e, t) in t.child" :key="t" :label="e.name" :value="e.id"></el-option>
                    </el-option-group>
                  </el-select>
                </el-form-item>
              </el-col>
              <el-col :span="24">
                <el-form-item :label="$lang.file_name_two" prop="title">
                  <el-input size="small" :placeholder="$lang.enter_file_name" clearable="" v-model="uploadFormData.title"></el-input>
                </el-form-item>
              </el-col>
              <el-col :span="24">
                <el-form-item :label="$lang.file_description" prop="description">
                  <el-input size="small" :placeholder="$lang.enter_file_description" clearable="" v-model="uploadFormData.description"></el-input>
                </el-form-item>
              </el-col>
              <el-col :span="24">
                <el-form-item :label="$lang.select_file">
                  <el-button size="small">{{ $lang.select_file }}</el-button>
                </el-form-item>
              </el-col>
            </el-row>
          </el-col>
        </el-form>
      </el-row>
      <div slot="footer">
        <el-button size="small" type="primary" @click="addUpload">{{ $lang.confirm }}</el-button>
        <el-button size="small" @click="uploadCancel">{{ $lang.cancel }}</el-button>
      </div>
    </el-dialog>
  </div>
  <el-dialog :visible="groupDialog" :title="$lang.create_configuration_item_group" width="50%" @update:visible="groupDialog = $event" @close="groupDialogClose">
    <el-form ref="groupForm" :model="groupFormData" :rules="groupRules" label-width="100px">
      <el-row>
        <el-form-item :label="$lang.group_name1" prop="name">
          <el-input :style='{   width: "100%" }' size="small" :placeholder="$lang.group_name1_pla" clearable="" v-model="groupFormData.name"></el-input>
        </el-form-item>
        <el-form-item :label="$lang.describe" prop="description">
          <el-input :style='{   width: "100%" }' size="small" :placeholder="$lang.enter_describe" clearable="" v-model="groupFormData.description"></el-input>
        </el-form-item>
      </el-row>
    </el-form>
    <div slot="footer">
      <el-button size="small" type="primary" :loading="btnLoading" @click="confirmHandleClick">&#32;{{ $lang.confirm }}&#32;</el-button>
      <el-button size="small" @click="cancelHandleClick">{{ $lang.cancel }}</el-button>
    </div>
  </el-dialog>
</div>
</template>

<script>
// Baseline module 00bc in js/EditProduct~3b812b8f.a200485a.js:1:92
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var l = __adminRender0,
    s = __adminStaticRenderFns0,
    r = a("de58"),
    n = (a("c9e4"), a("2877")),
    o = Object(n["a"])(r["a"], l, s, !1, null, "02434afa", null);
  t["default"] = o.exports;
}
</script>

<style scoped data-scope="data-v-02434afa">
.item_wrapper {
  position: relative;
}
.item_wrapper .el-icon-copy-document {
  position: absolute;
  top: 50%;
  -webkit-transform: translateY(-50%);
  transform: translateY(-50%);
  right: 5px;
  cursor: pointer;
}
.editproduct::v-deep .el-message-box__status.el-icon-warning {
  display: none !important;
}
.editproduct::v-deep .el-table--enable-row-hover .el-table__body tr:hover>td {
  background-color: transparent !important;
  color: #333 !important;
  -webkit-transition: all .2s !important;
  transition: all .2s !important;
}
.editproduct::v-deep .el-table--border tr:hover>td {
  -webkit-transition: all .2s !important;
  transition: all .2s !important;
  border-right: 1px solid #ebeef5 !important;
}
.editproduct::v-deep .el-button:focus {
  border-color: transparent !important;
}
.custom_item {
  border: 3px solid #eee;
  padding: 5px;
  margin-bottom: 10px;
  -webkit-box-sizing: border-box;
  box-sizing: border-box;
}
.tablebox,.tableinput {
  height: 40px;
  line-height: 40px;
  border-bottom: 1px solid #ebeef5;
}
.tablebox-mobile-cycle {
  line-height: 86px;
}
.tablebox-mobile-cycle,.tablebox-mobile-price {
  height: 86px;
  border-bottom: 1px solid #ebeef5;
}
.tableinput .el-input-number {
  width: 90px;
}
.day_table,.onetime_table {
  margin-bottom: 0;
}
.day_table::v-deep tr.el-table__row td:nth-of-type(2),.day_table::v-deep tr.el-table__row td:nth-of-type(2) .cell,.day_table::v-deep tr.el-table__row td:nth-of-type(3),.day_table::v-deep tr.el-table__row td:nth-of-type(3) .cell,.onetime_table::v-deep tr.el-table__row td:nth-of-type(2),.onetime_table::v-deep tr.el-table__row td:nth-of-type(2) .cell,.onetime_table::v-deep tr.el-table__row td:nth-of-type(3),.onetime_table::v-deep tr.el-table__row td:nth-of-type(3) .cell,.recurring_table::v-deep tr.el-table__row td:nth-of-type(2),.recurring_table::v-deep tr.el-table__row td:nth-of-type(2) .cell,.recurring_table::v-deep tr.el-table__row td:nth-of-type(3),.recurring_table::v-deep tr.el-table__row td:nth-of-type(3) .cell,.recurring_table::v-deep tr.el-table__row td:nth-of-type(4),.recurring_table::v-deep tr.el-table__row td:nth-of-type(4) .cell,.recurring_table::v-deep tr.el-table__row td:nth-of-type(5),.recurring_table::v-deep tr.el-table__row td:nth-of-type(5) .cell,.recurring_table::v-deep tr.el-table__row td:nth-of-type(6),.recurring_table::v-deep tr.el-table__row td:nth-of-type(6) .cell,.recurring_table::v-deep tr.el-table__row td:nth-of-type(7),.recurring_table::v-deep tr.el-table__row td:nth-of-type(7) .cell,.recurring_table::v-deep tr.el-table__row td:nth-of-type(8),.recurring_table::v-deep tr.el-table__row td:nth-of-type(8) .cell,.recurring_table::v-deep tr.el-table__row td:nth-of-type(9),.recurring_table::v-deep tr.el-table__row td:nth-of-type(9) .cell,.recurring_table::v-deep tr.el-table__row td:nth-of-type(10),.recurring_table::v-deep tr.el-table__row td:nth-of-type(10) .cell,.recurring_table::v-deep tr.el-table__row td:nth-of-type(11),.recurring_table::v-deep tr.el-table__row td:nth-of-type(11) .cell,.recurring_table::v-deep tr.el-table__row td:nth-of-type(12),.recurring_table::v-deep tr.el-table__row td:nth-of-type(12) .cell,.recurring_table::v-deep tr.el-table__row td:nth-of-type(13),.recurring_table::v-deep tr.el-table__row td:nth-of-type(13) .cell,.recurring_table::v-deep tr.el-table__row td:nth-of-type(14),.recurring_table::v-deep tr.el-table__row td:nth-of-type(14) .cell,.recurring_table::v-deep tr.el-table__row td:nth-of-type(15),.recurring_table::v-deep tr.el-table__row td:nth-of-type(15) .cell {
  padding: 0;
}
.product_transfer {
  width: 100%;
  -webkit-box-sizing: border-box;
  box-sizing: border-box;
  padding: 5px;
  border: 1px solid #eee;
}
.product_transfer p {
  color: #ccc;
}
.product_transfer .tree-transfer {
  margin: 10px 0;
}
.url_msg {
  margin-left: 10px;
  margin-bottom: 20px;
  background-color: rgba(46,83,233,.1);
  color: #798494;
  border-left: 4px solid #2e53e9;
  font-size: 12px;
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
  -webkit-box-align: center;
  -ms-flex-align: center;
  align-items: center;
  width: 100%;
  height: 20px;
  text-indent: 20px;
}
.ontrial-box::v-deep .el-input--small,.ontrial-box::v-deep .el-input-number--small,.pricing-box::v-deep .el-input--small,.pricing-box::v-deep .el-input-number--small {
  max-width: 88px;
}
.ontrial-box::v-deep .try-tip,.pricing-box::v-deep .try-tip {
  font-size: 12px;
  color: #333;
  line-height: 40px;
  padding: 0 !important;
  margin-left: -10%;
  margin-top: 12px;
}
.ontrial-box::v-deep .el-table .cell,.pricing-box::v-deep .el-table .cell {
  padding: 0 !important;
}
.dayhour {
  text-align: left;
  padding-left: 5px;
}
.dayhour::v-deep .el-input-number.is-without-controls .el-input__inner {
  padding: 0 5px;
}
@media screen and (min-width:1721px) and (max-width:1919px) {
  .setup-options .el-radio-group {
    margin-top: 0;
  }
}
@media screen and (max-width:600px) {
  .alertHint {
    width: 100% !important;
  }
  ::v-deep .el-checkbox__label {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: pre-line;
    vertical-align: text-top;
    width: calc(100% - 30px);
  }
  .pay_type::v-deep .el-radio-group {
    vertical-align: text-top;
  }
  .pay_type::v-deep .el-radio-group /dep/ .el-radio {
    margin-top: 3px;
  }
  .condition-options::v-deep .el-checkbox {
    margin: 10px 0;
    line-height: 20px;
  }
  .condition-options::v-deep .el-checkbox /deep/ .el-checkbox__input.is-disabled+span.el-checkbox__label {
    min-width: 60px;
  }
  .other-settings::v-deep .el-checkbox {
    margin-right: 10px;
  }
  .other-settings::v-deep .el-checkbox /deep/ .el-checkbox__label {
    min-width: 100px;
  }
}
.form-item-tip {
  padding: 0;
  margin: 0;
  line-height: 20px;
}
.pl-150 {
  padding-left: 150px;
}
.pl-150::v-deep .el-form-item__label {
  width: 85px !important;
}
.pl-150::v-deep .el-form-item__content {
  margin-left: 85px !important;
}
.use-rules::v-deep .el-input--small {
  max-width: 220px;
}
.alertHint {
  width: 400px;
  line-height: 14px;
}
</style>
