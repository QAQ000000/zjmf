<template>
<div>
  <h2>自动回复设置</h2>
  <br>
  <el-tabs v-model="activeName">
    <el-tab-pane label="接受设置" name="first">
      <accept-the-set v-if='"first" === activeName' :plugInList="plugInList"></accept-the-set>
    </el-tab-pane>
    <el-tab-pane label="通知设置" name="second">
      <notice-setting v-if='"second" === activeName' :plugInList="plugInList"></notice-setting>
    </el-tab-pane>
    <el-tab-pane label="接口设置" name="third">
      <plug-in-management v-if='"third" === activeName'></plug-in-management>
    </el-tab-pane>
  </el-tabs>
</div>
</template>

<legacy-template index="1">
<div>
  <el-table style="width: 100%" :data="tableData">
    <el-table-column prop="id" label="ID"></el-table-column>
    <el-table-column prop="author" :label="$lang.author"></el-table-column>
    <el-table-column prop="version" :label="$lang.current_version"></el-table-column>
    <el-table-column prop="name" :label="$lang.the_plugin_name"></el-table-column>
    <el-table-column prop="title" :label="$lang.plug_in_title"></el-table-column>
    <el-table-column prop="status" :label="$lang.state" align="center">
      <template slot-scope="{ row: n }">
        <div>
          <i v-if="3 !== n.status" :class='n.status ? "el-icon-circle-check" : "el-icon-circle-close"'></i>
        </div>
      </template>
    </el-table-column>
    <el-table-column prop="address" :label="$lang.operation">
      <template slot-scope="{ row: n }">
        <el-row>
          <div v-if="3 !== n.status">
            <a class="mr-10" style="color: #ee5186" href="javascript:void(0);" @click='openDialog(n, "toggle")'>&#32;{{ n.status ? $lang.forbidden : $lang.start_using }}&#32;</a>
            <a class="mr-10" style="color: #999" href="javascript:void(0);" @click='openDialog(n, "setting")'>{{ $lang.configuration }}</a>
            <a class="mr-10" style="color: #ffa000" href="javascript:void(0);" @click='openDialog(n, "uninstall")'>{{ $lang.uninstall }}</a>
            <a style="color: #ffa000" href="javascript:void(0);" @click='openDialog(n, "account")'>{{ $lang.account_number + $lang.management }}</a>
          </div>
          <div v-else>
            <a class="mr-10" style="color: #03a93a" href="javascript:void(0);" @click='openDialog(n, "install")'>{{ $lang.install }}</a>
          </div>
        </el-row>
      </template>
    </el-table-column>
  </el-table>
  <el-dialog :title="dialog.title" :visible="dialog.dialogVisible" width="600px" @update:visible='$set(dialog, "dialogVisible", $event)' @close="closeDialog">
    <el-form ref="dialogForm" :model="dialogForm" label-width="100px">
      <template v-if='"install" === dialog.type || "setting" === dialog.type'>
        <el-form-item v-if='"setting" !== dialog.type' :label="$lang.deployment_settings" prop="type">
          <el-radio label="self" v-model="dialogForm.type">{{ $lang.their_deployment }}</el-radio>
          <el-radio label="system" v-model="dialogForm.type">{{ $lang.system_deployment }}</el-radio>
        </el-form-item>
        <template v-if='"self" === dialogForm.type'>
          <el-form-item :label="$lang.service_address" prop="bot_serve_url">
            <el-input size="small" v-model="dialogForm.bot_serve_url"></el-input>
          </el-form-item>
          <el-form-item label="sign_key" prop="sign_key">
            <el-input size="small" v-model="dialogForm.sign_key"></el-input>
          </el-form-item>
        </template>
        <template v-if='"system" === dialogForm.type'>
          <el-form-item :label="$lang.message_receiving_address" prop="bot_client_url">
            <el-input size="small" v-model="dialogForm.bot_client_url"></el-input>
          </el-form-item>
          <el-form-item label="app_id" prop="app_id">
            <el-input size="small" v-model="dialogForm.app_id"></el-input>
          </el-form-item>
          <el-form-item label="app_key" prop="app_key">
            <el-input size="small" v-model="dialogForm.app_key"></el-input>
          </el-form-item>
        </template>
      </template>
      <template v-if='"account" === dialog.type'>
        <el-row type="flex" justify="end">
          <el-button v-if="dialogForm.botList.length &lt; 3" size="small" type="primary" @click="addBotDialogVisible = true">添加</el-button>
        </el-row>
        <br>
        <el-table style="width: 100%" :data="dialogForm.botList">
          <el-table-column prop="account" :label="$lang.qq_num"></el-table-column>
          <el-table-column prop="description" :label="$lang.remark"></el-table-column>
          <el-table-column prop="description" :label="$lang.operation">
            <template slot-scope="{ row: n }">
              <div>
                <a v-if='"offline" === n.status' class="mr-10" style="color: #ffa000" href="javascript:void(0);" @click="loginBot(n)">&#32;{{ $lang.login }}&#32;</a>
                <a v-else-if='"online" === n.status' class="mr-10" style="color: #ffa000" href="javascript:void(0);" @click="loginOutBot(n)">{{ $lang.login_out }}</a>
                <a class="mr-10" style="color: #ee5186" href="javascript:void(0);" @click="delBot(n)">{{ $lang.delete }}</a>
              </div>
            </template>
          </el-table-column>
        </el-table>
      </template>
    </el-form>
    <span v-if='"account" !== dialog.type' class="dialog-footer" slot="footer">
      <el-button @click="dialog.dialogVisible = false">{{ $lang.cancel }}</el-button>
      <el-button type="primary" @click="submit">{{ $lang.confirm }}</el-button>
    </span>
  </el-dialog>
  <el-dialog :title="dialog.title" :visible="addBotDialogVisible" width="400px" @update:visible="addBotDialogVisible = $event" @close="closeBotDialog">
    <el-form label-width="60px">
      <el-form-item :label="$lang.qq_num">
        <el-input v-model="addBotForm.account"></el-input>
      </el-form-item>
      <el-form-item :label="$lang.remark">
        <el-input v-model="addBotForm.description"></el-input>
      </el-form-item>
    </el-form>
    <span class="dialog-footer" slot="footer">
      <el-button @click="addBotDialogVisible = false">{{ $lang.cancel }}</el-button>
      <el-button type="primary" @click="addBotSubmit">{{ $lang.confirm }}</el-button>
    </span>
  </el-dialog>
  <el-dialog :title="$lang.login" :visible="imageDialogVisible" width="400px" @update:visible="imageDialogVisible = $event" @close="closeLoginDialog">
    <el-row style="text-align: center">
      <div>&#32;{{ $lang.please_scan }}&#32;</div>
      <div><img :src="imgSrc" alt=""><br>&#32;{{ $lang.secure_login }}&#32;</div>
    </el-row>
  </el-dialog>
