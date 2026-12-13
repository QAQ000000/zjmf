<template>
<div class="auto">
  <h2>{{ $lang.timed_task }}</h2>
  <el-tabs v-model="activeName">
    <div>
      <h5 class="mt-0">{{ $lang.timed_task_tips_text }}</h5>
      <el-alert :title="alertText" :description="lastRunTimeOver" :type="alertStatus"></el-alert>
      <el-divider></el-divider>
      <div class="mb-20">
        <el-alert v-if="formData.cron_command" :title="$lang.please_setting_min_fivteen" type="info" :description="formData.cron_command" show-icon=""></el-alert>
      </div>
      <el-row class="autotask_wrap" :gutter="15">
        <el-form ref="elForm" style="padding-bottom: 50px" :model="formData" :rules="rules" :label-width="labelWidth">
          <div class="wrapper__from mb-20" :data-title="$lang.time_setting">
            <el-row class="max-1200 ml-23">
              <el-form-item :label="$lang.timed_task_zx_time" prop="cron_day_start_time">
                <el-select :style='{   width: "200px" }' size="small" :placeholder="$lang.timed_task_zx_time_tips_text" clearable="" v-model="formData.cron_day_start_time">
                  <el-option v-for="(e, t) in cron_day_start_timeOptions" :key="t" :label="e.label" :value="e.value" :disabled="e.disabled"></el-option>
                </el-select>
              </el-form-item>
            </el-row>
          </div>
          <div class="wrapper__from mb-20" :data-title="$lang.auto_module_function">
            <el-row class="ml-23">
              <el-row>
                <el-col :xs="24" :sm="10">
                  <div class="formFlex">
                    <el-form-item :label="$lang.ps_suspension_due" prop="cron_host_suspend">
                      <el-switch active-value="1" inactive-value="0" @change='cron_switchChange("cron_host_suspend", "cron_host_suspend_time")' v-model="formData.cron_host_suspend"></el-switch>
                    </el-form-item>
                    <el-form-item class="cancelLeft" prop="cron_host_suspend_time">
                      <el-input :disabled="0 == formData.cron_host_suspend" size="small" :placeholder="$lang.please_fill_number" @blur='inputBlur("cron_host_suspend_time", "cron_host_suspend")' v-model="formData.cron_host_suspend_time"></el-input>
                      <span class="ml-10">{{ $lang.day }}</span>
                    </el-form-item>
                  </div>
                </el-col>
                <el-col :xs="24" :sm="14">
                  <span class="fz-12 tipsSpan">{{ $lang.please_fill_number_tips_text }}</span>
                </el-col>
              </el-row>
              <el-row>
                <el-col :xs="24" :sm="10">
                  <el-form-item :label="$lang.product_suspension_notice" prop="cron_host_suspend_send">
                    <el-switch active-value="1" inactive-value="0" v-model="formData.cron_host_suspend_send"></el-switch>
                  </el-form-item>
                </el-col>
                <el-col :xs="24" :sm="14">
                  <span class="fz-12 tipsSpan">{{ $lang.product_suspension_notice_tips_text }}</span>
                </el-col>
              </el-row>
              <el-row>
                <el-col :xs="24" :sm="10">
                  <el-form-item :label="$lang.pay_last_auto_suspension" prop="cron_host_unsuspend">
                    <el-switch active-value="1" inactive-value="0" v-model="formData.cron_host_unsuspend"></el-switch>
                  </el-form-item>
                </el-col>
                <el-col :xs="24" :sm="14">
                  <span class="fz-12 tipsSpan">{{ $lang.pay_last_auto_suspension_tips_text }}</span>
                </el-col>
              </el-row>
              <el-row>
                <el-col :xs="24" :sm="10">
                  <el-form-item :label="$lang.product_suspension_rt" prop="cron_host_unsuspend_send">
                    <el-switch active-value="1" inactive-value="0" v-model="formData.cron_host_unsuspend_send"></el-switch>
                  </el-form-item>
                </el-col>
                <el-col :xs="24" :sm="14">
                  <span class="fz-12 tipsSpan">{{ $lang.product_suspension_rt_tips_text }}</span>
                </el-col>
              </el-row>
              <el-row>
                <el-col :xs="24" :sm="10">
                  <div class="formFlex">
                    <el-form-item :label="$lang.ps_suspension_auto_del" prop="cron_host_terminate">
                      <el-switch active-value="1" inactive-value="0" @change='cron_switchChange("cron_host_terminate", "cron_host_terminate_time")' v-model="formData.cron_host_terminate"></el-switch>
                    </el-form-item>
                    <el-form-item class="cancelLeft" prop="cron_host_terminate_time">
                      <el-input :disabled="0 == formData.cron_host_terminate" size="small" :placeholder="$lang.please_fill_number" @blur='inputBlur("cron_host_terminate_time", "cron_host_terminate")' v-model="formData.cron_host_terminate_time"></el-input>
                      <span class="ml-10">{{ $lang.day }}</span>
                    </el-form-item>
                  </div>
                </el-col>
                <el-col :xs="24" :sm="14">
                  <span class="fz-12 tipsSpan">{{ $lang.ps_suspension_auto_del_tips_text }}</span>
                </el-col>
              </el-row>
              <template v-if='"1" === formData.cron_host_terminate'>
                <el-row>
                  <el-col :xs="24" :sm="10">
                    <el-form-item>
                      <el-switch active-value="1" inactive-value="0" :active-text="$lang.advanced_setting" v-model="formData.cron_host_terminate_high"></el-switch>
                    </el-form-item>
                  </el-col>
                  <el-col :xs="24" :sm="14">
                    <span class="fz-12 tipsSpan">{{ $lang.advanced_setting_tips_text }}</span>
                  </el-col>
                </el-row>
                <el-form-item>
                  <el-col v-if='"1" === formData.cron_host_terminate_high' class="mt-20" :span="24">
                    <el-table style="width: 100%" :data="tableData" border="">
                      <el-table-column :label="$lang.type" width="150">
                        <template>
                          <span>{{ $lang.days }}</span>
                        </template>
                      </el-table-column>
                      <el-table-column :label="$lang.virtual_host">
                        <template>
                          <el-input-number style="width: 80%" size="mini" :controls="false" :precision="0" v-model="formData.cron_host_terminate_time_hostingaccount"></el-input-number>
                        </template>
                      </el-table-column>
                      <el-table-column :label="$lang.standalone_server">
                        <template>
                          <el-input-number style="width: 80%" size="mini" :controls="false" :precision="0" v-model="formData.cron_host_terminate_time_server"></el-input-number>
                        </template>
                      </el-table-column>
                      <el-table-column :label="$lang.colud_server">
                        <template>
                          <el-input-number style="width: 80%" size="mini" :controls="false" :precision="0" v-model="formData.cron_host_terminate_time_cloud"></el-input-number>
                        </template>
                      </el-table-column>
                      <el-table-column :label="$lang.cube_cloud">
                        <template>
                          <el-input-number style="width: 80%" size="mini" :controls="false" :precision="0" v-model="formData.cron_host_terminate_time_dcimcloud"></el-input-number>
                        </template>
                      </el-table-column>
                      <el-table-column :label="$lang.rubik_cube_dcim">
                        <template>
                          <el-input-number style="width: 80%" size="mini" :controls="false" :precision="0" v-model="formData.cron_host_terminate_time_dcim"></el-input-number>
                        </template>
                      </el-table-column>
                      <el-table-column :label="$lang.software_product">
                        <template>
                          <el-input-number style="width: 80%" size="mini" :controls="false" :precision="0" v-model="formData.cron_host_terminate_time_software"></el-input-number>
                        </template>
                      </el-table-column>
                      <el-table-column label="CDN">
                        <template>
                          <el-input-number style="width: 80%" size="mini" :controls="false" :precision="0" v-model="formData.cron_host_terminate_time_cdn"></el-input-number>
                        </template>
                      </el-table-column>
                      <el-table-column :label="$lang.other_server">
                        <template>
                          <el-input-number style="width: 80%" size="mini" :controls="false" :precision="0" v-model="formData.cron_host_terminate_time_other"></el-input-number>
                        </template>
                      </el-table-column>
                    </el-table>
                  </el-col>
                </el-form-item>
              </template>
            </el-row>
          </div>
          <div class="wrapper__from mb-20" :data-title="$lang.financial_setup">
            <el-row class="ml-23">
              <el-row>
                <el-col :xs="24" :sm="10">
                  <el-form-item :label="$lang.renew_not_generate_bill" prop="cron_invoice_create_default_days">
                    <el-input style="width: 120px" size="small" :placeholder="$lang.please_fill_number" clearable="" v-model="formData.cron_invoice_create_default_days"></el-input>
                    <span>&#32;{{ $lang.day }}</span>
                  </el-form-item>
                </el-col>
                <el-col :xs="24" :sm="14">
                  <span class="fz-12 tipsSpan">{{ $lang.renew_not_generate_bill_tips_text }}</span>
                </el-col>
              </el-row>
              <el-row>
                <el-col :xs="24" :sm="10">
                  <div class="formFlex">
                    <el-form-item :label="$lang.non_payment_reminder_email" prop="cron_invoice_pay_email">
                      <el-switch active-value="1" inactive-value="0" @change='cron_switchChange("cron_invoice_pay_email", "cron_invoice_unpaid_email")' v-model="formData.cron_invoice_pay_email"></el-switch>
                    </el-form-item>
                    <el-form-item class="cancelLeft" prop="cron_invoice_unpaid_email">
                      <el-input :disabled="0 == formData.cron_invoice_pay_email" size="small" :placeholder="$lang.non_payment_reminder_email_pla" clearable="" @blur='inputBlur("cron_invoice_unpaid_email", "cron_invoice_pay_email")' v-model="formData.cron_invoice_unpaid_email"></el-input>
                      <span class="ml-10">{{ $lang.day }}</span>
                    </el-form-item>
                  </div>
                </el-col>
                <el-col :xs="24" :sm="14">
                  <span class="fz-12 tipsSpan">{{ $lang.non_payment_reminder_email_tips_text }}</span>
                </el-col>
              </el-row>
              <el-row>
                <el-col :xs="24" :sm="10">
                  <div class="formFlex">
                    <el-form-item :label="$lang.first_reminder">
                      <el-switch active-value="1" inactive-value="0" @change='cron_switchChangeTwo("cron_invoice_first_overdue_email_switch", "cron_invoice_first_overdue_email")' v-model="cron_invoice_first_overdue_email_switch"></el-switch>
                    </el-form-item>
                    <el-form-item class="cancelLeft" prop="cron_invoice_first_overdue_email">
                      <el-input size="small" :disabled='"0" == cron_invoice_first_overdue_email_switch' :placeholder="$lang.please_fill_number" clearable="" @blur='inputBlurTwo("cron_invoice_first_overdue_email", "cron_invoice_first_overdue_email_switch")' v-model="formData.cron_invoice_first_overdue_email"></el-input>
                      <span class="ml-10">{{ $lang.day }}</span>
                    </el-form-item>
                  </div>
                </el-col>
                <el-col :xs="24" :sm="14">
                  <span class="fz-12 tipsSpan">{{ $lang.first_reminder_tips_text }}</span>
                </el-col>
              </el-row>
              <el-row>
                <el-col :xs="24" :sm="10">
                  <div class="formFlex">
                    <el-form-item :label="$lang.two_reminder">
                      <el-switch active-value="1" inactive-value="0" @change='cron_switchChangeTwo("cron_invoice_second_overdue_email_switch", "cron_invoice_second_overdue_email")' v-model="cron_invoice_second_overdue_email_switch"></el-switch>
                    </el-form-item>
                    <el-form-item class="cancelLeft" prop="cron_invoice_second_overdue_email">
                      <el-input size="small" :disabled='"0" == cron_invoice_second_overdue_email_switch' :placeholder="$lang.please_fill_number" clearable="" @blur='inputBlurTwo("cron_invoice_second_overdue_email", "cron_invoice_second_overdue_email_switch")' v-model="formData.cron_invoice_second_overdue_email"></el-input>
                      <span class="ml-10">{{ $lang.day }}</span>
                    </el-form-item>
                  </div>
                </el-col>
                <el-col :xs="24" :sm="14">
                  <span class="fz-12 tipsSpan">{{ $lang.two_reminder_tips_text }}</span>
                </el-col>
              </el-row>
              <el-row>
                <el-col :xs="24" :sm="10">
                  <div class="formFlex">
                    <el-form-item :label="$lang.three_reminder">
                      <el-switch active-value="1" inactive-value="0" @change='cron_switchChangeTwo("cron_invoice_third_overdue_email_switch", "cron_invoice_third_overdue_email")' v-model="cron_invoice_third_overdue_email_switch"></el-switch>
                    </el-form-item>
                    <el-form-item class="cancelLeft" prop="cron_invoice_third_overdue_email">
                      <el-input size="small" :disabled='"0" == cron_invoice_third_overdue_email_switch' :placeholder="$lang.please_fill_number" clearable="" @blur='inputBlurTwo("cron_invoice_third_overdue_email", "cron_invoice_third_overdue_email_switch")' v-model="formData.cron_invoice_third_overdue_email"></el-input>
                      <span class="ml-10">{{ $lang.day }}</span>
                    </el-form-item>
                  </div>
                </el-col>
                <el-col :xs="24" :sm="14">
                  <span class="fz-12 tipsSpan">{{ $lang.three_reminder_tips_text }}</span>
                </el-col>
              </el-row>
            </el-row>
          </div>
          <div class="wrapper__from mb-20" :data-title="$lang.work_order_setting_text">
            <el-row class="ml-23">
              <el-col :xs="24" :sm="10">
                <div class="formFlex">
                  <el-form-item :label="$lang.auto_close_work_order">
                    <el-switch active-value="1" inactive-value="0" @change='cron_switchChangeTwo("cron_ticket_close_time_switch", "cron_ticket_close_time")' v-model="cron_ticket_close_time_switch"></el-switch>
                  </el-form-item>
                  <el-form-item class="cancelLeft" prop="cron_ticket_close_time">
                    <el-input size="small" :disabled='"0" == cron_ticket_close_time_switch' :placeholder="$lang.please_fill_number" clearable="" @blur='inputBlurTwo("cron_ticket_close_time", "cron_ticket_close_time_switch")' v-model="formData.cron_ticket_close_time"></el-input>
                    <span class="ml-10">{{ $lang.hour }}</span>
                  </el-form-item>
                </div>
              </el-col>
              <el-col :xs="24" :sm="14">
                <span class="fz-12 tipsSpan">{{ $lang.auto_close_work_order_tips_text }}</span>
              </el-col>
            </el-row>
          </div>
          <div class="wrapper__from mb-40" :data-title="$lang.invalid_data_processing">
            <el-row class="ml-23">
              <el-row>
                <el-col :xs="24" :sm="10">
                  <div class="formFlex">
                    <el-form-item :label="$lang.auto_del_close_order">
                      <el-switch active-value="1" inactive-value="0" @change="switchChange" v-model="formData.cron_order_unpaid_time_high"></el-switch>
                    </el-form-item>
                    <div class="cancelLeft_div">
                      <el-form-item v-if="1 == formData.cron_order_unpaid_time_high" key="cron_order_unpaid_time_high1" prop="cron_order_unpaid_time">
                        <el-input-number size="small" :disabled='"0" == formData.cron_order_unpaid_time_high' :controls="false" :precision="0" v-model="formData.cron_order_unpaid_time"></el-input-number>
                        <span style="margin-left: 30px">{{ $lang.day }}</span>
                      </el-form-item>
                      <el-form-item v-if="0 == formData.cron_order_unpaid_time_high" key="cron_order_unpaid_time_high0">
                        <el-input-number size="small" :disabled='"0" == formData.cron_order_unpaid_time_high' :controls="false" :precision="0" v-model="formData.cron_order_unpaid_time"></el-input-number>
                        <span style="margin-left: 30px">{{ $lang.day }}</span>
                      </el-form-item>
                      <el-form-item v-show="unpaidTimeShow" class="cancelLeft_select" prop="cron_order_unpaid_action">
                        <el-select :style='{   width: "130px" }' size="small" :placeholder="$lang.please_select_field_type" clearable="" v-model="formData.cron_order_unpaid_action">
                          <el-option value="Cancelled" :label="$lang.cancel"></el-option>
                          <el-option value="Delete" :label="$lang.delete"></el-option>
                        </el-select>
                      </el-form-item>
                    </div>
                  </div>
                </el-col>
                <el-col :xs="24" :sm="14">
                  <span class="fz-12 tipsSpan">{{ $lang.please_select_field_type_tips_text }}</span>
                </el-col>
              </el-row>
              <el-row>
                <el-col :xs="24" :sm="10">
                  <div class="formFlex">
                    <el-form-item :label="$lang.del_outstanding_recharge_bill" prop="cron_invoice_recharge_delete1">
                      <el-switch @change="cron_invoice_recharge_deleteChange" v-model="formData.cron_invoice_recharge_delete1"></el-switch>
                    </el-form-item>
                    <el-form-item class="cancelLeft" prop="cron_invoice_recharge_delete_time">
                      <el-input :disabled='"0" == formData.cron_invoice_recharge_delete1' size="small" @blur="cron_invoice_recharge_delete_timeBlur" v-model="formData.cron_invoice_recharge_delete_time"></el-input>
                      <span style="margin-left: 10px">{{ $lang.day }}</span>
                    </el-form-item>
                  </div>
                </el-col>
                <el-col :xs="24" :sm="14">
                  <span class="fz-12 tipsSpan">{{ $lang.del_outstanding_recharge_bill_tips_text }}</span>
                </el-col>
              </el-row>
            </el-row>
          </div>
          <div class="wrapper__from mb-40" :data-title="$lang.credit_limit_setting1">
            <el-row class="ml-23">
              <el-row>
                <el-col :xs="24" :sm="10">
                  <div class="formFlex">
                    <el-form-item :label="$lang.automatic_suspension_overdue_bills">
                      <el-switch active-value="1" inactive-value="0" v-model="cron_credit_limit_suspend_time_switch"></el-switch>
                      <el-select :disabled="0 == cron_credit_limit_suspend_time_switch" size="small" v-model="val1">
                        <el-option label="立即" value="0"></el-option>
                        <el-option label="自定义" value="1"></el-option>
                      </el-select>
                    </el-form-item>
                    <el-form-item v-if="1 == val1" key="val1" class="cancelLeft" prop="cron_credit_limit_suspend_time">
                      <el-input :disabled="0 == cron_credit_limit_suspend_time_switch" type="number" size="small" :placeholder="$lang.please_fill_number" v-model="formData.cron_credit_limit_suspend_time"></el-input>
                      <span class="ml-10">{{ $lang.day }}</span>
                    </el-form-item>
                  </div>
                </el-col>
                <el-col :xs="24" :sm="14">
                  <span class="fz-12 tipsSpan">{{ $lang.automatic_suspension_overdue_bills_tips_text }}</span>
                </el-col>
              </el-row>
              <el-row>
                <el-col :xs="24" :sm="10">
                  <div class="formFlex">
                    <el-form-item :label="$lang.reminder_outstanding_bills">
                      <el-switch active-value="1" inactive-value="0" v-model="cron_credit_limit_invoice_unpaid_email_switch"></el-switch>
                      <el-select :disabled="0 == cron_credit_limit_invoice_unpaid_email_switch" size="small" v-model="val2">
                        <el-option label="立即" value="0"></el-option>
                        <el-option label="自定义" value="1"></el-option>
                      </el-select>
                    </el-form-item>
                    <el-form-item v-if="1 == val2" key="val2" class="cancelLeft" prop="cron_credit_limit_invoice_unpaid_email">
                      <el-input :disabled="0 == cron_credit_limit_invoice_unpaid_email_switch" type="number" size="small" :placeholder="$lang.please_fill_number" v-model="formData.cron_credit_limit_invoice_unpaid_email"></el-input>
                      <span class="ml-10">{{ $lang.days }}</span>
                    </el-form-item>
                  </div>
                </el-col>
                <el-col :xs="24" :sm="14">
                  <span class="fz-12 tipsSpan">{{ $lang.reminder_outstanding_bills_tips_text }}</span>
                </el-col>
              </el-row>
              <el-row>
                <el-col :xs="24" :sm="10">
                  <div class="formFlex">
                    <el-form-item :label="$lang.first_reminder">
                      <el-switch active-value="1" inactive-value="0" v-model="cron_credit_limit_invoice_first_overdue_email_switch"></el-switch>
                      <el-select :disabled="0 == cron_credit_limit_invoice_first_overdue_email_switch" size="small" v-model="val3">
                        <el-option label="立即" value="0"></el-option>
                        <el-option label="自定义" value="1"></el-option>
                      </el-select>
                    </el-form-item>
                    <el-form-item v-if="1 == val3" key="val3" class="cancelLeft" prop="cron_credit_limit_invoice_first_overdue_email">
                      <el-input :disabled="0 == cron_credit_limit_invoice_first_overdue_email_switch" type="number" size="small" :placeholder="$lang.please_fill_number" v-model="formData.cron_credit_limit_invoice_first_overdue_email"></el-input>
                      <span v-if="1 == val3" class="ml-10">{{ $lang.day }}</span>
                    </el-form-item>
                  </div>
                </el-col>
                <el-col :xs="24" :sm="14">
                  <span class="fz-12 tipsSpan">{{ $lang.first_reminder_tips_text1 }}</span>
                </el-col>
              </el-row>
              <el-row>
                <el-col :xs="24" :sm="10">
                  <div class="formFlex">
                    <el-form-item :label="$lang.two_reminder">
                      <el-switch active-value="1" inactive-value="0" v-model="cron_credit_limit_invoice_second_overdue_email_switch"></el-switch>
                      <el-select :disabled="0 == cron_credit_limit_invoice_second_overdue_email_switch" size="small" v-model="val4">
                        <el-option label="立即" value="0"></el-option>
                        <el-option label="自定义" value="1"></el-option>
                      </el-select>
                    </el-form-item>
                    <el-form-item v-if="1 == val4" key="val4" class="cancelLeft" prop="cron_credit_limit_invoice_second_overdue_email">
                      <el-input :disabled="0 == cron_credit_limit_invoice_second_overdue_email_switch" type="number" size="small" :placeholder="$lang.please_fill_number" v-model="formData.cron_credit_limit_invoice_second_overdue_email"></el-input>
                      <span v-if="1 == val4" class="ml-10">{{ $lang.day }}</span>
                    </el-form-item>
                  </div>
                </el-col>
                <el-col :xs="24" :sm="14">
                  <span class="fz-12 tipsSpan">{{ $lang.two_reminder_tips_text1 }}</span>
                </el-col>
              </el-row>
              <el-row>
                <el-col :xs="24" :sm="10">
                  <div class="formFlex">
                    <el-form-item :label="$lang.three_reminder">
                      <el-switch active-value="1" inactive-value="0" v-model="cron_credit_limit_invoice_third_overdue_email_switch"></el-switch>
                      <el-select :disabled="0 == cron_credit_limit_invoice_third_overdue_email_switch" size="small" v-model="val5">
                        <el-option label="立即" value="0"></el-option>
                        <el-option label="自定义" value="1"></el-option>
                      </el-select>
                    </el-form-item>
                    <el-form-item v-if="1 == val5" key="val5" class="cancelLeft" prop="cron_credit_limit_invoice_third_overdue_email">
                      <el-input :disabled="0 == cron_credit_limit_invoice_third_overdue_email_switch" type="number" size="small" :placeholder="$lang.please_fill_number" v-model="formData.cron_credit_limit_invoice_third_overdue_email"></el-input>
                      <span class="ml-10">{{ $lang.day }}</span>
                    </el-form-item>
                  </div>
                </el-col>
                <el-col :xs="24" :sm="14">
                  <span class="fz-12 tipsSpan">{{ $lang.three_reminder_tips_text1 }}</span>
                </el-col>
              </el-row>
            </el-row>
          </div>
        </el-form>
      </el-row>
      <div class="bottomOperationAdd">
        <el-button size="small" type="primary" :loading="btnLoading" @click="submitForm">{{ $lang.save_the_changes }}</el-button>
        <el-button size="small" @click="resetForm">{{ $lang.reset }}</el-button>
      </div>
    </div>
  </el-tabs>
