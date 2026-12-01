<template v-if="isLogin">
  <!-- 其他配置 -->
  <p class="com-tit" id="ssh">@{{lang.other_config}}</p>
  <el-form-item :label="lang.login_way">
    <el-radio-group v-model="login_way" @change="changeLogin">
      <!-- <el-radio-button :label="lang.security_tab1" v-if="baseConfig.support_ssh_key && imageName.indexOf('Win') === -1"></el-radio-button> -->
      <el-radio-button :label="lang.set_pas"></el-radio-button>
      <el-radio-button :label="lang.auto_create"></el-radio-button>
    </el-radio-group>
    <p class="s-tip" v-if="login_way === lang.auto_create">@{{lang.mf_tip5}}</p>
    <div class="login-box" v-else>
      <el-form-item :label="lang.login_name">
        <el-input v-model="root_name" disabled></el-input>
      </el-form-item>
      <!-- ssh -->
      <template v-if="login_way === lang.security_tab1">
        <el-form-item :label="lang.ssh_key">
          <el-select v-model="params.ssh_key_id" :placeholder="`${lang.placeholder_pre2}${lang.ssh_key}`">
            <el-option v-for="item in sshList" :key="item.id" :label="item.name" :value="item.id">
            </el-option>
          </el-select>
          <i class="el-icon-loading" v-show="sshLoading"></i>
          <i class="el-icon-refresh" class="refresh" @click="getSsh" v-show="!sshLoading"></i>
        </el-form-item>
        <el-form-item v-show="showSsh" label=' ' class="empty-item">
          <span class="error-tip">@{{lang.placeholder_pre2}}@{{lang.security_tab1}}</span>
        </el-form-item>
        <el-form-item label=" ">
          <p class="s-tip jump-box">@{{lang.mf_tip17}}&nbsp;&nbsp;
            <a href="security_ssh.htm" target="_blank" class="add-ssh">
              @{{lang.mf_tip18}}
              <img src="@themeAsset('v10/img/jump.svg')" alt="" class="icon">
            </a>
          </p>
        </el-form-item>
      </template>
      <!-- 密码 -->
      <template v-if="login_way === lang.set_pas">
        <el-form-item :label="lang.login_password" prop="password">
          <el-popover placement="right" trigger="click" popper-class="test-pup">
            <div class="test-password">
              <div class="t-item">
                <span class="dot" v-show="!hasLen"></span>
                <i class="el-icon-check" v-show="hasLen"></i>
                @{{lang.mf_val1}}
              </div>
              <div class="t-item">
                <!-- 指定范围 -->
                <span class="dot" v-show="hasAppoint"></span>
                <i class="el-icon-check" v-show="!hasAppoint"></i>
                @{{lang.mf_val2}}
              </div>
              <div class="t-item">
                <span class="dot" v-show="hasLine"></span>
                <i class="el-icon-check" v-show="!hasLine"></i>
                @{{lang.mf_val3}}
              </div>
              <div class="t-item">
                <span class="dot" v-show="!hasMust"></span>
                <i class="el-icon-check" v-show="hasMust"></i>
                @{{lang.mf_val4}}
              </div>
            </div>
            <el-input v-model="params.password" type="password" show-password @input="changeInput"
              :placeholder="`${lang.placeholder_pre1}${lang.login_password}`" slot="reference">
            </el-input>
          </el-popover>
          <span class="error-tip" v-show="showPas">@{{lang.mf_tip20}}</span>
        </el-form-item>
        <el-form-item :label="lang.sure_password">
          <el-input v-model="params.re_password" type="password" show-password
            :placeholder="`${lang.placeholder_pre1}${lang.sure_password}`">
          </el-input>
          <span class="error-tip" v-show="showRepass">@{{lang.mf_tip19}}</span>
        </el-form-item>

      </template>
    </div>
  </el-form-item>
  <el-form-item class="optional">
    <template slot="label">
      @{{lang.cloud_name}}
      <el-tooltip class="item" effect="light" :content="lang.mf_tip14" placement="top">
        <i class="el-icon-warning-outline"></i>
      </el-tooltip>
    </template>
    <el-input v-model="params.notes" :placeholder="lang.mf_tip15"></el-input>
  </el-form-item>
  @if($showCustomLoginOptions)
  <!-- ssh端口 -->
  <el-form-item :label="`SSH${lang.common_cloud_label13}`" v-if="baseConfig.rand_ssh_port === 1"
    class="optional">
    <el-input v-model="params.port" :placeholder="lang.placeholder_pre1"></el-input>
    <i class="el-icon-refresh" class="refresh" @click="refreshPort"></i>
  </el-form-item>
  <el-form-item v-show="showPort" label=' ' class="empty-item" style="margin-top: -.2rem;">
    <span class="error-tip">@{{lang.placeholder_pre1}}@{{lang.common_cloud_label13}}</span>
  </el-form-item>
  <el-form-item :label="lang.auto_renew" class="renew">
    <el-checkbox v-model="params.auto_renew">@{{lang.open_auto_renew}}</el-checkbox>
  </el-form-item>
  @endif
  <!-- 2023-5-23 新增 -->
  <el-form-item :label="lang.ip_mac_bind_enable" class="renew" v-if="baseConfig.ip_mac_bind_enable">
    <el-checkbox
      v-model="params.ip_mac_bind_enable">@{{lang.mf_allow}}@{{lang.ip_mac_bind_enable}}</el-checkbox>
  </el-form-item>

  <template v-if="baseConfig.nat_acl_limit_enable">
    <el-form-item :label="lang.nat_acl_limit_enable" class="renew"
      v-if="params.network_type === 'vpc' || (params.network_type === 'normal' && baseConfig.type === 'lightHost')">
      <el-checkbox @change="changeNat" :disabled="baseConfig.default_nat_acl === 1"
        v-model="params.nat_acl_limit_enable">@{{lang.mf_support}}@{{lang.nat_acl_limit_enable}}</el-checkbox>
    </el-form-item>
  </template>
  <template v-if="baseConfig.nat_web_limit_enable">
    <el-form-item :label="lang.nat_web_limit_enable" class="renew"
      v-if="params.network_type === 'vpc' || (params.network_type === 'normal' && baseConfig.type === 'lightHost')">
      <el-checkbox @change="changeNat" :disabled="baseConfig.default_nat_web === 1"
        v-model="params.nat_web_limit_enable">@{{lang.mf_support}}@{{lang.nat_web_limit_enable}}</el-checkbox>
    </el-form-item>
  </template>
  @unless($showCustomLoginOptions)
  <el-form-item :label="lang.ipv6_num_enable" class="renew"
    v-show="params.network_type === 'normal' && baseConfig.ipv6_num_enable">
    <el-checkbox v-model="params.ipv6_num_enable"
      @change="changeIpv6">@{{lang.mf_allow}}@{{lang.ipv6_num_enable}}</el-checkbox>
  </el-form-item>
  @endunless
</template>