</div>
</legacy-template>

<legacy-template index="2">
<div>
  <el-row type="flex">
    <el-form style="width: 900px" label-width="120px">
      <el-form-item :label='$lang.notice_of_product_maturity + ":"'>
        <el-row type="flex">
          <el-col :span="2">
            <el-switch active-value="1" inactive-value="0" v-model="formInfo.notice_i_expired.is_open"></el-switch>
          </el-col>
          <el-col :span="16">
            <el-input size="small" type="textarea" :rows="3" v-model="formInfo.notice_i_expired.template"></el-input>
          </el-col>
        </el-row>
        <el-row>
          <el-checkbox v-model="formInfo.notice_i_expired.qq">QQ</el-checkbox>
          <el-checkbox v-if="plugInList.isWXopen" v-model="formInfo.notice_i_expired.wx">{{ $lang.wx }}&#32;</el-checkbox>
        </el-row>
      </el-form-item>
      <el-form-item :label='$lang.product_renewal_notice + ":"'>
        <el-row type="flex">
          <el-col :span="2">
            <el-switch active-value="1" inactive-value="0" v-model="formInfo.notice_i_renew.is_open"></el-switch>
          </el-col>
          <el-col :span="16">
            <el-input size="small" type="textarea" :rows="3" v-model="formInfo.notice_i_renew.template"></el-input>
          </el-col>
        </el-row>
        <el-row>
          <el-checkbox v-if="plugInList.isQQopen" v-model="formInfo.notice_i_renew.qq">QQ</el-checkbox>
          <el-checkbox v-if="plugInList.isWXopen" v-model="formInfo.notice_i_renew.wx">{{ $lang.wx }}&#32;</el-checkbox>
        </el-row>
      </el-form-item>
      <el-form-item>
        <el-button type="primary" size="small" @click="changeSwitch">{{ $lang.save }}</el-button>
      </el-form-item>
    </el-form>
    <el-row class="template">
      <el-row v-for="t in templateList" :key="t.arg" style="margin: 20px 0" type="flex" justify="space-between">
        <div>{{ t.name }}</div>
        <div>{{ t.arg }}</div>
      </el-row>
    </el-row>
  </el-row>
</div>
</legacy-template>