</div>
</template>

<script>
// @include ./AutomaticTasks/automation-settings.js
</script>

<style scoped data-scope="data-v-c1f88282">
.auto::v-deep .el-checkbox__label {
  display: inline-grid;
  white-space: pre-line;
  word-wrap: break-word;
  overflow: hidden;
  line-height: 20px;
}
.autotask_wrap {
  height: calc(100vh - 300px) !important;
  overflow-y: auto;
  overflow-x: hidden;
  margin-left: 10px !important;
}
::v-deep .el-tabs__item {
  width: 100px;
  text-align: center;
  padding: 0 !important;
}
::v-deep .el-switch .el-switch__core {
  min-width: 40px;
}
.el-select {
  margin-right: 10px;
}
.tipsSpan {
  line-height: 40px;
}
::v-deep .cancelLeft>.el-form-item__content {
  margin-left: 20px !important;
}
::v-deep .cancelLeft>.el-form-item__content .el-input {
  width: 150px;
}
::v-deep .cancelLeft_div {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
}
::v-deep .cancelLeft_div .cancelLeft_select {
  margin-left: 20px;
}
::v-deep .cancelLeft_div .el-form-item__content {
  margin-left: 20px !important;
}
::v-deep .cancelLeft_div .el-form-item__content .el-input {
  width: 150px;
}
.formFlex {
  display: -webkit-box;
  display: -ms-flexbox;
  display: flex;
}
@media screen and (max-width:768px) {
  .formFlex {
    display: block !important;
  }
  ::v-deep .cancelLeft>.el-form-item__content {
    margin-left: 0 !important;
  }
  .tipsSpan {
    line-height: 0;
  }
}
.el-select {
  margin-left: 5px;
}
@media screen and (max-width:1700px) {
  .cancelLeft_div {
    display: block;
  }
  .cancelLeft_div .cancelLeft_select {
    margin-left: 0;
  }
}
</style>
