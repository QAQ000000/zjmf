        <!-- 自定义配置 -->
        <el-tab-pane :label="lang.custom_config" name="custom" :lazy="true"
          v-if="(isUpdate ? activeName === 'custom' :  true) && baseConfig.only_sale_recommend_config === 0">
          <div class="con">
            <p class="com-tit">@{{lang.basic_config}}</p>
            <el-form :model="params" :rules="rules" ref="orderForm" label-position="left" label-width="100px"
              hide-required-asterisk>
              <!-- 资源包 -->
              <el-form-item :label="lang.resource_package" v-if="resourceList.length > 1">
                <el-radio-group v-model="ressourceName" @input="changeResource">
                  <el-radio-button :label="c.name" v-for="(c,cInd) in resourceList" :key="cInd">
                  </el-radio-button>
                </el-radio-group>
              </el-form-item>
              <el-form-item :label="lang.common_cloud_label1">
                <el-tabs v-model="country" @tab-click="changeCountry" :class="{hide: dataList.length === 1}">
                  <el-tab-pane :label="item.name" :name="String(item.id)" v-for="item in dataList" :key="item.id">
                    <el-radio-group v-model="city" @input="changeCity($event,item.city)">
                      <el-radio-button :label="c.name" v-for="(c,cInd) in item.city" :key="cInd">
                      </el-radio-button>
                    </el-radio-group>
                  </el-tab-pane>
                </el-tabs>
                <p class="s-tip">@{{lang.mf_tip1}}&nbsp;<span>@{{lang.mf_tip2}}</span>@{{lang.mf_tip3}}</p>
              </el-form-item>
              <!-- 可用区 -->
              <el-form-item :label="lang.usable_area">
                <el-radio-group v-model="area_name" @input="changeArea">
                  <el-radio-button :label="c.name" v-for="(c,cInd) in calcAreaList" :key="cInd">
                  </el-radio-button>
                </el-radio-group>
                <p class="s-tip">@{{lang.mf_tip10}}</p>
              </el-form-item>
              <p class="com-tit">@{{lang.cloud_config}}</p>
              <!-- cpu -->
              <el-form-item label="CPU">
                <el-radio-group v-model="params.cpu" @input="changeCpu">
                  <el-radio-button :label="c.value" v-for="(c,cInd) in calcCpuList" :key="cInd">
                    @{{c.value}}@{{lang.mf_cores}}
                  </el-radio-button>
                </el-radio-group>
              </el-form-item>
              <!-- 内存 -->
              <template
                v-if="memoryList.length > 0  && activeName ==='custom' && (memoryType || (!memoryType && calaMemoryList.length > 0))">
                <el-form-item :label="lang.cloud_memery" class="move">
                  <!-- 单选 -->
                  <el-radio-group v-model="params.memory" v-if="memoryType" @input="changeMemory">
                    <el-radio-button :label="c.value * 1" v-for="(c,cInd) in calaMemoryList" :key="cInd + c.value"
                      :class="{'com-dis': c.disabled}">
                      @{{c.value}}@{{baseConfig.memory_unit}}
                    </el-radio-button>
                  </el-radio-group>
                  <!-- 拖动框 -->
                  <template v-else>
                    <el-tooltip effect="light" :content="lang.mf_range + memoryTip" placement="top-end">
                      <el-slider v-model="params.memory" show-input :show-tooltip="false" :min="calaMemoryList[0] * 1"
                        :max="calaMemoryList[calaMemoryList.length -1] * 1" :show-stops="false" @change="changeMem">
                      </el-slider>
                    </el-tooltip>
                  </template>
                  <span class="unit" v-if="!memoryType">@{{baseConfig.memory_unit}}</span>
                </el-form-item>
                <el-form-item label=" " v-if="memoryList.length > 0 && memoryList[0].type !== 'radio'">
                  <div class="marks">
                    <!-- <span class="item" v-for="(item,index) in Object.keys(memMarks)">@{{memMarks[item]}}GB</span> -->
                    <span class="item">@{{calaMemoryList[0]}}@{{baseConfig.memory_unit}}</span>
                    <span class="item">@{{calaMemoryList[calaMemoryList.length
                      -1]}}@{{baseConfig.memory_unit}}</span>
                  </div>
                </el-form-item>
              </template>
              <el-form-item :label="lang.cloud_memery" class="move" v-else>@{{lang.no_optional_memory}}</el-form-item>
              <!-- gpu -->
              <el-form-item label="GPU" v-if="params.gpu_num">
                <!-- <el-radio-group v-model="params.gpu_num" @input="getCycleList">
                <el-radio-button :label="c.value" v-for="(c,cInd) in gpuList" :key="cInd">
                  @{{c.value}}*@{{gpu_name}}
                </el-radio-button>
              </el-radio-group> -->
                <el-select v-model="params.gpu_num" @change="getCycleList" style="width: 390px;">
                  <el-option v-for="item in gpuList" :key="item.value" :label="`${item.value}*${gpu_name}`"
                    :value="item.value">
                  </el-option>
                </el-select>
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
              <!-- 存储 -->
              <el-form-item :label="lang.cloud_menu_3" v-if="activeName === 'custom' && storeList.length > 0"
                class="store-item">
                <el-table :data="storeList" style="width: 100%" :row-class-name="tableRowClassName">
                  <el-table-column prop="name" :label="lang.mf_purpose" width="190">
                  </el-table-column>
                  <!-- 磁盘类型 -->
                  <el-table-column prop="disk_type" :label="lang.disk_type" min-width="200">
                    <template slot-scope="{row}">
                      <template v-if="row.index === 0">
                        <el-select v-model="params.system_disk.disk_type" :placeholder="lang.placeholder_pre2"
                          v-if="params.system_disk" :disabled="systemType.length === 1 && systemType[0].value === ''">
                          <el-option v-for="item in systemType" :key="item.value" :label="item.label"
                            :value="item.value">
                          </el-option>
                        </el-select>
                      </template>
                      <template v-else>
                        <el-input :value="lang.mf_no" disabled
                          v-if="row.index === 1 && baseConfig.free_disk_switch === 1" class="dis-input">
                        </el-input>
                        <template v-else>
                          <el-select v-model="params.data_disk[row.index - 1].disk_type"
                            :placeholder="lang.placeholder_pre2" @change="changeDataDisk($event, row.index)"
                            v-if="params.data_disk && params.data_disk.length > 0">
                            <el-option v-for="item in dataType" :key="item.value" :label="item.label"
                              :value="item.value">
                            </el-option>
                          </el-select>
                        </template>
                      </template>
                    </template>
                  </el-table-column>
                  <!-- 磁盘容量 -->
                  <el-table-column prop="size" :label="lang.disk_size" min-width="200">
                    <template slot-scope="{row}">
                      <el-input :value="params.data_disk[row.index - 1].size + 'GB'" disabled class="dis-input"
                        v-if="row.index === 1 && baseConfig.free_disk_switch === 1">GB</el-input>
                      <template v-else>
                        <template v-if="row.type==='radio'">
                          <template v-if="row.index === 0">
                            <!-- 系统盘 -->
                            <el-select v-model="params.system_disk.size" :placeholder="lang.placeholder_pre2"
                              v-if="params.system_disk" @change="getCycleList">
                              <el-option v-for="item in systemNum" :key="item.value" :label="item.label"
                                :value="item.value">
                              </el-option>
                            </el-select>
                          </template>
                          <!-- 数据盘 -->
                          <template v-else>
                            <el-select v-model="params.data_disk[row.index - 1].size"
                              :placeholder="lang.placeholder_pre2"
                              v-if="params.data_disk && params.data_disk.length > 0" @change="getCycleList">
                              <el-option v-for="item in dataNumObj[params.data_disk[row.index - 1].disk_type]"
                                :key="item.value" :label="item.label" :value="item.value">
                              </el-option>
                            </el-select>
                          </template>
                        </template>
                        <template v-else>
                          <!-- 存储是范围时 -->
                          <template v-if="row.index === 0">
                            <el-tooltip effect="light"
                              :content="lang.mf_range + systemRangTip[params.system_disk.disk_type]" placement="top">
                              <el-input-number v-model="params.system_disk.size" :min="row.min" :max="row.max"
                                @change="changeSysNum">
                              </el-input-number>
                            </el-tooltip>
                          </template>
                          <template v-if="row.index !== 0 && params.data_disk.length > 0 ">
                            <el-tooltip effect="light"
                              :content="lang.mf_range + dataRangTip[params.data_disk[row.index - 1].disk_type]"
                              placement="top">
                              <el-input-number v-model="params.data_disk[row.index - 1].size" :min="row.min"
                                :max="row.max" @change="changeDataNum($event,row.index)">
                              </el-input-number>
                            </el-tooltip>
                          </template>
                        </template>
                        GB
                      </template>
                    </template>
                  </el-table-column>
                  <el-table-column :label="lang.file_opt" width="100">
                    <template slot-scope="{row}">
                      <span v-if="baseConfig.free_disk_switch ?  row.index + 1 > 2 :  row.index + 1 > 1 "
                        class="del-data" @click="delDataDisk(row.index)">@{{lang.referral_btn4}}</span>
                    </template>
                  </el-table-column>
                </el-table>
                <div class="store"
                  v-if="(this.storeList.length < this.baseConfig.disk_limit_num + 1) && dataDiskList.length > 0">
                  <span class="add-disk" @click="addDataDisk">
                    <i class="el-icon-circle-plus-outline"></i>
                    <span class="txt">@{{lang.mf_add_disk}}</span>&nbsp;
                  </span>
                  @{{lang.mf_tip11}}<span class="txt num">@{{this.baseConfig.disk_limit_num + 1 -
                    this.storeList.length}}</span>@{{lang.mf_tip12}}
                </div>
              </el-form-item>
              <!-- 网络配置 -->
              <p class="com-tit">@{{lang.net_config}}</p>
              <el-form-item :label="lang.network_type" v-if="baseConfig.type === 'host'">
                <el-radio-group v-model="netName" @change="changeNet">
                  <el-radio-button :label="lang.mf_normal" v-if="baseConfig.support_normal_network"></el-radio-button>
                  <el-radio-button :label="lang.mf_vpc" v-if="baseConfig.support_vpc_network"></el-radio-button>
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
              </template>
              <el-form-item :label="lang.common_cloud_title3"
                v-if="!params.nat_acl_limit_enable && !params.nat_web_limit_enable && baseConfig.default_one_ipv4">
                @{{lang.mf_tip23}}
              </el-form-item>
              <!-- 线路 -->
              <el-form-item :label="lang.mf_line">
                <el-radio-group v-model="lineName" @input="changeLine">
                  <el-radio-button :label="c.name" v-for="(c,cInd) in lineList" :key="cInd">
                  </el-radio-button>
                </el-radio-group>
              </el-form-item>
              <!-- 带宽 -->
              <el-form-item :label="lang.mf_bw" v-if="lineDetail.bill_type === 'bw' && lineDetail.bw.length > 0">
                <!-- 单选 -->
                <el-radio-group v-model="bwName" v-if="lineDetail.bw[0].type === 'radio'" @input="changeBw">
                  <el-radio-button :label="c.value + 'M'" v-for="(c,cInd) in lineDetail.bw" :key="cInd">
                  </el-radio-button>
                </el-radio-group>
                <!-- 拖动框 -->
                <el-tooltip effect="light" v-else :content="lang.mf_range + bwTip" placement="top-end">
                  <el-slider v-model="params.bw" show-input :step="1" :min="lineDetail.bw[0].min_value"
                    :max="lineDetail.bw[lineDetail.bw.length - 1].max_value" @change="changeBwNum">
                  </el-slider>
                </el-tooltip>
              </el-form-item>
              <el-form-item label=" "
                v-if="lineDetail.bw && lineDetail.bw.length > 0 && lineDetail.bw[0].type !== 'radio'">
                <div class="marks">
                  <!-- <span class="item" v-for="(item,index) in Object.keys(bwMarks)">@{{bwMarks[item]}}Mbps</span> -->
                  <span class="item">@{{lineDetail.bw[0].min_value}}M</span>
                  <span class="item">@{{lineDetail.bw[lineDetail.bw.length -1 ].max_value}}M</span>
                </div>
              </el-form-item>
              <!-- 流量 -->
              <el-form-item :label="lang.mf_flow" v-if="lineDetail.bill_type === 'flow' && lineDetail.flow.length > 0">
                <el-radio-group v-model="flowName" @input="changeFlow">
                  <el-radio-button :label="c.value > 0 ? (c.value + 'G') : lang.mf_tip28"
                    v-for="(c,cInd) in lineDetail.flow" :key="cInd">
                  </el-radio-button>
                </el-radio-group>
              </el-form-item>
              <!-- 流量类型下面的带宽，显示线路里面的flow.other_config.out_bw -->
              <el-form-item :label="lang.mf_bw" v-if="lineDetail.bill_type === 'flow'">
                <p class="flow-bw">@{{showFlowBw == 0 ? lang.not_limited : showFlowBw + 'M'}}</p>
              </el-form-item>
              <!-- IPV4 -->
              <el-form-item :label="`${lang.mf_append}IPv4`" v-if="lineDetail.ip && lineDetail.ip.length >0">
                <el-radio-group v-model="params.ip_num" @change="changeIpv4">
                  <el-radio-button :label="c.value" v-for="(c,cInd) in lineDetail.ip" :key="cInd">
                    @{{c.value === 0 ? lang.mf_none : c.value + lang.common_cloud_title43}}
                  </el-radio-button>
                </el-radio-group>
              </el-form-item>
              <!-- IPV6 -->
              <el-form-item :label="`${lang.mf_append}IPv6`"
                v-if="lineDetail.ipv6 && lineDetail.ipv6.length >0 && params.network_type !== 'vpc'">
                <el-radio-group v-model="params.ipv6_num" @change="changeIpv6"
                  v-if="lineDetail.ipv6[0].type === 'radio'">
                  <el-radio-button :label="c.value" v-for="(c,cInd) in lineDetail.ipv6" :key="cInd">
                    @{{c.value === 0 ? lang.mf_none : c.value + lang.common_cloud_title43}}
                  </el-radio-button>
                </el-radio-group>
                <el-tooltip effect="light" v-else :content="lang.mf_range + ipv6Tip" placement="top-end">
                  <el-slider v-model="params.ipv6_num" show-input :step="1" :min="lineDetail.ipv6[0].min_value"
                    :max="lineDetail.ipv6[lineDetail.ipv6.length - 1].max_value" @change="changeIpNum('ipv6', $event)">
                  </el-slider>
                </el-tooltip>
              </el-form-item>
              <!-- 防御 -->
              <el-form-item :label="lang.mf_defense" v-if="lineDetail.defence && lineDetail.defence.length >0">
                <el-radio-group v-model="defenseName">
                  <el-radio-button :label="c.value === 0 ? lang.no_defense : (c.value + 'G')"
                    v-for="(c,cInd) in lineDetail.defence" :key="cInd" @click.native="chooseDefence($event,c)">
                  </el-radio-button>
                </el-radio-group>
              </el-form-item>

@include('cartTheme::partials.v10.cloud-login', ['showCustomLoginOptions' => true])
@include('cartTheme::partials.v10.custom-fields')
            </el-form>
          </div>
        </el-tab-pane>