<legacy-template index="3">
<div>
  <el-form ref="formInfo" label-width="120px">
    <el-row type="flex" justify="space-between">
      <span style="font-size: 12px; margin-left: 30px">{{ $lang.function_set }}</span>
      <el-checkbox v-model="advanced">{{ $lang.senior }}</el-checkbox>
    </el-row>
    <template v-if="formInfo.i_reboot">
      <el-form-item label="重启">
        <el-row type="flex">
          <el-col :span="10">
            <el-switch active-value="1" inactive-value="0" v-model="formInfo.i_reboot.is_open"></el-switch>
          </el-col>
          <el-col></el-col>
        </el-row>
      </el-form-item>
      <template v-if="advanced">
        <el-form-item :label="$lang.sensitive_operation_verification" label-width="180px">
          <el-row type="flex">
            <el-col :span="10">
              <el-switch active-value="1" inactive-value="0" v-model="formInfo.i_reboot.senior_security"></el-switch>
            </el-col>
            <el-col style="margin-left: -60px"> 打开后自动回复将针对客户发送的重启设置的相关操作进行二次验证 </el-col>
          </el-row>
        </el-form-item>
        <el-form-item label-width="96px">
          <el-row type="flex">
            <el-col :span="10">
              <el-checkbox v-if="plugInList.isQQopen" v-model="formInfo.i_reboot.qq">QQ </el-checkbox>
              <el-checkbox v-if="plugInList.isWXopen" v-model="formInfo.i_reboot.wx">{{ $lang.wx }}&#32;</el-checkbox>
            </el-col>
            <el-col style="margin-left: 24px">&#32;{{ $lang.msg3 }}&#32;</el-col>
          </el-row>
        </el-form-item>
      </template>
    </template>
    <template v-if="formInfo.i_boot_up">
      <el-form-item label="开机">
        <el-row type="flex">
          <el-col :span="10">
            <el-switch active-value="1" inactive-value="0" v-model="formInfo.i_boot_up.is_open"></el-switch>
          </el-col>
          <el-col></el-col>
        </el-row>
      </el-form-item>
      <template v-if="advanced">
        <el-form-item :label="$lang.sensitive_operation_verification" label-width="180px">
          <el-row type="flex">
            <el-col :span="10">
              <el-switch active-value="1" inactive-value="0" v-model="formInfo.i_boot_up.senior_security"></el-switch>
            </el-col>
            <el-col style="margin-left: -60px"> 打开后自动回复将针对客户发送的开机设置的相关操作进行二次验证 </el-col>
          </el-row>
        </el-form-item>
        <el-form-item label-width="96px">
          <el-row type="flex">
            <el-col :span="10">
              <el-checkbox v-if="plugInList.isQQopen" v-model="formInfo.i_boot_up.qq">QQ </el-checkbox>
              <el-checkbox v-if="plugInList.isWXopen" v-model="formInfo.i_boot_up.wx">{{ $lang.wx }}&#32;</el-checkbox>
            </el-col>
            <el-col style="margin-left: 24px">&#32;{{ $lang.msg3 }}&#32;</el-col>
          </el-row>
        </el-form-item>
      </template>
    </template>
    <template v-if="formInfo.i_shut_down">
      <el-form-item label="关机">
        <el-row type="flex">
          <el-col :span="10">
            <el-switch active-value="1" inactive-value="0" v-model="formInfo.i_shut_down.is_open"></el-switch>
          </el-col>
          <el-col></el-col>
        </el-row>
      </el-form-item>
      <template v-if="advanced">
        <el-form-item :label="$lang.sensitive_operation_verification" label-width="180px">
          <el-row type="flex">
            <el-col :span="10">
              <el-switch active-value="1" inactive-value="0" v-model="formInfo.i_shut_down.senior_security"></el-switch>
            </el-col>
            <el-col style="margin-left: -60px"> 打开后自动回复将针对客户发送的关机设置的相关操作进行二次验证 </el-col>
          </el-row>
        </el-form-item>
        <el-form-item label-width="96px">
          <el-row type="flex">
            <el-col :span="10">
              <el-checkbox v-if="plugInList.isQQopen" v-model="formInfo.i_shut_down.qq">QQ </el-checkbox>
              <el-checkbox v-if="plugInList.isWXopen" v-model="formInfo.i_shut_down.wx">{{ $lang.wx }}&#32;</el-checkbox>
            </el-col>
            <el-col style="margin-left: 24px">&#32;{{ $lang.msg3 }}&#32;</el-col>
          </el-row>
        </el-form-item>
      </template>
    </template>
    <template v-if="formInfo.i_reload">
      <el-form-item :label="$lang.reinstall" label-width="120px">
        <el-switch active-value="1" inactive-value="0" v-model="formInfo.i_reload.is_open"></el-switch>
      </el-form-item>
      <template v-if="advanced">
        <el-form-item :label="$lang.sensitive_operation_verification" label-width="180px">
          <el-row type="flex">
            <el-col :span="10">
              <el-switch active-value="1" inactive-value="0" v-model="formInfo.i_reload.senior_security"></el-switch>
            </el-col>
            <el-col style="margin-left: -60px">&#32;{{ $lang.msg4 }}&#32;</el-col>
          </el-row>
        </el-form-item>
        <el-form-item label-width="96px">
          <el-row type="flex">
            <el-col :span="10">
              <el-checkbox v-if="plugInList.isQQopen" v-model="formInfo.i_reload.qq">QQ</el-checkbox>
              <el-checkbox v-if="plugInList.isWXopen" v-model="formInfo.i_reload.wx">{{ $lang.wx }}</el-checkbox>
            </el-col>
            <el-col style="margin-left: 24px">&#32;{{ $lang.msg3 }}&#32;</el-col>
          </el-row>
        </el-form-item>
      </template>
    </template>
    <template v-if="formInfo.i_break_password">
      <el-form-item :label="$lang.cracking_password" label-width="120px">
        <el-switch active-value="1" inactive-value="0" v-model="formInfo.i_break_password.is_open"></el-switch>
      </el-form-item>
      <template v-if="advanced">
        <el-form-item :label="$lang.sensitive_operation_verification" label-width="180px">
          <el-row type="flex">
            <el-col :span="10">
              <el-switch active-value="1" inactive-value="0" v-model="formInfo.i_break_password.senior_security"></el-switch>
            </el-col>
            <el-col style="margin-left: -60px">&#32;{{ $lang.msg5 }}&#32;</el-col>
          </el-row>
        </el-form-item>
        <el-form-item label-width="96px">
          <el-row type="flex">
            <el-col :span="10">
              <el-checkbox v-if="plugInList.isQQopen" v-model="formInfo.i_break_password.qq">QQ</el-checkbox>
              <el-checkbox v-if="plugInList.isWXopen" v-model="formInfo.i_break_password.wx">{{ $lang.wx }}&#32;</el-checkbox>
            </el-col>
            <el-col style="margin-left: 24px">&#32;{{ $lang.msg3 }}&#32;</el-col>
          </el-row>
        </el-form-item>
      </template>
    </template>
    <template v-if="formInfo.i_request_refund">
      <el-form-item :label="$lang.apply_refund" label-width="120px">
        <el-switch active-value="1" inactive-value="0" v-model="formInfo.i_request_refund.is_open"></el-switch>
      </el-form-item>
      <template v-if="advanced">
        <el-form-item :label="$lang.sensitive_operation_verification" label-width="180px">
          <el-row type="flex">
            <el-col :span="10">
              <el-switch active-value="1" inactive-value="0" v-model="formInfo.i_request_refund.senior_security"></el-switch>
            </el-col>
            <el-col style="margin-left: -60px">&#32;{{ $lang.msg6 }}&#32;</el-col>
          </el-row>
        </el-form-item>
        <el-form-item label-width="96px">
          <el-row type="flex">
            <el-col :span="10">
              <el-checkbox v-if="plugInList.isQQopen" v-model="formInfo.i_request_refund.qq">QQ</el-checkbox>
              <el-checkbox v-if="plugInList.isWXopen" v-model="formInfo.i_request_refund.wx">{{ $lang.wx }}&#32;</el-checkbox>
            </el-col>
            <el-col style="margin-left: 24px">&#32;{{ $lang.msg3 }}&#32;</el-col>
          </el-row>
        </el-form-item>
      </template>
    </template>
    <template v-if="formInfo.i_place_order">
      <el-form-item :label="$lang.place_the_order" label-width="120px">
        <el-switch active-value="1" inactive-value="0" v-model="formInfo.i_place_order.is_open"></el-switch>
      </el-form-item>
      <template v-if="advanced">
        <el-form-item :label="$lang.sensitive_operation_verification" label-width="180px">
          <el-row type="flex">
            <el-col :span="10">
              <el-switch active-value="1" inactive-value="0" v-model="formInfo.i_place_order.senior_security"></el-switch>
            </el-col>
            <el-col style="margin-left: -60px">&#32;{{ $lang.msg7 }}&#32;</el-col>
          </el-row>
        </el-form-item>
        <el-form-item label-width="96px">
          <el-row type="flex">
            <el-col :span="10">
              <el-checkbox v-if="plugInList.isQQopen" v-model="formInfo.i_place_order.qq">QQ</el-checkbox>
              <el-checkbox v-if="plugInList.isWXopen" v-model="formInfo.i_place_order.wx">{{ $lang.wx }}</el-checkbox>
            </el-col>
            <el-col style="margin-left: 24px">&#32;{{ $lang.msg3 }}&#32;</el-col>
          </el-row>
        </el-form-item>
      </template>
    </template>
    <template v-if="formInfo.i_bandwidth">
      <el-form-item :label="$lang.traffic_query" label-width="120px">
        <el-switch active-value="1" inactive-value="0" v-model="formInfo.i_bandwidth.is_open"></el-switch>
      </el-form-item>
      <template v-if="advanced">
        <el-form-item :label="$lang.sensitive_operation_verification" label-width="180px">
          <el-row type="flex">
            <el-col :span="10">
              <el-switch active-value="1" inactive-value="0" v-model="formInfo.i_bandwidth.senior_security"></el-switch>
            </el-col>
            <el-col style="margin-left: -60px">&#32;{{ $lang.msg8 }}&#32;</el-col>
          </el-row>
        </el-form-item>
        <el-form-item label-width="96px">
          <el-row type="flex">
            <el-col :span="10">
              <el-checkbox v-if="plugInList.isQQopen" v-model="formInfo.i_bandwidth.qq">QQ</el-checkbox>
              <el-checkbox v-if="plugInList.isWXopen" v-model="formInfo.i_bandwidth.wx">{{ $lang.wx }}</el-checkbox>
            </el-col>
            <el-col style="margin-left: 24px">&#32;{{ $lang.msg3 }}&#32;</el-col>
          </el-row>
        </el-form-item>
      </template>
    </template>
    <template v-if="formInfo.i_renew">
      <el-form-item :label="$lang.renewal_machine" label-width="120px">
        <el-switch active-value="1" inactive-value="0" v-model="formInfo.i_renew.is_open"></el-switch>
      </el-form-item>
      <template v-if="advanced">
        <el-form-item :label="$lang.sensitive_operation_verification" label-width="180px">
          <el-row type="flex">
            <el-col :span="10">
              <el-switch active-value="1" inactive-value="0" v-model="formInfo.i_renew.senior_security"></el-switch>
            </el-col>
            <el-col style="margin-left: -60px">&#32;{{ $lang.msg9 }}&#32;</el-col>
          </el-row>
        </el-form-item>
        <el-form-item label-width="96px">
          <el-row type="flex">
            <el-col :span="10">
              <el-checkbox v-if="plugInList.isQQopen" v-model="formInfo.i_renew.qq">QQ</el-checkbox>
              <el-checkbox v-if="plugInList.isWXopen" v-model="formInfo.i_renew.wx">{{ $lang.wx }}</el-checkbox>
            </el-col>
            <el-col style="margin-left: 24px">&#32;{{ $lang.msg3 }}&#32;</el-col>
          </el-row>
        </el-form-item>
      </template>
    </template>
    <template v-if="formInfo.i_query_traffic">
      <el-form-item :label="$lang.bandwidth_query" label-width="120px">
        <el-switch active-value="1" inactive-value="0" v-model="formInfo.i_query_traffic.is_open"></el-switch>
      </el-form-item>
      <template v-if="advanced">
        <el-form-item :label="$lang.sensitive_operation_verification" label-width="180px">
          <el-row type="flex">
            <el-col :span="10">
              <el-switch active-value="1" inactive-value="0" v-model="formInfo.i_query_traffic.senior_security"></el-switch>
            </el-col>
            <el-col style="margin-left: -60px"> 打开后自动回复将针对客户发送的带宽查询设置的相关操作进行二次验证 </el-col>
          </el-row>
        </el-form-item>
        <el-form-item label-width="96px">
          <el-row type="flex">
            <el-col :span="10">
              <el-checkbox v-if="plugInList.isQQopen" v-model="formInfo.i_query_traffic.qq">QQ</el-checkbox>
              <el-checkbox v-if="plugInList.isWXopen" v-model="formInfo.i_query_traffic.wx">{{ $lang.wx }}</el-checkbox>
            </el-col>
            <el-col style="margin-left: 24px">&#32;{{ $lang.msg3 }}&#32;</el-col>
          </el-row>
        </el-form-item>
      </template>
    </template>
    <template v-if="formInfo.i_replace_port">
      <el-form-item label="更换远程链接端口" label-width="120px">
        <el-switch active-value="1" inactive-value="0" v-model="formInfo.i_replace_port.is_open"></el-switch>
      </el-form-item>
      <template v-if="advanced">
        <el-form-item :label="$lang.sensitive_operation_verification" label-width="180px">
          <el-row type="flex">
            <el-col :span="10">
              <el-switch active-value="1" inactive-value="0" v-model="formInfo.i_replace_port.senior_security"></el-switch>
            </el-col>
            <el-col style="margin-left: -60px"> 打开后自动回复将针对客户发送的电源设置的相关操作进行二次验证 </el-col>
          </el-row>
        </el-form-item>
        <el-form-item label-width="96px">
          <el-row type="flex">
            <el-col :span="10">
              <el-checkbox v-if="plugInList.isQQopen" v-model="formInfo.i_replace_port.qq">QQ</el-checkbox>
              <el-checkbox v-if="plugInList.isWXopen" v-model="formInfo.i_replace_port.wx">{{ $lang.wx }}</el-checkbox>
            </el-col>
            <el-col style="margin-left: 24px">&#32;{{ $lang.msg3 }}&#32;</el-col>
          </el-row>
        </el-form-item>
      </template>
    </template>
    <el-form-item>
      <el-button type="primary" size="small" @click="changeSwitch">{{ $lang.save }}</el-button>
    </el-form-item>
  </el-form>
