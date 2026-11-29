<template>
<div class="sales">
  <el-tabs @tab-click="changeTab" v-model="activeName">
    <el-tab-pane :label="$lang.registration_record" name="ladder">
      <el-row :style='{   marginBottom: "15px" }'>
        <el-col :span="24">
          <el-button size="small" @click="showSearchArea2 = !showSearchArea2">{{ showSearchArea2 ? $lang.pack_up_the_search : $lang.advanced_search }}&#32;</el-button>
        </el-col>
      </el-row>
      <transition name="el-zoom-in-top">
        <el-form v-show="showSearchArea2" ref="elForm" class="mt-10 mb-20 unfold-search" inline="" :model="pageInfo2" label-width="55px" size="small">
          <el-form-item :label="$lang.user_name" prop="username">
            <el-input :style='{   width: "100%" }' :placeholder="$lang.please_enter_user_name" clearable="" @keyup.enter.native="searchHandeClick2" v-model="pageInfo2.username"></el-input>
          </el-form-item>
          <el-form-item label="">
            <el-button size="mini" type="primary" @click="searchHandeClick2">{{ $lang.search }}</el-button>
            <el-button size="mini" @click="clearSearchHandleClick2">{{ $lang.empty }}</el-button>
          </el-form-item>
        </el-form>
      </transition>
      <el-table style="width: 100%" :data="tableData02">
        <div slot="empty">
          <span v-if="!tableData02.length &amp;&amp; tableLoading02"><i class="el-icon-loading"></i>&#32;{{ $lang.load_data }}&#32;</span>
          <span v-if="!(tableData02.length || tableLoading02)">{{ $lang.no_data }}</span>
        </div>
        <el-table-column prop="id" :label="$lang.user_id"></el-table-column>
        <el-table-column :label="$lang.username_company">
          <template slot-scope="{ row: r }">
            <el-link @click="goToView(r.id)">{{ r.username_label ? r.username_label.text : r.username }}</el-link>
          </template>
        </el-table-column>
        <el-table-column prop="create_time" :label="$lang.registration_time" sortable="" width="200" align="center">
          <template slot-scope="t">
            <span>{{ t.row.create_time ? $moment(1e3 * t.row.create_time).format("YYYY-MM-DD HH:mm") : "-" }}</span>
          </template>
        </el-table-column>
        <el-table-column prop="lastlogin" :label="$lang.last_login_time" width="200" align="center">
          <template slot-scope="t">
            <span>{{ t.row.lastlogin ? $moment(1e3 * t.row.lastlogin).format("YYYY-MM-DD HH:mm") : "-" }}</span>
          </template>
        </el-table-column>
      </el-table>
      <el-pagination class="mt-10" :current-page="pageInfo2.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="pageInfo2.limit" layout="total, sizes, prev, pager, next, jumper" :total="total02" @size-change="handleSizeChange02" @current-change="currentChange02"></el-pagination>
    </el-tab-pane>
    <el-tab-pane :label="$lang.order_record" name="record">
      <el-table style="width: 100%" :data="tableData03">
        <div slot="empty">
          <span v-if="!tableData03.length &amp;&amp; tableLoading03"><i class="el-icon-loading"></i>&#32;{{ $lang.load_data }}&#32;</span>
          <span v-if="!(tableData03.length || tableLoading03)">{{ $lang.no_data }}</span>
        </div>
        <el-table-column prop="uid" :label="$lang.user_id"></el-table-column>
        <el-table-column prop="username" label="用户名">
          <template slot-scope="{ row: r }">
            <div>
              <el-link @click="goToView(r.uid)">{{ r.username }}</el-link>
            </div>
          </template>
        </el-table-column>
        <el-table-column prop="child_name" :label="$lang.product_name" sortable="">
          <template slot-scope="t">
            <el-popover placement="bottom" width="400" trigger="hover">
              <table style="border-spacing: 0">
                <thead>
                  <tr>
                    <th class="popover_table_th2">{{ $lang.product_name }}</th>
                    <th class="popover_table_th3">{{ $lang.sum }}</th>
                    <th class="popover_table_th4">{{ $lang.commissions }}</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="(t, r) in t.row.child" :key="r" class="popover_table_tr">
                    <td class="popover_table_th2">{{ t.names_prefix }}<router-link v-if="t.names_link" class="el-link el-link--primary is-underline" :to='{ path: "/customer-view/product-innerpage", query: { hid: t.names_link.hostid, id: t.names_link.uid } }'>{{ t.names_label }}</router-link><template v-else>{{ t.names_label || t.names }}</template></td>
                    <td class="popover_table_th3">{{ t.amount }}</td>
                    <td class="popover_table_th4">{{ t.commission }}</td>
                  </tr>
                </tbody>
              </table>
              <span slot="reference">
                <el-link>{{ t.row.child_name }}</el-link>
              </span>
            </el-popover>
          </template>
        </el-table-column>
        <el-table-column prop="create_time" :label="$lang.order_time" sortable="" width="135" align="center">
          <template slot-scope="t">
            <span>{{ t.row.create_time ? $moment(1e3 * t.row.create_time).format("YYYY-MM-DD HH:mm") : "-" }}</span>
          </template>
        </el-table-column>
        <el-table-column prop="aff_sure_time" :label="$lang.payment_time" sortable="" width="135" align="center">
          <template slot-scope="t">
            <span>{{ t.row.paid_time ? $moment(1e3 * t.row.paid_time).format("YYYY-MM-DD HH:mm") : "-" }}</span>
          </template>
        </el-table-column>
        <el-table-column prop="type" :label="$lang.type" sortable=""></el-table-column>
        <el-table-column prop="commission" :label="$lang.commissions">
          <template slot-scope="{ row: r }">
            <span v-if="1 === r.is_refound">&#32;{{ r.commission }}&#32;<el-tooltip class="item" effect="light" placement="right"><div slot="content">{{ $lang.have_a_refund }}<br>{{ refoundMoney(r) }}</div><span class="red"><i class="el-icon-error"></i></span></el-tooltip></span>
            <span v-else>&#32;{{ r.commission }}&#32;</span>
          </template>
        </el-table-column>
        <el-table-column prop=" status" :label="$lang.state" width="100" sortable="" align="center">
          <template slot-scope="{ row: r }">
            <el-tag v-if='"延迟期内" === r.paid_status' size="small" type="danger">{{ r.paid_status }}</el-tag>
            <el-tag v-else-if='"已确认" === r.paid_status' size="small" type="success">{{ r.paid_status }}</el-tag>
          </template>
        </el-table-column>
      </el-table>
      <el-pagination class="mt-10" :current-page="pageInfo3.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="pageInfo3.limit" layout="total, sizes, prev, pager, next, jumper" :total="total03" @size-change="handleSizeChange03" @current-change="currentChange03"></el-pagination>
    </el-tab-pane>
    <el-tab-pane :label="$lang.withdrawal_record" name="tixian">
      <el-row :style='{   marginBottom: "15px" }'>
        <el-col :span="24">
          <el-button size="small" @click="showSearchArea4 = !showSearchArea4">{{ showSearchArea4 ? $lang.pack_up_the_search : $lang.advanced_search }}&#32;</el-button>
        </el-col>
      </el-row>
      <transition name="el-zoom-in-top">
        <el-form v-show="showSearchArea4" ref="elForm4" class="mt-10 mb-20 unfold-search" inline="" :model="pageInfo4" label-width="65px" size="small">
          <el-form-item :label="$lang.state" prop="status">
            <el-select :style='{   width: "100%" }' :placeholder="$lang.select_type" clearable="" v-model="pageInfo4.status">
              <el-option v-for="(e, t) in statusSelectOption" :key="t" :label="e.name" :value="e.id"></el-option>
            </el-select>
          </el-form-item>
          <el-form-item label="">
            <el-button size="mini" type="primary" @click="searchHandeClick4">{{ $lang.search }}</el-button>
            <el-button size="mini" @click="clearSearchHandleClick4">{{ $lang.empty }}</el-button>
          </el-form-item>
        </el-form>
      </transition>
      <el-table style="width: 100%" :data="tableData04">
        <div slot="empty">
          <span v-if="!tableData04.length &amp;&amp; tableLoading04"><i class="el-icon-loading"></i>&#32;{{ $lang.load_data }}&#32;</span>
          <span v-if="!(tableData04.length || tableLoading04)">{{ $lang.no_data }}</span>
        </div>
        <el-table-column prop="create_time" :label="$lang.apply_time" sortable="" width="200">
          <template slot-scope="t">
            <span>{{ t.row.create_time ? $moment(1e3 * t.row.create_time).format("YYYY-MM-DD HH:mm") : "-" }}</span>
          </template>
        </el-table-column>
        <el-table-column prop="num" :label="$lang.withdrawal_amount" sortable=""></el-table-column>
        <el-table-column prop="user_nickname" :label="$lang.operator" sortable=""></el-table-column>
        <el-table-column :formatter="typeFormatter" prop="type" sortable="" :label="$lang.withdrawal_way"></el-table-column>
        <el-table-column prop="reason" sortable="" :label="$lang.refuse_reason"></el-table-column>
        <el-table-column prop="status" :label="$lang.state" width="100" sortable="">
          <template slot-scope="{ row: r }">
            <el-tag v-if="1 === r.status" size="small" type="info">{{ statusText(r.status) }}</el-tag>
            <el-tag v-else-if="2 === r.status" size="small" type="success">{{ statusText(r.status) }}</el-tag>
            <el-tag v-else size="small" type="danger">{{ statusText(r.status) }}</el-tag>
          </template>
        </el-table-column>
      </el-table>
      <el-pagination class="mt-10" :current-page="pageInfo4.page" :page-sizes="[10, 15, 20, 25, 50, 100]" :page-size="pageInfo4.limit" layout="total, sizes, prev, pager, next, jumper" :total="total04" @size-change="handleSizeChange04" @current-change="currentChange04"></el-pagination>
    </el-tab-pane>
    <el-tab-pane :label="$lang.personal_set" name="grouping">
      <div>
        <h4>{{ $lang.introduction_configuration }}</h4>
        <el-divider></el-divider>
        <el-row :gutter="15">
          <el-form ref="tab1elForm" :model="dataFormData" :rules="rules" size="medium" :label-width="labelWidth">
            <el-col :offset="6" :span="12" :xs="{   span: 24,   offset: 0 }" :sm="{   span: 18,   offset: 3 }" :md="{   span: 12,   offset: 6 }">
              <el-row :gutter="15">
                <el-col :span="24">
                  <el-col :span="24">
                    <el-row :gutter="15">
                      <el-col :span="24">
                        <el-form-item :label="$lang.promotion_plan" prop="affiliate_enabled">
                          <el-row :gutter="15">
                            <el-col :span="22">
                              <el-radio :label="0" v-model="dataFormData.affiliate_enabled">{{ $lang.follow_system }}</el-radio>
                              <el-radio :label="1" v-model="dataFormData.affiliate_enabled">{{ $lang.custom }}</el-radio>
                            </el-col>
                          </el-row>
                        </el-form-item>
                      </el-col>
                      <el-col v-if="1 === dataFormData.affiliate_enabled" :span="24">
                        <el-col :span="24">
                          <el-form-item :label="$lang.referral_plan_type" prop="affiliate_type">
                            <el-col :span="24">
                              <el-row :gutter="15">
                                <el-col :span="22">
                                  <el-select style="width: 95%" :placeholder="$lang.select_referral_plan_type" clearable="" v-model="dataFormData.affiliate_type">
                                    <el-option v-for="(e, t) in affiliateTypeSelectOptions" :key="t" :label="e.name" :value="e.type" :disabled="e.disabled"></el-option>
                                  </el-select>
                                </el-col>
                              </el-row>
                            </el-col>
                          </el-form-item>
                        </el-col>
                        <el-col :span="24">
                          <el-form-item v-if="dataFormData.affiliate_type" :label="1 === dataFormData.affiliate_type ? $lang.recommend_scheme_amount : $lang.referral_plan_proportion" prop="affiliate_bates">
                            <el-col :span="24">
                              <el-row :gutter="15">
                                <el-col :span="22">
                                  <div style="position: relative">
                                    <el-input-number :style='{   width: "95%" }' :controls="false" :precision="2" :placeholder="1 === dataFormData.affiliate_type ? $lang.enter_recommend_scheme_amount : $lang.enter_recommend_project_ratio" clearable="" v-model="dataFormData.affiliate_bates"></el-input-number>
                                    <span class="unit">{{ 1 === dataFormData.affiliate_type ? $lang.dollar : "%" }}</span>
                                  </div>
                                </el-col>
                              </el-row>
                            </el-col>
                          </el-form-item>
                        </el-col>
                      </el-col>
                    </el-row>
                  </el-col>
                  <el-col :span="24">
                    <el-form-item :label="$lang.second_order" prop="affiliate_is_reorder">
                      <el-row :gutter="15">
                        <el-col :span="22">
                          <el-radio :label="0" v-model="dataFormData.affiliate_is_reorder">{{ $lang.follow_system }}</el-radio>
                          <el-radio :label="1" v-model="dataFormData.affiliate_is_reorder">{{ $lang.custom }}</el-radio>
                        </el-col>
                      </el-row>
                    </el-form-item>
                  </el-col>
                  <el-col v-if="1 === dataFormData.affiliate_is_reorder" :span="24">
                    <el-row :gutter="15">
                      <el-col :span="24">
                        <el-form-item :label="$lang.second_order_proportion_type" prop="affiliate_reorder_type">
                          <el-col :span="24">
                            <el-row :gutter="15">
                              <el-col :span="22">
                                <el-select style="width: 95%" :placeholder="$lang.select_second_order_proportion_type" clearable="" v-model="dataFormData.affiliate_reorder_type">
                                  <el-option v-for="(e, t) in affiliateTypeSelectOptions" :key="t" :label="e.name" :value="e.type" :disabled="e.disabled"></el-option>
                                </el-select>
                              </el-col>
                            </el-row>
                          </el-col>
                        </el-form-item>
                      </el-col>
                      <el-col :span="24">
                        <el-form-item v-if="dataFormData.affiliate_reorder_type" :label="1 === dataFormData.affiliate_reorder_type ? $lang.second_order_amount : $lang.second_order_ratio" prop="affiliate_reorder">
                          <el-col :span="24">
                            <el-row :gutter="15">
                              <el-col :span="22">
                                <div style="position: relative">
                                  <el-input-number :style='{   width: "95%" }' :controls="false" :precision="2" :placeholder="1 === dataFormData.affiliate_reorder_type ? $lang.enter_second_order_amount : $lang.enter_second_order_ratio" clearable="" v-model="dataFormData.affiliate_reorder"></el-input-number>
                                  <span class="unit">{{ 1 === dataFormData.affiliate_reorder_type ? $lang.dollar : "%" }}</span>
                                </div>
                              </el-col>
                            </el-row>
                          </el-col>
                        </el-form-item>
                      </el-col>
                    </el-row>
                  </el-col>
                  <el-col :span="24">
                    <el-form-item :label="$lang.renew" prop="affiliate_is_renew">
                      <el-col :span="24">
                        <el-row :gutter="15">
                          <el-col :span="22">
                            <el-radio :label="0" v-model="dataFormData.affiliate_is_renew">{{ $lang.follow_system }}</el-radio>
                            <el-radio :label="1" v-model="dataFormData.affiliate_is_renew">{{ $lang.custom }}</el-radio>
                          </el-col>
                        </el-row>
                      </el-col>
                    </el-form-item>
                  </el-col>
                  <el-col v-if="1 === dataFormData.affiliate_is_renew" :span="24">
                    <el-row :gutter="15">
                      <el-col :span="24">
                        <el-form-item :label="$lang.renewal_proportion_type" prop="affiliate_renew_type">
                          <el-col :span="24">
                            <el-row :gutter="15">
                              <el-col :span="22">
                                <el-select style="width: 95%" :placeholder="$lang.select_renewal_proportion_type" clearable="" v-model="dataFormData.affiliate_renew_type">
                                  <el-option v-for="(e, t) in affiliateTypeSelectOptions" :key="t" :label="e.name" :value="e.type" :disabled="e.disabled"></el-option>
                                </el-select>
                              </el-col>
                            </el-row>
                          </el-col>
                        </el-form-item>
                      </el-col>
                      <el-col :span="24">
                        <el-form-item v-if="dataFormData.affiliate_renew_type" :label="1 === dataFormData.affiliate_renew_type ? $lang.renewal_amount : $lang.proportion_of_renewal" prop="affiliate_renew">
                          <el-col :span="24">
                            <el-row :gutter="15">
                              <el-col :span="22">
                                <div style="position: relative">
                                  <el-input-number :style='{   width: "95%" }' :controls="false" :precision="2" :placeholder="1 === dataFormData.affiliate_renew_type ? $lang.enter_renewal_amount : $lang.enter_proportion_of_renewal" clearable="" v-model="dataFormData.affiliate_renew"></el-input-number>
                                  <span class="unit">{{ 1 === dataFormData.affiliate_renew_type ? $lang.dollar : "%" }}</span>
                                </div>
                              </el-col>
                            </el-row>
                          </el-col>
                        </el-form-item>
                      </el-col>
                    </el-row>
                  </el-col>
                </el-col>
              </el-row>
            </el-col>
            <el-col class="tac" :span="23">
              <el-form-item size="large">
                <el-button type="primary" :loading="btnLoading" @click="submitForm">{{ $lang.submit }}</el-button>
                <el-button @click="resetForm">{{ $lang.reset }}</el-button>
              </el-form-item>
            </el-col>
          </el-form>
        </el-row>
        <h4>{{ $lang.promote_information }}</h4>
        <el-divider></el-divider>
        <el-row :gutter="15">
          <el-form ref="tab1elForm2" :model="dataUserFormData" :rules="rules" size="medium" :label-width="labelWidth">
            <el-col :offset="6" :span="12" :xs="{   span: 24,   offset: 0 }" :sm="{   span: 18,   offset: 3 }" :md="{   span: 12,   offset: 6 }">
              <el-row :gutter="15">
                <el-col :span="24">
                  <el-col :span="24">
                    <el-form-item :label="$lang.access_number" prop="visitors">
                      <span slot="label">&#32;{{ $lang.access_number }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.recommended_link }}</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
                      <el-col :span="24">
                        <el-row :gutter="15">
                          <el-col :span="22">
                            <el-input :style='{   width: "95%" }' :disabled="true" clearable="" v-model="dataUserFormData.visitors"></el-input>
                          </el-col>
                        </el-row>
                      </el-col>
                    </el-form-item>
                  </el-col>
                  <el-col :span="24">
                    <el-form-item :label="$lang.register_num" prop="registcount">
                      <span slot="label">&#32;{{ $lang.register_num }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.referrer_referral_link }}</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
                      <el-col :span="24">
                        <el-row :gutter="15">
                          <el-col :span="22">
                            <el-input :style='{   width: "95%" }' :disabled="true" clearable="" v-model="dataUserFormData.registcount"></el-input>
                          </el-col>
                        </el-row>
                      </el-col>
                    </el-form-item>
                  </el-col>
                  <el-col :span="24">
                    <el-form-item :label="$lang.ordere_number" prop="payamount">
                      <span slot="label">&#32;{{ $lang.ordere_number }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.number_of_statistical }}</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
                      <el-col :span="24">
                        <el-row :gutter="15">
                          <el-col :span="22">
                            <el-input :style='{   width: "95%" }' :disabled="true" clearable="" v-model="dataUserFormData.payamount"></el-input>
                          </el-col>
                        </el-row>
                      </el-col>
                    </el-form-item>
                  </el-col>
                  <el-col :span="24">
                    <el-form-item :label="$lang.withdrawable_commission" prop="balance">
                      <span slot="label">&#32;{{ $lang.withdrawable_commission }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.commission_withdraw }}</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
                      <el-col :span="24">
                        <el-row :gutter="15">
                          <el-col :span="22">
                            <el-input-number :style='{   width: "95%" }' :controls="false" :precision="2" :placeholder="$lang.enter_withdrawable_commission" clearable="" v-model="dataUserFormData.balance"></el-input-number>
                          </el-col>
                        </el-row>
                      </el-col>
                    </el-form-item>
                  </el-col>
                  <el-col :span="24">
                    <el-form-item :label="$lang.commission_in_review" prop="audited_balance">
                      <span slot="label">&#32;{{ $lang.commission_in_review }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.referrer_still_X_amount }}</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
                      <el-col :span="24">
                        <el-row :gutter="15">
                          <el-col :span="22">
                            <el-input-number :style='{   width: "95%" }' :disabled="true" :controls="false" :precision="2" clearable="" v-model="dataUserFormData.audited_balance"></el-input-number>
                          </el-col>
                        </el-row>
                      </el-col>
                    </el-form-item>
                  </el-col>
                  <el-col :span="24">
                    <el-form-item :label="$lang.have_withdrawal_commission" prop="withdrawn">
                      <span slot="label">&#32;{{ $lang.have_withdrawal_commission }}&#32;<el-popover placement="top-start" title="" width="200" trigger="hover"><el-row><el-col :span="24">{{ $lang.total_amount_commissions_withdrawn }}</el-col></el-row><i class="el-icon-question blue_qus" slot="reference"></i></el-popover></span>
                      <el-col :span="24">
                        <el-row :gutter="15">
                          <el-col :span="22">
                            <el-input-number :style='{   width: "95%" }' :controls="false" :precision="2" :placeholder="$lang.enter_have_withdrawal_commission" clearable="" v-model="dataUserFormData.withdrawn"></el-input-number>
                          </el-col>
                        </el-row>
                      </el-col>
                    </el-form-item>
                  </el-col>
                </el-col>
              </el-row>
            </el-col>
            <el-col class="tac" :span="23">
              <el-form-item size="large">
                <el-button type="primary" :loading="btnLoading" @click="submitForm2">{{ $lang.submit }}</el-button>
                <el-button @click="resetForm2">{{ $lang.reset }}</el-button>
              </el-form-item>
            </el-col>
          </el-form>
        </el-row>
      </div>
    </el-tab-pane>
  </el-tabs>
