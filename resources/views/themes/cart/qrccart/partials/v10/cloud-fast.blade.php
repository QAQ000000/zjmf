        <!-- 快速配置 -->
        <el-tab-pane :label="lang.fast_config" name="fast" v-if="isUpdate ? activeName === 'fast' : showFast">
          <div class="con">
            <p class="com-tit">@{{lang.basic_config}}</p>
            <el-form :model="params" :rules="rules" ref="orderForm" label-position="left" label-width="100px"
              hide-required-asterisk class="fast-form">
              <el-form-item :label="lang.common_cloud_label1">
                <el-tabs v-model="country" @tab-click="changeCountry" :class="{pHide: dataList.length === 1}">
                  <el-tab-pane :label="item.name" :name="String(item.id)" v-for="item in dataList" :key="item.id">
                    <el-radio-group v-model="city" @input="changeCity($event,item.city)">
                      <el-radio-button :label="c.name" v-for="(c,cInd) in item.city" :key="cInd">
                      </el-radio-button>
                    </el-radio-group>
                  </el-tab-pane>
                </el-tabs>
                <p class="s-tip">@{{lang.mf_tip1}}&nbsp;<span>@{{lang.mf_tip2}}</span>@{{lang.mf_tip3}}</p>
              </el-form-item>
              <!-- 套餐 -->
              <p class="com-tit">@{{lang.package_config}}</p>
              <el-form-item :label="lang.common_cloud_text7">
                <div class="cloud-box" v-if="recommendList.length > 0">
                  <div class="cloud-item" :class="{active: index=== cloudIndex}" v-for="(item,index) in recommendList"
                    :key="index" @click="changeRecommend(item,index)">
                    <el-tooltip class="item" effect="dark" :content="item.description" placement="top-end"
                      popper-class="com-bottom-tooltip des">
                      <div class="inner">
                        <div class="top">
                          @{{item.name}}</span>
                        </div>
                        <div class="info">
                          <p><span class="name">@{{lang.mf_specs}}：</span>@{{item.cpu}}@{{lang.mf_cores}}@{{item.memory}}G
                          </p>
                          <p>
                            <span class="name">@{{lang.mf_system}}：</span>@{{item.system_disk_size}}GB<span
                              v-if="item.system_disk_type">，@{{item.system_disk_type}}</span>
                          </p>
                          <p v-if="item.data_disk_size * 1">
                            <span class="name">@{{lang.common_cloud_text1}}：</span>@{{item.data_disk_size}}GB<span
                              v-if="item.data_disk_type">，@{{item.data_disk_type}}</span>
                          </p>
                          <p v-if="item.bw"><span class="name">@{{lang.mf_bw}}：</span>@{{item.bw}}M</p>
                          <template v-else>
                            <p v-if="item.flow"><span class="name">@{{lang.mf_flow}}：</span>@{{item.flow}}GB</p>
                            <p v-if="item.flow===0"><span class="name">@{{lang.mf_flow}}：</span>@{{lang.mf_tip28}}</p>
                          </template>
                          <p v-if="baseConfig.free_disk_switch">
                            <span class="name">@{{lang.mf_tip37}}：</span>
                            @{{baseConfig.free_disk_size}}GB
                          </p>
                          <p v-if="item.peak_defence">
                            <span class="name">@{{lang.peak_defence}}：</span>@{{ item.peak_defence + 'G'}}
                          </p>
                          <p>
                            <span class="name">IPv4@{{lang.shoppingCar_goodsNums}}：</span>@{{item.ip_num === 0 ?
                            lang.mf_none : item.ip_num + lang.common_cloud_title43}}
                          </p>
                          <p>
                            <span class="name">IPv6@{{lang.shoppingCar_goodsNums}}：</span>@{{item.ipv6_num === 0 ?
                            lang.mf_none : item.ipv6_num + lang.common_cloud_title43}}
                          </p>
                          <p v-if="item.gpu_num"><span class="name">GPU@{{lang.shoppingCar_goodsNums}}：</span>
                            <span :title="`${item.gpu_num}*${item.gpu_name}`">@{{item.gpu_num}}*@{{item.gpu_name}}</span>
                          </p>
                        </div>
                      </div>
                    </el-tooltip>
                    <p class="no-up" v-if="item.upgrade_range === 0 && baseConfig.no_upgrade_tip_show === 1">
                      <el-tooltip class="item" effect="dark" :content="lang.no_upgrade" placement="bottom"
                        popper-class="com-bottom-tooltip">
                        <img src="@themeAsset('v10/img/no-upgrade.svg')" alt="">
                      </el-tooltip>
                    </p>
                  </div>
                </div>
                <div class="empty" v-else>
                  @{{lang.mf_tip9}}
                </div>

              </el-form-item>
              <!-- 镜像 -->
              <el-form-item :label="lang.cloud_menu_5" class="image" id="image1">
                <div class="image-box">
                  <div class="image-ul">
                    <div class="image-item" v-for="(item,index) in calcImageList" :key="item.id"
                      :class="{hover: curImage===index, active: imageName === item.name}"
                      @click="changeImage(item,index)" @mouseenter="mouseenter(index)" @mouseleave="hover = false">
                      <img :src="`@themeAsset('v10/img/')${item.icon}.svg`" alt="" class="icon" />
                      <div class="r-info">
                        <p class="name">@{{item.name}}</p>
                        <p class="version">@{{curImageId === item.id ? version:
                          lang.choose_version}}
                        </p>
                      </div>
                      <div class="version-select" v-show="(curImage === index) && hover">
                        <div class="v-item" :class="{active: ver.id === params.image_id}" v-for="(ver,v) in item.image"
                          :key="ver.id" @click="chooseVersion(ver,item.id)">
                          <el-popover placement="right" trigger="hover" popper-class="image-pup"
                            :disabled="ver.name.length < 20" :content="ver.name">
                            <span slot="reference">@{{ver.name}}</span>
                          </el-popover>
                        </div>
                      </div>
                    </div>
                    <div class="empty-image" :class="{isHide: !isHide}" @click="isHide = !isHide"
                      v-show="filterIamge.length > 5">
                      <i class="el-icon-arrow-down"></i>
                    </div>
                  </div>
                </div>
                <p class="s-tip" v-if="imageName">@{{imageName && (imageName.indexOf('Win') !== -1 ? lang.mf_tip26 :
                  lang.mf_tip27)}}
                </p>
                <span class="error-tip" v-show="showImage">@{{lang.mf_tip6}}</span>
              </el-form-item>

              <!-- 网络配置 -->
              <p class="com-tit" v-if="baseConfig.type === 'host'">@{{lang.net_config}}</p>
              <el-form-item :label="lang.network_type" v-if="baseConfig.type === 'host'">
                <el-radio-group v-model="netName" @change="changeNet">
                  <el-radio-button :label="lang.mf_normal" v-if="baseConfig.support_normal_network"></el-radio-button>
                  <el-radio-button :label="lang.mf_vpc"
                    v-if="baseConfig.support_vpc_network && !params.ipv6_num"></el-radio-button>
                </el-radio-group>
              </el-form-item>
              <template v-if="params.network_type === 'vpc'">
                <el-form-item :label="lang.cloud_menu_2"
                  v-if="params.nat_web_limit_enable || params.nat_acl_limit_enable">
                  172.16.0.0/12
                </el-form-item>
                <el-form-item :label="lang.cloud_menu_2" v-else>
                  <div class="choose-net">
                    <el-select v-model="params.vpc.id" filterable class="w-select"
                      :placeholder="`${lang.placeholder_pre2}${lang.cloud_menu_2}`">
                      <el-option value="" :label="lang.create_network"></el-option>
                      <el-option v-for="item in vpcList" :key="item.id" :label="item.name" :value="item.id">
                      </el-option>
                    </el-select>
                    <i class="el-icon-loading" v-show="vpcLoading"></i>
                    <i class="el-icon-refresh" class="refresh" @click="getVpcList" v-show="!vpcLoading"></i>
                  </div>
                  <div class="vpc" v-if="params.vpc.id === ''">
                    <el-select v-model="plan_way" class="w-select">
                      <el-option :value="0" :label="lang.auto_plan"></el-option>
                      <el-option :value="1" :label="lang.custom"></el-option>
                    </el-select>
                    <!-- 自定义vpc -->
                    <div class="custom" v-if="plan_way === 1">
                      <el-select v-model="vpc_ips.vpc1.value" @change="changeVpcIp">
                        <el-option v-for="item in vpc_ips.vpc1.select" :key="item" :label="item" :value="item">
                        </el-option>
                      </el-select>
                      <span>·</span>
                      <el-tooltip :content="vpc_ips.vpc1.tips" placement="top" effect="light">
                        <el-input-number :disabled="vpc_ips.vpc1.value === 192" v-model="vpc_ips.vpc2" :step="1"
                          :controls="false" :min="vpc_ips.min" :max="vpc_ips.max"></el-input-number>
                      </el-tooltip>
                      <span>·</span>
                      <el-tooltip :content="vpc_ips.vpc3Tips" placement="top" effect="light"
                        :disabled="!vpc_ips.vpc3Tips">
                        <el-input-number :disabled="vpc_ips.vpc6.value === 16" @blur="changeVpc3" v-model="vpc_ips.vpc3"
                          :step="1" :controls="false" :min="0" :max="255">
                        </el-input-number>
                      </el-tooltip>
                      <span>·</span>
                      <el-tooltip :content="vpc_ips.vpc4Tips" placement="top" effect="light"
                        :disabled="!vpc_ips.vpc4Tips">
                        <el-input-number :disabled="vpc_ips.vpc6.value < 25" @blur="changeVpc4" v-model="vpc_ips.vpc4"
                          :step="1" :controls="false" :min="0" :max="255">
                        </el-input-number>
                      </el-tooltip>
                      <span>/</span>
                      <el-select v-model="vpc_ips.vpc6.value" style="width: 70px" @change="changeVpcMask">
                        <el-option v-for="item in vpc_ips.vpc6.select" :key="item" :label="item" :value="item">
                        </el-option>
                      </el-select>
                    </div>
                  </div>

                </el-form-item>
                <!-- <el-form-item :label="lang.common_cloud_title3">
                  @{{lang.mf_tip23}}
                </el-form-item> -->
              </template>
@include('cartTheme::partials.v10.cloud-login', ['showCustomLoginOptions' => false])
@include('cartTheme::partials.v10.custom-fields')
            </el-form>
          </div>
        </el-tab-pane>