</div>
</legacy-template>

<script>
// Baseline module d11d in js/ResourceRool~31ecd969.2b01a3b4.js:1:47303
export default function (e, t, a) {
  "use strict";

  a.r(t);
  var n = __adminRender0,
    r = __adminStaticRenderFns0,
    o = (a("4160"), a("159b"), a("96cf"), a("1da1")),
    s = __adminRender1,
    i = __adminStaticRenderFns1,
    l = (a("b0c0"), a("5530")),
    c = a("26476"),
    u = {
      data: function () {
        return {
          tableData: [],
          dialog: {
            title: "",
            type: "",
            dialogVisible: !1
          },
          addBotForm: {
            account: "",
            description: ""
          },
          imgSrc: "",
          addBotDialogVisible: !1,
          imageDialogVisible: !1,
          rowInfo: {},
          dialogForm: {
            type: "self",
            bot_serve_url: "",
            bot_client_url: "",
            sign_key: "",
            app_id: "",
            app_key: "",
            botList: []
          },
          timer: void 0
        };
      },
      created: function () {
        this.getTableData();
      },
      mounted: function () {},
      methods: {
        closeLoginDialog: function () {
          clearTimeout(this.timer);
        },
        loginOutBot: function (e) {
          var t = this;
          return Object(o["a"])(regeneratorRuntime.mark(function a() {
            var n;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return a.prev = 0, a.next = 3, c["c"].botLoginOutReq({
                    id: e.id
                  });
                case 3:
                  n = a.sent, 200 === n.data.status ? (t.$message.success(n.data.msg), t.getAccountList()) : t.$message.error(n.data.msg), a.next = 9;
                  break;
                case 7:
                  a.prev = 7, a.t0 = a["catch"](0);
                case 9:
                case "end":
                  return a.stop();
              }
            }, a, null, [[0, 7]]);
          }))();
        },
        getLoginStatus: function (e) {
          var t = this;
          return Object(o["a"])(regeneratorRuntime.mark(function a() {
            var n;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return a.next = 2, c["c"].checkBotStatusReq({
                    id: e
                  });
                case 2:
                  n = a.sent, 200 === n.data.status && "online" === n.data.data.state && (clearTimeout(t.timer), t.getAccountList(), t.imageDialogVisible = !1);
                case 4:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        loginBot: function (e) {
          var t = this;
          return Object(o["a"])(regeneratorRuntime.mark(function a() {
            var n;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return a.prev = 0, a.next = 3, c["c"].botLoginReq({
                    id: e.id
                  });
                case 3:
                  n = a.sent, 200 === n.data.status ? (t.imgSrc = n.data.data.qrcode, t.imageDialogVisible = !0, clearTimeout(t.timer), t.timer = setInterval(function () {
                    t.getLoginStatus(e.id);
                  }, 3e3)) : t.$message.error(n.data.msg), a.next = 9;
                  break;
                case 7:
                  a.prev = 7, a.t0 = a["catch"](0);
                case 9:
                case "end":
                  return a.stop();
              }
            }, a, null, [[0, 7]]);
          }))();
        },
        delBot: function (e) {
          var t = this;
          this.$confirm(this.$lang.del_qq_num, this.$lang.hint, {
            confirmButtonText: this.$lang.confirm,
            cancelButtonText: this.$lang.cancel,
            type: "warning"
          }).then(Object(o["a"])(regeneratorRuntime.mark(function a() {
            var n;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return a.next = 2, c["c"].delBotReq({
                    id: e.id
                  });
                case 2:
                  n = a.sent, 200 === n.data.status ? (t.$message.success(n.data.msg), t.getAccountList()) : t.$message.error(n.data.msg);
                case 4:
                case "end":
                  return a.stop();
              }
            }, a);
          }))).catch(function () {});
        },
        addBotSubmit: function () {
          var e = this;
          return Object(o["a"])(regeneratorRuntime.mark(function t() {
            var a, n;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return a = Object(l["a"])({
                    i_type: e.rowInfo.name
                  }, e.addBotForm), t.next = 3, c["c"].addBotReq(a);
                case 3:
                  n = t.sent, 200 === n.data.status ? (e.$message.success(n.data.msg), e.addBotDialogVisible = !1, e.getAccountList()) : e.$message.error(n.data.msg);
                case 5:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        toggle: function (e) {
          var t = this;
          return Object(o["a"])(regeneratorRuntime.mark(function a() {
            var n, r;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return n = {
                    id: e.id
                  }, 1 === e.status ? n.disable = 1 : 0 === e.status && (n.enable = 1), a.next = 4, c["c"].managementToggleReq(n);
                case 4:
                  r = a.sent, 200 === r.data.status ? t.$message.success(r.data.msg) : t.$message.error(r.data.msg), t.getTableData();
                case 7:
                case "end":
                  return a.stop();
              }
            }, a);
          }))();
        },
        closeBotDialog: function () {
          this.addBotForm = {
            account: "",
            description: ""
          };
        },
        closeDialog: function () {
          this.dialogForm = {
            type: "self",
            bot_serve_url: "",
            bot_client_url: "",
            sign_key: "",
            app_id: "",
            app_key: "",
            botList: []
          }, this.$refs.dialogForm.resetFields();
        },
        submit: function () {
          var e = this;
          return Object(o["a"])(regeneratorRuntime.mark(function t() {
            var a, n;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  if (a = {
                    config: {}
                  }, a.module = "automatic", a.name = e.rowInfo.name, a.config.type = e.dialogForm.type, "self" === e.dialogForm.type ? (a.config.bot_serve_url = e.dialogForm.bot_serve_url, a.config.sign_key = e.dialogForm.sign_key) : (a.config.app_id = e.dialogForm.app_id, a.config.app_key = e.dialogForm.app_key, a.config.bot_client_url = e.dialogForm.bot_client_url), t.prev = 5, n = {}, "install" !== e.dialog.type) {
                    t.next = 13;
                    break;
                  }
                  return t.next = 10, c["c"].installManagementReq(a);
                case 10:
                  n = t.sent, t.next = 18;
                  break;
                case 13:
                  if ("setting" !== e.dialog.type) {
                    t.next = 18;
                    break;
                  }
                  return a.id = e.rowInfo.id, t.next = 17, c["c"].managementSettingReq(a);
                case 17:
                  n = t.sent;
                case 18:
                  200 === n.data.status ? (e.$message.success(n.data.msg), e.dialog.dialogVisible = !1, e.getTableData()) : e.$message.error(n.data.msg), t.next = 23;
                  break;
                case 21:
                  t.prev = 21, t.t0 = t["catch"](5);
                case 23:
                case "end":
                  return t.stop();
              }
            }, t, null, [[5, 21]]);
          }))();
        },
        openDialog: function (e, t) {
          "toggle" === t ? this.toggle(e) : "setting" === t || "install" === t || "account" === t ? (this.dialog.title = this.$lang.hint, this.dialog.dialogVisible = !0, this.dialog.type = t, this.rowInfo = e, "setting" === t ? (this.rowInfo.config = e.config, this.dialogForm = Object(l["a"])({}, this.rowInfo.config)) : "account" === t && this.getAccountList()) : "uninstall" === t && this.uninstall(e);
        },
        getAccountList: function () {
          var e = this;
          return Object(o["a"])(regeneratorRuntime.mark(function t() {
            var a, n;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.prev = 0, a = {
                    i_type: e.rowInfo.name
                  }, t.next = 4, c["c"].botListReq(Object(l["a"])({}, a));
                case 4:
                  n = t.sent, 200 === n.data.status ? e.dialogForm.botList = n.data.data : e.$message.error(n.data.msg), t.next = 10;
                  break;
                case 8:
                  t.prev = 8, t.t0 = t["catch"](0);
                case 10:
                case "end":
                  return t.stop();
              }
            }, t, null, [[0, 8]]);
          }))();
        },
        uninstall: function (e) {
          var t = this;
          return Object(o["a"])(regeneratorRuntime.mark(function a() {
            var n, r;
            return regeneratorRuntime.wrap(function (a) {
              while (1) switch (a.prev = a.next) {
                case 0:
                  return n = {
                    module: e.module,
                    id: e.id
                  }, a.prev = 1, a.next = 4, c["c"].managementUninstallReq(n);
                case 4:
                  r = a.sent, 200 === r.data.status ? (t.$message.success(r.data.msg), t.getTableData()) : t.$message.error(r.data.msg), a.next = 10;
                  break;
                case 8:
                  a.prev = 8, a.t0 = a["catch"](1);
                case 10:
                case "end":
                  return a.stop();
              }
            }, a, null, [[1, 8]]);
          }))();
        },
        getTableData: function () {
          var e = this;
          return Object(o["a"])(regeneratorRuntime.mark(function t() {
            var a;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.prev = 0, t.next = 3, c["c"].managementListReq();
                case 3:
                  a = t.sent, e.tableData = a.data.data, e.tableData.forEach(function (e) {
                    e.config = JSON.parse(e.config);
                  }), t.next = 10;
                  break;
                case 8:
                  t.prev = 8, t.t0 = t["catch"](0);
                case 10:
                case "end":
                  return t.stop();
              }
            }, t, null, [[0, 8]]);
          }))();
        }
      },
      computed: {},
      beforeDestroy: function () {
        clearTimeout(this.timer);
      },
      watch: {}
    },
    p = u,
    f = (a("c2df"), a("2877")),
    d = Object(f["a"])(p, s, i, !1, null, "6dd4b52c", null),
    m = d.exports,
    _ = __adminRender2,
    g = __adminStaticRenderFns2,
    b = {
      props: {
        plugInList: {
          default: function () {
            return {
              isQQopen: !1,
              isWXopen: !1
            };
          }
        }
      },
      data: function () {
        return {
          formInfo: {
            notice_i_expired: {
              is_display_senior: 1,
              is_open: 0,
              template: "",
              qq: !1,
              wx: !1
            },
            notice_i_renew: {
              is_display_senior: 1,
              is_open: 0,
              template: "",
              qq: !1,
              wx: !1
            }
          },
          templateList: []
        };
      },
      created: function () {
        this.getNoticeSet(), this.getTemplateList();
      },
      mounted: function () {},
      methods: {
        getTemplateList: function () {
          var e = this;
          return Object(o["a"])(regeneratorRuntime.mark(function t() {
            var a;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.next = 2, c["c"].getTemplateParamsReq();
                case 2:
                  a = t.sent, 200 === a.data.status ? e.templateList = a.data.data : e.templateList = [];
                case 4:
                case "end":
                  return t.stop();
              }
            }, t);
          }))();
        },
        getNoticeSet: function () {
          var e = this;
          return Object(o["a"])(regeneratorRuntime.mark(function t() {
            var a, n, r, o;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.prev = 0, t.next = 3, c["c"].getSettingReq({
                    active: 1
                  });
                case 3:
                  if (a = t.sent, n = a.data, n.data) for (o in r = function (t) {
                    e.formInfo[t] = Object(l["a"])({}, n.data[t], {
                      qq: !1,
                      wx: !1
                    }), n.data[t].senior_i_type.forEach(function (a) {
                      "qq" === a && (e.formInfo[t].qq = !0), "wx" === a && (e.formInfo[t].wx = !0);
                    });
                  }, n.data) r(o);
                  t.next = 10;
                  break;
                case 8:
                  t.prev = 8, t.t0 = t["catch"](0);
                case 10:
                case "end":
                  return t.stop();
              }
            }, t, null, [[0, 8]]);
          }))();
        },
        changeSwitch: function () {
          var e = this;
          return Object(o["a"])(regeneratorRuntime.mark(function t() {
            var a, n, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  for (n in t.prev = 0, a = {
                    config: Object(l["a"])({}, e.formInfo)
                  }, a.config) a.config[n].senior_i_type = [], e.formInfo[n].qq && a.config[n].senior_i_type.push("qq"), e.formInfo[n].wx && a.config[n].senior_i_type.push("wx"), delete a.config[n].qq, delete a.config[n].wx;
                  return a.active = 1, t.next = 6, c["c"].setSettingReq(Object(l["a"])({}, a));
                case 6:
                  r = t.sent, 200 === r.data.status ? (e.$message.success(r.data.msg), e.getNoticeSet()) : e.$message.error(r.data.msg), t.next = 12;
                  break;
                case 10:
                  t.prev = 10, t.t0 = t["catch"](0);
                case 12:
                case "end":
                  return t.stop();
              }
            }, t, null, [[0, 10]]);
          }))();
        }
      },
      computed: {},
      watch: {}
    },
    v = b,
    h = (a("39c1"), Object(f["a"])(v, _, g, !1, null, "950064bc", null)),
    w = h.exports,
    y = __adminRender3,
    x = __adminStaticRenderFns3,
    k = {
      props: {
        plugInList: {
          required: !0,
          default: function () {
            return {
              isQQopen: !1,
              isWXopen: !1
            };
          }
        }
      },
      data: function () {
        return {
          advanced: !1,
          formInfo: {
            i_reboot: {
              senior_security: "0",
              is_open: "0",
              senior_i_type: [],
              qq: !1,
              wx: !1
            },
            i_boot_up: {
              senior_security: "0",
              is_open: "0",
              senior_i_type: [],
              qq: !1,
              wx: !1
            },
            i_break_password: {
              senior_security: "0",
              is_open: "0",
              senior_i_type: [],
              qq: !1,
              wx: !1
            },
            i_place_order: {
              senior_security: "0",
              is_open: "0",
              senior_i_type: [],
              qq: !1,
              wx: !1
            },
            i_query_traffic: {
              senior_security: "0",
              is_open: "0",
              senior_i_type: [],
              qq: !1,
              wx: !1
            },
            i_reload: {
              senior_security: "0",
              is_open: "0",
              senior_i_type: [],
              qq: !1,
              wx: !1
            },
            i_renew: {
              senior_security: "0",
              is_open: "0",
              senior_i_type: [],
              qq: !1,
              wx: !1
            },
            i_replace_port: {
              senior_security: "0",
              is_open: "0",
              senior_i_type: [],
              qq: !1,
              wx: !1
            },
            i_request_refund: {
              senior_security: "0",
              is_open: "0",
              senior_i_type: [],
              qq: !1,
              wx: !1
            },
            i_shut_down: {
              senior_security: "0",
              is_open: "0",
              senior_i_type: [],
              qq: !1,
              wx: !1
            },
            i_bandwidth: {
              senior_security: "0",
              is_open: "0",
              senior_i_type: [],
              qq: !1,
              wx: !1
            }
          }
        };
      },
      created: function () {
        this.getFormInfo();
      },
      mounted: function () {},
      methods: {
        getFormInfo: function () {
          var e = this;
          return Object(o["a"])(regeneratorRuntime.mark(function t() {
            var a, n, r, o;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.prev = 0, t.next = 3, c["c"].getSettingReq({
                    active: 0
                  });
                case 3:
                  if (a = t.sent, n = a.data, n.data) for (o in r = function (t) {
                    e.formInfo[t] = {}, e.formInfo[t] = Object(l["a"])({}, n.data[t], {
                      qq: !1,
                      wx: !1
                    }), n.data[t].senior_i_type.forEach(function (a) {
                      "qq" === a && (e.formInfo[t].qq = !0), "wx" === a && (e.formInfo[t].wx = !0);
                    });
                  }, n.data) r(o);
                  t.next = 10;
                  break;
                case 8:
                  t.prev = 8, t.t0 = t["catch"](0);
                case 10:
                case "end":
                  return t.stop();
              }
            }, t, null, [[0, 8]]);
          }))();
        },
        changeSwitch: function () {
          var e = this;
          return Object(o["a"])(regeneratorRuntime.mark(function t() {
            var a, n, r;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  for (n in t.prev = 0, a = {
                    config: Object(l["a"])({}, e.formInfo)
                  }, a.config) a.config[n].senior_i_type = [], e.formInfo[n].qq && a.config[n].senior_i_type.push("qq"), e.formInfo[n].wx && a.config[n].senior_i_type.push("wx"), delete a.config[n].qq, delete a.config[n].wx;
                  return a.active = 0, t.next = 6, c["c"].setSettingReq(Object(l["a"])({}, a));
                case 6:
                  r = t.sent, 200 === r.data.status ? (e.$message.success(r.data.msg), e.getFormInfo()) : e.$message.error(r.data.msg), t.next = 12;
                  break;
                case 10:
                  t.prev = 10, t.t0 = t["catch"](0);
                case 12:
                case "end":
                  return t.stop();
              }
            }, t, null, [[0, 10]]);
          }))();
        }
      },
      computed: {},
      watch: {}
    },
    $ = k,
    I = Object(f["a"])($, y, x, !1, null, "11c13db9", null),
    q = I.exports,
    S = a("ba28"),
    D = {
      components: {
        plugInManagement: m,
        noticeSetting: w,
        acceptTheSet: q
      },
      data: function () {
        return {
          activeName: "first",
          plugInList: {
            isQQopen: !1,
            isWXopen: !1
          }
        };
      },
      created: function () {
        this.getSmListInfo();
      },
      mounted: function () {},
      methods: {
        getSmListInfo: function () {
          var e = this;
          return Object(o["a"])(regeneratorRuntime.mark(function t() {
            var a, n;
            return regeneratorRuntime.wrap(function (t) {
              while (1) switch (t.prev = t.next) {
                case 0:
                  return t.prev = 0, t.next = 3, Object(S["a"])("automatic");
                case 3:
                  a = t.sent, n = a.data, e.plugInList = {
                    isQQopen: !1,
                    isWXopen: !1
                  }, n.data && n.data.forEach(function (t) {
                    "Qq" === t.title && (e.plugInList.isQQopen = !0), "Wx" === t.title && (e.plugInList.isWXopen = !0);
                  }), t.next = 11;
                  break;
                case 9:
                  t.prev = 9, t.t0 = t["catch"](0);
                case 11:
                case "end":
                  return t.stop();
              }
            }, t, null, [[0, 9]]);
          }))();
        }
      },
      computed: {},
      watch: {}
    },
    R = D,
    j = Object(f["a"])(R, n, r, !1, null, "43f6087c", null);
  t["default"] = j.exports;
}
</script>