</div>
</template>

<script>
// Baseline module 479b in js/promotionPlan~31ecd969.f103552d.js:1:2260
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var r = __adminRender0,
    n = __adminStaticRenderFns0,
    s = (a("99af"), a("a9e3"), a("ac1f"), a("841c"), a("1276"), a("96cf"), a("1da1")),
    i = a("3d8d"),
    l = a("2fd6"),
    o = {
      metaInfo: {
        title: window.zjmf_cw_lang.promotion_plan
      },
      data: function () {
        return {
          tableLoading04: !1,
          tableLoading03: !1,
          tableLoading02: !1,
          showSearchArea2: !1,
          showSearchArea4: !1,
          id: this.$route.query.id,
          affiliateTypeSelectOptions: [{
            type: 1,
            name: this.$lang.fixed_amount
          }, {
            type: 2,
            name: this.$lang.percentage
          }],
          statusSelectOption: [{
            id: 1,
            name: this.$lang.to_audit
          }, {
            id: 2,
            name: this.$lang.pass
          }, {
            id: 3,
            name: this.$lang.refuse
          }],
          isEnabledChecked: !1,
          isEnabledCheckedOrder: !1,
          isAuthenticationChecked: !1,
          isReorderChecked: !1,
          isReorderCheckedOrder: !1,
          isRenewChecked: !1,
          isRenewCheckedOrder: !1,
          labelWidth: window.document.body.clientWidth > 768 ? "155px" : null,
          activeName: "ladder",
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
          tableData04: [],
          pageInfo: {
            total: 0,
            limit: Number(localStorage.getItem("limit")) || 50,
            currentPage: 1
          },
          pageInfo2: {
            id: this.id,
            username: void 0,
            page: 1,
            limit: Number(localStorage.getItem("limit")) || 50,
            sort: "desc"
          },
          pageInfo3: {
            id: this.id,
            page: 1,
            limit: Number(localStorage.getItem("limit")) || 50,
            sort: "desc"
          },
          pageInfo4: {
            id: this.id,
            user_nickname: void 0,
            status: void 0,
            page: 1,
            limit: Number(localStorage.getItem("limit")) || 50,
            sort: "desc"
          },
          total02: 1,
          total03: 1,
          total04: 1,
          dataFormData: {},
          dataUserFormData: {},
          initdataFormData: {},
          initdataUserFormData: {},
          ladderFormData: {
            turnover: void 0,
            bates: void 0
          },
          defaultProps: {
            label: "name",
            children: "children"
          },
          rules: {
            affiliate_renew: [{
              required: !0,
              message: this.$lang.fill_number,
              trigger: "blur"
            }],
            affiliate_reorder: [{
              required: !0,
              message: this.$lang.fill_number,
              trigger: "blur"
            }],
            affiliate_delay_commission: [{
              required: !0,
              message: this.$lang.enter_defer_payment_day,
              trigger: "blur"
            }],
            affiliate_withdraw: [{
              required: !0,
              message: this.$lang.enter_minimum_withdrawal_amount,
              trigger: "blur"
            }],
            affiliate_cookie: [{
              required: !0,
              message: this.$lang.enter_cookie,
              trigger: "blur"
            }],
            affiliate_bates: [{
              required: !0,
              message: this.$lang.fill_number,
              trigger: "blur"
            }],
            affiliate_bonusde_posit: [{
              required: !0,
              message: this.$lang.fill_activation_gift,
              trigger: "blur"
            }],
            affiliate_renew_type: [{
              required: !0,
              message: this.$lang.select_second_type,
              trigger: "change"
            }],
            affiliate_type: [{
              required: !0,
              message: this.$lang.select_referral_plan,
              trigger: "change"
            }],
            affiliate_reorder_type: [{
              required: !0,
              message: this.$lang.select_second_order_proportion_type,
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
          btnLoading: !1
        };
      },
      methods: {
        refoundMoney: function (e) {
          var t = e.refound.split(",");
          return "".concat(t[0]).concat(e.suffix, " , ").concat(t[1]).concat(e.suffix);
        },
        companyNameAndUserName: function (e) {
          return e.companyname ? "".concat(e.username, "(").concat(e.companyname, ")") : e.username;
        },
        goToView: function (e) {
          this.$router.push({
            path: "/customer-view/abstract",
            query: {
              id: e
            }
          }), this.$route.query.id = e;
        },
        statusText: function (e) {
          switch (e) {
            case 1:
              return this.$lang.to_audit;
            case 2:
              return this.$lang.pass;
            case 3:
              return this.$lang.refuse;
            default:
              return "";
          }
        },
        statusTextOrder: function (e) {
          switch (e) {
            case "Pending":
              return this.$lang.period_of_delay;
            default:
              return "";
          }
        },
        typeFormatter: function (e) {
          var t = parseInt(e.type);
          switch (t) {
            case 1:
              return this.$lang.remain_sum;
            case 2:
              return this.$lang.only_record;
            case 3:
              return this.$lang.water_support;
            default:
              return "";
          }
        },
        clearSearchHandleClick2: function () {
          this.pageInfo2.page = 1, this.pageInfo2.limit = 50, this.pageInfo2.username = void 0, this.pageInfo2.sort = "desc", this.getUserSettingList();
        },
        clearSearchHandleClick4: function () {
          this.pageInfo4.page = 1, this.pageInfo4.limit = 50, this.pageInfo4.status = void 0, this.pageInfo4.user_nickname = void 0, this.pageInfo4.sort = "desc", this.getUserGetMoneyRecordList();
        },
        searchHandeClick2: function () {
          this.showSearchArea2 = !1, this.getUserSettingList();
        },
        searchHandeClick4: function () {
          this.showSearchArea4 = !1, this.getUserGetMoneyRecordList();
        },
        changeTab: function (e) {
          "ladder" === e.paneName ? this.getUserSettingList() : "record" === e.paneName ? this.getUserBuyRecordList() : "tixian" === e.paneName ? this.getUserGetMoneyRecordList() : "grouping" === e.paneName && this.getData();
        },
        getUserGetMoneyRecordList: function () {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function t() {
            var a, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.tableLoading04 = !0, e.pageInfo4.id = e.id, t.next = 4, Object(l["f"])(e.pageInfo4);
                case 4:
                  a = t.sent, r = a.data, 200 !== r.status ? e.$message.error(r.msg) : (e.tableData04 = r.data, e.total04 = r.total), e.tableLoading04 = !0;
                case 8:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        getUserSettingList: function () {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function t() {
            var a, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.$urlUpdate(e.pageInfo2, location.href, e.$route.query), e.tableLoading02 = !0, e.pageInfo2.id = e.id, t.next = 5, Object(l["e"])(e.pageInfo2);
                case 5:
                  a = t.sent, r = a.data, 200 !== r.status ? e.$message.error(r.msg) : (e.tableData02 = r.data, e.total02 = r.total), e.tableLoading02 = !1;
                case 9:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        getUserBuyRecordList: function () {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function t() {
            var a, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return e.tableLoading03 = !0, e.pageInfo3.id = e.id, t.next = 4, Object(l["g"])(e.pageInfo3);
                case 4:
                  a = t.sent, r = a.data, 200 !== r.status ? e.$message.error(r.msg) : (e.tableData03 = r.data, e.total03 = r.total), e.tableLoading03 = !1;
                case 8:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        getLadder: function () {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function t() {
            var a, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, Object(i["e"])(e.pageInfo2);
                case 2:
                  if (a = t.sent, r = a.data, 200 === r.status) {
                    t.next = 7;
                    break;
                  }
                  return e.$message.error(r.msg), t.abrupt("return");
                case 7:
                  e.tableData02 = r.list, e.pageInfo2.total02 = r.total;
                case 9:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        ReorderChecked: function (e) {
          this.isReorderChecked = e, e ? (this.isReorderCheckedOrder = !1, this.dataFormData.affiliate_reorder_type = 0) : (this.isReorderCheckedOrder = !0, this.dataFormData.affiliate_reorder_type = 1);
        },
        ReorderCheckedOrder: function (e) {
          this.isReorderCheckedOrder = e, e ? (this.isReorderChecked = !1, this.dataFormData.affiliate_reorder_type = 1) : (this.isReorderChecked = !0, this.dataFormData.affiliate_reorder_type = 0);
        },
        EnabledChecked: function (e) {
          this.isEnabledChecked = e, e ? (this.isEnabledCheckedOrder = !1, this.dataFormData.affiliate_enabled = 0) : (this.isEnabledCheckedOrder = !0, this.dataFormData.affiliate_enabled = 1);
        },
        EnabledCheckedOrder: function (e) {
          this.isEnabledCheckedOrder = e, e ? (this.isEnabledChecked = !1, this.dataFormData.affiliate_enabled = 1) : (this.isEnabledChecked = !0, this.dataFormData.affiliate_enabled = 0);
        },
        RenewChecked: function (e) {
          this.isRenewChecked = e, e ? (this.isRenewCheckedOrder = !1, this.dataFormData.affiliate_is_renew = 0) : (this.isRenewCheckedOrder = !0, this.dataFormData.affiliate_is_renew = 1);
        },
        RenewCheckedOrder: function (e) {
          this.isRenewCheckedOrder = e, e ? (this.isRenewChecked = !1, this.dataFormData.affiliate_is_renew = 1) : (this.isRenewChecked = !0, this.dataFormData.isRenewChecked = 0);
        },
        isStratUse: function (e) {
          return 0 === parseInt(e);
        },
        getData: function () {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function t() {
            var a, r, n;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return a = {
                    id: e.id
                  }, t.next = 3, Object(l["d"])(a);
                case 3:
                  r = t.sent, n = r.data, 200 !== n.status ? e.$message.error(n.msg) : (null !== n.data && (e.dataFormData = n.data, e.initdataFormData = n.data, e.initdataUserFormData = n.datauser, e.isEnabledChecked = e.isStratUse(e.dataFormData.affiliate_enabled), e.isEnabledCheckedOrder = !e.isEnabledChecked, e.isAuthenticationChecked = e.isStratUse(e.dataFormData.affiliate_is_authentication), e.isReorderChecked = e.isStratUse(e.dataFormData.affiliate_is_reorder), e.isReorderCheckedOrder = !e.isStratUse(e.dataFormData.affiliate_is_reorder), e.isRenewChecked = e.isStratUse(e.dataFormData.affiliate_is_renew), e.isRenewCheckedOrder = !e.isRenewChecked, 0 === e.dataFormData.affiliate_type || "" === e.dataFormData.affiliate_type || void 0 === e.dataFormData.affiliate_type ? e.dataFormData.affiliate_type = void 0 : e.dataFormData.affiliate_type = parseInt(e.dataFormData.affiliate_type), 0 === e.dataFormData.affiliate_reorder_type || "" === e.dataFormData.affiliate_reorder_type || void 0 === e.dataFormData.affiliate_reorder_type ? e.dataFormData.affiliate_reorder_type = void 0 : e.dataFormData.affiliate_reorder_type = parseInt(e.dataFormData.affiliate_reorder_type), 0 === e.dataFormData.affiliate_renew_type || "" === e.dataFormData.affiliate_renew_type || void 0 === e.dataFormData.affiliate_renew_type ? e.dataFormData.affiliate_renew_type = void 0 : e.dataFormData.affiliate_renew_type = parseInt(e.dataFormData.affiliate_renew_type)), null !== n.datauser && (e.dataUserFormData = n.datauser));
                case 6:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        handleSizeChange02: function (e) {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function a() {
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  t.pageInfo2.limit = e, t.getUserSettingList();
                case 2:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        currentChange02: function (e) {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function a() {
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  t.pageInfo4.page = e, t.getUserSettingList();
                case 2:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        handleSizeChange03: function (e) {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function a() {
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  t.pageInfo3.limit = e, t.getUserBuyRecordList();
                case 2:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        currentChange03: function (e) {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function a() {
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  t.pageInfo3.page = e, t.getUserBuyRecordList();
                case 2:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        handleSizeChange04: function (e) {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function a() {
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  t.pageInfo4.limit = e, t.getUserGetMoneyRecordList();
                case 2:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        currentChange04: function (e) {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function a() {
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  t.pageInfo4.page = e, t.getUserGetMoneyRecordList();
                case 2:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        editRow02: function (e) {
          var t = this;
          return Object(s["a"])(regeneratorRuntime.mark(function a() {
            var r, n;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return t.isLadderEdit = !0, t.isAdd = !1, t.ladderVis = !0, a.next = 5, Object(i["d"])(e.id);
                case 5:
                  r = a.sent, n = r.data, 200 !== n.status ? t.$message.error(n.msg) : t.ladderFormData = n.data.ladder;
                case 8:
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
            Object(i["b"])(e.id).then(function (e) {
              200 !== e.data.status ? t.$message.error(e.data.msg) : (t.$message.success(t.$lang.ladder_delete), t.getLadder());
            });
          }).catch(function () {});
        },
        submitUseraffi: function () {
          var e = this;
          this.$refs.tab1elForm.validate(function () {
            var t = Object(s["a"])(regeneratorRuntime.mark(function t(a) {
              var r, n;
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (a) {
                      t.next = 2;
                      break;
                    }
                    return t.abrupt("return");
                  case 2:
                    return e.btnLoading = !0, t.next = 5, Object(l["j"])(e.dataFormData);
                  case 5:
                    r = t.sent, n = r.data, e.btnLoading = !1, 200 !== n.status ? e.$message.error(n.msg) : (e.$message.success(n.msg), e.getData());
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
        editMoney: function () {
          var e = this;
          this.$refs.tab1elForm2.validate(function () {
            var t = Object(s["a"])(regeneratorRuntime.mark(function t(a) {
              var r, n;
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (a) {
                      t.next = 2;
                      break;
                    }
                    return t.abrupt("return");
                  case 2:
                    return t.next = 4, Object(l["i"])(e.dataUserFormData);
                  case 4:
                    r = t.sent, n = r.data, 200 !== n.status ? e.$message.error(n.msg) : (e.$message.success(n.msg), e.getData());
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
        submitForm: function () {
          this.submitUseraffi();
        },
        submitForm2: function () {
          this.editMoney();
        },
        onOpen: function () {},
        onClose: function () {
          this.$refs.elForm.resetFields(), this.dialogVis = !1, this.isEdit = !1, this.isAdd = !1, this.pidsOptions = [];
        },
        close: function () {
          this.$emit("update:visible", !1), this.dialogVis = !1, this.isEdit = !1, this.isAdd = !1, this.pidsOptions = [];
        },
        onLadderOpen: function () {},
        onLadderClose: function () {
          this.$refs.elLadderForm.resetFields(), this.ladderVis = !1, this.isLadderEdit = !1, this.isLadderAdd = !1;
        },
        ladderclose: function () {
          this.$emit("update:visible", !1), this.ladderVis = !1, this.isLadderEdit = !1, this.isLadderAdd = !1;
        },
        addLadder: function () {
          var e = this;
          return Object(s["a"])(regeneratorRuntime.mark(function t() {
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  e.ladderFormData = {
                    turnover: void 0,
                    bates: void 0
                  }, e.isLadderAdd = !0, e.ladderVis = !0;
                case 3:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        handelLadderConfirm: function () {
          var e = this;
          this.isLadderAdd ? this.$refs.elLadderForm.validate(function () {
            var t = Object(s["a"])(regeneratorRuntime.mark(function t(a) {
              var r, n;
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (a) {
                      t.next = 2;
                      break;
                    }
                    return t.abrupt("return");
                  case 2:
                    return e.btnLoading = !0, t.prev = 3, t.next = 6, Object(i["a"])(e.ladderFormData);
                  case 6:
                    r = t.sent, n = r.data, e.btnLoading = !1, 200 !== n.status ? e.$message.error(n.msg) : (e.$message.success(n.msg), e.getLadder(), e.onLadderClose()), t.next = 15;
                    break;
                  case 12:
                    t.prev = 12, t.t0 = t["catch"](3), e.btnLoading = !1;
                  case 15:
                  case "end":
                    return t.stop();
                }
              }, t, null, [[3, 12]]);
            }));
            return function (e) {
              return t.apply(this, arguments);
            };
          }()) : this.isLadderEdit && this.$refs.elLadderForm.validate(function () {
            var t = Object(s["a"])(regeneratorRuntime.mark(function t(a) {
              var r, n;
              return regeneratorRuntime.wrap(function (t) {
                while (1) switch (t.prev = t.next) {
                  case 0:
                    if (a) {
                      t.next = 2;
                      break;
                    }
                    return t.abrupt("return");
                  case 2:
                    return e.btnLoading = !0, t.prev = 3, t.next = 6, Object(i["c"])(e.ladderFormData);
                  case 6:
                    r = t.sent, n = r.data, e.btnLoading = !1, 200 !== n.status ? e.$message.error(n.msg) : (e.$message.success(n.msg), e.getLadder(), e.onLadderClose()), t.next = 15;
                    break;
                  case 12:
                    t.prev = 12, t.t0 = t["catch"](3), e.btnLoading = !1;
                  case 15:
                  case "end":
                    return t.stop();
                }
              }, t, null, [[3, 12]]);
            }));
            return function (e) {
              return t.apply(this, arguments);
            };
          }());
        },
        resetForm: function () {
          this.$refs.tab1elForm.resetFields();
        },
        resetForm2: function () {
          this.dataUserFormData.balance = void 0, this.dataUserFormData.withdrawn = void 0;
        },
        sortChange4: function (e, t, a) {
          this.search.order = e.prop, "ascending" === e.order ? this.search.sort = "asc" : this.search.sort = "desc", this.getData(this.search);
        }
      },
      created: function () {
        var e = location.href.split("searchObj")[1] ? this.$arrangeUrl(encodeURI(location.href.split("searchObj")[1])) : void 0;
        if (e) for (var t in JSON.parse(e)) this.pageInfo2[t] = JSON.parse(e)[t];
        this.getUserSettingList();
      }
    },
    c = o,
    d = (a("6a6c"), a("2877")),
    u = Object(d["a"])(c, r, n, !1, null, "00272f56", null);
  t["default"] = u.exports;
}
</script>

<style scoped data-scope="data-v-00272f56">
.red {
  color: #f56c6c;
}
::v-deep .el-table .cell {
  line-height: 24px !important;
}
::v-deep .el-form-item {
  margin-bottom: 15px !important;
}
.unit {
  position: absolute;
  right: 7%;
  top: 18px;
  -webkit-transform: translateY(-50%);
  transform: translateY(-50%);
  display: inline-block;
  height: 36px;
  line-height: 36px;
}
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
.popover_table_th1 {
  width: 100px;
  border-bottom: 1px solid #ebeef5;
  padding: 8px 0;
}
.popover_table_th2 {
  width: 450px;
  border-bottom: 1px solid #ebeef5;
  padding: 8px 0;
}
.popover_table_th3,.popover_table_th4 {
  width: 100px;
  border-bottom: 1px solid #ebeef5;
  padding: 8px 0;
}
.popover_table_th5 {
  width: 50px;
  border-bottom: 1px solid #ebeef5;
  padding: 8px 0;
}
.popover_table_tr:hover {
  background-color: #f5f7fa !important;
}
</style>
